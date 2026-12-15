<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Models\UserSuspension;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/** Admin tạo / sửa / xóa tài khoản (học sinh, gia sư). Dùng chung cho trang Quản lý người dùng và Quản lý gia sư. */
class UserAdminService
{
    public function create(array $data, string $role, array $profile = []): User
    {
        return DB::transaction(function () use ($data, $role, $profile) {
            $user = User::create([
                'full_name' => $data['full_name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'birth_year' => $data['birth_year'] ?? null,
                'password_hash' => Hash::make($data['password']),
                'role' => $role,
                'status' => 'active',
            ]);

            if ($role === 'teacher') {
                $user->teacherProfile()->create($profile + ['review_status' => 'approved']);
            }

            return $user;
        });
    }

    /** Chỉ cập nhật các trường được gửi lên; mật khẩu để trống = giữ nguyên. */
    public function update(User $user, array $data): User
    {
        $fields = array_intersect_key($data, array_flip(['full_name', 'phone', 'birth_year']));
        if (isset($data['email'])) {
            $fields['email'] = strtolower($data['email']);
        }
        if (! empty($data['password'])) {
            $fields['password_hash'] = Hash::make($data['password']);
        }

        $user->update($fields);

        if (! empty($data['password'])) {
            $user->tokens()->delete(); // đổi mật khẩu => buộc đăng nhập lại
        }

        return $user->fresh();
    }

    /**
     * Thống kê thẻ đầu trang Quản lý người dùng — toàn bộ lấy từ DB.
     *  - online: users.last_seen_at trong config('giasu.presence_minutes') phút (heartbeat/request), KHÔNG phải "đã đăng nhập".
     *  - đang dạy: gia sư có buổi live ĐANG MỞ (live_sessions.started_at != null, ended_at == null, bắt đầu < 12 giờ trước).
     *  - tạm khóa: users.status = 'suspended' ('banned' = bị cấm vĩnh viễn, đếm riêng).
     *  - decorate() còn gắn `suspension` (lý do, thời hạn, người khóa) khi tài khoản đang bị admin khóa.
     */
    public function stats(): array
    {
        $count = fn (string $role, ?callable $extra = null) => User::where('role', $role)->when($extra, $extra)->count();

        return [
            'total_students' => $count('student'),
            'online_students' => $count('student', fn ($q) => $q->online()),
            'total_teachers' => $count('teacher'),
            'online_teachers' => $count('teacher', fn ($q) => $q->online()),
            'teaching_teachers' => count($this->teachingTeacherIds()),
            'total_admins' => $count('admin'),
            'suspended_accounts' => User::where('status', 'suspended')->count(),
            'banned_accounts' => User::where('status', 'banned')->count(),
            'presence_minutes' => (int) config('giasu.presence_minutes', 5),
        ];
    }

    /** @return list<string> teacher_profiles.id của gia sư đang có buổi live mở. */
    public function teachingTeacherIds(): array
    {
        return DB::table('live_sessions as l')
            ->join('course_sessions as s', 's.id', '=', 'l.course_session_id')
            ->join('courses as c', 'c.id', '=', 's.course_id')
            ->whereNotNull('l.started_at')->whereNull('l.ended_at')
            ->where('l.started_at', '>=', now()->subHours(12))
            ->distinct()->pluck('c.teacher_id')->all();
    }

    /** Gắn thông tin hiển thị (online, đang dạy, hồ sơ gia sư) vào danh sách user — không tạo dữ liệu giả. */
    public function decorate(iterable $users): void
    {
        $teaching = array_flip($this->teachingTeacherIds());
        // 1 truy vấn cho cả danh sách: đợt khóa admin đang mở (lý do, thời hạn, người khóa) — tránh N+1.
        $open = UserSuspension::with('admin:id,full_name')->whereNull('lifted_at')
            ->whereIn('user_id', collect($users)->pluck('id')->all())->latest('suspended_from')->get()->unique('user_id')->keyBy('user_id');
        foreach ($users as $u) {
            $u->setAttribute('suspension', isset($open[$u->id]) ? $open[$u->id]->toAdminArray() : null);
            $u->makeVisible(User::PRIVATE_FIELDS);
            $u->setAttribute('is_online', $u->isOnline());
            $u->setAttribute('is_teaching_now', (bool) ($u->teacherProfile && isset($teaching[$u->teacherProfile->id])));
        }
    }

    /** 403 với admin; 409 nếu còn đăng ký đang chờ/đang học (xóa sẽ kéo theo mất dữ liệu học tập). */
    public function assertDeletable(User $user, User $actor): void
    {
        abort_if($user->id === $actor->id, 422, 'Không thể tự xóa tài khoản của chính mình');
        abort_if($user->role === 'admin', 403, 'Không thể xóa tài khoản admin');

        $open = ['pending_confirmation', 'active'];
        $hasOpenEnrollments = $user->role === 'teacher'
            ? Enrollment::whereIn('status', $open)->whereHas('course', fn ($q) => $q->where('teacher_id', $user->teacherProfile?->id))->exists()
            : Enrollment::whereIn('status', $open)->where('student_id', $user->id)->exists();

        if ($user->role === 'teacher' && $user->teacherProfile) {
            abort_if(in_array($user->teacherProfile->id, $this->teachingTeacherIds(), true), 409,
                'Gia sư đang có buổi học trực tiếp diễn ra. Hãy đợi buổi học kết thúc hoặc khóa tài khoản thay vì xóa.');
            abort_if(Course::where('teacher_id', $user->teacherProfile->id)->whereIn('status', ['published'])->exists(), 409,
                'Gia sư còn khóa học đang mở. Hãy khóa tài khoản (hoặc gỡ khóa học) thay vì xóa.');
        }

        abort_if($hasOpenEnrollments, 409, 'Tài khoản còn đăng ký khóa học đang chờ/đang học. Hãy khóa hoặc cấm tài khoản thay vì xóa.');
    }

    public function delete(User $user): void
    {
        // Gom đường dẫn file trước, xóa DB trong transaction, và CHỈ xóa file sau khi đã commit:
        // trước đây file bị xóa trước -> nếu xóa user thất bại thì DB rollback nhưng file đã mất vĩnh viễn.
        $files = ['local' => []];
        $profile = $user->teacherProfile;
        if ($profile) {
            foreach ($profile->documents as $d) {
                $files['local'][] = $d->path;
            }
            foreach ($profile->courses()->with('materials')->get() as $course) {
                foreach ($course->materials as $m) {
                    if ($m->file_path) {
                        $files['local'][] = $m->file_path;
                    }
                }
            }
        }
        foreach ($user->achievements()->get() as $a) {
            if ($p = $a->getRawOriginal('evidence_image_path')) {
                $files['local'][] = $p;
            }
        }
        foreach ($user->posts()->with('attachments')->get() as $post) {
            foreach ($post->attachments as $attachment) {
                $files['local'][] = $attachment->path;
            }
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete(); // các bảng liên quan xóa theo khóa ngoại (cascade)
        });

        foreach (array_filter($files['local']) as $path) {
            try {
                Storage::disk('local')->delete($path);
            } catch (\Throwable $e) {
                Log::warning('Không xóa được file của user đã xóa: '.$path, ['error' => $e->getMessage()]);
            }
        }
    }

    /** Thông báo gia sư khi Admin đổi trạng thái duyệt hồ sơ (giống luồng duyệt/từ chối hiện có). */
    public function notifyReviewChange(TeacherProfile $teacher): void
    {
        $ns = app(NotificationService::class);
        if ($teacher->review_status === 'approved') {
            $ns->notify($teacher->user, 'teacher.profile_approved', 'Hồ sơ gia sư đã được duyệt',
                'Hồ sơ của bạn đã được Admin duyệt. Bạn có thể bắt đầu đăng ký môn dạy ngay.', route('teacher.dashboard'));
        } elseif ($teacher->review_status === 'rejected') {
            $ns->notify($teacher->user, 'teacher.profile_rejected', 'Hồ sơ gia sư bị từ chối',
                $teacher->review_note ?: 'Hồ sơ của bạn chưa được duyệt. Vui lòng xem lại thông tin đã nộp.', route('teacher.dashboard'));
        }
    }
}
