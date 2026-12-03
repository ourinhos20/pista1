<?php

namespace App\Http\Controllers;

use App\Models\ServiceOrder;
use App\Support\Agenda;
use App\Support\OsIntake;
use App\Support\Plate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Entrada do bot de WhatsApp (qualquer plataforma que faça uma "requisição HTTP":
 * Botconversa, Typebot, ManyChat, n8n, Z-API...).
 *
 * GET  /api/bot/horarios?data=03/12/2026&agendamento=orcamento|servico
 *      -> horários livres do dia (e os próximos livres, se o dia estiver cheio)
 * POST /api/bot/agendamento
 * Cabeçalho:  Authorization: Bearer <BOT_TOKEN do .env>
 * Corpo JSON: nome, telefone, carro, ano, placa, tipo (defeito|revisao|preventiva|outro), descricao, data_hora,
 *             agendamento (orcamento|servico; sem ele, revisão/preventiva = serviço e o resto = orçamento)
 * Horário cheio ou fora da agenda: responde 409 com "sugestoes" (próximos horários livres).
 * Só funciona se BOT_TOKEN estiver configurado.
 */
class BotController extends Controller
{
    /** Confere o token do bot. Devolve a resposta de erro, ou null se está tudo certo. */
    private function denied(Request $request): ?JsonResponse
    {
        $token = (string) config('oficina.bot_token');
        abort_if($token === '', 404);

        $sent = (string) ($request->bearerToken() ?? $request->header('X-Bot-Token'));

        return hash_equals($token, $sent) ? null : response()->json(['ok' => false, 'erro' => 'Token inválido.'], 401);
    }

    private function kind(?string $agendamento, ?string $tipo): string
    {
        // aceita "Serviço", "servico", "orçamento", "Orcamento"...
        $a = strtolower(Str::ascii(trim((string) $agendamento)));

        return match (true) {
            str_starts_with($a, 'serv') => 'servico',
            str_starts_with($a, 'orc') => 'orcamento',
            str_starts_with($a, 'diag') => 'diagnostico',
            default => Agenda::kindFor($tipo),
        };
    }

    /** Horários livres de um dia, para o bot oferecer ao cliente. */
    public function horarios(Request $request): JsonResponse
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }
        $day = $this->parseDate((string) $request->query('data', ''))?->startOfDay();
        if (! $day) {
            return response()->json(['ok' => false, 'erro' => 'Informe a data (ex.: 03/12/2026).'], 422);
        }
        $kind = $this->kind($request->query('agendamento'), null);
        $rules = Agenda::rules();
        $inWindow = $day->gte(today()->addDays((int) $rules['site_min_days'])) && $day->lte(today()->addDays((int) $rules['site_max_days']));
        $livres = $inWindow ? Agenda::freeTimes(Agenda::day($day), $kind) : [];

        return response()->json([
            'ok' => true,
            'data' => $day->format('d/m/Y'),
            'agendamento' => $kind,
            'livres' => $livres,
            'sugestoes' => $livres ? [] : array_map(fn ($d) => $d->format('d/m/Y H:i'), Agenda::suggestions($kind, $day)),
        ]);
    }

    public function agendamento(Request $request): JsonResponse
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $tipos = array_keys(ServiceOrder::SERVICE_TYPES);
        $v = Validator::make($request->all(), [
            'nome' => ['required', 'string', 'max:120'],
            'telefone' => ['required', 'string', 'max:20'],
            'carro' => ['nullable', 'string', 'max:120'],
            'ano' => ['nullable', 'string', 'max:9'],
            'placa' => ['nullable', 'string', 'max:10'],
            'tipo' => ['nullable', 'string', 'max:30'],
            'descricao' => ['required', 'string', 'max:3000'],
            'data_hora' => ['nullable', 'string', 'max:40'],
            'agendamento' => ['nullable', 'string', 'max:20'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => $v->errors()->first()], 422);
        }
        $d = $v->validated();

        $phone = Plate::digits($d['telefone']);
        if (! $phone || strlen($phone) < 10) {
            return response()->json(['ok' => false, 'erro' => 'Telefone precisa ter DDD.'], 422);
        }

        // aceita "revisão", "Revisao", "preventiva"... e cai em "outro" se não reconhecer
        $tipo = Plate::normalize($d['tipo'] ?? '');
        $tipo = collect($tipos)->first(fn ($t) => str_starts_with(strtolower($tipo), substr($t, 0, 5))) ?? (! empty($d['tipo']) ? 'outro' : null);

        $kind = $this->kind($d['agendamento'] ?? null, $tipo);
        $at = $this->parseDate($d['data_hora'] ?? null);

        // horário pedido precisa caber na agenda; senão o bot recebe as próximas opções livres
        $os = Agenda::reserve(function () use ($d, $phone, $tipo, $kind, $at) {
            if ($at && ($problem = Agenda::check($at, $kind, null, true))) {
                return $problem;
            }

            return OsIntake::create([
                'name' => $d['nome'],
                'phone' => $phone,
                'plate' => $d['placa'] ?? null,
                'vehicle_model' => $d['carro'] ?? null,
                'vehicle_year' => $d['ano'] ?? null,
                'service_type' => $tipo,
                'booking_kind' => $kind,
                'complaint' => $d['descricao'],
                'scheduled_at' => $at,
            ], 'bot');
        });
        if (is_string($os)) {
            return response()->json([
                'ok' => false,
                'erro' => $os,
                'sugestoes' => array_map(fn ($x) => $x->format('d/m/Y H:i'), Agenda::suggestions($kind, $at)),
            ], 409);
        }

        return response()->json([
            'ok' => true,
            'os' => $os->number(),
            'agendado_para' => $os->scheduled_at?->format('d/m/Y H:i'),
            'mensagem' => 'Agendamento registrado'.($os->scheduled_at ? ' para '.$os->scheduled_at->format('d/m \à\s H:i') : '').'. Te esperamos na Pista 1!',
        ], 201);
    }

    /** Aceita "2026-12-01 14:00", "01/12/2026 14:00" ou ISO. */
    private function parseDate(?string $v): ?Carbon
    {
        if (! $v) {
            return null;
        }
        foreach (['d/m/Y H:i', 'd/m/Y H\hi', 'd/m/Y', 'Y-m-d H:i', 'Y-m-d\TH:i'] as $f) {
            try {
                $d = Carbon::createFromFormat($f, trim($v));
                if ($d !== false) {
                    return $d;
                }
            } catch (\Throwable) {
            }
        }

        return rescue(fn () => Carbon::parse($v), null, false);
    }
}
