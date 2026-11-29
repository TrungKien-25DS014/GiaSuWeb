<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LiveSession;
use App\Services\LiveRecordingCleanupService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * BUG-08: chỉ xóa recording_url khỏi DB sau khi file S3 đã được xác nhận xóa. Không gọi S3 thật (disk giả / mock).
 */
class LiveRecordingCleanupTest extends TestCase
{
    private const URL = 'https://bucket.s3.ap-southeast-1.amazonaws.com/recordings/r1.mp4';

    protected function liveWithRecording(?string $url = self::URL, string $courseStatus = 'published'): LiveSession
    {
        $course = $this->makeCourse($this->makeTeacher());
        if ($courseStatus !== 'published') {
            Course::whereKey($course->id)->update(['status' => $courseStatus]);
        }

        return LiveSession::create([
            'course_session_id' => $course->sessions->first()->id,
            'room_id' => 'room-'.uniqid(),
            'started_at' => now()->subHours(3), 'ended_at' => now()->subHour(),
            'recording_url' => $url,
        ]);
    }

    /** Disk s3 giả với hành vi do test quy định. */
    protected function mockS3(callable $configure): \Mockery\MockInterface
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $configure($disk);
        Storage::set('s3', $disk); // FilesystemManager::set — thay disk s3 bằng bản giả cho test này

