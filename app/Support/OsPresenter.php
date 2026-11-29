<?php

namespace App\Support;

use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Models\Vehicle;

/**
 * Monta os dados que vão para a tela respeitando o perfil.
 * Mecânico: nunca recebe CPF, telefone, e-mail, endereço nem valores.
 */
class OsPresenter
{
    /**
     * Dados da oficina que podem ir para a tela (fichas impressas).
     * Nunca mandar config('oficina') inteiro: lá estão o token do bot e a chave do Google Drive.
     */
    public static function shop(): array
    {
        return \Illuminate\Support\Arr::only(config('oficina'), ['name', 'phone', 'whatsapp', 'instagram', 'address', 'city', 'hours', 'document', 'terms']);
    }

    /** Histórico da OS para o mecânico: sem valores (R$) nem o nome completo de quem aprovou. */
    private static function noteFor(?string $note, bool $sensitive): ?string
    {
        if ($sensitive || $note === null) {
            return $note;
        }
        // "Pagamento registrado: R$ 1.234,56 (Pix)" -> "Pagamento registrado"
        $note = preg_replace('/\s*[·:]?\s*R\$\s?-?[\d.,]+(\s*\([^)]*\))?/u', '', $note);
        // "Cliente APROVOU pelo link (João da Silva: obs)" -> "Cliente APROVOU pelo link"
        if (str_starts_with((string) $note, 'Cliente ')) {
            $note = preg_replace('/\s*\([^)]*\)/u', '', (string) $note, 1);
        }

        return trim((string) $note, " :·") ?: null;
    }

    public static function client(?Client $c, User $user): ?array
    {
        if (! $c) {
            return null;
        }

        if (! $user->canSeeSensitive()) {
            return ['id' => $c->id, 'name' => $c->firstName()];
        }

        return $c->only(['id', 'name', 'document', 'phone', 'email', 'address', 'city', 'notes']);
    }

    public static function vehicle(?Vehicle $v): ?array
    {
        if (! $v) {
            return null;
        }

        return [
            ...$v->only(['id', 'client_id', 'plate', 'chassis', 'brand', 'model', 'year', 'engine', 'color', 'km']),
            'title' => $v->title(),
        ];
    }

    /** Versão curta para listas e cards. */
    public static function card(ServiceOrder $os, User $user): array
    {
        $data = [
            'id' => $os->id,
            'number' => $os->number(),
            'status' => $os->status->value,
            'scheduled_at' => $os->scheduled_at?->toIso8601String(),
            'created_at' => $os->created_at?->toIso8601String(),
            'complaint' => $os->complaint,
            'km_in' => $os->km_in,
            'origin' => $os->origin,
            'service_type' => $os->service_type,
            'status_since' => ($os->status_changed_at ?? $os->updated_at)?->toIso8601String(),
            'inspected' => (bool) $os->inspected_at,
            'work_done' => (bool) $os->work_done_at,
            'online_new' => $os->origin !== 'balcao' && ! $os->online_seen_at && $os->status->value === 'aguardando',
            'client' => self::client($os->client, $user),
            'vehicle' => self::vehicle($os->vehicle),
            'mechanic' => $os->mechanic ? ['id' => $os->mechanic->id, 'name' => $os->mechanic->name] : null,
        ];

        if ($user->canSeeSensitive() && $os->relationLoaded('items')) {
            $data['total'] = $os->total();
        }
        if ($user->canSeeSensitive()) {
            // aguardando o sócio conferir os preços
            $data['price_review'] = $os->status->value === 'orcamento' && $os->price_review_at && ! $os->price_checked_at;
        }

        return $data;
    }

    public static function full(ServiceOrder $os, User $user): array
    {
        $os->loadMissing(['client', 'vehicle', 'mechanic', 'items', 'events.user', 'payments', 'attachments.uploader', 'inspector']);
        $sensitive = $user->canSeeSensitive();

        return [
            ...self::card($os, $user),
            ...($sensitive ? ['price_check' => [
                'required' => (bool) config('oficina.conferencia_socio'),
                'requested_at' => $os->price_review_at?->toIso8601String(),
                'checked_at' => $os->price_checked_at?->toIso8601String(),
                'checked_by' => $os->price_checked_at ? $os->priceChecker?->name : null,
            ]] : []),
            'fuel_level' => $os->fuel_level,
            'diagnosis' => $os->diagnosis,
            'notes' => $os->notes,
            'damages' => $os->damages ?? [],
            'checklist' => $os->checklist ?? [],
            'revision' => (object) ($os->revision ?? []),
            'checked_in_at' => $os->checked_in_at?->toIso8601String(),
            'inspected_at' => $os->inspected_at?->toIso8601String(),
            'work_done_at' => $os->work_done_at?->toIso8601String(),
            'inspected_by' => $os->inspector?->name,
            'approved_at' => $os->approved_at?->toIso8601String(),
            'rejected_at' => $os->rejected_at?->toIso8601String(),
            // mecânico vê só o primeiro nome de quem aprovou
            'approval_name' => $sensitive ? $os->approval_name : (strtok((string) $os->approval_name, ' ') ?: null),
            'approval_note' => $os->approval_note,
            'photos' => $os->attachments->map(fn ($a) => [...$a->toRow(), 'mine' => $a->uploaded_by === $user->id])->values(),
            'delivered_at' => $os->delivered_at?->toIso8601String(),
            'items' => $os->items->map(fn (ServiceOrderItem $i) => [
                'id' => $i->id,
                'type' => $i->type,
                'description' => $i->description,
                'quantity' => $i->quantity,
                'approval' => $i->approval,
                'extra' => $i->extra,
                ...($sensitive ? ['unit_price' => $i->unit_price, 'total' => $i->total()] : []),
            ])->values(),
            // custo e margem: só os sócios
            ...($user->isMaster() ? ['costs' => [
                'purchases' => round((float) \App\Models\Purchase::where('service_order_id', $os->id)->sum('total'), 2),
            ]] : []),
            'events' => $os->events->map(fn ($e) => [
                'id' => $e->id,
                'status' => $e->status,
                'note' => self::noteFor($e->note, $sensitive),
                'user' => $e->user?->name,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->values(),
            ...($sensitive ? [
                'subtotal' => $os->subtotal(),
                'discount' => $os->discount,
                'total' => $os->total(),
                'down_payment' => $os->down_payment,
                'payment_method' => $os->payment_method,
                'public_url' => $os->public_token ? $os->publicUrl() : null,
                'payments' => $os->payments->map(fn ($p) => [
                    'id' => $p->id,
                    'amount' => $p->amount,
                    'due_date' => $p->due_date?->toDateString(),
                    'paid_at' => $p->paid_at?->toDateString(),
                    'payment_method' => $p->payment_method,
                    'installment' => $p->installment,
                    'installments' => $p->installments,
                ])->values(),
                'paid_total' => round((float) $os->payments->whereNotNull('paid_at')->sum('amount'), 2),
                'billed_total' => round((float) $os->payments->sum('amount'), 2),
            ] : []),
        ];
    }
}
