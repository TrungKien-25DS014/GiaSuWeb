<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('teacher_id');
            $table->string('subject');
            $table->text('description')->nullable();
            $table->unsignedInteger('num_live_sessions');
            $table->unsignedInteger('max_students')->nullable(); // null = không giới hạn
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft');
            $table->timestamp('abandoned_at')->nullable();
            $table->timestamps();

            $table->foreign('teacher_id')->references('id')->on('teacher_profiles')->cascadeOnDelete();
            $table->index(['status', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
