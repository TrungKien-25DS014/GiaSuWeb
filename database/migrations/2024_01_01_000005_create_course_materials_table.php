<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_materials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('course_id');
            $table->enum('type', ['document', 'video']);
            $table->string('title')->nullable();
            $table->string('file_url', 2048)->nullable();   // link ngoài (YouTube unlisted, Drive...)
            $table->string('file_path')->nullable();        // file upload lưu ở disk private
            $table->string('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->boolean('downloadable')->default(false); // document = true, video = false (NFR-4)
            $table->timestamps();

            $table->foreign('course_id')->references('id')->on('courses')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_materials');
    }
};
