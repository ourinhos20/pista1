<?php

namespace App\Support;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Envio dos backups para o Google Drive da oficina.
 *
 * Usa a permissão "drive.file": o sistema só enxerga os arquivos que ele mesmo criou
 * (a pasta "Pista1 Backup"); não lê nem mexe no resto do Drive.
 * A conexão (token) fica criptografada na pasta dos backups (google-drive.json).
 */
class GoogleDrive
{
    private const SCOPE = 'https://www.googleapis.com/auth/drive.file';
    private const API = 'https://www.googleapis.com/drive/v3';
    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';
    private const FOLDER = 'application/vnd.google-apps.folder';

    private ?string $token = null;

    public static function configured(): bool
    {
        return config('oficina.backup.google_client_id') !== '' && config('oficina.backup.google_client_secret') !== '';
    }

    private static function stateFile(): string
    {
        return Backup::dir().'/google-drive.json';
    }

    public static function state(): array
    {
        $f = self::stateFile();
        if (! is_file($f)) {
            return [];
        }
        try {
            return json_decode(Crypt::decryptString((string) file_get_contents($f)), true) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function saveState(array $state): void
    {
        file_put_contents(self::stateFile(), Crypt::encryptString(json_encode($state)));
    }

    public static function connected(): bool
    {
        return ! empty(self::state()['refresh_token']);
    }

    public static function disconnect(): void
    {
        @unlink(self::stateFile());
        @unlink(self::manifestFile());
    }

    /** Link do Google para a oficina autorizar (uma vez só). */
    public static function authUrl(string $redirect, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('oficina.backup.google_client_id'),
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /** Volta do Google: troca o código pela autorização permanente e guarda. */
    public static function connect(string $code, string $redirect): string
    {
        $r = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('oficina.backup.google_client_id'),
            'client_secret' => config('oficina.backup.google_client_secret'),
            'redirect_uri' => $redirect,
            'grant_type' => 'authorization_code',
        ]);
        if (! $r->ok() || ! $r->json('refresh_token')) {
            throw new RuntimeException('O Google não autorizou a conexão. Tente de novo.');
        }

        $email = Http::withToken($r->json('access_token'))->get(self::API.'/about', ['fields' => 'user(emailAddress)'])->json('user.emailAddress');
        self::saveState(['refresh_token' => $r->json('refresh_token'), 'email' => $email, 'connected_at' => now()->toIso8601String()]);

        return (string) $email;
    }

    private function token(): string
    {
        if ($this->token) {
            return $this->token;
        }
        $r = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('oficina.backup.google_client_id'),
            'client_secret' => config('oficina.backup.google_client_secret'),
            'refresh_token' => self::state()['refresh_token'] ?? '',
            'grant_type' => 'refresh_token',
        ]);
        if (! $r->ok() || ! $r->json('access_token')) {
            throw new RuntimeException('A conexão com o Google Drive expirou ou foi removida. Conecte de novo em Sistema › Backup.');
        }

        return $this->token = $r->json('access_token');
    }

    private function api()
    {
        return Http::withToken($this->token())->acceptJson()->timeout(60);
    }

    /** Pasta (cria se não existir). Guarda o id para não procurar toda vez. */
    public function folder(string $name, ?string $parent = null): string
    {
        $state = self::state();
        $key = 'folder:'.($parent ?? 'raiz').':'.$name;
        if (! empty($state[$key])) {
            return $state[$key];
        }

        $q = "name = '".str_replace("'", "\\'", $name)."' and mimeType = '".self::FOLDER."' and trashed = false".($parent ? " and '{$parent}' in parents" : '');
        $id = $this->api()->get(self::API.'/files', ['q' => $q, 'fields' => 'files(id)'])->throw()->json('files.0.id');
        $id ??= $this->api()->post(self::API.'/files', array_filter(['name' => $name, 'mimeType' => self::FOLDER, 'parents' => $parent ? [$parent] : null]))->throw()->json('id');

        $state[$key] = $id;
        self::saveState($state);

        return $id;
    }

    /** Envia um arquivo (envio "retomável": funciona para arquivos grandes). */
    public function upload(string $path, string $name, string $parent, string $mime = 'application/octet-stream'): string
    {
        $start = $this->api()->withHeaders(['X-Upload-Content-Type' => $mime, 'X-Upload-Content-Length' => (string) filesize($path)])
            ->post(self::UPLOAD.'?uploadType=resumable', ['name' => $name, 'parents' => [$parent]])->throw();
        $url = $start->header('Location');
        if (! $url) {
            throw new RuntimeException('O Google Drive não aceitou o envio.');
        }

        $fh = fopen($path, 'r');
        try {
            $r = Http::withToken($this->token())->timeout(600)
                ->withBody(Utils::streamFor($fh), $mime)
                ->put($url)->throw();
        } finally {
            if (is_resource($fh)) {
                fclose($fh); // solta o arquivo (no Windows, aberto não pode ser trocado)
            }
        }

        return (string) $r->json('id');
    }

    /** No Drive também ficam só as últimas N cópias do banco. */
    public function prune(string $folder, int $keep): void
    {
        $files = $this->api()->get(self::API.'/files', [
            'q' => "'{$folder}' in parents and trashed = false",
            'orderBy' => 'createdTime desc',
            'fields' => 'files(id,name)',
            'pageSize' => 200,
        ])->throw()->json('files') ?? [];
        foreach (array_slice($files, max(1, $keep)) as $f) {
            $this->api()->delete(self::API.'/files/'.$f['id']);
        }
    }

    private static function manifestFile(): string
    {
        return Backup::dir().'/google-drive-fotos.json';
    }

    /** Fotos das OS: cada uma é enviada uma vez só (lista do que já foi). Devolve quantas subiram. */
    public function syncPhotos(string $folder, int $limit = 400): int
    {
        $manifest = is_file(self::manifestFile()) ? (json_decode((string) file_get_contents(self::manifestFile()), true) ?: []) : [];
        $done = array_flip($manifest);
        $sent = 0;

        foreach (Storage::disk('local')->allFiles() as $rel) {
            if (isset($done[$rel]) || ! preg_match('/\.(jpe?g|png|webp)$/i', $rel)) {
                continue;
            }
            if ($sent >= $limit) {
                break; // o resto vai no próximo backup
            }
            $this->upload(Storage::disk('local')->path($rel), str_replace('/', '__', $rel), $folder, 'image/jpeg');
            $manifest[] = $rel;
            $sent++;
            if ($sent % 20 === 0) {
                file_put_contents(self::manifestFile(), json_encode($manifest));
            }
        }
        file_put_contents(self::manifestFile(), json_encode($manifest));

        return $sent;
    }
}
