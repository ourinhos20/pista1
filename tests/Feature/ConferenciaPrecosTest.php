<?php

namespace Tests\Feature;

use App\Enums\OsStatus;
use App\Models\ServiceOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** O balcão lança os valores, o sócio confere (e ajusta) e só então o orçamento vai ao cliente. */
class ConferenciaPrecosTest extends TestCase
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

        $this->os = ServiceOrder::where('status', OsStatus::Execucao)->with('items')->first();
        $this->os->forceFill(['status' => OsStatus::Orcamento, 'price_review_at' => null, 'price_checked_at' => null, 'price_checked_by' => null])->save();
        $this->os->items()->update(['unit_price' => 100, 'approval' => null, 'extra' => false]);
    }

    private function send(User $u)
    {
        return $this->actingAs($u)->patch($this->p("/os/{$this->os->id}/status"), ['status' => 'aprovacao']);
    }

    public function test_balcao_so_envia_depois_da_conferencia_e_o_socio_pode_ajustar_o_preco(): void
    {
        $this->send($this->balcao)->assertSessionHasErrors('status');

        $this->post($this->p("/os/{$this->os->id}/conferencia"))->assertSessionHasNoErrors();
        $this->send($this->balcao)->assertSessionHasErrors('status'); // ainda não conferido

        // o sócio vê, muda um preço e confirma (a mudança dele não desfaz a conferência)
        $item = $this->os->items()->first();
        $this->actingAs($this->socio)->get($this->p("/os/{$this->os->id}"))->assertInertia(fn (Assert $page) => $page
            ->where('os.price_check.required', true)
            ->where('os.price_check.requested_at', fn ($v) => $v !== null)
            ->where('os.price_check.checked_at', null));
        $this->put($this->p("/os/{$this->os->id}/itens/{$item->id}"), ['type' => $item->type, 'description' => $item->description, 'quantity' => $item->quantity, 'unit_price' => 135])
            ->assertSessionHasNoErrors();
        $this->post($this->p("/os/{$this->os->id}/conferido"))->assertSessionHasNoErrors();
        $this->assertEquals(135, (float) $item->fresh()->unit_price);

        $this->actingAs($this->balcao)->get($this->p("/os/{$this->os->id}"))
            ->assertInertia(fn (Assert $page) => $page->where('os.price_check.checked_by', $this->socio->name));
        $this->send($this->balcao)->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Aprovacao, $this->os->fresh()->status);
    }

    public function test_balcao_mudar_valor_depois_da_conferencia_pede_conferir_de_novo(): void
    {
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/conferencia"));
        $this->actingAs($this->socio)->post($this->p("/os/{$this->os->id}/conferido"));
        $this->assertNotNull($this->os->fresh()->price_checked_at);

        $item = $this->os->items()->first();
        $this->actingAs($this->balcao)->put($this->p("/os/{$this->os->id}/itens/{$item->id}"), ['type' => $item->type, 'description' => $item->description, 'quantity' => $item->quantity, 'unit_price' => 90]);
        $this->assertNull($this->os->fresh()->price_checked_at);
        $this->assertNull($this->os->fresh()->price_review_at);
        $this->send($this->balcao)->assertSessionHasErrors('status');

        // incluir item também pede conferência de novo
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/conferencia"));
        $this->actingAs($this->socio)->post($this->p("/os/{$this->os->id}/conferido"));
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/itens"), ['type' => 'servico', 'description' => 'Alinhamento', 'quantity' => 1, 'unit_price' => 80]);
        $this->assertNull($this->os->fresh()->price_checked_at);
    }

    public function test_quem_pode_o_que(): void
    {
        // pedir conferência sem valor lançado não deixa
        $this->os->items()->first()->update(['unit_price' => 0]);
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/conferencia"))->assertSessionHasErrors('status');
        $this->os->items()->update(['unit_price' => 100]);

        // só sócio confirma; mecânico nem pede
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/conferido"))->assertForbidden();
        $this->actingAs($this->mecanico)->post($this->p("/os/{$this->os->id}/conferencia"))->assertForbidden();
        $this->actingAs($this->mecanico)->get($this->p("/os/{$this->os->id}"))->assertInertia(fn (Assert $page) => $page->missing('os.price_check'));

        // o sócio que monta o orçamento envia direto
        $this->send($this->socio)->assertSessionHasNoErrors();
    }

    public function test_conferencia_desligada_o_balcao_envia_direto(): void
    {
        config(['oficina.conferencia_socio' => false]);
        $this->send($this->balcao)->assertSessionHasNoErrors();
    }

    public function test_item_complementar_na_execucao_nao_para_na_conferencia(): void
    {
        $this->os->forceFill(['status' => OsStatus::Execucao])->save();
        $this->actingAs($this->balcao)->post($this->p("/os/{$this->os->id}/itens"), ['type' => 'peca', 'description' => 'Correia', 'quantity' => 1, 'unit_price' => 150])
            ->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Execucao, $this->os->fresh()->status);
        $this->get(route('orcamento.show', $this->os->fresh()->public_token))->assertSee('Correia');
    }
}
