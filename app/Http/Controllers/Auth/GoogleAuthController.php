<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\GoogleSsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController extends Controller
{
    public function __construct(protected GoogleSsoService $googleSso)
    {
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (!$this->googleSso->isConfigured()) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Login Google SSO belum dikonfigurasi (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET kosong).']);
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        return redirect()->away($this->googleSso->buildAuthorizationUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Login Google dibatalkan atau ditolak.']);
        }

        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $providedState = (string) $request->query('state', '');

        if ($expectedState === '' || $providedState === '' || !hash_equals($expectedState, $providedState)) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Sesi keamanan Google OAuth (state) tidak valid. Silakan ulangi login.']);
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Kode otorisasi Google tidak ditemukan.']);
        }

        try {
            $profile = $this->googleSso->fetchProfileFromCode($code);
            $user = $this->googleSso->resolveOrCreateUserAndBuyer(
                $profile,
                $request->ip(),
                $request->userAgent(),
            );
        } catch (Throwable $e) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => $e->getMessage()]);
        }

        if (!$user->is_active) {
            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Akun Anda sedang dinonaktifkan. Silakan hubungi Admin.']);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        if ($user->role === 'admin') {
            return redirect()->intended(route('admin.dashboard', absolute: false));
        }

        return redirect()->intended(route('home', absolute: false));
    }
}
