<?php

namespace App\Console\Commands;

use App\Services\EisService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('eis:sync {--fresh : Kosongkan dim_staff dan fact_staff_daily sebelum sync}')]
#[Description('Sinkronkan data staf (dim_staff + fact_staff_daily) dari database utama ke database EIS.')]
class EisSyncCommand extends Command
{
    public function handle(EisService $eis): int
    {
        $fresh = (bool) $this->option('fresh');
        $run = $eis->sync($fresh);

        $this->info('Sync EIS selesai.');
        $this->line('Status      : '.$run->status);
        $this->line('Jumlah baris: '.$run->jumlah_baris);
        $this->line('Mulai       : '.optional($run->mulai)->toDateTimeString());
        $this->line('Selesai     : '.optional($run->selesai)->toDateTimeString());

        if ($run->status !== 'success') {
            $this->error('Error: '.$run->error);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
