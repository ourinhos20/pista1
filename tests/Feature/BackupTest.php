<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Backup;
use App\Support\GoogleDrive;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PDO;
use Tests\TestCase;
use ZipArchive;

/** Backup automático: cópia do banco, retenção, tela só dos sócios e envio ao Google Drive. */
class BackupTest extends TestCase
{
    // sem transação em volta do teste: a cópia do SQLite (VACUUM INTO) não roda dentro de uma
    use DatabaseMigrations;

    private string $dir;
    private User $master;
    private bool $googleDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->master = User::where('email', 'admin@pista1.test')->first(); // backup é do administrador (suporte)
        $this->dir = sys_get_temp_dir().'/pista1-backup-teste-'.uniqid();
        config(['oficina.backup.dir' => $this->dir, 'oficina.backup.keep' => 30]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_comando_faz_a_copia_completa_do_banco(): void
    {
        $this->artisan('pista1:backup')->assertSuccessful();

        $copies = Backup::list();
        $this->assertCount(1, $copies);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->dir.'/'.$copies[0]['name']));
        $this->assertNotFalse($zip->locateName('LEIA-ME.txt'));
        $zip->extractTo($this->dir.'/x', 'banco.sqlite');
        $zip->close();

        // a cópia abre sozinha e tem os dados
        $pdo = new PDO('sqlite:'.$this->dir.'/x/banco.sqlite');
        $this->assertSame(User::count(), (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertGreaterThan(0, (int) $pdo->query('SELECT COUNT(*) FROM service_orders')->fetchColumn());

        $status = Backup::status();
        $this->assertTrue($status['ok']);
        $this->assertSame('desligado', $status['drive']);
    }

    public function test_guarda_so_as_ultimas_copias(): void
    {
        config(['oficina.backup.keep' => 2]);
        foreach (['2026-01-01_030000', '2026-01-02_030000', '2026-01-03_030000'] as $d) {
            File::ensureDirectoryExists($this->dir);
            file_put_contents("{$this->dir}/pista1-backup-{$d}.zip", 'x');
        }
        Backup::prune();

        $this->assertSame(
            ['pista1-backup-2026-01-03_030000.zip', 'pista1-backup-2026-01-02_030000.zip'],
            array_column(Backup::list(), 'name'),
        );
    }

    public function test_so_o_administrador_ve_e_baixa_os_backups(): void
    {
        Backup::make();
        $name = Backup::list()[0]['name'];

        foreach (['socio1@pista1.test', 'balcao@pista1.test', 'carlos@pista1.test'] as $email) {
            $this->actingAs(User::where('email', $email)->first());
            $this->get($this->p('/backup'))->assertForbidden();
            $this->post($this->p('/backup'))->assertForbidden();
            $this->get($this->p('/backup/baixar/'.$name))->assertForbidden();
        }

        $this->actingAs($this->master);
        $this->get($this->p('/backup'))->assertOk()->assertInertia(
            fn (Assert $p) => $p->component('sistema/backup')->has('copies', 1)->where('drive.configured', false)->where('drive.connected', false),
        );
        $this->get($this->p('/backup/baixar/'.$name))->assertOk()->assertDownload($name);

        // nada fora da pasta dos backups
        $this->get($this->p('/backup/baixar/..%2F..%2F.env'))->assertNotFound();
        $this->get($this->p('/backup/baixar/pista1-backup-2020-01-01_000000.zip'))->assertNotFound();
        $this->get($this->p('/backup/baixar/status.json'))->assertNotFound();
    }

    public function test_botao_fazer_backup_agora(): void
    {
        $this->actingAs($this->master)->from($this->p('/backup'))
            ->post($this->p('/backup'))
            ->assertRedirect($this->p('/backup'))
            ->assertSessionHas('success', 'Backup feito.');
        $this->assertCount(1, Backup::list());
    }

    public function test_conecta_e_envia_para_o_google_drive_com_as_fotos(): void
    {
        config(['oficina.backup.google_client_id' => 'id-teste', 'oficina.backup.google_client_secret' => 'segredo-teste']);
        Storage::fake('local');
        Storage::disk('local')->put('os/1/foto-a.jpg', 'jpg');
        $this->fakeGoogle();

        // 1) o sócio conecta (ida e volta do Google)
        $this->actingAs($this->master);
        $go = $this->get($this->p('/backup/google'))->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/', $go->headers->get('Location'));
        parse_str(parse_url($go->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('https://www.googleapis.com/auth/drive.file', $q['scope']);

        $this->get($this->p('/backup/google/retorno?state=errado&code=abc'))->assertSessionHas('error');
        $this->assertFalse(GoogleDrive::connected());

        $this->get($this->p('/backup/google'));
        $state = session('google_drive_state');
        $this->get($this->p('/backup/google/retorno?state='.$state.'&code=abc'))->assertSessionHas('success');
        $this->assertTrue(GoogleDrive::connected());
        $this->assertSame('oficina@gmail.com', GoogleDrive::state()['email']);
        // a autorização fica guardada criptografada
        $this->assertStringNotContainsString('refresh-teste', file_get_contents($this->dir.'/google-drive.json'));

        // 2) o backup vai para o Drive, com a foto
        $this->artisan('pista1:backup')->assertSuccessful();
        $status = Backup::status();
        $this->assertSame('ok', $status['drive']);
        $this->assertSame(1, $status['photos']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'uploadType=resumable') && $r['name'] === $status['file']);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'uploadType=resumable') && $r['name'] === 'os__1__foto-a.jpg');

        // 3) no dia seguinte a mesma foto não sobe de novo
        $this->artisan('pista1:backup')->assertSuccessful();
        $this->assertSame(0, Backup::status()['photos']);
    }

    public function test_se_o_drive_falhar_a_copia_fica_no_servidor_e_a_tela_avisa(): void
    {
        config(['oficina.backup.google_client_id' => 'id-teste', 'oficina.backup.google_client_secret' => 'segredo-teste']);
        $this->fakeGoogle();
        GoogleDrive::connect('abc', 'http://localhost/retorno');

        $this->googleDown = true; // a autorização foi removida no Google
        $this->artisan('pista1:backup')->assertSuccessful();

        $status = Backup::status();
        $this->assertCount(1, Backup::list());
        $this->assertFalse($status['ok']);
        $this->assertSame('erro', $status['drive']);
        $this->assertStringContainsString('não subiu para o Google Drive', $status['error']);
    }

    /** Respostas do Google, sem sair do computador. */
    private function fakeGoogle(): void
    {
        $n = 0;
        Http::fake(function (HttpRequest $r) use (&$n) {
            if ($this->googleDown) {
                return Http::response(['error' => 'invalid_grant'], 400);
            }
            $url = $r->url();
            if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'acesso-teste', 'refresh_token' => 'refresh-teste']);
            }
            if (str_contains($url, '/drive/v3/about')) {
                return Http::response(['user' => ['emailAddress' => 'oficina@gmail.com']]);
            }
            if (str_contains($url, 'uploadType=resumable')) {
                return Http::response([], 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id='.(++$n)]);
            }
            if (str_contains($url, 'upload_id=')) {
                return Http::response(['id' => 'arquivo-'.$n]);
            }
            if (str_contains($url, '/drive/v3/files')) {
                return $r->method() === 'POST' ? Http::response(['id' => 'pasta-'.(++$n)]) : Http::response(['files' => []]);
            }

            return Http::response([], 404);
        });
    }
}
