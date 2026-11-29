<?php

namespace Tests\Feature;

use App\Enums\OsStatus;
use App\Models\Client;
use App\Models\FinanceEntry;
use App\Models\Partner;
use App\Models\PartnerMovement;
use App\Models\Purchase;
use App\Models\ServiceOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Finance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Um dia completo na oficina, do zero (banco vazio, sem dados de demonstração),
 * passando pelas mesmas telas que o pessoal usa:
 *
 *  1. Os dois sócios entram no financeiro com R$ 5.000 cada de capital.
 *  2. O balcão cadastra o cliente e o carro e abre a OS.
 *  3. O mecânico faz a vistoria, o diagnóstico e pede a peça (sem preço).
 *  4. O balcão lança os valores e manda o orçamento; o cliente aprova pelo link.
 *  5. Aguardando peças: a compra da peça é lançada (vira despesa) e a OS volta para execução.
 *  6. O mecânico termina; o balcão recebe o pagamento e entrega o carro.
 *  7. Sócio A usa R$ 2.000 do caixa da oficina para comprar um equipamento.
 *  8. Sócio B compra R$ 10.000 em equipamento com o dinheiro dele (vira aporte).
 *  9. Confere o caixa, a margem da OS e o equilíbrio entre os sócios.
 */
class FluxoCompletoTest extends TestCase
{
    use RefreshDatabase;

