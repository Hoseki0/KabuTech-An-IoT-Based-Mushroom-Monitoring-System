<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->boolean('is_verified')->default(false);
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration')->index();
            });
        }

        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration');
            });
        }

        if (!Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (!Schema::hasTable('sensor_data')) {
            Schema::create('sensor_data', function (Blueprint $table) {
                $table->id();
                $table->decimal('temperature', 5, 2)->nullable();
                $table->decimal('humidity', 5, 2)->nullable();
                $table->boolean('misting_system')->default(false);
                $table->timestamp('recorded_at')->useCurrent()->index();
                $table->timestamps();
                $table->integer('wifi_rssi')->nullable();
                $table->string('misting_source', 16)->nullable();
                $table->string('misting_reason', 32)->nullable();
                $table->unsignedBigInteger('misting_total_ms')->nullable();
                $table->unsignedInteger('misting_last_burst_ms')->nullable();
            });
        }

        if (!Schema::hasTable('misting_control')) {
            Schema::create('misting_control', function (Blueprint $table) {
                $table->id();
                $table->boolean('desired_on')->default(false);
                $table->string('desired_mode', 16)->default('auto');
                $table->string('desired_profile', 16)->default('fruiting');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('grow_settings')) {
            Schema::create('grow_settings', function (Blueprint $table) {
                $table->id();
                $table->string('mushroom_type', 64)->default('oyster_white');
                $table->timestamp('incubation_started_at')->nullable();
                $table->timestamp('fruiting_started_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('installation_sites')) {
            Schema::create('installation_sites', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('owner_name', 120)->nullable();
                $table->text('location_description')->nullable();
                $table->boolean('is_active')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('system_notifications')) {
            Schema::create('system_notifications', function (Blueprint $table) {
                $table->id();
                $table->string('type', 48);
                $table->string('title');
                $table->text('body')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('user_feedbacks')) {
            Schema::create('user_feedbacks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->text('content');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_feedbacks');
        Schema::dropIfExists('system_notifications');
        Schema::dropIfExists('installation_sites');
        Schema::dropIfExists('grow_settings');
        Schema::dropIfExists('misting_control');
        Schema::dropIfExists('sensor_data');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('admins');
        Schema::dropIfExists('users');
    }
};
