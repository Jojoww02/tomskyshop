<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\User;
use App\Services\TurnstileService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(TurnstileService $turnstile): Response
    {
        return Inertia::render('auth/register', [
            'turnstileSiteKey' => $turnstile->getSiteKey(),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request, TurnstileService $turnstile): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'cf_turnstile_response' => ['nullable', 'string'],
        ]);

        // Anti-Mass-Click & Anti-Bot Registration Lock per IP
        $ip = (string) ($request->ip() ?? 'unknown');
        $lock = Cache::lock("mutex:register:{$ip}", 5);
        if (!$lock->get()) {
            throw ValidationException::withMessages([
                'email' => 'Pendaftaran sedang diproses. Mohon jangan melakukan klik berulang.',
            ])->status(429);
        }

        try {
            if (!$turnstile->verify($request->input('cf_turnstile_response'), $ip)) {
                throw ValidationException::withMessages([
                    'cf_turnstile_response' => 'Verifikasi keamanan Anti-Bot / Captcha tidak valid atau sudah kedaluwarsa. Silakan ulangi.',
                ]);
            }

            $user = DB::transaction(function () use ($request) {
                $created = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                ]);

                Buyer::resolveForUser($created);

                return $created;
            });
        } finally {
            $lock->release();
        }

        event(new Registered($user));

        return to_route('login')->with('status', 'Registrasi berhasil. Silakan login.');
    }
}
