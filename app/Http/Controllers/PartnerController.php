<?php

namespace App\Http\Controllers;

use App\Models\FinanceEntry;
use App\Models\Partner;
use App\Models\PartnerMovement;
use App\Models\User;
use App\Support\Finance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sócios (somente master): investimento na oficina (aporte), retirada (abate do investimento),
 * pró-labore (pagamento mensal do sócio: é despesa da oficina e não mexe no total investido)
 * e divisão do resultado do mês.
 */
class PartnerController extends Controller
{
    public function index(Request $request): Response
    {
        $m = $request->string('mes')->toString();
        $start = preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', "$m-01")->startOfDay() : now()->startOfMonth();
        $range = Finance::monthRange($start);

        $in = (float) FinanceEntry::where('type', 'entrada')->whereBetween('paid_at', $range)->sum('amount');
        $out = (float) FinanceEntry::where('type', 'saida')->whereBetween('paid_at', $range)->sum('amount');
        $result = round($in - $out, 2);

        $balance = Finance::partnerBalance();
        $shareSum = max(0.01, array_sum(array_column($balance['partners'], 'share')));

        // pró-labore de cada sócio no mês escolhido e no ano
        $sumBy = fn (string $from, string $to) => PartnerMovement::where('type', 'prolabore')->whereBetween('date', [$from, $to.' 23:59:59']) // o SQLite guarda a data com 00:00:00: o último dia não pode ficar de fora
            ->selectRaw('partner_id, sum(amount) as total')->groupBy('partner_id')->pluck('total', 'partner_id');
        $plMonth = $sumBy($start->toDateString(), $start->copy()->endOfMonth()->toDateString());
        $plYear = $sumBy($start->copy()->startOfYear()->toDateString(), $start->copy()->endOfYear()->toDateString());

        return Inertia::render('financeiro/socios', [
            'month' => $start->format('Y-m'),
            'balance' => $balance,
            'result' => [
                'in' => round($in, 2),
                'out' => round($out, 2),
                'total' => $result,
                'split' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'share' => $p['share'], 'value' => round($result * $p['share'] / $shareSum, 2)], $balance['partners']),
            ],
            'prolabore' => array_map(fn ($p) => [
                'id' => $p['id'],
                'name' => $p['name'],
                'month' => round((float) ($plMonth[$p['id']] ?? 0), 2),
                'year' => round((float) ($plYear[$p['id']] ?? 0), 2),
            ], $balance['partners']),
            'movements' => PartnerMovement::with(['partner:id,name', 'financeEntry:id,payment_method'])->latest('date')->latest('id')->limit(200)->get()->map(fn ($mv) => [
                'id' => $mv->id,
                'partner' => $mv->partner?->name,
                'partner_id' => $mv->partner_id,
                'type' => $mv->type,
                'amount' => $mv->amount,
                'date' => $mv->date->toDateString(),
                'description' => $mv->description,
                'from_entry' => (bool) $mv->finance_entry_id,
                'payment_method' => $mv->financeEntry?->payment_method,
            ]),
            'partners' => Partner::orderBy('id')->get(['id', 'name', 'share', 'active', 'user_id']),
            'users' => User::where('role', 'master')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeMovement(Request $request): RedirectResponse
    {
        $request->merge(['amount' => Finance::parseMoney($request->input('amount'))]);
        $d = $request->validate([
            'partner_id' => ['required', Rule::exists('partners', 'id')->where('active', true)],
            'type' => ['required', Rule::in(['aporte', 'retirada', 'prolabore'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', Rule::in(array_keys(Finance::METHODS))],
        ], ['amount.gt' => 'Informe um valor maior que zero.'], ['partner_id' => 'sócio', 'amount' => 'valor', 'date' => 'data']);
        $userId = $request->user()->id;

        if ($d['type'] === 'prolabore') {
            // pró-labore é despesa da oficina: entra nos lançamentos (sai do caixa e do resultado do mês)
            DB::transaction(function () use ($d, $userId) {
                $partner = Partner::findOrFail($d['partner_id']);
                $date = Carbon::parse($d['date']);
                $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
                $entry = FinanceEntry::create([
                    'type' => 'saida',
                    'category' => 'prolabore',
                    'description' => ($d['description'] ?? null) ?: "Pró-labore {$partner->name} · {$meses[$date->month - 1]}/{$date->year}",
                    'party' => $partner->name,
                    'amount' => $d['amount'],
                    'due_date' => $date,
                    'paid_at' => $date,
                    'payment_method' => $d['payment_method'] ?? null,
                    'created_by' => $userId,
                ]);
                PartnerMovement::create([
                    'partner_id' => $partner->id,
                    'finance_entry_id' => $entry->id,
                    'type' => 'prolabore',
                    'amount' => $d['amount'],
                    'date' => $date,
                    'description' => $entry->description,
                    'created_by' => $userId,
                ]);
            });

            return back()->with('success', 'Pró-labore registrado.');
        }

        PartnerMovement::create([...collect($d)->except('payment_method')->all(), 'created_by' => $userId]);

        return back()->with('success', $d['type'] === 'aporte' ? 'Investimento registrado.' : 'Retirada registrada.');
    }

    /** Corrige uma movimentação (valor, data, sócio, descrição). O pró-labore corrige junto a despesa dele. */
    public function updateMovement(Request $request, PartnerMovement $movement): RedirectResponse
    {
        // o que veio de um lançamento (despesa/receita paga do bolso do sócio) se corrige no próprio lançamento
        if ($movement->finance_entry_id && $movement->type !== 'prolabore') {
            return back()->with('error', 'Este movimento veio de um lançamento do financeiro. Altere o lançamento em Lançamentos e contas.');
        }

        $request->merge(['amount' => Finance::parseMoney($request->input('amount'))]);
        $d = $request->validate([
            'partner_id' => ['required', Rule::exists('partners', 'id')],
            'type' => ['required', $movement->type === 'prolabore' ? Rule::in(['prolabore']) : Rule::in(['aporte', 'retirada'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', Rule::in(array_keys(Finance::METHODS))],
        ], ['amount.gt' => 'Informe um valor maior que zero.'], ['partner_id' => 'sócio', 'amount' => 'valor', 'date' => 'data']);

        DB::transaction(function () use ($movement, $d) {
            $movement->update(collect($d)->except('payment_method')->all());
            if ($movement->type === 'prolabore' && $movement->finance_entry_id) {
                $partner = Partner::find($d['partner_id']);
                FinanceEntry::whereKey($movement->finance_entry_id)->update([
                    'amount' => $d['amount'],
                    'due_date' => $d['date'],
                    'paid_at' => $d['date'],
                    'party' => $partner?->name,
                    'payment_method' => $d['payment_method'] ?? null,
                    ...(! empty($d['description']) ? ['description' => $d['description']] : []),
                ]);
            }
        });

        return back()->with('success', 'Movimentação alterada.');
    }

    public function destroyMovement(PartnerMovement $movement): RedirectResponse
    {
        // pró-labore: exclui junto a despesa que ele gerou
        if ($movement->type === 'prolabore') {
            DB::transaction(function () use ($movement) {
                FinanceEntry::whereKey($movement->finance_entry_id)->delete();
                $movement->delete();
            });

            return back()->with('success', 'Pró-labore excluído.');
        }

        // o que veio de um lançamento se desfaz no lançamento (excluir ou estornar)
        if ($movement->finance_entry_id) {
            return back()->with('error', 'Este movimento veio de um lançamento do financeiro. Exclua ou estorne o lançamento.');
        }
        $movement->delete();

        return back()->with('success', 'Movimentação excluída.');
    }

    public function storePartner(Request $request): RedirectResponse
    {
        Partner::create($this->partnerData($request));

        return back()->with('success', 'Sócio cadastrado.');
    }

    public function updatePartner(Request $request, Partner $partner): RedirectResponse
    {
        $partner->update($this->partnerData($request));

        return back()->with('success', 'Sócio alterado.');
    }

    private function partnerData(Request $request): array
    {
        // aceita "33,33"
        if (is_string($request->input('share'))) {
            $request->merge(['share' => str_replace(',', '.', $request->input('share'))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'share' => ['required', 'numeric', 'between:0,100'],
            'active' => ['boolean'],
            'user_id' => ['nullable', Rule::exists('users', 'id')],
        ], [], ['share' => 'participação']);
    }
}
