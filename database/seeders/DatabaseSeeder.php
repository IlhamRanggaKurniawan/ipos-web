<?php

namespace Database\Seeders;

use App\Domain\Settings\Actions\RegisterCompany;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->where('username', 'admin')->exists()) {
            $this->command->warn('User admin sudah ada, seed dilewati.');
            return;
        }

        $password = '123123123';

        app(RegisterCompany::class)->handle([
            'company_name' => 'Perusahaan Demo',
            'name' => 'Administrator',
            'email' => 'admin@example.test',
            'username' => 'admin',
            'password' => Hash::make($password),
        ], mustChangePassword: true);

        $this->command->info("Login awal: admin / {$password} (wajib diganti saat login pertama)");
    }
}