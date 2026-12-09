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

    public function test_balcao_envia_o_orcamento_direto_sem_conferencia_do_socio(): void
    {
        $this->os->forceFill(['status' => OsStatus::Orcamento])->save();
        $this->os->items()->update(['unit_price' => 100, 'approval' => null]);

        $this->actingAs($this->balcao)->get($this->p("/os/{$this->os->id}/imprimir/cliente"))->assertOk();
        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'aprovacao'])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Aprovacao, $this->os->fresh()->status);

        // a conferência saiu do sistema: sem colunas, sem rotas e sem o menu
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('service_orders', 'price_checked_at'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('os.price_review'));
        $this->actingAs($this->socio)->get($this->p("/os/{$this->os->id}"))
            ->assertInertia(fn (Assert $page) => $page->missing('os.price_check')->missing('priceReview'));
    }

    public function test_salvar_orcamento_grava_valores_e_desconto_e_anota_no_historico(): void
    {
        $this->os->forceFill(['status' => OsStatus::Orcamento, 'discount' => 0])->save();
        $item = $this->os->items()->firstOrFail();
        $outra = ServiceOrder::where('id', '!=', $this->os->id)->whereHas('items')->firstOrFail()->items()->firstOrFail();
        $antes = $outra->unit_price;

        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/orcamento"), [
            'items' => [['id' => $item->id, 'quantity' => 2, 'unit_price' => 150], ['id' => $outra->id, 'quantity' => 1, 'unit_price' => 1]],
            'discount' => 10,
        ])->assertSessionHasNoErrors();

        $this->assertEquals(150, (float) $item->fresh()->unit_price);
        $this->assertEquals(2, (float) $item->fresh()->quantity);
        $this->assertEquals(10, (float) $this->os->fresh()->discount);
        $this->assertEquals($antes, $outra->fresh()->unit_price, 'item de outra OS não pode mudar');
        $this->assertTrue($this->os->events()->where('note', 'like', 'Orçamento salvo na OS: R$%')->exists());

        // mecânico não salva orçamento
        $this->actingAs($this->mecanico)->post($this->p("/os/{$this->os->id}/orcamento"), ['items' => []])->assertForbidden();
    }

    public function test_pagamento_so_depois_que_o_cliente_aprova(): void
    {
        foreach ([OsStatus::Orcamento, OsStatus::Aprovacao] as $status) {
            $this->os->forceFill(['status' => $status])->save();
            $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/pagamentos"), ['amount' => '100', 'payment_method' => 'pix'])
                ->assertSessionHasErrors('amount');
        }
        $this->assertSame(0, FinanceEntry::where('service_order_id', $this->os->id)->count());

        // aprovado: aguardando pagamento; o sinal lançado libera o carro para o mecânico
        $this->os->forceFill(['status' => OsStatus::Pagamento])->save();
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/pagamentos"), ['amount' => '100', 'payment_method' => 'pix', 'received' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, FinanceEntry::where('service_order_id', $this->os->id)->count());
        $this->assertSame(OsStatus::Execucao, $this->os->fresh()->status);
        $this->assertTrue($this->os->events()->where('note', 'Pagamento confirmado: liberado para o mecânico')->exists());

        // depois disso, mais pagamentos não mudam a etapa
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/pagamentos"), ['amount' => '50', 'payment_method' => 'link', 'received' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Execucao, $this->os->fresh()->status);
    }

    public function test_aguardando_pagamento_segura_o_mecanico_ate_o_sinal(): void
    {
        $this->os->items()->update(['unit_price' => 100, 'approval' => null]);
        $this->os->forceFill(['status' => OsStatus::Aprovacao])->save();

        // "Cliente aprovou tudo" no balcão: vai para Aguardando pagamento, não para o mecânico
        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'pagamento'])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Pagamento, $this->os->fresh()->status);
        $this->assertSame(0, $this->os->items()->whereNull('approval')->count());

        // o balcão não pula o pagamento; o mecânico também não
        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'execucao'])->assertSessionHasErrors('status');
        $this->actingAs($this->mecanico)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'pronto'])->assertSessionHasErrors('status');

        // o mecânico vê só o aviso, sem o link nem valores
        $this->actingAs($this->mecanico)->get($this->p("/os/{$this->os->id}"))
            ->assertInertia(fn (Assert $page) => $page->where('os.status', 'pagamento')->missing('os.payment_link')->missing('os.total'));

        // o sócio pode liberar sem pagamento (fica no histórico)
        $this->actingAs($this->socio)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'execucao'])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Execucao, $this->os->fresh()->status);
    }

    public function test_balcao_nao_pula_aprovacao_nem_pagamento_pelo_alterar_etapa(): void
    {
        $this->os->items()->update(['unit_price' => 100, 'approval' => null]);
        foreach ([OsStatus::Orcamento, OsStatus::Diagnostico] as $de) {
            foreach (['pagamento', 'execucao', 'pecas', 'pronto'] as $para) {
                $this->os->forceFill(['status' => $de])->save();
                $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => $para])->assertSessionHasErrors('status');
                $this->assertSame($de, $this->os->fresh()->status, "{$de->value} → {$para}");
            }
        }
        // o caminho certo continua funcionando: enviar ao cliente e registrar a aprovação
        $this->os->forceFill(['status' => OsStatus::Orcamento])->save();
        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'aprovacao'])->assertSessionHasNoErrors();
        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'pagamento'])->assertSessionHasNoErrors();
        // o sócio pode corrigir a etapa à mão
        $this->os->forceFill(['status' => OsStatus::Orcamento])->save();
        $this->actingAs($this->socio)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'execucao'])->assertSessionHasNoErrors();
    }

    public function test_entregar_com_valor_em_aberto_fica_no_historico(): void
    {
        $this->os->items()->update(['unit_price' => 100, 'approval' => 'aprovado']);
        $this->os->forceFill(['status' => OsStatus::Pronto, 'discount' => 0])->save();
        $falta = $this->os->fresh(['items'])->total() - (float) $this->os->payments()->sum('amount');
        $this->assertGreaterThan(0, $falta);

        $this->actingAs($this->balcao)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'entregue'])->assertSessionHasNoErrors();
        $this->assertTrue($this->os->events()->where('note', 'like', '%Entregue com R$ % a receber%')->exists());
    }

    public function test_mecanico_tira_peca_pedida_por_engano_so_no_diagnostico(): void
    {
        $this->os->forceFill(['status' => OsStatus::Diagnostico])->save();
        $this->actingAs($this->mecanico)->post($this->p("/os/{$this->os->id}/itens"), ['type' => 'peca', 'description' => 'Peça errada', 'quantity' => 1])->assertSessionHasNoErrors();
        $errada = $this->os->items()->where('description', 'Peça errada')->firstOrFail();
        $this->actingAs($this->mecanico)->delete($this->p("/os/{$this->os->id}/itens/{$errada->id}"))->assertSessionHasNoErrors();
        $this->assertNull($errada->fresh());
        $this->assertTrue($this->os->events()->where('note', 'Tirou o pedido: Peça errada')->exists());

        // peça já orçada ou fora do diagnóstico: só o balcão tira
        $orcada = $this->os->items()->firstOrFail();
        $orcada->update(['unit_price' => 50]);
        $this->actingAs($this->mecanico)->delete($this->p("/os/{$this->os->id}/itens/{$orcada->id}"))->assertSessionHas('error');
        $this->assertNotNull($orcada->fresh());
        $this->os->forceFill(['status' => OsStatus::Orcamento])->save();
        $semValor = $this->os->items()->create(['type' => 'peca', 'description' => 'Outra', 'quantity' => 1, 'unit_price' => 0]);
        $this->actingAs($this->mecanico)->delete($this->p("/os/{$this->os->id}/itens/{$semValor->id}"))->assertSessionHas('error');
        $this->assertNotNull($semValor->fresh());
    }

    public function test_balcao_inclui_peca_sem_valor_sem_erro(): void
    {
        // em 01/12 deu erro 500 no servidor: o campo de valor começa vazio e o banco não aceita vazio
        $this->os->forceFill(['status' => OsStatus::Orcamento])->save();
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/itens"), ['type' => 'peca', 'description' => 'Sem preço ainda', 'quantity' => 1, 'unit_price' => ''])
            ->assertSessionHasNoErrors()->assertRedirect();
        $item = $this->os->items()->where('description', 'Sem preço ainda')->firstOrFail();
        $this->assertEquals(0, $item->unit_price);

        // apagar o valor de um item já orçado também não quebra
        $this->actingAs($this->balcao)->put($this->p("/os/{$this->os->id}/itens/{$item->id}"), ['type' => 'peca', 'description' => 'Sem preço ainda', 'quantity' => 2, 'unit_price' => ''])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(2, $item->fresh()->quantity);
    }

    public function test_link_do_cliente_nao_remarca_o_que_ele_desmarcou_depois_de_um_aviso(): void
    {
        $this->os->items()->update(['unit_price' => 100, 'approval' => null]);
        $this->os->forceFill(['status' => OsStatus::Aprovacao])->save();
        $itens = $this->os->items()->pluck('id')->all();
        $this->assertGreaterThan(1, count($itens));
        $link = route('orcamento.show', $this->os->public_token);

        // desmarcou o primeiro item e esqueceu de marcar "Li e autorizo"
        $escolhidos = array_slice($itens, 1);
        $this->from($link)->post(route('orcamento.decide', $this->os->public_token), ['decision' => 'aprovar', 'items' => $escolhidos, 'name' => 'Cliente'])
            ->assertRedirect($link)->assertSessionHasErrors('agree');

        $html = $this->get($link)->assertOk()->getContent();
        $marcado = fn (int $id) => (bool) preg_match('/value="'.$id.'"[^>]*\bchecked\b/', $html);
        $this->assertFalse($marcado($itens[0]), 'o item desmarcado continua desmarcado');
        $this->assertTrue($marcado($itens[1]), 'os escolhidos continuam marcados');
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
