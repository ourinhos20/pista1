<?php

namespace Tests\Feature;

use App\Enums\OsStatus;
use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Agenda;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Agenda de horários: vagas de serviço e de orçamento, dias fechados, site, bot e balcão. */
class AgendaTest extends TestCase
{
    use RefreshDatabase;

    private User $socio;
    private User $balcao;
    private User $mecanico;

    /** quarta-feira, dia útil com folga para as regras do site (a partir de amanhã) */
    private string $quarta = '2026-12-02';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-01 10:00')); // terça
        ServiceOrder::query()->update(['scheduled_at' => null]); // agenda limpa para os testes
        $this->socio = User::where('email', 'socio1@pista1.test')->first();
        $this->balcao = User::where('email', 'balcao@pista1.test')->first();
        $this->mecanico = User::where('email', 'carlos@pista1.test')->first();
    }

    private function agendado(string $at, string $kind, OsStatus $status = OsStatus::Aguardando): ServiceOrder
    {
        $c = Client::create(['name' => 'Cliente '.$at.$kind, 'phone' => '1199'.random_int(1000000, 9999999)]);
        $v = Vehicle::create(['client_id' => $c->id, 'model' => 'Gol']);

        return ServiceOrder::create([
            'client_id' => $c->id, 'vehicle_id' => $v->id, 'status' => $status, 'origin' => 'balcao',
            'scheduled_at' => Carbon::parse($at), 'booking_kind' => $kind, 'damages' => [], 'checklist' => [],
        ]);
    }

    private function site(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('agendar.submit'), [
            '_t' => Crypt::encryptString((string) (now()->timestamp - 10)),
            'name' => 'Cliente Site', 'phone' => '(11) 95555-1234', 'complaint' => 'Barulho na suspensão', 'consent' => '1',
            'service_type' => 'defeito', ...$extra,
        ]);
    }

    public function test_regras_padrao_do_dono(): void
    {
        // orçamentos das 8h às 17h, de 30 em 30 min, sem o almoço; serviços chegam das 8h às 10h
        $q = Agenda::quoteTimes();
        $this->assertSame('08:00', $q[0]);
        $this->assertSame('16:30', end($q));
        $this->assertNotContains('12:00', $q);
        $this->assertNotContains('12:30', $q);
        $this->assertCount(16, $q);
        $this->assertSame(['08:00', '08:30', '09:00', '09:30', '10:00'], Agenda::serviceTimes());

        // sábado e domingo fechados
        $this->assertSame('tudo', Agenda::day(Carbon::parse('2026-12-05'))['closed']);
        $this->assertSame('tudo', Agenda::day(Carbon::parse('2026-12-06'))['closed']);
        $this->assertNull(Agenda::day(Carbon::parse($this->quarta))['closed']);
        $this->assertNotNull(Agenda::check(Carbon::parse('2026-12-05 09:00'), 'orcamento'));
    }

    public function test_tres_vagas_de_servico_por_dia(): void
    {
        foreach (['08:00', '08:30', '09:00'] as $t) {
            $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} {$t}"), 'servico'));
            $this->agendado("{$this->quarta} {$t}", 'servico');
        }
        $this->assertSame('As vagas de serviço deste dia já acabaram.', Agenda::check(Carbon::parse("{$this->quarta} 09:30"), 'servico'));
        // orçamento continua livre no mesmo dia
        $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} 09:30"), 'orcamento'));

        // OS cancelada libera a vaga
        ServiceOrder::whereDate('scheduled_at', $this->quarta)->first()->update(['status' => OsStatus::Cancelada]);
        $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} 09:30"), 'servico'));
    }

    public function test_site_so_aceita_horario_livre(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // várias tentativas seguidas
        $this->get(route('agendar'))->assertOk()->assertSee('O que você precisa?')->assertSee('agenda-livre', false);

        $this->site(['booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:00"])->assertRedirect(route('agendar.ok'));
        $os = ServiceOrder::where('origin', 'site')->latest('id')->first();
        $this->assertSame('orcamento', $os->booking_kind);
        $this->assertSame("{$this->quarta} 09:00", $os->scheduled_at->format('Y-m-d H:i'));
        $this->get(route('agendar.ok'))->assertSee('Horário reservado');

        // o mesmo horário já está ocupado (1 orçamento por vez) — outro cliente tentando
        $before = ServiceOrder::count();
        $outro = ['phone' => '(11) 98888-0000'];
        $this->site([...$outro, 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:00"])->assertSessionHasErrors('preferred_at');
        // sábado, hoje, fora da grade e sem horário: recusados
        $this->site([...$outro, 'booking_kind' => 'orcamento', 'preferred_at' => '2026-12-05 09:00'])->assertSessionHasErrors('preferred_at');
        $this->site([...$outro, 'booking_kind' => 'orcamento', 'preferred_at' => '2026-12-01 15:00'])->assertSessionHasErrors('preferred_at');
        $this->site([...$outro, 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:10"])->assertSessionHasErrors('preferred_at');
        $this->site([...$outro, 'booking_kind' => 'servico', 'preferred_at' => "{$this->quarta} 14:00"])->assertSessionHasErrors('preferred_at');
        $this->site([...$outro, 'booking_kind' => 'orcamento'])->assertSessionHasErrors('preferred_at');
        // o mesmo celular não segura um segundo horário
        $this->site(['booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 10:00"])->assertSessionHasErrors('phone');
        $this->assertSame($before, ServiceOrder::count());

        // a lista de horários do site não oferece mais o 09:00 daquele dia
        $dia = collect(Agenda::siteDays('orcamento'))->firstWhere('date', $this->quarta);
        $this->assertNotContains('09:00', $dia['times']);
        $this->assertContains('09:30', $dia['times']);
        $this->assertNull(collect(Agenda::siteDays('orcamento'))->firstWhere('date', '2026-12-05'), 'sábado nem aparece');
    }

    public function test_diagnostico_tem_horarios_de_1_hora_e_ja_traz_a_taxa(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // preço e duração não aparecem para o cliente (decisão do dono)
        $this->get(route('agendar'))->assertOk()->assertSee('Diagnóstico')->assertDontSee('R$ 180,00')->assertDontSee('1 hora');
        $this->get(route('site'))->assertOk()->assertDontSee('R$ 180,00')->assertDontSee('Quanto custa');

        $this->site(['booking_kind' => 'diagnostico', 'preferred_at' => "{$this->quarta} 08:00", 'service_type' => 'revisao'])->assertRedirect(route('agendar.ok'));
        $os = ServiceOrder::where('origin', 'site')->latest('id')->firstOrFail();
        $this->assertSame('diagnostico', $os->booking_kind);
        $this->assertSame('defeito', $os->service_type);
        $this->assertNull($os->confirmed_at, 'pelo site fica a confirmar');
        $taxa = $os->items()->firstOrFail();
        $this->assertSame('Taxa de diagnóstico', $taxa->description);
        $this->assertEquals(180, $taxa->unit_price);
        // ocupou o horário de diagnóstico das 8h (de 1 hora), sem tirar vaga de serviço nem de orçamento
        $dia = Agenda::day(Carbon::parse($this->quarta));
        $this->assertSame(1, $dia['diag']['used']);
        $this->assertSame(0, $dia['service']['used']);
        $this->assertSame(['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'], Agenda::diagTimes());
        $this->assertSame('Esse horário já está ocupado.', Agenda::check(Carbon::parse("{$this->quarta} 08:00"), 'diagnostico'));
        $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} 09:00"), 'diagnostico'));
        $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} 08:00"), 'servico'));
        $this->assertNotNull(Agenda::check(Carbon::parse("{$this->quarta} 08:30"), 'diagnostico'), 'só de hora em hora');

        // a tela final traz o botão para confirmar pelo WhatsApp com o número da OS
        $this->get(route('agendar.ok'))->assertSee('Confirmar pelo WhatsApp')->assertSee('wa.me/5511944696014', false);

        // o balcão marca como confirmado
        $this->actingAs($this->balcao)->get($this->p("/os/{$os->id}"))->assertInertia(fn (Assert $page) => $page->where('os.confirmed', false));
        $this->actingAs($this->balcao)->patch($this->p("/os/{$os->id}/confirmar"))->assertSessionHasNoErrors();
        $this->assertNotNull($os->fresh()->confirmed_at);
        $this->assertTrue($os->events()->where('note', 'Agendamento confirmado pelo cliente (WhatsApp)')->exists());
    }

    public function test_site_pede_celular_valido_e_limita_por_aparelho(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        // fixo ou sem DDD: recusado
        $this->site(['phone' => '(11) 3322-1100', 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:00"])->assertSessionHasErrors('phone');
        $this->site(['phone' => '91234-5678', 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:00"])->assertSessionHasErrors('phone');
        // com 55 na frente vale
        $this->site(['phone' => '+55 (11) 91111-0001', 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:00"])->assertRedirect(route('agendar.ok'));
        // até 3 por aparelho no dia
        $this->site(['phone' => '(11) 91111-0002', 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 09:30"])->assertRedirect(route('agendar.ok'));
        $this->site(['phone' => '(11) 91111-0003', 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 10:00"])->assertRedirect(route('agendar.ok'));
        $this->site(['phone' => '(11) 91111-0004', 'booking_kind' => 'orcamento', 'preferred_at' => "{$this->quarta} 10:30"])->assertSessionHasErrors('phone');
        // balcão e bot já nascem confirmados
        $this->assertNotNull(ServiceOrder::where('origin', '!=', 'site')->latest('id')->first()->confirmed_at);
    }

    public function test_feriado_fecha_a_agenda_e_o_balcao_pode_abrir(): void
    {
        // Natal cai numa sexta em 2026: fechado, mesmo sendo dia útil
        $natal = Agenda::day(Carbon::parse('2026-12-25'));
        $this->assertSame('tudo', $natal['closed']);
        $this->assertSame('Feriado: Natal', $natal['reason']);
        $this->assertStringContainsString('não atende', Agenda::check(Carbon::parse('2026-12-25 09:00'), 'orcamento'));
        $this->assertSame('fechado', collect(Agenda::siteDays('orcamento'))->firstWhere('date', '2026-12-25')['status']);
        // feriados que mudam com a Páscoa
        $this->assertSame('Sexta-feira Santa', Agenda::holiday(Carbon::parse('2027-03-26')));
        $this->assertSame('Carnaval', Agenda::holiday(Carbon::parse('2027-02-09')));
        $this->assertNull(Agenda::holiday(Carbon::parse($this->quarta)));

        // o balcão resolve abrir neste feriado; depois volta a fechar
        $this->actingAs($this->balcao)->delete($this->p('/agenda/fechar'), ['date' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->assertNull(Agenda::day(Carbon::parse('2026-12-25'))['closed']);
        $this->assertNull(Agenda::check(Carbon::parse('2026-12-25 09:00'), 'orcamento'));
        $this->actingAs($this->balcao)->delete($this->p('/agenda/fechar'), ['date' => '2026-12-25'])->assertSessionHasNoErrors();
        $this->assertSame('tudo', Agenda::day(Carbon::parse('2026-12-25'))['closed']);
    }

    public function test_fechar_dia_para_servicos_e_reabrir(): void
    {
        $this->actingAs($this->balcao)->post($this->p('/agenda/fechar'), ['date' => $this->quarta, 'scope' => 'servico'])->assertSessionHasNoErrors();
        $this->assertSame('Este dia está fechado para serviços.', Agenda::check(Carbon::parse("{$this->quarta} 08:00"), 'servico'));
        $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} 08:00"), 'orcamento'));
        $this->assertSame('fechado', collect(Agenda::siteDays('servico'))->firstWhere('date', $this->quarta)['status']);

        $this->actingAs($this->balcao)->post($this->p('/agenda/fechar'), ['date' => $this->quarta, 'scope' => 'tudo', 'reason' => 'Feriado'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('não atende', Agenda::check(Carbon::parse("{$this->quarta} 08:00"), 'orcamento'));

        $this->actingAs($this->balcao)->delete($this->p('/agenda/fechar'), ['date' => $this->quarta])->assertSessionHasNoErrors();
        $this->assertNull(Agenda::check(Carbon::parse("{$this->quarta} 08:00"), 'servico'));

        // mecânico vê a agenda, mas não fecha dia
        $this->actingAs($this->mecanico)->post($this->p('/agenda/fechar'), ['date' => $this->quarta, 'scope' => 'tudo'])->assertForbidden();
    }

    public function test_tela_da_agenda_e_o_mecanico_sem_dados_do_cliente(): void
    {
        $os = $this->agendado("{$this->quarta} 09:00", 'servico');

        $this->actingAs($this->balcao)->get($this->p("/agenda?dia={$this->quarta}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('agenda/index')
                ->where('day.date', $this->quarta)
                ->where('day.service.used', 1)
                ->where('day.service.cap', 3)
                ->where('orders.0.id', $os->id)
                ->where('orders.0.booking_kind', 'servico')
                ->where('rules', null) // regras: só o sócio
                ->has('days', 31));

        $this->actingAs($this->mecanico)->get($this->p("/agenda?dia={$this->quarta}"))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('orders.0.id', $os->id)->missing('orders.0.client.phone'));

        $this->actingAs($this->socio)->get($this->p('/agenda?mes=2027-01'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('month', '2027-01')->where('rules.service_per_day', 3));
    }

    public function test_balcao_agenda_remarca_e_encaixa(): void
    {
        $this->agendado("{$this->quarta} 10:00", 'orcamento');
        $base = ['name' => 'Fulano Balcão', 'phone' => '(11) 97777-6666', 'complaint' => 'Luz do motor acesa', 'service_type' => 'defeito'];

        // horário ocupado: sem encaixe não grava
        $this->actingAs($this->balcao)->post($this->p('/os'), [...$base, 'scheduled_at' => "{$this->quarta}T10:00", 'booking_kind' => 'orcamento'])
            ->assertSessionHasErrors('scheduled_at');
        // com encaixe grava e anota no histórico
        $this->actingAs($this->balcao)->post($this->p('/os'), [...$base, 'scheduled_at' => "{$this->quarta}T10:00", 'booking_kind' => 'orcamento', 'encaixe' => true])
            ->assertSessionHasNoErrors();
        $os = ServiceOrder::latest('id')->first();
        $this->assertTrue($os->events()->where('note', 'like', 'Encaixe na agenda%')->exists());

        // remarcar para um horário livre
        $this->actingAs($this->balcao)->patch($this->p("/os/{$os->id}/agendamento"), ['scheduled_at' => "{$this->quarta}T14:00", 'booking_kind' => 'orcamento'])
            ->assertSessionHasNoErrors();
        $this->assertSame("{$this->quarta} 14:00", $os->fresh()->scheduled_at->format('Y-m-d H:i'));
        $this->assertTrue($os->events()->where('note', 'like', 'Agendamento remarcado para%')->exists());
        // remarcar no mesmo horário em que já está não conta ela mesma como ocupando
        $this->actingAs($this->balcao)->patch($this->p("/os/{$os->id}/agendamento"), ['scheduled_at' => "{$this->quarta}T14:00", 'booking_kind' => 'orcamento'])
            ->assertSessionHasNoErrors();
        // para um sábado, só como encaixe
        $this->actingAs($this->balcao)->patch($this->p("/os/{$os->id}/agendamento"), ['scheduled_at' => '2026-12-05T09:00', 'booking_kind' => 'orcamento'])
            ->assertSessionHasErrors('scheduled_at');

        // horários do dia para o seletor do balcão (mostra os cheios para encaixe)
        $this->actingAs($this->balcao)->getJson($this->p("/agenda/horarios?data={$this->quarta}&tipo=orcamento"))->assertOk()
            ->assertJsonPath('slots.4.time', '10:00')
            ->assertJsonPath('slots.4.free', 0);
    }

    public function test_bot_consulta_horarios_e_recebe_sugestoes_quando_cheio(): void
    {
        config(['oficina.bot_token' => 'tk-bot']);
        $h = ['Authorization' => 'Bearer tk-bot'];
        foreach (['08:00', '08:30', '09:00'] as $t) {
            $this->agendado("{$this->quarta} {$t}", 'servico');
        }

        $this->getJson('/api/bot/horarios?data=02/12/2026&agendamento=serviço', $h)->assertOk()
            ->assertJson(['ok' => true, 'agendamento' => 'servico', 'livres' => []])
            ->assertJsonPath('sugestoes.0', '03/12/2026 08:00');
        $this->getJson('/api/bot/horarios?data=02/12/2026&agendamento=orçamento', $h)->assertOk()
            ->assertJsonPath('livres.0', '08:00');

        $before = ServiceOrder::count();
        $this->postJson('/api/bot/agendamento', [
            'nome' => 'Bot Cliente', 'telefone' => '(14) 99111-2233', 'tipo' => 'revisão', 'descricao' => 'Revisão dos 40 mil', 'data_hora' => '02/12/2026 09:30',
        ], $h)->assertStatus(409)->assertJson(['ok' => false])->assertJsonPath('sugestoes.0', '03/12/2026 08:00');
        $this->assertSame($before, ServiceOrder::count());

        $this->postJson('/api/bot/agendamento', [
            'nome' => 'Bot Cliente', 'telefone' => '(14) 99111-2233', 'tipo' => 'revisão', 'descricao' => 'Revisão dos 40 mil', 'data_hora' => '03/12/2026 08:00',
        ], $h)->assertCreated()->assertJson(['ok' => true, 'agendado_para' => '03/12/2026 08:00']);
        $this->assertSame('servico', ServiceOrder::latest('id')->first()->booking_kind);
    }

    public function test_so_o_socio_muda_as_regras(): void
    {
        $regras = [...Agenda::DEFAULTS, 'service_per_day' => 4, 'days' => [1, 2, 3, 4, 5, 6]];
        $this->actingAs($this->balcao)->put($this->p('/agenda/regras'), $regras)->assertForbidden();
        $this->actingAs($this->socio)->put($this->p('/agenda/regras'), $regras)->assertSessionHasNoErrors();
        $this->assertSame(4, Agenda::rules()['service_per_day']);
        $this->assertNull(Agenda::day(Carbon::parse('2026-12-05'))['closed'], 'sábado aberto pela regra nova');

        $this->actingAs($this->socio)->put($this->p('/agenda/regras'), [...$regras, 'quote_end' => '07:00'])->assertSessionHasErrors('quote_end');
    }

    public function test_balcao_abre_os_de_diagnostico_ja_com_a_taxa(): void
    {
        // "O que o cliente precisa?" = Diagnóstico: a OS do balcão nasce com o item, como a do site
        $this->actingAs($this->balcao)->post($this->p('/os'), [
            'name' => 'Cliente Diag', 'phone' => '(11) 96666-5555', 'complaint' => 'Falhando em marcha lenta',
            'service_type' => 'defeito', 'booking_kind' => 'diagnostico', 'scheduled_at' => "{$this->quarta}T09:00",
        ])->assertSessionHasNoErrors();
        $os = ServiceOrder::latest('id')->firstOrFail();
        $this->assertSame('diagnostico', $os->booking_kind);
        $this->assertSame('Taxa de diagnóstico', $os->items()->firstOrFail()->description);

        // orçamento não traz taxa
        $this->actingAs($this->balcao)->post($this->p('/os'), [
            'name' => 'Cliente Orç', 'phone' => '(11) 96666-4444', 'complaint' => 'Trocar pastilhas',
            'service_type' => 'defeito', 'booking_kind' => 'orcamento', 'scheduled_at' => "{$this->quarta}T10:00",
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, ServiceOrder::latest('id')->firstOrFail()->items()->count());
    }

    public function test_volta_do_carro_ocupa_vaga_de_servico(): void
    {
        // o cliente veio para o orçamento ontem, aprovou e levou o carro
        $os = $this->agendado('2026-11-30 09:00', 'orcamento', OsStatus::Pagamento);

        // antes da aprovação não dá para marcar a volta
        $antes = $this->agendado('2026-11-30 10:00', 'orcamento', OsStatus::Orcamento);
        $this->actingAs($this->balcao)->put($this->p("/os/{$antes->id}/volta"), ['scheduled_at' => "{$this->quarta}T08:00"])
            ->assertSessionHasErrors('scheduled_at');
        // o mecânico não marca
        $this->actingAs($this->mecanico)->put($this->p("/os/{$os->id}/volta"), ['scheduled_at' => "{$this->quarta}T08:00"])->assertForbidden();

        // o balcão marca a volta: ocupa uma vaga de serviço do dia e fica no histórico
        $this->actingAs($this->balcao)->put($this->p("/os/{$os->id}/volta"), ['scheduled_at' => "{$this->quarta}T08:00"])
            ->assertSessionHasNoErrors();
        $this->assertSame("{$this->quarta} 08:00", $os->fresh()->return_at->format('Y-m-d H:i'));
        $this->assertTrue($os->events()->where('note', "Volta do carro agendada para 02/12/2026 às 08:00")->exists());
        $dia = Agenda::day(Carbon::parse($this->quarta));
        $this->assertSame(1, $dia['service']['used']);
        $this->assertSame(0, $dia['quote']['used']);

        // aparece na agenda do dia como volta, no horário da volta
        $this->actingAs($this->balcao)->get($this->p("/agenda?dia={$this->quarta}"))
            ->assertInertia(fn (Assert $page) => $page->where('orders.0.id', $os->id)->where('orders.0.volta', true)
                ->where('orders.0.agenda_at', Carbon::parse("{$this->quarta} 08:00")->toIso8601String()));

        // remarcar a própria volta no mesmo dia não conta ela mesma
        $this->actingAs($this->balcao)->put($this->p("/os/{$os->id}/volta"), ['scheduled_at' => "{$this->quarta}T08:00"])
            ->assertSessionHasNoErrors();
        $this->assertTrue($os->events()->where('note', 'like', 'Volta do carro remarcada para%')->exists());

        // dia com as vagas de serviço cheias: só como encaixe
        $this->agendado("{$this->quarta} 08:30", 'servico');
        $this->agendado("{$this->quarta} 09:00", 'servico');
        $outra = $this->agendado('2026-11-30 11:00', 'diagnostico', OsStatus::Execucao);
        $this->actingAs($this->balcao)->put($this->p("/os/{$outra->id}/volta"), ['scheduled_at' => "{$this->quarta}T09:30"])
            ->assertSessionHasErrors('scheduled_at');
        $this->actingAs($this->balcao)->put($this->p("/os/{$outra->id}/volta"), ['scheduled_at' => "{$this->quarta}T09:30", 'encaixe' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue($outra->events()->where('note', 'like', 'Volta do carro agendada para%encaixe%')->exists());

        // no dia da volta, o carro aparece nos "Agendados para hoje"
        $this->travelTo(Carbon::parse("{$this->quarta} 07:30"));
        $this->actingAs($this->balcao)->get($this->p('/os'))
            ->assertInertia(fn (Assert $page) => $page->where('today', fn ($today) => collect($today)->contains(fn ($r) => $r['id'] === $os->id && $r['volta'] === true)));

        // desmarcar libera a vaga
        $this->actingAs($this->balcao)->delete($this->p("/os/{$os->id}/volta"))->assertSessionHasNoErrors();
        $this->assertNull($os->fresh()->return_at);
        $this->assertTrue($os->events()->where('note', 'Volta do carro desmarcada')->exists());
        $this->assertSame(3, Agenda::day(Carbon::parse($this->quarta))['service']['used']);
    }
}
