<?php

namespace App\Services;

use App\Models\TeacherSuspension;
use App\Models\User;
use App\Models\UserSuspension;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Khóa / mở khóa tài khoản do ADMIN (Phần 4 / R3).
 *
 * Quy tắc hai loại khóa (rating tự động ở teacher_suspensions, admin ở user_suspensions) — tài khoản được mở lại CHỈ KHI
 * cả hai đều hết hiệu lực:
 *  - Khóa admin hết hạn mà gia sư vẫn còn một đợt khóa rating chưa hết hạn => chỉ đóng đợt admin, giữ nguyên "suspended".
 *  - Khóa rating hết hạn mà vẫn còn khóa admin (có thời hạn chưa tới, hoặc vĩnh viễn) => RatingService không mở (xem liftExpiredSuspensions).
 *  - Khóa vĩnh viễn (users.status = 'banned', suspended_until = null) không bao giờ tự mở.
 *  - Admin bấm "Mở khóa" thủ công: đóng mọi đợt khóa (admin lẫn rating) và đặt active — giữ hành vi cũ.
 */
class UserSuspensionService
{
    public function __construct(private NotificationService $notifications, private AccountNoticeMailer $mailer)
    {
    }

    /** @param CarbonInterface|null $until null = khóa vĩnh viễn (status banned); có giá trị = khóa có thời hạn (status suspended) */
    public function suspend(User $user, User $admin, string $reason, ?CarbonInterface $until): UserSuspension
    {
        $suspension = DB::transaction(function () use ($user, $admin, $reason, $until) {
            $u = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Khóa lại một tài khoản đang bị khóa: đóng đợt cũ, mở đợt mới (có lịch sử đầy đủ).
            UserSuspension::where('user_id', $u->id)->whereNull('lifted_at')->update(['lifted_at' => now(), 'lifted_by' => $admin->id]);

            $s = UserSuspension::create([
                'user_id' => $u->id,
                'source' => 'admin',
                'reason' => $reason,
                'suspended_from' => now(),
                'suspended_until' => $until,
                'suspended_by' => $admin->id,
            ]);

            $u->update(['status' => $until ? 'suspended' : 'banned']);
            $u->tokens()->delete(); // hiệu lực ngay lập tức (phiên web bị chặn ở EnsureUserIsActive)

            return $s;
        });

        $user->refresh();

        // Người bị khóa không đăng nhập được: thông báo trong web vẫn được lưu để họ thấy sau khi mở khóa, kênh chính là email.
        $this->notifications->notify($user, 'account.suspended', 'Tài khoản của bạn đã bị khóa', $this->describe($suspension), null);
        $this->mailer->sendSuspended($user, $suspension);

        return $suspension;
    }

    /** Admin mở khóa thủ công. Trả false nếu tài khoản vốn đang active (không gửi gì). */
    public function lift(User $user, ?User $admin): bool
    {
        $changed = DB::transaction(function () use ($user, $admin) {
            $u = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            UserSuspension::where('user_id', $u->id)->whereNull('lifted_at')->update(['lifted_at' => now(), 'lifted_by' => $admin?->id]);
            $profile = $u->teacherProfile;
            if ($profile) {
                TeacherSuspension::where('teacher_id', $profile->id)->whereNull('lifted_at')->update(['lifted_at' => now()]);
            }

            if ($u->status === 'active') {
                return false;
            }
            $u->update(['status' => 'active']);

            return true;
        });

        $user->refresh();
        if ($changed) {
            $this->notifyLifted($user, false);
        }

        return $changed;
    }

    /** Job nền: mở các tài khoản bị admin khóa có thời hạn đã hết hạn. @return int số đợt khóa admin đã đóng */
    public function liftExpired(): int
    {
        $count = 0;

        // get() thay vì each()/chunk theo offset: ta đổi chính cột lifted_at đang lọc.
        UserSuspension::whereNull('lifted_at')->whereNotNull('suspended_until')->where('suspended_until', '<=', now())->get()
            ->each(function (UserSuspension $s) use (&$count) {
                $activated = DB::transaction(function () use ($s) {
                    $fresh = UserSuspension::whereKey($s->id)->lockForUpdate()->first();
                    if (! $fresh || $fresh->lifted_at !== null) {
                        return null; // đã được xử lý bởi lần chạy khác / admin mở tay
                    }
                    $fresh->update(['lifted_at' => now()]);

                    $user = User::whereKey($fresh->user_id)->lockForUpdate()->first();
                    if (! $user || $user->status !== 'suspended') {
                        return null; // vĩnh viễn (banned) không tự mở; đã active thì thôi
                    }
                    if (UserSuspension::where('user_id', $user->id)->effective()->exists() || $this->hasEffectiveRatingLock($user)) {
                        return null; // còn một đợt khóa khác còn hiệu lực => giữ nguyên
                    }
                    $user->update(['status' => 'active']);

                    return $user;
                });

                $count++;
                if ($activated) {
                    $this->notifyLifted($activated, true);
                }
            });

        return $count;
    }

    /** Gia sư còn một đợt khóa theo rating chưa hết hạn? */
    public function hasEffectiveRatingLock(User $user): bool
    {
        $profile = $user->teacherProfile;

        return $profile
            && TeacherSuspension::where('teacher_id', $profile->id)->whereNull('lifted_at')->where('suspended_until', '>', now())->exists();
    }

    /** Câu hiển thị cho người bị khóa khi đăng nhập / dùng phiên cũ — đúng với NGUYÊN NHÂN khóa. */
    public function noticeFor(User $user): string
    {
        $s = UserSuspension::where('user_id', $user->id)->effective()->latest('suspended_from')->first();
        if ($s) {
            return $this->describe($s, 'Tài khoản của bạn');
        }

        if ($user->status === 'banned') {
            return 'Tài khoản đã bị cấm';
        }

        // Khóa tự động theo rating (giữ nội dung cũ, thêm thời hạn nếu có)
        $profile = $user->teacherProfile;
        $rating = $profile
            ? TeacherSuspension::where('teacher_id', $profile->id)->whereNull('lifted_at')->where('suspended_until', '>', now())->latest('suspended_until')->first()
            : null;
        $base = 'Tài khoản đang bị tạm khóa do đánh giá thấp/nghỉ ngang';

        return $rating ? $base.' (đến '.$this->formatTime($rating->suspended_until).')' : $base;
    }

    public function formatTime(CarbonInterface $t): string
    {
        $t = $t->copy()->timezone(config('app.timezone'));

        return $t->format('H:i').' ngày '.$t->format('d/m/Y');
    }

    private function describe(UserSuspension $s, string $subject = 'Tài khoản của bạn'): string
    {
        return $s->isPermanent()
            ? "{$subject} đã bị khóa vĩnh viễn. Lý do: {$s->reason}"
            : "{$subject} bị tạm khóa đến ".$this->formatTime($s->suspended_until).". Lý do: {$s->reason}";
    }

    private function notifyLifted(User $user, bool $automatic): void
    {
        $this->notifications->notify($user, 'account.unsuspended', 'Tài khoản đã được mở khóa',
            $automatic ? 'Thời hạn tạm khóa đã kết thúc, tài khoản của bạn đã được tự động mở khóa.' : 'Quản trị viên đã mở khóa tài khoản của bạn.', null);
        $this->mailer->sendLifted($user, $automatic);
    }
}
