<?php

namespace App\Http\Controllers;

use App\Support\Backup;
use App\Support\GoogleDrive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sistema › Backup (só sócios). */
class BackupController extends Controller
{
    public function index(): Response
    {
        $state = GoogleDrive::state();

        return Inertia::render('sistema/backup', [
            'copies' => Backup::list(),
            'status' => (object) Backup::status(), // objeto mesmo vazio (lista vazia viraria [] no navegador)
            'keep' => (int) config('oficina.backup.keep'),
            'hour' => (string) config('oficina.backup.hour'),
            'drive' => [
                'configured' => GoogleDrive::configured(),
                'connected' => GoogleDrive::connected(),
                'email' => $state['email'] ?? null,
                'redirect' => route('backup.google.callback'),
            ],
        ]);
    }

    /** Botão "Fazer backup agora". */
    public function run(): RedirectResponse
    {
        @set_time_limit(300);
        Artisan::call('pista1:backup', ['--fotos' => 60]);
        $status = Backup::status();

        if (empty($status['file'])) {
            return back()->with('error', $status['error'] ?? 'O backup não foi feito.');
        }

        return ! empty($status['error'])
            ? back()->with('error', $status['error'])
            : back()->with('success', ($status['drive'] ?? '') === 'ok' ? 'Backup feito e enviado para o Google Drive.' : 'Backup feito.');
    }

    public function download(string $file): BinaryFileResponse
    {
        $path = Backup::path($file);
        abort_unless($path, 404);

        return response()->download($path);
    }

    /** Leva para o Google, onde a oficina autoriza o envio (uma vez só). */
    public function googleConnect(Request $request): RedirectResponse
    {
        abort_unless(GoogleDrive::configured(), 404);
        $state = Str::random(40);
        $request->session()->put('google_drive_state', $state);

        return redirect()->away(GoogleDrive::authUrl(route('backup.google.callback'), $state));
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('google_drive_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return to_route('backup.index')->with('error', 'Não foi possível confirmar a conexão. Tente de novo.');
        }
        if ($request->query('error') || ! $request->query('code')) {
            return to_route('backup.index')->with('error', 'A conexão com o Google Drive foi cancelada.');
        }

        try {
            $email = GoogleDrive::connect((string) $request->query('code'), route('backup.google.callback'));
        } catch (\Throwable $e) {
            Log::warning('Google Drive: conexão falhou', ['erro' => $e->getMessage()]);

            return to_route('backup.index')->with('error', 'O Google não autorizou a conexão. Tente de novo.');
        }

        return to_route('backup.index')->with('success', 'Google Drive conectado'.($email ? " ({$email})" : '').'. O próximo backup já vai para lá.');
    }

    public function googleDisconnect(): RedirectResponse
    {
        GoogleDrive::disconnect();

        return back()->with('success', 'Google Drive desconectado. Os backups continuam sendo feitos no servidor.');
    }
}
