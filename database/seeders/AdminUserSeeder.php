<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('users')->updateOrInsert(
            ['email' => 'Fatumaalibarakadobo@gmail.com'],
            [
                'name' => 'Cyclemat Admin',
                'email' => 'Fatumaalibarakadobo@gmail.com',
                'password' => Hash::make('Cyclemat@2024!'),
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
