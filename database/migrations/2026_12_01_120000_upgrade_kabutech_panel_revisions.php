<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Users: role, is_active, softDeletes
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'role')) {
                    $table->string('role', 32)->default('farmer')->after('email');
                }
                if (!Schema::hasColumn('users', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('is_verified');
                }
                if (!Schema::hasColumn('users', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 2. Admins: is_active, softDeletes
        if (Schema::hasTable('admins')) {
            Schema::table('admins', function (Blueprint $table) {
                if (!Schema::hasColumn('admins', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('password');
                }
                if (!Schema::hasColumn('admins', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 3. Harvest logs: farmer_name, user_id, softDeletes + Greenhouse A/B/C normalization
        if (Schema::hasTable('harvest_logs')) {
            Schema::table('harvest_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('harvest_logs', 'farmer_name')) {
                    $table->string('farmer_name', 128)->nullable()->after('incubator');
                }
                if (!Schema::hasColumn('harvest_logs', 'user_id')) {
                    $table->unsignedBigInteger('user_id')->nullable()->after('farmer_name');
                }
                if (!Schema::hasColumn('harvest_logs', 'deleted_at')) {
                    $table->softDeletes();
                }
            });

            DB::table('harvest_logs')->where('incubator', 'incubator_a')->update(['incubator' => 'box_a']);
            DB::table('harvest_logs')->where('incubator', 'incubator_b')->update(['incubator' => 'box_b']);
            DB::table('harvest_logs')->where('incubator', 'incubator_c')->update(['incubator' => 'box_c']);
            DB::table('harvest_logs')->whereNull('farmer_name')->update(['farmer_name' => 'Farm Grower']);
        }

        // 4. Batches: softDeletes + Greenhouse normalization
        if (Schema::hasTable('batches')) {
            Schema::table('batches', function (Blueprint $table) {
                if (!Schema::hasColumn('batches', 'deleted_at')) {
                    $table->softDeletes();
                }
            });

            DB::table('batches')->where('box_id', 'incubator_a')->update(['box_id' => 'box_a']);
            DB::table('batches')->where('box_id', 'incubator_b')->update(['box_id' => 'box_b']);
            DB::table('batches')->where('box_id', 'incubator_c')->update(['box_id' => 'box_c']);
        }

        // 5. Box settings: fruiting_locked, softDeletes + Greenhouse A/B/C naming
        if (Schema::hasTable('box_settings')) {
            Schema::table('box_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('box_settings', 'fruiting_locked')) {
                    $table->boolean('fruiting_locked')->default(false)->after('stage');
                }
                if (!Schema::hasColumn('box_settings', 'deleted_at')) {
                    $table->softDeletes();
                }
            });

            DB::table('box_settings')->where('box_id', 'box_a')->update(['name' => 'Greenhouse A']);
            DB::table('box_settings')->where('box_id', 'box_b')->update(['name' => 'Greenhouse B']);
            DB::table('box_settings')->where('box_id', 'box_c')->update(['name' => 'Greenhouse C']);
            DB::table('box_settings')->where('stage', 'fruiting')->update(['fruiting_locked' => true]);
        }

        // 6. Camera snapshots: softDeletes
        if (Schema::hasTable('camera_snapshots')) {
            Schema::table('camera_snapshots', function (Blueprint $table) {
                if (!Schema::hasColumn('camera_snapshots', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        // 7. Grow settings: min/max overrides for Temp & Humidity
        if (Schema::hasTable('grow_settings')) {
            Schema::table('grow_settings', function (Blueprint $table) {
                if (!Schema::hasColumn('grow_settings', 'temp_min_override')) {
                    $table->decimal('temp_min_override', 5, 2)->nullable()->after('fruiting_started_at');
                }
                if (!Schema::hasColumn('grow_settings', 'temp_max_override')) {
                    $table->decimal('temp_max_override', 5, 2)->nullable()->after('temp_min_override');
                }
                if (!Schema::hasColumn('grow_settings', 'hum_min_override')) {
                    $table->decimal('hum_min_override', 5, 2)->nullable()->after('temp_max_override');
                }
                if (!Schema::hasColumn('grow_settings', 'hum_max_override')) {
                    $table->decimal('hum_max_override', 5, 2)->nullable()->after('hum_min_override');
                }
            });
        }

        // 8. Dynamic Mushroom Types table
        if (!Schema::hasTable('mushroom_types')) {
            Schema::create('mushroom_types', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique();
                $table->string('label', 128);
                $table->decimal('incubation_temp_min', 5, 2)->default(24.00);
                $table->decimal('incubation_temp_max', 5, 2)->default(28.00);
                $table->decimal('incubation_hum_min', 5, 2)->default(65.00);
                $table->decimal('incubation_hum_max', 5, 2)->default(80.00);
                $table->decimal('temp_min', 5, 2)->default(20.00);
                $table->decimal('temp_max', 5, 2)->default(26.00);
                $table->decimal('hum_min', 5, 2)->default(80.00);
                $table->decimal('hum_max', 5, 2)->default(95.00);
                $table->integer('incubation_days_min')->default(12);
                $table->integer('incubation_days_max')->default(21);
                $table->integer('pin_days_min')->default(3);
                $table->integer('pin_days_max')->default(8);
                $table->integer('harvest_days_min')->default(5);
                $table->integer('harvest_days_max')->default(12);
                $table->boolean('is_system')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });

            $now = now();
            DB::table('mushroom_types')->insert([
                [
                    'key'                 => 'oyster_white',
                    'label'               => 'White Oyster Mushroom',
                    'incubation_temp_min' => 24.00,
                    'incubation_temp_max' => 27.00,
                    'incubation_hum_min'  => 60.00,
                    'incubation_hum_max'  => 75.00,
                    'temp_min'            => 15.00,
                    'temp_max'            => 24.00,
                    'hum_min'             => 80.00,
                    'hum_max'             => 95.00,
                    'incubation_days_min' => 10,
                    'incubation_days_max' => 21,
                    'pin_days_min'        => 3,
                    'pin_days_max'        => 10,
                    'harvest_days_min'    => 5,
                    'harvest_days_max'    => 14,
                    'is_system'           => true,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ],
                [
                    'key'                 => 'oyster_brown',
                    'label'               => 'Brown Oyster Mushroom',
                    'incubation_temp_min' => 25.00,
                    'incubation_temp_max' => 30.00,
                    'incubation_hum_min'  => 65.00,
                    'incubation_hum_max'  => 80.00,
                    'temp_min'            => 22.00,
                    'temp_max'            => 30.00,
                    'hum_min'             => 85.00,
                    'hum_max'             => 95.00,
                    'incubation_days_min' => 14,
                    'incubation_days_max' => 28,
                    'pin_days_min'        => 4,
                    'pin_days_max'        => 10,
                    'harvest_days_min'    => 5,
                    'harvest_days_max'    => 12,
                    'is_system'           => true,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mushroom_types');
    }
};
