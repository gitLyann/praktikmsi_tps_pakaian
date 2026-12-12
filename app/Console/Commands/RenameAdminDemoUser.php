<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class RenameAdminDemoUser extends Command
{
    protected $signature = 'users:rename-admin-demo {--dry-run : Tampilkan perubahan tanpa menyimpan}';

    protected $description = 'Ubah akun demo admin lama menjadi akun demo manager (idempoten)';

    public function handle(): int
    {
        $oldEmail = 'admin@lamamora.test';
        $newEmail = (string) config('demo.accounts.manager.email', 'manager@lamamora.test');
        $newName = (string) config('demo.accounts.manager.name', 'Manager La Mamora');

        $user = User::query()->where('email', $oldEmail)->first();

        if (! $user) {
            $already = User::query()->where('email', $newEmail)->first();
            if ($already) {
                $this->info("Sudah sesuai (idempoten): {$already->email} / {$already->name} (role={$already->role}).");

                return self::SUCCESS;
            }

            $this->warn("Akun demo admin lama ({$oldEmail}) tidak ditemukan. Tidak ada perubahan.");

            return self::SUCCESS;
        }

        $before = ['name' => $user->name, 'email' => $user->email, 'role' => $user->role];
        $after = ['name' => $newName, 'email' => $newEmail, 'role' => $user->role];

        $this->line('Sebelum: '.json_encode($before, JSON_UNESCAPED_UNICODE));
        $this->line('Sesudah: '.json_encode($after, JSON_UNESCAPED_UNICODE));

        if ($this->option('dry-run')) {
            $this->warn('Dry-run: tidak ada perubahan yang disimpan.');

            return self::SUCCESS;
        }

        $conflict = User::query()->where('email', $newEmail)->where('id', '!=', $user->id)->exists();
        if ($conflict) {
            $this->error("Email tujuan {$newEmail} sudah dipakai user lain. Batalkan.");

            return self::FAILURE;
        }

        $user->forceFill([
            'name' => $newName,
            'email' => $newEmail,
        ])->save();

        $this->info("Berhasil diubah: {$before['email']} -> {$newEmail}.");

        return self::SUCCESS;
    }
}
