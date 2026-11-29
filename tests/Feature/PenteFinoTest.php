<?php

namespace Tests\Feature;

use App\Enums\OsStatus;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\FinanceEntry;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Finance;
use App\Support\OsIntake;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Correções do pente fino: vazamentos para o mecânico, financeiro e cadastro. */
class PenteFinoTest extends TestCase
{
    use RefreshDatabase;

    private User $socio;
    private User $balcao;
    private User $mecanico;
    private ServiceOrder $os;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->socio = User::where('email', 'socio1@pista1.test')->first();
        $this->balcao = User::where('email', 'balcao@pista1.test')->first();
        $this->mecanico = User::where('email', 'carlos@pista1.test')->first();
        $this->os = ServiceOrder::where('status', OsStatus::Execucao)->first();
    }

    public function test_ficha_impressa_nao_leva_token_do_bot_nem_chave_do_google(): void
    {
        config(['oficina.bot_token' => 'segredo-do-bot', 'oficina.backup.google_client_secret' => 'segredo-google']);

        foreach ([$this->mecanico, $this->balcao] as $u) {
            $html = $this->actingAs($u)->get($this->p("/os/{$this->os->id}/imprimir/entrada"))->assertOk()->getContent();
            $this->assertStringNotContainsString('segredo-do-bot', $html);
            $this->assertStringNotContainsString('segredo-google', $html);
        }
        $this->actingAs($this->balcao)->get($this->p('/fichas/cliente'))
            ->assertInertia(fn (Assert $page) => $page->has('shop.name')->missing('shop.bot_token')->missing('shop.backup')->missing('shop.panel_path'));
    }

    public function test_mecanico_nao_ve_valores_no_historico_da_os(): void
    {
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/pagamentos"), ['amount' => '1.234,56', 'payment_method' => 'pix'])
            ->assertSessionHasNoErrors();
        $this->os->update(['approval_name' => 'João da Silva']);

        $this->actingAs($this->mecanico)->get($this->p("/os/{$this->os->id}"))->assertInertia(fn (Assert $page) => $page
            ->where('os.approval_name', 'João')
            ->where('os.events', fn ($events) => collect($events)->every(fn ($e) => ! str_contains((string) $e['note'], 'R$') && ! str_contains((string) $e['note'], '1.234')))
            ->where('os.events', fn ($events) => collect($events)->contains(fn ($e) => $e['note'] === 'Pagamento registrado')));

        // o balcão continua vendo tudo
        $this->actingAs($this->balcao)->get($this->p("/os/{$this->os->id}"))->assertInertia(fn (Assert $page) => $page
            ->where('os.events', fn ($events) => collect($events)->contains(fn ($e) => str_contains((string) $e['note'], 'R$ 1.234,56'))));
    }

    public function test_desconto_do_balcao_depois_da_conferencia_pede_conferir_de_novo(): void
    {
        $this->os->forceFill(['status' => OsStatus::Orcamento, 'price_review_at' => now(), 'price_checked_at' => now(), 'price_checked_by' => $this->socio->id])->save();

        // mudar outra coisa não desfaz a conferência
        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}"), ['notes' => 'Cliente pediu para ligar antes', 'discount' => $this->os->discount]);
        $this->assertNotNull($this->os->fresh()->price_checked_at);

        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}"), ['discount' => 150]);
        $this->assertNull($this->os->fresh()->price_checked_at);

        // o desconto dado pelo sócio não pede conferência
        $this->os->refresh()->forceFill(['price_review_at' => now(), 'price_checked_at' => now()])->save();
        $this->actingAs($this->socio)->patch($this->p("/os/{$this->os->id}"), ['discount' => 200]);
        $this->assertNotNull($this->os->fresh()->price_checked_at);
    }

    public function test_pagamento_no_ultimo_dia_do_mes_entra_no_mes(): void
    {
        FinanceEntry::create(['type' => 'entrada', 'category' => 'outras_receitas', 'description' => 'Último dia', 'amount' => 777, 'due_date' => '2026-11-30', 'paid_at' => '2026-11-30']);
        $before = (float) FinanceEntry::where('type', 'entrada')->whereBetween('paid_at', Finance::monthRange(\Illuminate\Support\Carbon::parse('2026-11-01')))->sum('amount');
        $this->assertGreaterThanOrEqual(777, $before);

        $this->actingAs($this->socio)->get($this->p('/financeiro/lancamentos?mes=2026-11'))
            ->assertInertia(fn (Assert $page) => $page->where('entries', fn ($rows) => collect($rows)->contains(fn ($r) => $r['description'] === 'Último dia')));
    }

    public function test_a_receber_so_lista_os_com_saldo_e_nao_esconde_as_antigas(): void
    {
        $os = $this->os->fresh(['items']);
        $os->items()->update(['unit_price' => 100, 'approval' => 'aprovado']);
        $os->forceFill(['status' => OsStatus::Entregue, 'discount' => 0])->save();
        $total = $os->fresh(['items'])->total();
        $this->assertGreaterThan(0, $total);

        $ids = fn () => collect(Finance::ordersToReceive())->pluck('id');
        $this->assertTrue($ids()->contains($os->id));

        // 250 OS mais novas já pagas não empurram a antiga para fora da lista
        $client = Client::first();
        for ($i = 0; $i < 250; $i++) {
            $v = Vehicle::create(['client_id' => $client->id, 'plate' => sprintf('TST%04d', $i)]);
            ServiceOrder::create(['client_id' => $client->id, 'vehicle_id' => $v->id, 'status' => OsStatus::Entregue, 'origin' => 'balcao', 'damages' => [], 'checklist' => []]);
        }
        $this->assertTrue($ids()->contains($os->id));

        FinanceEntry::create(['type' => 'entrada', 'category' => 'servicos', 'description' => 'pago', 'amount' => $total, 'due_date' => today(), 'paid_at' => today(), 'service_order_id' => $os->id]);
        $this->assertFalse($ids()->contains($os->id));
    }

    public function test_excluir_a_os_apaga_os_arquivos_das_fotos(): void
    {
        Storage::fake('local');
        $this->actingAs($this->mecanico)->post($this->p("/os/{$this->os->id}/fotos"), ['photos' => [UploadedFile::fake()->image('a.jpg')]]);
        $a = Attachment::firstOrFail();
        Storage::disk('local')->assertExists([$a->path, $a->thumb_path]);

        $this->actingAs($this->socio)->delete($this->p("/os/{$this->os->id}"))->assertRedirect();
        Storage::disk('local')->assertMissing([$a->path, $a->thumb_path]);
        $this->assertSame(0, Attachment::count());
    }

    public function test_placa_de_outro_cliente_nao_apaga_o_contato_de_quem_agendou(): void
    {
        $owner = Client::create(['name' => 'Dono Antigo', 'phone' => '11911112222']);
        Vehicle::create(['client_id' => $owner->id, 'plate' => 'XYZ1A23', 'model' => 'Gol']);

        $os = OsIntake::create(['name' => 'Comprador Novo', 'phone' => '(11) 98888-7777', 'plate' => 'xyz-1a23', 'complaint' => 'Revisão'], 'site');
        $this->assertSame('Comprador Novo', $os->client->name);
        $this->assertSame('11988887777', $os->client->phone);
        $this->assertSame('XYZ1A23', $os->vehicle->plate);
        $this->assertTrue($os->events()->where('note', 'like', 'Atenção: a placa XYZ1A23%')->exists());

        // o próprio dono (telefone com ou sem 55 na frente) continua caindo no cadastro dele
        $again = OsIntake::create(['name' => 'Dono', 'phone' => '5511911112222', 'plate' => 'XYZ1A23', 'complaint' => 'Óleo'], 'bot');
        $this->assertSame($owner->id, $again->client_id);
        $this->assertFalse($again->events()->where('note', 'like', 'Atenção%')->exists());
    }
}
