<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUserSeeder extends Seeder
{
    /**
     * Seed akun demo login 1 klik (idempoten, updateOrCreate by email).
     * Tidak dipanggil otomatis. Password diambil dari env DEMO_PASSWORD.
     */
    public function run(): void
    {
        $password = (string) env('DEMO_PASSWORD', '');
        if ($password === '') {
            $this->command?->warn('DemoUserSeeder: DEMO_PASSWORD kosong. Set DEMO_PASSWORD lalu jalankan ulang.');

            return;
        }

        $hashed = Hash::make($password);
        $accounts = (array) config('demo.accounts', []);

        foreach ($accounts as $key => $account) {
            $email = (string) ($account['email'] ?? '');
            $name = (string) ($account['name'] ?? 'Demo');
            $role = (string) ($account['role'] ?? '');

            if ($email === '' || $role === '') {
                continue;
            }

            $user = User::query()->where('email', $email)->first();

            if ($user) {
                $user->forceFill([
                    'name' => $name,
                    'password' => $hashed,
                    'role' => $role,
                ])->save();
            } else {
                $user = User::forceCreate([
                    'name' => $name,
                    'email' => $email,
                    'password' => $hashed,
                    'role' => $role,
                ]);
            }

            if ($role === 'staff') {
                Employee::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    ['name' => $name, 'position' => 'Kasir Demo']
                );
            }

            $this->command?->info("DemoUserSeeder: akun demo [{$key}] siap ({$email}, role={$role}).");
        }
    }
}
