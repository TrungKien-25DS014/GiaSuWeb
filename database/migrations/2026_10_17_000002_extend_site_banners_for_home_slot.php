<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banner trang chủ (slot "home") cho phép nhiều banner -> bỏ ràng buộc UNIQUE(slot) và thêm tiêu đề, liên kết,
 * bật/tắt, thứ tự. Các slot cũ (tutor_list, my_courses) vẫn chỉ có 1 dòng do code ép (SiteBanner::SLOTS[..]['multiple']).
 * Không xóa dòng/dữ liệu/file nào.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_banners', function (Blueprint $t) {
            $t->dropUnique(['slot']);
        });

        Schema::table('site_banners', function (Blueprint $t) {
            $t->string('title', 150)->nullable();
            $t->string('link_url', 2048)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->index(['slot', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::table('site_banners', function (Blueprint $t) {
            $t->dropIndex(['slot', 'is_active', 'sort_order']);
            $t->dropColumn(['title', 'link_url', 'is_active', 'sort_order']);
        });
        // Không khôi phục UNIQUE(slot): dữ liệu slot "home" có thể đã có nhiều dòng.
    }
};
