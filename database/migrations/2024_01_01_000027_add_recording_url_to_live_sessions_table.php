<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_sessions', function (Blueprint $table) {
            // nullable: chưa ghi xong / đã bị xóa khi khóa học kết thúc (mục 6.3.6)
            $table->string('recording_url')->nullable()->after('ended_at');
            $table->string('egress_id')->nullable()->after('recording_url'); // để gọi StopEgress đúng phiên khi cần
        });
    }

    public function down(): void
    {
        Schema::table('live_sessions', function (Blueprint $table) {
            $table->dropColumn(['recording_url', 'egress_id']);
        });
    }
};
