<?php

namespace App\Http\Controllers;

use App\Enums\OsStatus;
use App\Models\AgendaBlock;
use App\Models\ServiceOrder;
use App\Support\Agenda;
use App\Support\OsPresenter;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda de horários: calendário do mês com as vagas de serviço e de orçamento de cada dia
 * e a lista de horários do dia escolhido. Todos veem (o mecânico sem dados do cliente);
 * balcão e sócio fecham/reabrem dias; só o sócio muda as regras.
 */
class AgendaController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $day = rescue(fn () => Carbon::createFromFormat('Y-m-d', (string) $request->query('dia'))->startOfDay(), null, false) ?? today();
        $month = rescue(fn () => Carbon::createFromFormat('Y-m-d', $request->query('mes').'-01')->startOfDay(), null, false) ?? $day->copy()->startOfMonth();
        if (! $request->query('dia') && ! $month->isSameMonth(today())) {
            $day = $month->copy();
        }

        $days = Agenda::range($month->copy()->startOfMonth(), $month->copy()->endOfMonth());
        $detail = Agenda::day($day);

        // agendados do dia e carros que voltam neste dia para o serviço
        $orders = ServiceOrder::with(['client', 'vehicle', 'mechanic'])
            ->where(fn ($q) => $q->whereDate('scheduled_at', $day)->orWhereDate('return_at', $day))
            ->where('status', '!=', OsStatus::Cancelada)
            ->get()
            ->flatMap(fn ($os) => array_filter([
                $os->scheduled_at?->isSameDay($day) ? OsPresenter::agendaCard($os, $user, false) : null,
                $os->return_at?->isSameDay($day) ? OsPresenter::agendaCard($os, $user, true) : null,
            ]))
            ->sortBy('agenda_at')->values();

        return Inertia::render('agenda/index', [
            'month' => $month->format('Y-m'),
            'days' => array_values(array_map(fn ($d) => array_diff_key($d, ['slots' => 1]), $days)),
            'day' => $detail,
            'orders' => $orders,
            'rules' => $user->isMaster() ? Agenda::rules() : null,
            'lunch' => [Agenda::rules()['lunch_start'], Agenda::rules()['lunch_end']],
            'quoteTimes' => Agenda::quoteTimes(),
            'serviceTimes' => Agenda::serviceTimes(),
        ]);
    }

    /** Horários de um dia para o balcão escolher (Nova OS e Remarcar); mostra também os cheios, para encaixe. */
    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'data' => ['required', 'date_format:Y-m-d'],
            'tipo' => ['required', Rule::in(array_keys(Agenda::KINDS))],
            'ignorar' => ['nullable', 'integer'],
        ]);
        $day = Agenda::day(Carbon::parse($data['data']), $data['ignorar'] ?? null);
        $now = now();

        return response()->json([
            'date' => $day['date'],
            'closed' => $day['closed'],
            'reason' => $day['reason'],
            'service' => $day['service'],
            'quote' => $day['quote'],
            'diag' => $day['diag'],
            'slots' => collect($day['slots'])->where('kind', Agenda::slot($data['tipo']))->map(fn ($s) => [
                'time' => $s['time'],
                'free' => $s['free'],
                'past' => Carbon::parse($day['date'].' '.$s['time'])->lt($now),
            ])->values(),
        ]);
    }

    /** Fecha o dia (todo, só para serviços ou só para orçamentos). */
    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'scope' => ['required', Rule::in(array_keys(Agenda::SCOPES))],
            'reason' => ['nullable', 'string', 'max:120'],
        ]);
        AgendaBlock::updateOrCreate(['date' => $data['date']], [
            'scope' => $data['scope'],
            'reason' => $data['reason'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', Agenda::SCOPES[$data['scope']].': '.Carbon::parse($data['date'])->format('d/m').'.');
    }

    public function reopen(Request $request): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $day = Carbon::parse($data['date']);
        $removed = AgendaBlock::whereDate('date', $data['date'])->delete();
        // feriado sem marcação: abrir a oficina neste feriado
        if (! $removed && Agenda::holiday($day)) {
            AgendaBlock::create(['date' => $data['date'], 'scope' => 'aberto', 'reason' => 'Aberto no feriado', 'created_by' => $request->user()->id]);

            return back()->with('success', 'A oficina vai abrir em '.$day->format('d/m').' ('.Agenda::holiday($day).').');
        }

        return back()->with('success', 'Dia '.Carbon::parse($data['date'])->format('d/m').' reaberto na agenda.');
    }

    /** Regras da agenda (só sócio). */
    public function rules(Request $request): RedirectResponse
    {
        $time = ['required', 'date_format:H:i'];
        $d = $request->validate([
            'days' => ['array'],
            'days.*' => ['integer', 'between:1,7'],
            'lunch_start' => $time,
            'lunch_end' => $time,
            'quote_start' => $time,
            'quote_end' => $time,
            'quote_minutes' => ['required', 'integer', Rule::in([15, 20, 30, 40, 45, 60, 90, 120])],
            'quote_parallel' => ['required', 'integer', 'between:1,10'],
            'service_per_day' => ['required', 'integer', 'between:0,30'],
            'service_start' => $time,
            'service_end' => $time,
            'site_min_days' => ['required', 'integer', 'between:0,30'],
            'site_max_days' => ['required', 'integer', 'between:1,120'],
            'diag_price' => ['required', 'numeric', 'between:0,9999'],
            'diag_mode' => ['required', Rule::in(['hora', 'fixo'])],
            'diag_start' => $time,
            'diag_end' => $time,
            'diag_minutes' => ['required', 'integer', Rule::in([30, 45, 60, 90, 120, 180])],
            'diag_parallel' => ['required', 'integer', 'between:1,10'],
        ], [], [
            'quote_start' => 'início dos orçamentos', 'quote_end' => 'fim dos orçamentos',
            'service_start' => 'primeira chegada', 'service_end' => 'última chegada',
            'lunch_start' => 'início do almoço', 'lunch_end' => 'fim do almoço',
        ]);

        $fail = fn (string $field, string $msg) => throw ValidationException::withMessages([$field => $msg]);
        if ($d['quote_end'] <= $d['quote_start']) {
            $fail('quote_end', 'O fim dos orçamentos precisa ser depois do início.');
        }
        if ($d['diag_end'] <= $d['diag_start']) {
            $fail('diag_end', 'O fim dos diagnósticos precisa ser depois do início.');
        }
        if ($d['service_end'] < $d['service_start']) {
            $fail('service_end', 'A última chegada precisa ser depois da primeira.');
        }
        if ($d['lunch_end'] < $d['lunch_start']) {
            $fail('lunch_end', 'O fim do almoço precisa ser depois do início.');
        }
        if ($d['site_max_days'] < $d['site_min_days']) {
            $fail('site_max_days', 'O prazo máximo precisa ser maior que o mínimo.');
        }

        $d['days'] = array_values(array_unique(array_map('intval', $d['days'] ?? [])));
        sort($d['days']);
        Settings::put('agenda', $d);

        return back()->with('success', 'Regras da agenda salvas.');
    }
}
