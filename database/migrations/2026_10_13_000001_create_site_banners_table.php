<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Banner do Admin quản lý. Mỗi vị trí (slot) đúng 1 dòng -> các banner độc lập nhau.
        // Chỉ lưu ĐƯỜNG DẪN + metadata; file ảnh nằm ở disk "public" (storage/app/public/banners/<slot>/...).
        Schema::create('site_banners', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 50)->unique();          // tutor_list | my_courses (xem App\Models\SiteBanner::SLOTS)
            $table->string('image_path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 50)->nullable();
            $table->unsignedInteger('size')->default(0);   // byte
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_banners');
    }
};
