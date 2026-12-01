<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('camera_snapshots')) {
            $driver = DB::getDriverName();
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE camera_snapshots ALTER COLUMN image_path TYPE TEXT');
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE camera_snapshots MODIFY image_path LONGTEXT NOT NULL');
            }
        }
    }

    public function down(): void
    {
        // Keep text column to avoid truncating stored base64 snapshots
    }
};
