<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_likes', function (Blueprint $table) {
            $table->string('reaction', 16)->default('like');
        });

        Schema::create('post_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('post_id');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size');
            $table->timestamps();

            $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
            $table->index('post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_attachments');

        Schema::table('post_likes', function (Blueprint $table) {
            $table->dropColumn('reaction');
        });
    }
};
