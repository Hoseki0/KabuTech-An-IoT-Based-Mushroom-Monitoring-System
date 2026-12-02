<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     * Creates (or updates) the default admin account in the admins table.
     */
    public function run(): void
    {
        $email    = env('ADMIN_EMAIL', 'admin@kabutech.local');
        $password = env('ADMIN_PASSWORD', 'changeme123');

        if (!Admin::query()->where('email', $email)->exists()) {
            Admin::query()->create([
                'name'     => 'Administrator',
                'email'    => $email,
                'password' => Hash::make($password),
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('installation_sites') && !\Illuminate\Support\Facades\DB::table('installation_sites')->exists()) {
            \Illuminate\Support\Facades\DB::table('installation_sites')->insert([
                'name'                 => "Fiona's Mushroom Farm",
                'owner_name'           => 'Fiona',
                'location_description' => 'Smart Mushroom Growing Chamber',
                'is_active'            => true,
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('harvest_logs') && !\App\Models\HarvestLog::withTrashed()->exists()) {
            $this->call(ThesisRealisticHarvestSeeder::class);
        }
    }
}
