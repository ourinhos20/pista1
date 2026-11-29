<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Cópia de segurança do banco de dados (clientes, OS, financeiro, tudo).
 * Gera um .zip com o banco e um LEIA-ME de como restaurar. As fotos vão
 * para o Google Drive à parte (GoogleDrive::syncPhotos), uma vez cada.
 */
class Backup
{
    public static function dir(): string
    {
        $dir = (string) config('oficina.backup.dir');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** Faz o backup agora e devolve o caminho do .zip. */
    public static function make(): string
    {
        $dir = self::dir();
        $stamp = now()->format('Y-m-d_His');
        $zipPath = "{$dir}/pista1-backup-{$stamp}.zip";
        for ($i = 2; is_file($zipPath); $i++) {
            $zipPath = "{$dir}/pista1-backup-{$stamp}_{$i}.zip"; // dois backups no mesmo segundo
        }
        $tmp = "{$dir}/.tmp-{$stamp}";

        try {
            if (DB::connection()->getDriverName() === 'sqlite') {
                // cópia consistente do arquivo, mesmo com o sistema em uso
                DB::statement('VACUUM INTO '.DB::getPdo()->quote($tmp));
                $inside = 'banco.sqlite';
            } else {
                self::dumpMysql($tmp);
                $inside = 'banco.sql';
            }

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Não foi possível criar o arquivo de backup.');
            }
            $zip->addFile($tmp, $inside);
            $zip->addFromString('LEIA-ME.txt', self::readme($inside));
            $zip->close();
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        self::prune();

        return $zipPath;
    }

    /** Cópias guardadas no servidor, da mais nova para a mais antiga. */
    public static function list(): array
    {
        $files = glob(self::dir().'/pista1-backup-*.zip') ?: [];
        rsort($files);

        return array_map(fn ($f) => [
            'name' => basename($f),
            'size' => filesize($f),
            'date' => Carbon::createFromTimestamp(filemtime($f))->toIso8601String(),
        ], $files);
    }

    /** Apaga as cópias mais antigas, mantendo as últimas N. */
    public static function prune(): void
    {
        $files = glob(self::dir().'/pista1-backup-*.zip') ?: [];
        rsort($files);
        foreach (array_slice($files, max(1, (int) config('oficina.backup.keep'))) as $old) {
            @unlink($old);
        }
    }

    /** Caminho seguro de uma cópia pelo nome (evita "../"). */
    public static function path(string $name): ?string
    {
        if (! preg_match('/^pista1-backup-[0-9_\-]+\.zip$/', $name)) {
            return null;
        }
        $path = self::dir().'/'.$name;

        return is_file($path) ? $path : null;
    }

    /** Última execução (para a tela de Backup). */
    public static function status(): array
    {
        $file = self::dir().'/status.json';

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    public static function saveStatus(array $status): void
    {
        file_put_contents(self::dir().'/status.json', json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    /** Exporta o banco MySQL em SQL puro (sem depender do mysqldump, que nem sempre existe na hospedagem). */
    private static function dumpMysql(string $file): void
    {
        $pdo = DB::getPdo();
        $fh = fopen($file, 'w');
        fwrite($fh, "-- Backup PISTA1 ".now()->format('d/m/Y H:i')."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as [$table]) {
            $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
            fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n");

            $stmt = $pdo->query("SELECT * FROM `{$table}`");
            $batch = [];
            $cols = null;
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cols ??= '`'.implode('`, `', array_keys($row)).'`';
                $batch[] = '('.implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                if (count($batch) >= 200) {
                    fwrite($fh, "INSERT INTO `{$table}` ({$cols}) VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                fwrite($fh, "INSERT INTO `{$table}` ({$cols}) VALUES\n".implode(",\n", $batch).";\n");
            }
            fwrite($fh, "\n");
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
    }

    private static function readme(string $inside): string
    {
        $how = $inside === 'banco.sql'
            ? "No cPanel, abra o phpMyAdmin, escolha o banco do sistema, aba Importar, e envie o arquivo banco.sql.\nIsso substitui os dados atuais pelos do backup."
            : "Pare o sistema e troque o arquivo database/database.sqlite pelo banco.sqlite deste backup.";

        return "Backup do sistema PISTA1 - Pista 1 Mecânica Automotiva\n"
            .'Feito em '.now()->format('d/m/Y H:i')."\n\n"
            ."Como restaurar:\n{$how}\n\n"
            ."Fotos das OS: não vão neste arquivo. Com o Google Drive conectado, ficam na pasta \"Pista1 Backup/fotos\";\n"
            ."para restaurar, copie-as de volta para storage/app/private no servidor (trocando \"__\" por \"/\" no nome).\n";
    }
}
