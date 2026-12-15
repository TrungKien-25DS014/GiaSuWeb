<?php

namespace Tests\Feature;

use App\Models\LiveSession;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveKitWebhookTest extends TestCase
{
    public function test_webhook_requires_valid_signature_and_original_body(): void
    {
        $body = '{"event":"room_finished"}';
        $this->deliver($body, 'invalid')->assertUnauthorized();
        $this->deliver($body.' ', $this->sign($body))->assertUnauthorized();
        $this->deliver($body, $this->sign($body, time() - 1))->assertUnauthorized();
    }

    public function test_room_finished_uses_event_timestamp_without_closing_the_room_again(): void
    {
        $session = $this->makeCourse($this->makeTeacher(), 2)->sessions->first();
        $start = now()->subMinutes(180)->startOfSecond();
        $finished = $start->copy()->addMinutes(130);
        $live = LiveSession::create(['course_session_id' => $session->id, 'room_id' => 'room-finished', 'started_at' => $start]);
        $body = json_encode(['event' => 'room_finished', 'createdAt' => (string) $finished->timestamp, 'room' => ['name' => $live->room_id]]);

        $this->deliver($body, $this->sign($body))->assertNoContent();
        $this->deliver($body, $this->sign($body))->assertNoContent();

        $this->assertTrue($live->fresh()->ended_at->eq($finished));
        $this->assertSame(130, $session->fresh()->duration_minutes);
        $this->assertSame('completed', $session->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_completed_egress_records_the_file_and_notifies_only_once(): void
    {
        $student = $this->makeStudent();
        $course = $this->makeCourse($this->makeTeacher(), 2);
        $this->enrollActive($student, $course);
        $live = LiveSession::create([
            'course_session_id' => $course->sessions->first()->id,
            'room_id' => 'room-recorded', 'egress_id' => 'egress-1', 'started_at' => now(),
        ]);
        $body = json_encode(['event' => 'egress_ended', 'egressInfo' => [
            'roomName' => $live->room_id, 'egressId' => 'egress-1', 'status' => 'EGRESS_COMPLETE',
            'fileResults' => [['location' => 's3://example/recordings/demo.mp4']],
        ]]);

        $this->deliver($body, 'Bearer '.$this->sign($body))->assertNoContent();
        $this->deliver($body, $this->sign($body))->assertNoContent();

        $this->assertSame('s3://example/recordings/demo.mp4', $live->fresh()->recording_url);
        $this->assertSame(1, $student->notifications()->where('type', 'student.recording_ready')->count());
    }

    private function deliver(string $body, string $authorization)
    {
        return $this->call('POST', '/api/livekit/webhook', server: [
            'CONTENT_TYPE' => 'application/webhook+json', 'HTTP_AUTHORIZATION' => $authorization,
        ], content: $body);
    }

    private function sign(string $body, ?int $expires = null): string
    {
        $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $claims = $encode(json_encode([
            'iss' => 'test-key', 'exp' => $expires ?? time() + 60,
            'sha256' => base64_encode(hash('sha256', $body, true)),
        ]));

        return "$header.$claims.".$encode(hash_hmac('sha256', "$header.$claims", 'test-secret', true));
    }
}