    public function test_dia_completo_da_oficina_do_cadastro_ao_financeiro_dos_socios(): void
    {
        $hoje = today()->toDateString();
        $socioA = User::create(['name' => 'Sócio A', 'email' => 'a@oficina.test', 'password' => 'senha1234', 'role' => 'master', 'active' => true]);
        $socioB = User::create(['name' => 'Sócio B', 'email' => 'b@oficina.test', 'password' => 'senha1234', 'role' => 'master', 'active' => true]);
        $balcao = User::create(['name' => 'Júlia', 'email' => 'balcao@oficina.test', 'password' => 'senha1234', 'role' => 'balcao', 'active' => true]);
        $mecanico = User::create(['name' => 'Carlos', 'email' => 'carlos@oficina.test', 'password' => 'senha1234', 'role' => 'mecanico', 'active' => true]);

        /* 1. sócios e capital inicial ------------------------------------------------ */
        $this->actingAs($socioA);
        $this->post($this->p('/financeiro/socios'), ['name' => 'Sócio A', 'share' => '50', 'user_id' => $socioA->id, 'active' => true])->assertSessionHasNoErrors();
        $this->post($this->p('/financeiro/socios'), ['name' => 'Sócio B', 'share' => '50', 'user_id' => $socioB->id, 'active' => true])->assertSessionHasNoErrors();
        $pA = Partner::where('name', 'Sócio A')->firstOrFail();
        $pB = Partner::where('name', 'Sócio B')->firstOrFail();
        foreach ([$pA, $pB] as $p) {
            $this->post($this->p('/financeiro/socios/movimentos'), [
                'partner_id' => $p->id, 'type' => 'aporte', 'amount' => '5.000,00', 'date' => $hoje, 'description' => 'Capital inicial',
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(10000.0, Finance::cashBalance());

        /* 2. balcão: cadastro do cliente e do carro, abertura da OS ------------------ */
        $this->actingAs($balcao);
        $this->post($this->p('/clientes'), [
            'name' => 'Roberto Almeida', 'document' => '529.982.247-25', 'phone' => '(14) 99712-3456',
            'email' => 'roberto@email.com', 'address' => 'Rua das Flores, 120', 'city' => 'Ourinhos',
        ])->assertSessionHasNoErrors();
        $cliente = Client::where('name', 'Roberto Almeida')->firstOrFail();
        $this->assertSame('52998224725', $cliente->document);

        $this->post($this->p('/veiculos'), [
            'client_id' => $cliente->id, 'plate' => 'BRA2E19', 'brand' => 'Volkswagen', 'model' => 'Gol 1.0 MPI', 'year' => '2019', 'color' => 'Branco',
        ])->assertSessionHasNoErrors();
        $carro = $cliente->vehicles()->firstOrFail();

        $this->post($this->p('/os'), [
            'client_id' => $cliente->id, 'vehicle_id' => $carro->id, 'arrived' => true,
            'service_type' => 'defeito', 'complaint' => 'Barulho na suspensão dianteira ao passar em lombada.',
        ])->assertSessionHasNoErrors();
        $os = ServiceOrder::latest('id')->firstOrFail();
        $this->assertSame(OsStatus::Recebido, $os->status);

        /* 3. mecânico: vistoria, diagnóstico e pedido de peça ------------------------ */
        $this->actingAs($mecanico);
        // o mecânico não recebe CPF, telefone, e-mail, endereço nem sobrenome do cliente
        $tela = $this->get($this->p("/os/{$os->id}"))->assertOk();
        foreach (['52998224725', '529.982.247-25', '99712', 'roberto@email.com', 'Rua das Flores', 'Almeida'] as $segredo) {
            $tela->assertDontSee($segredo, false);
        }

        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'diagnostico'])->assertSessionHasNoErrors();
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'orcamento'])->assertSessionHasErrors('status'); // sem vistoria não passa
        $this->patch($this->p("/os/{$os->id}/vistoria"), [
            'km_in' => 87500, 'fuel_level' => 2, 'checklist' => ['estepe' => true, 'macaco' => true],
            'damages' => [['x' => 40, 'y' => 30, 'type' => 'risco', 'v' => 3]],
        ])->assertSessionHasNoErrors();
        $this->patch($this->p("/os/{$os->id}/concluir"), ['diagnosis' => 'Amortecedor dianteiro esquerdo vazando óleo.'])->assertSessionHasNoErrors();
        $this->post($this->p("/os/{$os->id}/itens"), ['type' => 'peca', 'description' => 'Amortecedor dianteiro esquerdo', 'quantity' => 1, 'unit_price' => 999])
            ->assertSessionHasNoErrors();
        $peca = $os->items()->where('type', 'peca')->firstOrFail();
        $this->assertEquals(0, (float) $peca->unit_price, 'mecânico não pode pôr preço');
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'orcamento'])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Orcamento, $os->fresh()->status);
        $this->assertSame($mecanico->id, $os->fresh()->mechanic_id);

        // mecânico não lança valores, não recebe pagamento e não entra no financeiro
        $this->put($this->p("/os/{$os->id}/itens/{$peca->id}"), ['type' => 'peca', 'description' => 'x', 'quantity' => 1, 'unit_price' => 1])->assertForbidden();
        $this->post($this->p("/os/{$os->id}/pagamentos"), ['amount' => '10', 'payment_method' => 'pix'])->assertForbidden();
        $this->get($this->p('/financeiro'))->assertForbidden();

        /* 4. balcão: valores e orçamento; cliente aprova pelo link ------------------- */
        $this->actingAs($balcao);
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'aprovacao'])->assertSessionHasErrors('status'); // peça sem valor
        $this->put($this->p("/os/{$os->id}/itens/{$peca->id}"), ['type' => 'peca', 'description' => 'Amortecedor dianteiro esquerdo', 'quantity' => 1, 'unit_price' => '450'])
            ->assertSessionHasNoErrors();
        $this->post($this->p("/os/{$os->id}/itens"), ['type' => 'servico', 'description' => 'Troca do amortecedor dianteiro', 'quantity' => 1, 'unit_price' => '200'])
            ->assertSessionHasNoErrors();
        // com os valores lançados, o balcão já entrega o orçamento (impresso ou WhatsApp)
        $this->get($this->p("/os/{$os->id}/imprimir/cliente"))->assertOk();
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'aprovacao'])->assertSessionHasNoErrors();
        $this->assertSame(650.0, $os->fresh()->load('items')->total());

        $link = route('orcamento.show', $os->fresh()->public_token);
        $this->get($link)->assertOk()->assertSee('Amortecedor dianteiro esquerdo');
        $this->post(route('orcamento.decide', $os->fresh()->public_token), [
            'decision' => 'aprovar', 'items' => $os->items()->pluck('id')->all(), 'name' => 'Roberto', 'agree' => '1',
        ])->assertRedirect();
        $this->assertSame(OsStatus::Pagamento, $os->fresh()->status, 'aprovou: aguardando o sinal ou o pagamento');
        $this->assertSame(2, $os->items()->where('approval', 'aprovado')->count());

        /* 4b. sem sinal o carro não vai para o mecânico; o balcão manda o link e lança o sinal */
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'execucao'])->assertSessionHasErrors('status');
        $this->actingAs($mecanico)->patch($this->p("/os/{$os->id}/status"), ['status' => 'pronto'])->assertSessionHasErrors('status');
        $this->actingAs($balcao);
        $this->post($this->p("/os/{$os->id}/link-pagamento"), ['link' => 'http://inseguro.test/x'])->assertSessionHasErrors('link');
        $this->post($this->p("/os/{$os->id}/link-pagamento"), ['link' => 'https://checkout.infinitepay.io/pista1/abc', 'amount' => '200,00'])->assertSessionHasNoErrors();
        $this->get($link)->assertSee('Pagar agora')->assertSee('https://checkout.infinitepay.io/pista1/abc');
        $this->post($this->p("/os/{$os->id}/pagamentos"), ['amount' => '200,00', 'payment_method' => 'link', 'received' => true])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Execucao, $os->fresh()->status, 'sinal lançado: liberado para o mecânico');

        /* 5. aguardando peças → compra lançada → volta para execução ----------------- */
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'pecas'])->assertSessionHasNoErrors();
        $this->post($this->p('/fornecedores'), ['name' => 'Auto Peças Centro', 'phone' => '(14) 3322-1100'])->assertSessionHasNoErrors();
        $fornecedor = Supplier::where('name', 'Auto Peças Centro')->firstOrFail();
        $this->post($this->p('/compras'), [
            'supplier_id' => $fornecedor->id, 'invoice' => '4521', 'date' => $hoje, 'service_order_id' => $os->id,
            'items' => [['description' => 'Amortecedor dianteiro esquerdo', 'quantity' => '1', 'unit_cost' => '280,00']],
            'payment_method' => 'pix', 'installments' => 1, 'first_due' => $hoje, 'paid' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Execucao, $os->fresh()->status);
        $this->assertSame(2, $os->items()->count(), 'a compra não repete a peça no orçamento');
        $despesaPeca = FinanceEntry::where('type', 'saida')->where('amount', 280)->firstOrFail();
        $this->assertNotNull($despesaPeca->paid_at, 'a compra paga vira despesa paga');
        // a mesma nota não entra de novo
        $this->post($this->p('/compras'), [
            'supplier_id' => $fornecedor->id, 'invoice' => '4521', 'date' => $hoje,
            'items' => [['description' => 'Amortecedor', 'quantity' => '1', 'unit_cost' => '280']], 'first_due' => $hoje, 'paid' => true,
        ])->assertSessionHasErrors('invoice');
        $this->assertSame(1, Purchase::count());

        /* 6. mecânico termina; balcão recebe e entrega -------------------------------- */
        $this->actingAs($mecanico)->patch($this->p("/os/{$os->id}/status"), ['status' => 'pronto'])->assertSessionHasNoErrors();
        $this->actingAs($balcao);
        $this->post($this->p("/os/{$os->id}/pagamentos"), ['amount' => '450,00', 'payment_method' => 'pix', 'received' => true])->assertSessionHasNoErrors();
        $this->patch($this->p("/os/{$os->id}/status"), ['status' => 'entregue'])->assertSessionHasNoErrors();
        $os->refresh();
        $this->assertSame(OsStatus::Entregue, $os->status);
        $this->assertNotNull($os->delivered_at);
        $this->assertSame([], Finance::ordersToReceive(), 'nada a receber: a OS foi paga');

        /* 7. sócio A: R$ 2.000 do caixa da oficina em equipamento --------------------- */
        $this->actingAs($socioA)->post($this->p('/financeiro/lancamentos'), [
            'type' => 'saida', 'category' => 'ferramentas', 'description' => 'Scanner automotivo', 'party' => 'Loja de Ferramentas',
            'amount' => '2.000,00', 'due_date' => $hoje, 'paid' => true, 'paid_at' => $hoje, 'payment_method' => 'pix',
        ])->assertSessionHasNoErrors();

        /* 8. sócio B: R$ 10.000 em equipamento, pago do bolso dele -------------------- */
        $this->actingAs($socioB)->post($this->p('/financeiro/lancamentos'), [
            'type' => 'saida', 'category' => 'ferramentas', 'description' => 'Elevador automotivo', 'party' => 'Elevadores SP',
            'amount' => '10.000,00', 'due_date' => $hoje, 'paid' => true, 'paid_at' => $hoje, 'payment_method' => 'pix', 'partner_id' => $pB->id,
        ])->assertSessionHasNoErrors();
        $elevador = FinanceEntry::where('description', 'Elevador automotivo')->firstOrFail();
        $aporteB = PartnerMovement::where('finance_entry_id', $elevador->id)->firstOrFail();
        $this->assertSame('aporte', $aporteB->type);
        $this->assertSame($pB->id, $aporteB->partner_id);

        /* 9. conferência ------------------------------------------------------------- */
        // caixa: 10.000 de capital + 650 da OS − 280 da peça − 2.000 do scanner
        //        (o elevador saiu do bolso do sócio B: entra como despesa e como aporte, o caixa não muda)
        $this->assertSame(8370.0, Finance::cashBalance());

        $this->get($this->p('/financeiro'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('summary.cash', 8370)
            ->where('summary.in', 650)
            ->where('summary.out', 12280)       // peça + scanner + elevador
            ->where('summary.result', -11630)   // mês de investimento em equipamento
            ->where('summary.aportes', 20000)   // 5.000 + 5.000 + 10.000 do elevador
        );

        // margem da OS (só os sócios veem o custo)
        $this->get($this->p("/os/{$os->id}"))->assertInertia(fn (Assert $page) => $page
            ->where('os.total', 650)
            ->where('os.costs.purchases', 280)
        );
        $this->actingAs($balcao)->get($this->p("/os/{$os->id}"))->assertInertia(fn (Assert $page) => $page->missing('os.costs'));

        // equilíbrio: A colocou 5.000, B colocou 15.000 → a parte de cada um (50%) é 10.000
        $socios = collect(Finance::partnerBalance()['partners'])->keyBy('name');
        $this->assertSame(20000.0, Finance::partnerBalance()['total']);
        $this->assertSame(5000.0, $socios['Sócio A']['net']);
        $this->assertSame(15000.0, $socios['Sócio B']['net']);
        $this->assertSame(-5000.0, $socios['Sócio A']['diff'], 'A precisa aportar 5.000 para ficar igual');
        $this->assertSame(5000.0, $socios['Sócio B']['diff']);

        // as telas abrem sem erro para quem pode, e barram quem não pode
        $this->actingAs($socioA);
        foreach (['/financeiro', '/financeiro/lancamentos', '/financeiro/socios', '/compras', "/clientes/{$cliente->id}", "/veiculos/{$carro->id}", "/os/{$os->id}/imprimir/cliente"] as $tela) {
            $this->get($this->p($tela))->assertOk();
        }
        $this->actingAs($balcao)->get($this->p('/financeiro/socios'))->assertForbidden();
        $this->actingAs($mecanico)->get($this->p("/os/{$os->id}/imprimir/cliente"))->assertForbidden();
    }
}
