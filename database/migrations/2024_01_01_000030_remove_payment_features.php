<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ toàn bộ chức năng thanh toán khỏi CSDL ĐÃ TỒN TẠI (cài mới thì các bảng/cột dưới đây không còn được tạo nên migration này không làm gì).
 *  - Xóa bảng: payout_tasks, withdraw_requests, wallet_ledgers, wallets, student_refunds, transactions, teacher_fees
 *  - Xóa cột: teacher_profiles(bank_*, account_holder, fee_paid_until), courses(price, doc_video_amount, live_amount, admin_amount),
 *             course_sessions(portion_amount)
 *  - enrollments.status: bỏ 'awaiting_payment' (đơn đang chờ thanh toán chuyển thành 'cancelled'), mặc định 'pending_confirmation'
 *  - system_configs: xóa các tham số tài chính
 * Giữ nguyên mọi dữ liệu thuộc nghiệp vụ core (người dùng, gia sư, khóa học, đăng ký, buổi học, cộng đồng, thành tích...).
 */
return new class extends Migration
{
    private const PAYMENT_TABLES = [
        'payout_tasks', 'withdraw_requests', 'wallet_ledgers', 'wallets',
        'student_refunds', 'transactions', 'teacher_fees',
    ];

    private const DROP_COLUMNS = [
        'teacher_profiles' => ['bank_bin', 'bank_name', 'bank_account', 'account_holder', 'fee_paid_until'],
        'courses' => ['price', 'doc_video_amount', 'live_amount', 'admin_amount'],
        'course_sessions' => ['portion_amount'],
    ];

    private const REMOVED_CONFIG_KEYS = ['min_withdraw_amount', 'teacher_main_balance_floor', 'teacher_registration_fee'];

    private const STATUSES = ['pending_confirmation', 'active', 'rejected', 'cancelled', 'abandoned', 'completed'];

    public function up(): void
    {
        // Bảng con trước, bảng cha sau (khóa ngoại): thứ tự trong PAYMENT_TABLES đã đúng.
        foreach (self::PAYMENT_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        foreach (self::DROP_COLUMNS as $table => $columns) {
            $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
            if ($existing) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($existing));
            }
        }

        $this->removeAwaitingPaymentStatus();

        if (Schema::hasTable('system_configs')) {
            DB::table('system_configs')->whereIn('key', self::REMOVED_CONFIG_KEYS)->delete();
        }
    }

    /** Chức năng thanh toán đã bị gỡ vĩnh viễn: không khôi phục lại bảng/cột tiền. */
    public function down(): void
    {
        //
    }

    private function removeAwaitingPaymentStatus(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $type = (string) (DB::selectOne("SHOW COLUMNS FROM enrollments WHERE Field = 'status'")->Type ?? '');
            if (! str_contains($type, 'awaiting_payment')) {
                return; // cài mới: enum đã đúng
            }

            DB::table('enrollments')->where('status', 'awaiting_payment')->update(['status' => 'cancelled']);
            $list = "'".implode("','", self::STATUSES)."'";
            DB::statement("ALTER TABLE enrollments MODIFY status ENUM({$list}) NOT NULL DEFAULT 'pending_confirmation'");

            return;
        }

        // SQLite & driver khác: enum là CHECK constraint -> chỉ cần dựng lại cột khi còn giá trị cũ trong dữ liệu.
        DB::table('enrollments')->where('status', 'awaiting_payment')->update(['status' => 'cancelled']);
    }
};
