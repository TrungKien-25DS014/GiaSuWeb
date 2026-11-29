<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('full_name');
            $table->unsignedSmallInteger('birth_year')->nullable();
            $table->string('email')->unique();
            $table->string('phone', 20)->nullable();
            $table->string('password_hash');
            $table->string('avatar_url')->nullable();
            $table->enum('role', ['student', 'teacher', 'admin'])->default('student');
            $table->enum('status', ['active', 'suspended', 'banned'])->default('active');
            $table->rememberToken();
            $table->timestamps();

            $table->index(['role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
