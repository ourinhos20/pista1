<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Volta para a tela que a pessoa tentou abrir, mas só se o usuário que entrou tem acesso a ela
        // (ex.: depois de sair da tela Usuários, o sócio entrava e caía num "403").
        $intended = $request->session()->pull('url.intended');
        if ($intended && ! $this->canOpen($request->user(), $intended)) {
            $intended = null;
        }

        return redirect($intended ?: route('dashboard', absolute: false));
    }

    /** O perfil do usuário passa no "role:" da rota desse endereço? */
    private function canOpen($user, string $url): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create($url));
        } catch (\Throwable) {
            return false;
        }
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                $roles = explode(',', substr($middleware, 5));
                if ($user->role !== 'admin' && ! in_array($user->role, $roles, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
