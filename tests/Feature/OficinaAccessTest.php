<?php

namespace Tests\Feature;

use App\Enums\OsStatus;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Regras de acesso do briefing: o mecânico nunca vê dados sensíveis nem valores. */
class OficinaAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $master;
    private User $balcao;
    private User $carlos;
    private ServiceOrder $osCarlos;
    private ServiceOrder $osRafael;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->master = User::where('email', 'socio1@pista1.test')->first();
        $this->balcao = User::where('email', 'balcao@pista1.test')->first();
        $this->carlos = User::where('email', 'carlos@pista1.test')->first();
        $rafael = User::where('email', 'rafael@pista1.test')->first();
        $this->osCarlos = ServiceOrder::where('mechanic_id', $this->carlos->id)->where('status', OsStatus::Execucao)->first();
        $this->osRafael = ServiceOrder::where('mechanic_id', $rafael->id)->first();
    }

    public function test_entrar_com_outro_usuario_nao_cai_numa_tela_sem_acesso(): void
    {
        // a tela Usuários (só do administrador) ficou guardada como "tela que tentou abrir"
        $this->get($this->p('/usuarios'))->assertRedirect();
        $this->master->forceFill(['password' => bcrypt('senha-teste-1')])->save();
        $this->post($this->p('/login'), ['email' => $this->master->email, 'password' => 'senha-teste-1'])
            ->assertRedirect(route('dashboard', absolute: false));

        // uma tela que ele pode abrir continua voltando para ela
        auth()->logout();
        $this->get($this->p('/clientes'))->assertRedirect();
        $this->post($this->p('/login'), ['email' => $this->master->email, 'password' => 'senha-teste-1'])
            ->assertRedirect($this->p('/clientes'));
    }

    public function test_tipos_de_agendamento_cabem_no_campo_do_banco(): void
    {
        // no MySQL o campo booking_kind tem 20 letras ("diagnostico" estourava o de 10 e dava erro 500)
        foreach (array_keys(\App\Support\Agenda::KINDS) as $kind) {
            $this->assertLessThanOrEqual(20, strlen($kind), $kind);
        }
    }

    public function test_mecanico_nao_acessa_clientes_lista_de_os_nem_usuarios(): void
    {
        $this->actingAs($this->carlos);
        $this->get($this->p('/clientes'))->assertForbidden();
        $this->get($this->p('/os'))->assertForbidden();
        $this->get($this->p('/usuarios'))->assertForbidden();
        $this->get($this->p('/dashboard'))->assertRedirect($this->p('/mecanico'));
    }

    public function test_mecanico_ve_a_os_dele_sem_dados_sensiveis_nem_valores(): void
    {
        $this->actingAs($this->carlos)
            ->get($this->p("/os/{$this->osCarlos->id}"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('os/show')
                ->where('os.client.name', 'João')
                ->missing('os.client.phone')
                ->missing('os.client.document')
                ->missing('os.client.address')
                ->missing('os.total')
                ->missing('os.items.0.unit_price')
            );
    }

    public function test_mecanico_ve_agenda_inteira_sem_dados_sensiveis(): void
    {
        $this->actingAs($this->carlos)->get($this->p("/os/{$this->osRafael->id}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('os.client.phone')->missing('os.total'));

        $agendados = ServiceOrder::where('status', OsStatus::Aguardando)->count();
        $this->get($this->p('/mecanico'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('mecanico/index')
                ->has('agenda', $agendados)
                ->has('fila', 1)
                ->missing('agenda.0.client.phone')
                ->missing('fila.0.client.phone')
            );
    }

    public function test_mecanico_preenche_revisao_e_envia_para_o_balcao(): void
    {
        $this->actingAs($this->carlos);
        $this->patch($this->p("/os/{$this->osRafael->id}/revisao"), ['revision' => ['oleo_motor' => 'trocar', 'bateria' => 'ok', 'velas' => null]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['oleo_motor' => 'trocar', 'bateria' => 'ok'], $this->osRafael->fresh()->revision);

        $this->patch($this->p("/os/{$this->osRafael->id}/revisao"), ['revision' => ['oleo_motor' => 'qualquer']])->assertSessionHasErrors();

        // etapa 2 da sequência: conclui o checklist/diagnóstico antes de enviar
        $this->patch($this->p("/os/{$this->osRafael->id}/status"), ['status' => 'orcamento'])->assertSessionHasErrors('status');
        $this->patch($this->p("/os/{$this->osRafael->id}/concluir"), ['diagnosis' => 'Óleo vencido.'])->assertSessionHasNoErrors();
        $this->patch($this->p("/os/{$this->osRafael->id}/status"), ['status' => 'orcamento'])->assertSessionHasNoErrors();
        $this->assertSame(OsStatus::Orcamento, $this->osRafael->fresh()->status);
    }

    public function test_mecanico_so_imprime_fichas_sem_dados_sensiveis(): void
    {
        $this->actingAs($this->carlos);
        $this->get($this->p("/os/{$this->osCarlos->id}/imprimir/diagnostico"))->assertOk();
        $this->get($this->p("/os/{$this->osCarlos->id}/imprimir/revisao"))->assertOk();
        $this->get($this->p("/os/{$this->osCarlos->id}/imprimir/cliente"))->assertForbidden();
        // a vistoria de entrada é dele, mas sai sem telefone/CPF
        $this->get($this->p("/os/{$this->osCarlos->id}/imprimir/entrada"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('os.client.phone')->missing('os.client.document'));
    }

    public function test_mecanico_nao_define_preco_nem_marca_como_entregue(): void
    {
        $this->actingAs($this->carlos);
        $this->post($this->p("/os/{$this->osCarlos->id}/itens"), ['type' => 'peca', 'description' => 'Pastilha', 'quantity' => 1, 'unit_price' => 999])->assertRedirect();
        $this->assertSame(0.0, $this->osCarlos->items()->where('description', 'Pastilha')->first()->unit_price);

        $this->patch($this->p("/os/{$this->osCarlos->id}/status"), ['status' => 'entregue'])->assertSessionHasErrors('status');
    }

    public function test_balcao_ve_dados_completos_e_valores(): void
    {
        $this->actingAs($this->balcao)
            ->get($this->p("/os/{$this->osCarlos->id}"))
            ->assertInertia(fn (Assert $page) => $page
                ->where('os.client.phone', '11987654321')
                ->has('os.total')
            );
    }

    public function test_balcao_abre_os_para_carro_novo_criando_cliente_e_veiculo(): void
    {
        $this->actingAs($this->balcao)->post($this->p('/os'), [
            'name' => 'Cliente Novo', 'phone' => '(11) 91111-2222',
            'plate' => 'xyz-9a87', 'vehicle_model' => 'Honda Civic', 'vehicle_year' => '2018',
            'service_type' => 'defeito', 'complaint' => 'Barulho no motor', 'arrived' => true,
        ])->assertRedirect();

        $v = Vehicle::where('plate', 'XYZ9A87')->first();
        $this->assertNotNull($v);
        $this->assertSame('11911112222', $v->client->phone);
        $os = ServiceOrder::where('vehicle_id', $v->id)->first();
        $this->assertSame(OsStatus::Recebido, $os->status);
        $this->assertSame('balcao', $os->origin);
        $this->assertNotNull($os->checked_in_at);
    }

    public function test_so_master_exclui_os_e_so_o_administrador_mexe_em_usuarios(): void
    {
        $this->actingAs($this->balcao)->get($this->p('/usuarios'))->assertForbidden();
        $this->actingAs($this->balcao)->delete($this->p("/os/{$this->osCarlos->id}"))->assertForbidden();

        // o sócio vê tudo da oficina, mas não cria usuário nem troca senha de ninguém
        $this->actingAs($this->master)->get($this->p('/usuarios'))->assertForbidden();
        $this->post($this->p('/usuarios'), ['name' => 'X', 'email' => 'x@x.test', 'role' => 'admin', 'password' => 'senha1234'])->assertForbidden();
        $this->put($this->p("/usuarios/{$this->balcao->id}"), ['name' => 'A', 'email' => $this->balcao->email, 'role' => 'balcao', 'active' => true, 'password' => 'outra1234'])->assertForbidden();
        $this->get($this->p('/financeiro'))->assertOk();
        $this->get($this->p('/financeiro/socios'))->assertOk();
        $this->get($this->p('/os'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.can.admin', false)->where('auth.can.master', true));
    }

    public function test_administrador_acessa_tudo_e_cuida_dos_usuarios(): void
    {
        $admin = User::where('email', 'admin@pista1.test')->first();
        $this->actingAs($admin);
        foreach (['/os', '/mecanico', '/clientes', '/compras', '/financeiro', '/financeiro/lancamentos', '/financeiro/socios', '/usuarios', '/backup', "/os/{$this->osCarlos->id}"] as $tela) {
            $this->get($this->p($tela))->assertOk();
        }
        $this->get($this->p("/os/{$this->osCarlos->id}"))->assertInertia(fn (Assert $page) => $page->has('os.costs')->has('os.total'));

        // cria um sócio e redefine a senha do balcão
        $this->post($this->p('/usuarios'), ['name' => 'Sócio Novo', 'email' => 'novo@pista1.test', 'role' => 'master', 'password' => 'senha1234'])->assertSessionHasNoErrors();
        $this->assertSame('master', User::where('email', 'novo@pista1.test')->value('role'));
        $this->put($this->p("/usuarios/{$this->balcao->id}"), ['name' => $this->balcao->name, 'email' => $this->balcao->email, 'role' => 'balcao', 'active' => true, 'password' => 'nova12345'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('nova12345', $this->balcao->fresh()->password));

        // não tira o próprio acesso de administrador
        $this->put($this->p("/usuarios/{$admin->id}"), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'master', 'active' => true])->assertSessionHas('error');
        $this->assertSame('admin', $admin->fresh()->role);

        // e não aparece como sócio no financeiro (não tem participação)
        $this->assertFalse(\App\Models\Partner::where('user_id', $admin->id)->exists());
    }

    public function test_usuario_desativado_nao_consegue_entrar(): void
    {
        $this->balcao->update(['active' => false]);
        $this->post($this->p('/login'), ['email' => 'balcao@pista1.test', 'password' => 'pista1234']);
        $this->assertGuest();
    }
}
