<?php

namespace App\Http\Controllers;

use App\Enums\OsStatus;
use App\Models\ServiceOrder;
use App\Support\Agenda;
use App\Support\OsIntake;
use App\Support\Plate;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Agendamento pelo site: o cliente informa só o básico e a OS já nasce "Agendada".
 * (Antes ia para uma fila separada que o balcão precisava converter — gargalo removido.)
 */
class AgendarController extends Controller
{
    public function form(): View
    {
        return view('agendar', [
            'shop' => config('oficina'),
            'types' => ServiceOrder::SERVICE_TYPES,
            // marcas do catálogo FIPE (comuns primeiro) para o cliente escolher
            'brands' => DB::table('vehicle_catalog_brands')->orderBy('rank')->orderBy('name')->get(['name', 'rank']),
            // marca de tempo cifrada: formulário enviado rápido demais = robô
            'stamp' => Crypt::encryptString((string) now()->timestamp),
            // dias e horários livres (o cliente só escolhe o que cabe na agenda)
            'agenda' => ['orcamento' => Agenda::siteDays('orcamento'), 'diagnostico' => Agenda::siteDays('diagnostico'), 'servico' => Agenda::siteDays('servico')],
            'diagLabel' => Agenda::diagLabel(),
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        // armadilhas contra robôs: campo invisível preenchido ou envio em menos de 3 s
        $sent = (int) rescue(fn () => Crypt::decryptString((string) $request->input('_t')), 0, false);
        if ($request->filled('website') || $sent === 0 || now()->timestamp - $sent < 3) {
            return to_route('agendar.ok');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'plate' => ['nullable', 'string', 'max:10'],
            'brand' => ['nullable', 'string', 'max:60'],
            'vehicle' => ['nullable', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:30'],
            'year' => ['nullable', 'string', 'max:9'],
            'service_type' => ['nullable', Rule::in(array_keys(ServiceOrder::SERVICE_TYPES))],
            'complaint' => ['required', 'string', 'min:5', 'max:3000'],
            'booking_kind' => ['required', Rule::in(array_keys(Agenda::KINDS))],
            'preferred_at' => ['required', 'date'],
            'consent' => ['accepted'],
        ], [
            'complaint.required' => 'Conte o que está acontecendo ou qual serviço deseja.',
            'phone.min' => 'Informe o WhatsApp com DDD.',
            'booking_kind.required' => 'Escolha orçamento, diagnóstico ou serviço.',
            'preferred_at.required' => 'Escolha o dia e o horário.',
            'consent.accepted' => 'Precisamos da sua autorização para entrar em contato.',
        ], ['name' => 'nome', 'phone' => 'WhatsApp', 'complaint' => 'descrição']);

        // celular com DDD (11 dígitos começando com 9 depois do DDD); aceita com 55 na frente
        $digits = Plate::digits($data['phone']) ?? '';
        if (strlen($digits) === 13 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) !== 11 || $digits[2] !== '9') {
            throw ValidationException::withMessages(['phone' => 'Informe o celular (WhatsApp) com DDD, ex.: (11) 91234-5678.']);
        }

        // proteção contra trote: o mesmo celular só segura 1 horário em aberto
        $open = ServiceOrder::where('status', OsStatus::Aguardando)->where('scheduled_at', '>=', now())
            ->whereHas('client', fn ($c) => $c->where('phone', 'like', '%'.substr($digits, -8)))->orderBy('scheduled_at')->first();
        if ($open) {
            throw ValidationException::withMessages(['phone' => 'Este WhatsApp já tem um horário marcado para '.$open->scheduled_at->format('d/m \\à\\s H:i').'. Para mudar, fale com a gente no WhatsApp.']);
        }
        // e o mesmo aparelho/internet não marca vários horários no dia
        $key = 'agendar-dia:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['phone' => 'Muitos agendamentos feitos daqui hoje. Fale com a gente no WhatsApp.']);
        }

        $at = Carbon::parse($data['preferred_at']);
        $os = Agenda::reserve(function () use ($data, $digits, $at) {
            // confere de novo na hora de gravar: outra pessoa pode ter pegado o horário
            if ($problem = Agenda::check($at, $data['booking_kind'], null, true)) {
                throw ValidationException::withMessages(['preferred_at' => $problem.' Escolha outro horário.']);
            }

            $os = OsIntake::create([
                'name' => $data['name'],
                'phone' => $digits,
                'plate' => $data['plate'] ?? null,
                'vehicle_model' => $data['vehicle'] ?? null,
                'vehicle_year' => $data['year'] ?? null,
                'vehicle_brand' => $data['brand'] ?? null,
                'vehicle_color' => $data['color'] ?? null,
                // diagnóstico é para achar defeito
                // diagnóstico é defeito; nos outros o balcão define o tipo (sem tipo, o mecânico vê as duas fichas)
                'service_type' => $data['booking_kind'] === 'diagnostico' ? 'defeito' : ($data['service_type'] ?? null),
                'complaint' => $data['complaint'],
                'booking_kind' => $data['booking_kind'],
                'scheduled_at' => $at,
            ], 'site');

            // diagnóstico cobrado: a OS já nasce com o item (por hora: o balcão ajusta as horas no fim)
            $r = Agenda::rules();
            if ($data['booking_kind'] === 'diagnostico' && (float) $r['diag_price'] > 0) {
                $os->items()->create([
                    'type' => 'servico',
                    'description' => $r['diag_mode'] === 'hora' ? 'Diagnóstico (hora)' : 'Taxa de diagnóstico',
                    'quantity' => 1,
                    'unit_price' => (float) $r['diag_price'],
                ]);
            }

            return $os;
        });
        RateLimiter::hit($key, 86400);

        $dia = mb_strtolower(Agenda::WEEKDAYS[$at->isoWeekday()]);
        $quando = Agenda::KINDS[$data['booking_kind']]." · {$dia}, {$at->format('d/m')} às {$at->format('H:i')}";
        // o cliente confirma pelo WhatsApp: só número de verdade consegue mandar a mensagem
        $msg = "Olá! Confirmo meu agendamento nº {$os->number()} na Pista 1: {$quando}. Nome: {$data['name']}.";
        $confirm = 'https://wa.me/'.preg_replace('/\D/', '', (string) config('oficina.whatsapp')).'?text='.rawurlencode($msg);

        return to_route('agendar.ok')->with('reservado', $quando)->with('confirmar', $confirm);
    }

    public function thanks(): View
    {
        return view('agendar', ['shop' => config('oficina'), 'done' => true, 'stamp' => '', 'types' => [], 'brands' => collect(), 'agenda' => []]);
    }
}
