<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ] : null,
                'can' => [
                    'sensitive' => (bool) $user?->canSeeSensitive(),
                    'admin' => (bool) $user?->isAdmin(),
                    'master' => (bool) $user?->isMaster(),
                ],
            ],
            // agendamentos novos do site/bot que o balcão ainda não abriu (contador no menu)
            'priceReview' => fn () => $user?->isMaster()
                ? \App\Models\ServiceOrder::where('status', 'orcamento')->whereNotNull('price_review_at')->whereNull('price_checked_at')->count()
                : 0,
            'onlineNew' => fn () => $user?->canSeeSensitive()
                ? \App\Models\ServiceOrder::whereIn('origin', ['site', 'bot'])->whereNull('online_seen_at')->where('status', 'aguardando')->count()
                : 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
