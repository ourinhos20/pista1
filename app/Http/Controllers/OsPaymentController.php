<?php

namespace App\Http\Controllers;

use App\Enums\OsStatus;
use App\Models\FinanceEntry;
use App\Models\ServiceOrder;
use App\Support\Finance;
use App\Support\Installments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pagamentos de uma OS registrados pelo balcão. Cada pagamento vira uma entrada
 * no financeiro (categoria Serviços), recebida ou a receber (parcelas).
 */
class OsPaymentController extends Controller
{
    public function store(Request $request, ServiceOrder $os): RedirectResponse
    {
        $request->merge(['amount' => Finance::parseMoney($request->input('amount'))]);
        $d = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'payment_method' => ['required', Rule::in(array_keys(Finance::METHODS))],
            'installments' => ['nullable', 'integer', 'between:1,24'],
            'date' => ['nullable', 'date'],
            'received' => ['boolean'],
        ], ['amount.gt' => 'Informe um valor maior que zero.'], ['amount' => 'valor', 'payment_method' => 'forma de pagamento']);

        // etapa financeira: depois que o cliente aprovou o orçamento (o sócio pode lançar a qualquer momento)
        if (! $request->user()->isMaster() && ! in_array($os->status, OsStatus::approved(), true)) {
            throw ValidationException::withMessages(['amount' => 'O pagamento é lançado depois que o cliente aprovar o orçamento.']);
        }

        $os->loadMissing(['client', 'vehicle']);
        $date = ! empty($d['date']) ? Carbon::parse($d['date']) : today();
        $count = (int) ($d['installments'] ?? 1);

        Installments::create(
            [
                'type' => 'entrada',
                'category' => 'servicos',
                'description' => "OS {$os->number()} · {$os->vehicle?->title()} {$os->vehicle?->plate}",
                'party' => $os->client?->name,
                'payment_method' => $d['payment_method'],
                'service_order_id' => $os->id,
                'created_by' => $request->user()->id,
            ],
            (float) $d['amount'],
            $date,
            $count,
            (bool) ($d['received'] ?? true),
            $date,
        );

        $os->logEvent($request->user(), 'Pagamento registrado: R$ '.number_format($d['amount'], 2, ',', '.').' ('.Finance::METHODS[$d['payment_method']].($count > 1 ? " em {$count}x" : '').')');

        // sinal ou pagamento lançado: o carro é liberado para o mecânico
        if ($os->status === OsStatus::Pagamento) {
            $os->update(['status' => OsStatus::Execucao]);
            $os->logEvent($request->user(), 'Pagamento confirmado: liberado para o mecânico');

            return back()->with('success', 'Pagamento registrado. O carro foi liberado para o mecânico.');
        }

        return back()->with('success', 'Pagamento registrado.');
    }

    /** Link de pagamento (gerado na InfinitePay) que o balcão manda pelo WhatsApp. */
    public function link(Request $request, ServiceOrder $os): RedirectResponse
    {
        $request->merge(['amount' => Finance::parseMoney($request->input('amount'))]);
        $d = $request->validate([
            'link' => ['required', 'string', 'max:500', 'url:https'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
        ], ['link.url' => 'Cole o link completo (começa com https://).'], ['link' => 'link de pagamento']);

        $os->update(['payment_link' => $d['link']]);
        $os->logEvent($request->user(), 'Link de pagamento enviado ao cliente'.(! empty($d['amount']) ? ': R$ '.number_format($d['amount'], 2, ',', '.') : ''));

        return back()->with('success', 'Link de pagamento guardado na OS.');
    }

    public function destroy(Request $request, ServiceOrder $os, FinanceEntry $entry): RedirectResponse
    {
        abort_unless($entry->service_order_id === $os->id, 404);
        $entry->delete();
        $os->logEvent($request->user(), 'Pagamento excluído: '.$entry->description);

        return back()->with('success', 'Pagamento excluído.');
    }
}
