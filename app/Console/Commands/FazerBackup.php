<?php

namespace App\Console\Commands;

use App\Support\Backup;
use App\Support\GoogleDrive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Backup do sistema. Roda sozinho todo dia (routes/console.php) e pelo botão em Sistema › Backup.
 *
 *   php artisan pista1:backup
 */
class FazerBackup extends Command
{
    protected $signature = 'pista1:backup {--fotos=400 : quantas fotos novas enviar ao Drive de uma vez}';

    protected $description = 'Faz o backup do banco e envia para o Google Drive (se conectado)';

    public function handle(): int
    {
        $status = ['at' => now()->toIso8601String(), 'ok' => false];

        try {
            $zip = Backup::make();
            $status += ['file' => basename($zip), 'size' => filesize($zip)];
            $this->info('Backup gravado: '.basename($zip));
        } catch (\Throwable $e) {
            Log::error('Backup falhou', ['erro' => $e->getMessage()]);
            Backup::saveStatus($status + ['error' => 'Não foi possível fazer o backup: '.$e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (GoogleDrive::configured() && GoogleDrive::connected()) {
            try {
                $drive = new GoogleDrive;
                $root = $drive->folder('Pista1 Backup');
                $drive->upload($zip, basename($zip), $drive->folder('banco', $root), 'application/zip');
                $drive->prune($drive->folder('banco', $root), (int) config('oficina.backup.keep'));
                $status['photos'] = $drive->syncPhotos($drive->folder('fotos', $root), max(0, (int) $this->option('fotos')));
                $status['drive'] = 'ok';
                $this->info('Enviado para o Google Drive. Fotos novas: '.$status['photos']);
            } catch (\Throwable $e) {
                Log::error('Backup: envio ao Google Drive falhou', ['erro' => $e->getMessage()]);
                $status['drive'] = 'erro';
                $status['error'] = 'O backup foi feito no servidor, mas não subiu para o Google Drive: '.$e->getMessage();
                $this->warn($status['error']);
            }
        } else {
            $status['drive'] = 'desligado';
        }

        $status['ok'] = ($status['drive'] ?? '') !== 'erro';
        Backup::saveStatus($status);

        return self::SUCCESS;
    }
}
