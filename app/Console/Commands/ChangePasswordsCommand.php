<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Memberi kata sandi acak yang kuat ke semua akun yang bisa login. Dipakai saat memindahkan data ke versi online. */
class ChangePasswordsCommand extends Command
{
    protected $signature = 'selaras:ganti-sandi {file : Berkas teks tempat kata sandi baru disimpan, di luar folder repo}';

    protected $description = 'Ganti kata sandi semua akun dengan kata sandi acak, lalu simpan ke berkas';

    public function handle(): int
    {
        // Semua diganti atau tidak sama sekali. Berkas ditulis di dalam transaksi:
        // bila gagal ditulis, kata sandi lama tetap berlaku sehingga tidak ada akun yang terkunci.
        $count = DB::transaction(function () {
            $lines = ['Akun SELARAS versi online ('.now()->format('d-m-Y H:i').'). Jangan dibagikan atau di-commit.', ''];
            $users = User::where('is_system', false)->orderBy('id')->get();

            foreach ($users as $user) {
                $password = Str::password(16, symbols: false);
                $user->forceFill(['password' => $password, 'remember_token' => null])->save();
                $lines[] = "{$user->role->label()}: {$user->email} / {$password}";
            }
            DB::table('sessions')->delete();

            if (file_put_contents($this->argument('file'), implode(PHP_EOL, $lines).PHP_EOL) === false) {
                throw new \RuntimeException('Berkas kata sandi tidak bisa ditulis.');
            }

            return $users->count();
        });

        $this->info("Kata sandi {$count} akun diganti dan disimpan di {$this->argument('file')}");

        return self::SUCCESS;
    }
}