        return $disk;
    }

    public function test_successful_s3_delete_clears_recording_url(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('recordings/r1.mp4', 'video');
        $live = $this->liveWithRecording();

        $this->assertTrue(app(LiveRecordingCleanupService::class)->purgeRecording($live));

        Storage::disk('s3')->assertMissing('recordings/r1.mp4');
        $this->assertNull($live->fresh()->recording_url);
    }

    public function test_delete_returning_false_keeps_url_and_logs_error(): void
    {
        Log::spy();
        $live = $this->liveWithRecording();
        $this->mockS3(function ($d) {
            $d->shouldReceive('delete')->once()->with('recordings/r1.mp4')->andReturn(false); // disk 'throw' => false
            $d->shouldReceive('exists')->once()->with('recordings/r1.mp4')->andReturn(true);   // file vẫn còn
        });

        $this->assertFalse(app(LiveRecordingCleanupService::class)->purgeRecording($live));

        $this->assertSame(self::URL, $live->fresh()->recording_url);
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($msg, $ctx) => $ctx['live_session_id'] === $live->id && $ctx['s3_key'] === 'recordings/r1.mp4');
    }

    public function test_delete_exception_keeps_url_and_logs_without_credentials(): void
    {
        config(['filesystems.disks.s3.key' => 'AKIA-TEST-KEY', 'filesystems.disks.s3.secret' => 'SUPER-SECRET-VALUE']);
        Log::spy();
        $live = $this->liveWithRecording();
        $this->mockS3(fn ($d) => $d->shouldReceive('delete')->once()->andThrow(new \RuntimeException('403 AKIA-TEST-KEY / SUPER-SECRET-VALUE denied')));

        $this->assertFalse(app(LiveRecordingCleanupService::class)->purgeRecording($live));

        $this->assertSame(self::URL, $live->fresh()->recording_url);
        Log::shouldHaveReceived('error')->once()->withArgs(function ($msg, $ctx) use ($live) {
            $dump = json_encode($ctx);

            return $ctx['live_session_id'] === $live->id
                && $ctx['exception'] === \RuntimeException::class
                && ! str_contains($dump, 'AKIA-TEST-KEY') && ! str_contains($dump, 'SUPER-SECRET-VALUE');
        });
    }

    public function test_exists_check_failing_is_not_mistaken_for_deleted(): void
    {
        $live = $this->liveWithRecording();
        $this->mockS3(function ($d) {
            $d->shouldReceive('delete')->andReturn(false);
            $d->shouldReceive('exists')->andThrow(new \RuntimeException('network down'));
        });

        $this->assertFalse(app(LiveRecordingCleanupService::class)->purgeRecording($live));
        $this->assertSame(self::URL, $live->fresh()->recording_url);
    }

    public function test_retry_is_idempotent_when_file_was_already_deleted_previously(): void
    {
        // Lần trước: S3 đã xóa file nhưng app chết trước khi cập nhật DB -> DB còn URL, S3 không còn file.
        Storage::fake('s3');
        $live = $this->liveWithRecording();
        Storage::disk('s3')->assertMissing('recordings/r1.mp4');

        $svc = app(LiveRecordingCleanupService::class);
        $this->assertTrue($svc->purgeRecording($live));
        $this->assertNull($live->fresh()->recording_url);

        // Gọi lại lần nữa không lỗi.
        $this->assertTrue($svc->purgeRecording($live->fresh()));
    }

    public function test_driver_reporting_false_for_missing_file_is_confirmed_absent_then_cleared(): void
    {
        $live = $this->liveWithRecording();
        $this->mockS3(function ($d) {
            $d->shouldReceive('delete')->andReturn(false);
            $d->shouldReceive('exists')->andReturn(false); // xác nhận không còn
        });

        $this->assertTrue(app(LiveRecordingCleanupService::class)->purgeRecording($live));
        $this->assertNull($live->fresh()->recording_url);
    }

    public function test_cleanup_does_not_clear_a_url_replaced_by_another_request(): void
    {
        $live = $this->liveWithRecording();
        $newUrl = 'https://bucket.s3.ap-southeast-1.amazonaws.com/recordings/r2-NEW.mp4';

        $this->mockS3(function ($d) use ($live, $newUrl) {
            $d->shouldReceive('delete')->once()->with('recordings/r1.mp4')->andReturnUsing(function () use ($live, $newUrl) {
                // Trong lúc "đang gọi S3", request khác ghi URL recording mới.
                LiveSession::whereKey($live->id)->update(['recording_url' => $newUrl]);

                return true;
            });
        });

        $this->assertTrue(app(LiveRecordingCleanupService::class)->purgeRecording($live));
        $this->assertSame($newUrl, $live->fresh()->recording_url, 'URL mới không được bị xóa nhầm');
    }

    public function test_s3_is_called_outside_any_database_transaction_started_by_the_service(): void
    {
        $live = $this->liveWithRecording();
        $levelBefore = DB::transactionLevel();
        $levelDuringS3 = null;

        $this->mockS3(function ($d) use (&$levelDuringS3) {
            $d->shouldReceive('delete')->andReturnUsing(function () use (&$levelDuringS3) {
                $levelDuringS3 = DB::transactionLevel();

                return true;
            });
        });

        app(LiveRecordingCleanupService::class)->purgeRecording($live);

        $this->assertSame($levelBefore, $levelDuringS3, 'Không được mở transaction/lock khi gọi S3');
    }

    public function test_purge_for_course_keeps_failed_ones_and_reports_remaining(): void
    {
        $live = $this->liveWithRecording();
        $course = $live->courseSession->course;
        $this->mockS3(fn ($d) => $d->shouldReceive('delete')->andThrow(new \RuntimeException('boom')));

        $remaining = app(LiveRecordingCleanupService::class)->purgeForCourse($course);

        $this->assertSame(1, $remaining);
        $this->assertSame(self::URL, $live->fresh()->recording_url);
    }

    public function test_retry_command_cleans_leftovers_of_closed_courses_only(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('recordings/r1.mp4', 'video');
        $closed = $this->liveWithRecording(self::URL, 'closed');
        $open = $this->liveWithRecording('https://bucket.s3.ap-southeast-1.amazonaws.com/recordings/open.mp4');

        $this->artisan('schedule:purge-recordings')->assertSuccessful();

        $this->assertNull($closed->fresh()->recording_url);
        $this->assertNotNull($open->fresh()->recording_url, 'Khóa chưa đóng không bị dọn');
    }

    public function test_failed_cleanup_is_retried_successfully_by_command_later(): void
    {
        $live = $this->liveWithRecording(self::URL, 'closed');

        // Lượt 1: S3 lỗi -> giữ URL.
        $this->mockS3(fn ($d) => $d->shouldReceive('delete')->once()->andReturn(false)->shouldReceive('exists')->once()->andReturn(true));
        $this->artisan('schedule:purge-recordings')->assertSuccessful();
        $this->assertSame(self::URL, $live->fresh()->recording_url);

        // Lượt 2: S3 hồi phục -> dọn được.
        Storage::fake('s3');
        $this->artisan('schedule:purge-recordings')->assertSuccessful();
        $this->assertNull($live->fresh()->recording_url);
    }

    public function test_key_is_url_decoded_and_bucket_prefix_of_path_style_urls_is_removed(): void
    {
        config(['filesystems.disks.s3.bucket' => 'my-bucket']);

        foreach ([
            'https://s3.example.com/my-bucket/recordings/a%20b.mp4' => 'recordings/a b.mp4', // path-style + mã hóa
            'https://my-bucket.s3.amazonaws.com/recordings/a%20b.mp4' => 'recordings/a b.mp4', // virtual-hosted
            'recordings/plain.mp4' => 'recordings/plain.mp4', // chỉ là key
        ] as $url => $expectedKey) {
            $live = $this->liveWithRecording($url);
            $this->mockS3(fn ($d) => $d->shouldReceive('delete')->once()->with($expectedKey)->andReturn(true));

            $this->assertTrue(app(LiveRecordingCleanupService::class)->purgeRecording($live), $url);
        }
    }

    public function test_unparsable_url_is_kept_not_silently_dropped(): void
    {
        Log::spy();
        $live = $this->liveWithRecording('https://bucket.s3.amazonaws.com');

        $this->assertFalse(app(LiveRecordingCleanupService::class)->purgeRecording($live));
        $this->assertSame('https://bucket.s3.amazonaws.com', $live->fresh()->recording_url);
        Log::shouldHaveReceived('warning')->once();
    }
}