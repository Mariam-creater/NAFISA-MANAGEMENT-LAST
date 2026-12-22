<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Remove old typo email if it exists so only the official admin account remains
        DB::table('users')
            ->where('email', 'fatumaalibarakadubo@gmail.com')
            ->delete();

        DB::table('users')->updateOrInsert(
            ['email' => 'Fatumaalibarakadobo@gmail.com'],
            [
                'name' => 'Cyclemat Admin',
                'email' => 'Fatumaalibarakadobo@gmail.com',
                'password' => Hash::make('admin123@'),
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
