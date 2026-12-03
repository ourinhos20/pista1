<?php

namespace App\Support;

use App\Enums\OsStatus;
use App\Models\AgendaBlock;
use App\Models\ServiceOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Agenda de horários da oficina.
 *
 * Dois tipos de agendamento:
 *  - orçamento: o carro vem, o mecânico avalia e sai o orçamento (horário curto; cabem vários no dia);
 *  - serviço: o carro fica na oficina (revisão, conserto combinado); ocupa uma vaga de serviço do dia.
 *
 * O sócio ajusta as regras pela tela (Agenda › Regras da agenda) e fecha dias (feriado, folga,
 * dia sem vaga de serviço). O site e o bot só oferecem horários livres; o balcão pode encaixar.
 */
class Agenda
{
    /** diagnóstico (cobrado) tem horários próprios de 1 hora, separados das vagas de serviço e dos orçamentos */
    public const KINDS = ['orcamento' => 'Orçamento', 'diagnostico' => 'Diagnóstico', 'servico' => 'Serviço'];

    public const SCOPES = ['tudo' => 'Dia fechado', 'servico' => 'Fechado para serviços', 'orcamento' => 'Fechado para orçamentos'];

    public const WEEKDAYS = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];

    /** Regras de fábrica (decididas pelo dono: sábado e domingo fechados; orçamentos das 8h às 17h). */
    public const DEFAULTS = [
        'days' => [1, 2, 3, 4, 5],
        'lunch_start' => '12:00',
        'lunch_end' => '13:00',
        'quote_start' => '08:00',
        'quote_end' => '17:00',
        'quote_minutes' => 30,
        'quote_parallel' => 1,
        'service_per_day' => 3,
        'service_start' => '08:00',
        'service_end' => '10:00',
        'site_min_days' => 1,
        'site_max_days' => 30,
        // diagnóstico (decidido pelo dono): valor fixo de R$ 180,00; o sócio pode trocar para cobrança por hora
        'diag_price' => 180,
        'diag_mode' => 'fixo', // fixo | hora
        // diagnóstico em até 1 hora (decidido pelo dono): de hora em hora, das 8h às 17h, 1 por vez
        'diag_start' => '08:00',
        'diag_end' => '17:00',
        'diag_minutes' => 60,
        'diag_parallel' => 1,
    ];

    /** Intervalo entre os horários de chegada dos carros de serviço. */
    private const SERVICE_STEP = 30;

    public static function rules(): array
    {
        $saved = Settings::get('agenda', []);

        return array_merge(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }

    /** Tipo de agendamento sugerido pelo tipo de serviço: revisão/preventiva = serviço; o resto = orçamento. */
    public static function kindFor(?string $serviceType): string
    {
        return in_array($serviceType, ['revisao', 'preventiva'], true) ? 'servico' : 'orcamento';
    }

    public static function kindOf(ServiceOrder $os): string
    {
        return array_key_exists((string) $os->booking_kind, self::KINDS) ? $os->booking_kind : self::kindFor($os->service_type);
    }

    /** Texto do preço do diagnóstico para o cliente ("R$ 80,00 por hora"), ou null se não houver valor. */
    public static function diagLabel(?array $r = null): ?string
    {
        $r ??= self::rules();
        if ((float) $r['diag_price'] <= 0) {
            return null;
        }

        return 'R$ '.number_format((float) $r['diag_price'], 2, ',', '.').($r['diag_mode'] === 'hora' ? ' por hora' : '');
    }

    /** Que tipo de horário o agendamento ocupa na agenda (cada tipo tem os seus). */
    public static function slot(string $kind): string
    {
        return in_array($kind, ['orcamento', 'diagnostico'], true) ? $kind : 'servico';
    }

    private static function min(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);

        return $h * 60 + $m;
    }

    private static function hhmm(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** O horário [início, início + duração) bate no almoço? */
    private static function inLunch(int $start, int $length, array $r): bool
    {
        $ls = self::min($r['lunch_start']);
        $le = self::min($r['lunch_end']);

        return $le > $ls && $start < $le && $start + $length > $ls;
    }

    /** Horários de orçamento: do início até o fim (o último termina no horário final), fora do almoço. */
    public static function quoteTimes(?array $r = null): array
    {
        $r ??= self::rules();
        $step = max(10, (int) $r['quote_minutes']);
        $out = [];
        for ($t = self::min($r['quote_start']); $t + $step <= self::min($r['quote_end']); $t += $step) {
            if (! self::inLunch($t, $step, $r)) {
                $out[] = self::hhmm($t);
            }
        }

        return $out;
    }

    /** Horários de diagnóstico (1 hora cada; o último termina no horário final), fora do almoço. */
    public static function diagTimes(?array $r = null): array
    {
        $r ??= self::rules();
        $step = max(15, (int) $r['diag_minutes']);
        $out = [];
        for ($t = self::min($r['diag_start']); $t + $step <= self::min($r['diag_end']); $t += $step) {
            if (! self::inLunch($t, $step, $r)) {
                $out[] = self::hhmm($t);
            }
        }

        return $out;
    }

    /** Horários de chegada dos carros de serviço (o último horário também vale), fora do almoço. */
    public static function serviceTimes(?array $r = null): array
    {
        $r ??= self::rules();
        $out = [];
        for ($t = self::min($r['service_start']); $t <= self::min($r['service_end']); $t += self::SERVICE_STEP) {
            if (! self::inLunch($t, 1, $r)) {
                $out[] = self::hhmm($t);
            }
        }

        return $out;
    }

    /**
     * Situação de cada dia do período (vagas usadas, dia fechado e horários).
     *
     * @return array<string, array<string, mixed>> chave = 'Y-m-d'
     */
    public static function range(Carbon $from, Carbon $to, ?int $ignoreOs = null): array
    {
        $r = self::rules();
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $orders = ServiceOrder::query()
            ->whereBetween('scheduled_at', [$from, $to])
            ->where('status', '!=', OsStatus::Cancelada)
            ->when($ignoreOs, fn ($q) => $q->where('id', '!=', $ignoreOs))
            ->get(['id', 'scheduled_at', 'booking_kind', 'service_type'])
            ->groupBy(fn ($os) => $os->scheduled_at->toDateString());

        $blocks = AgendaBlock::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->get()
            ->keyBy(fn ($b) => substr((string) $b->date, 0, 10));

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $key = $d->toDateString();
            $days[$key] = self::buildDay($d->copy(), $r, $orders->get($key, collect()), $blocks->get($key));
        }

        return $days;
    }

    public static function day(Carbon $date, ?int $ignoreOs = null): array
    {
        return self::range($date, $date, $ignoreOs)[$date->toDateString()];
    }

    private static function buildDay(Carbon $d, array $r, $orders, ?AgendaBlock $block): array
    {
        $weekday = $d->isoWeekday();
        $closedWeekday = ! in_array($weekday, array_map('intval', (array) $r['days']), true);
        $scope = $closedWeekday ? 'tudo' : $block?->scope;
        $reason = $closedWeekday ? self::WEEKDAYS[$weekday] : $block?->reason;

        $quoteTimes = self::quoteTimes($r);
        $serviceTimes = self::serviceTimes($r);
        $diagTimes = self::diagTimes($r);
        $diagStep = max(15, (int) $r['diag_minutes']);
        $diagCap = max(1, (int) $r['diag_parallel']);
        $diagClosed = $scope === 'tudo';
        $quoteStep = max(10, (int) $r['quote_minutes']);
        $quoteCap = max(1, (int) $r['quote_parallel']);
        $serviceDayCap = max(0, (int) $r['service_per_day']);
        $serviceSlotCap = $serviceTimes ? max(1, (int) ceil($serviceDayCap / count($serviceTimes))) : 0;

        $quoteClosed = in_array($scope, ['tudo', 'orcamento'], true);
        $serviceClosed = in_array($scope, ['tudo', 'servico'], true);

        // conta cada agendamento no horário em que ele cai
        $used = ['orcamento' => [], 'servico' => [], 'diagnostico' => []];
        $count = ['orcamento' => 0, 'servico' => 0, 'diagnostico' => 0];
        foreach ($orders as $os) {
            $kind = self::slot(self::kindOf($os));
            $count[$kind]++;
            $m = self::min($os->scheduled_at->format('H:i'));
            [$times, $len] = match ($kind) {
                'servico' => [$serviceTimes, self::SERVICE_STEP],
                'diagnostico' => [$diagTimes, $diagStep],
                default => [$quoteTimes, $quoteStep],
            };
            foreach ($times as $t) {
                if ($m >= self::min($t) && $m < self::min($t) + $len) {
                    $used[$kind][$t] = ($used[$kind][$t] ?? 0) + 1;
                    break;
                }
            }
        }

        $serviceLeft = $serviceClosed ? 0 : max(0, $serviceDayCap - $count['servico']);
        $slots = [];
        foreach ($quoteTimes as $t) {
            $u = $used['orcamento'][$t] ?? 0;
            $slots[] = ['time' => $t, 'kind' => 'orcamento', 'used' => $u, 'free' => $quoteClosed ? 0 : max(0, $quoteCap - $u)];
        }
        foreach ($serviceTimes as $t) {
            $u = $used['servico'][$t] ?? 0;
            $slots[] = ['time' => $t, 'kind' => 'servico', 'used' => $u, 'free' => min($serviceLeft, max(0, $serviceSlotCap - $u))];
        }
        foreach ($diagTimes as $t) {
            $u = $used['diagnostico'][$t] ?? 0;
            $slots[] = ['time' => $t, 'kind' => 'diagnostico', 'used' => $u, 'free' => $diagClosed ? 0 : max(0, $diagCap - $u)];
        }
        usort($slots, fn ($a, $b) => [$a['time'], $a['kind']] <=> [$b['time'], $b['kind']]);

        return [
            'date' => $d->toDateString(),
            'weekday' => $weekday,
            'closed' => $scope,
            'reason' => $reason,
            'blocked' => (bool) $block,
            'service' => ['used' => $count['servico'], 'cap' => $serviceClosed ? 0 : $serviceDayCap, 'closed' => $serviceClosed],
            'quote' => ['used' => $count['orcamento'], 'cap' => $quoteClosed ? 0 : count($quoteTimes) * $quoteCap, 'closed' => $quoteClosed],
            'diag' => ['used' => $count['diagnostico'], 'cap' => $diagClosed ? 0 : count($diagTimes) * $diagCap, 'closed' => $diagClosed],
            'slots' => $slots,
        ];
    }

    /**
     * Confere se dá para agendar neste horário. Devolve o motivo quando não dá (null = livre).
     * $site = regras do cliente (site e bot): antecedência mínima e máxima.
     */
    public static function check(Carbon $at, string $kind, ?int $ignoreOs = null, bool $site = false): ?string
    {
        $r = self::rules();
        $kind = self::slot($kind);
        if ($at->lt(now())) {
            return 'Esse horário já passou.';
        }
        if ($site) {
            $first = today()->addDays((int) $r['site_min_days']);
            $last = today()->addDays((int) $r['site_max_days']);
            if ($at->lt($first)) {
                return 'Pelo site, os agendamentos são a partir de '.$first->format('d/m').'.';
            }
            if ($at->gt($last->copy()->endOfDay())) {
                return 'Pelo site, dá para agendar até '.$last->format('d/m').'.';
            }
        }

        $day = self::day($at, $ignoreOs);
        if ($day['closed'] === 'tudo') {
            return 'A oficina não atende neste dia'.($day['reason'] ? ' ('.mb_strtolower($day['reason']).')' : '').'.';
        }
        if ($kind === 'servico' && $day['service']['closed']) {
            return 'Este dia está fechado para serviços.';
        }
        if ($kind === 'orcamento' && $day['quote']['closed']) {
            return 'Este dia está fechado para orçamentos.';
        }
        if ($kind === 'servico' && $day['service']['used'] >= $day['service']['cap']) {
            return 'As vagas de serviço deste dia já acabaram.';
        }

        $slot = collect($day['slots'])->first(fn ($s) => $s['kind'] === $kind && $s['time'] === $at->format('H:i'));
        if (! $slot) {
            return match ($kind) {
                'servico' => "Os carros de serviço chegam entre {$r['service_start']} e {$r['service_end']}.",
                'diagnostico' => "Os diagnósticos são das {$r['diag_start']} às {$r['diag_end']}, a cada {$r['diag_minutes']} minutos.",
                default => "Os orçamentos são das {$r['quote_start']} às {$r['quote_end']}, a cada {$r['quote_minutes']} minutos.",
            };
        }

        return $slot['free'] > 0 ? null : 'Esse horário já está ocupado.';
    }

    /** Horários livres de um dia (para o site, o bot e o balcão). */
    public static function freeTimes(array $day, string $kind): array
    {
        if ($day['closed'] === 'tudo') {
            return [];
        }
        $kind = self::slot($kind);

        return collect($day['slots'])
            ->filter(fn ($s) => $s['kind'] === $kind && $s['free'] > 0)
            ->filter(fn ($s) => Carbon::parse($day['date'].' '.$s['time'])->gt(now()))
            ->pluck('time')->values()->all();
    }

    /**
     * Dias que o cliente pode escolher pelo site (a partir da antecedência mínima até a máxima).
     * Dias em que a oficina não abre ficam de fora; dia fechado ou cheio aparece sem horários.
     */
    public static function siteDays(string $kind): array
    {
        $r = self::rules();
        $from = today()->addDays((int) $r['site_min_days']);
        $to = today()->addDays((int) $r['site_max_days']);
        $out = [];
        foreach (self::range($from, $to) as $day) {
            if (! in_array($day['weekday'], array_map('intval', (array) $r['days']), true)) {
                continue;
            }
            $times = self::freeTimes($day, $kind);
            $closed = $day['closed'] === 'tudo' || match (self::slot($kind)) {
                'servico' => $day['service']['closed'],
                'orcamento' => $day['quote']['closed'],
                default => false,
            };
            $out[] = ['date' => $day['date'], 'times' => $times, 'status' => $closed ? 'fechado' : ($times ? 'livre' : 'lotado')];
        }

        return $out;
    }

    /** Próximos horários livres a partir de um momento (o bot oferece quando o pedido não cabe). */
    public static function suggestions(string $kind, Carbon $from, int $n = 3): array
    {
        $r = self::rules();
        $start = $from->copy()->max(today()->addDays((int) $r['site_min_days']));
        $end = today()->addDays((int) $r['site_max_days']);
        $out = [];
        if ($start->gt($end)) {
            return $out;
        }
        foreach (self::range($start, $end) as $day) {
            foreach (self::freeTimes($day, $kind) as $t) {
                $at = Carbon::parse("{$day['date']} {$t}");
                if ($at->gte($from)) {
                    $out[] = $at;
                }
                if (count($out) >= $n) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /** Reserva sem atropelo: dois pedidos ao mesmo tempo não pegam a mesma última vaga. */
    public static function reserve(callable $fn): mixed
    {
        return Cache::lock('agenda-reserva', 15)->block(10, $fn);
    }
}
