<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 5)->default('tr')->after('password');
            $table->boolean('is_active')->default(true)->index()->after('locale');
            $table->text('app_authentication_secret')->nullable()->after('is_active');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['locale', 'is_active', 'app_authentication_secret', 'app_authentication_recovery_codes', 'last_login_at', 'deleted_at']);
        });
    }
};
