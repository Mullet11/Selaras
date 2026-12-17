<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    /** Tiga akun demo, satu per peran. Kata sandi dibaca dari SEED_DEFAULT_PASSWORD di .env. */
    public function run(): void
    {
        $password = config('app.seed_default_password');

        if (blank($password)) {
            throw new RuntimeException('Isi SEED_DEFAULT_PASSWORD di file .env sebelum menjalankan seeder.');
        }

        $accounts = [
            ['name' => 'Owner Demo', 'email' => 'owner@selaras.test', 'role' => Role::Owner],
            ['name' => 'Admin Gudang Demo', 'email' => 'gudang@selaras.test', 'role' => Role::AdminGudang],
            ['name' => 'Staf Demo', 'email' => 'staf@selaras.test', 'role' => Role::Staf],
        ];

        foreach ($accounts as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);
            $user->fill(['name' => $account['name'], 'password' => $password]);

            // role & is_active tidak mass-assignable, jadi diisi langsung
            $user->role = $account['role'];
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();
        }
    }
}
