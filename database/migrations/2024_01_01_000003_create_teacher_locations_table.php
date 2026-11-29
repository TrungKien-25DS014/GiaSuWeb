<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('teacher_id')->unique();                 // mỗi gia sư đúng 1 dòng (upsert), không tích lũy lịch sử
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->boolean('is_online')->default(false);
            $table->timestamp('updated_at')->nullable();

            $table->foreign('teacher_id')->references('id')->on('teacher_profiles')->cascadeOnDelete();
            $table->index(['is_online', 'lat', 'lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_locations');
    }
};
