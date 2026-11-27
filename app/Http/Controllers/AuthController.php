<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS_PER_MINUTE = 5;

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request, AuditLogger $audit)
    {
        $credentials = $request->validate([
            'nomor_anggota' => 'required|string',
            'password' => 'required|string',
        ]);

        $throttleKey = 'login:'.$request->ip().'|'.$credentials['nomor_anggota'];

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS_PER_MINUTE)) {
            throw ValidationException::withMessages([
                'nomor_anggota' => 'Terlalu banyak percobaan login. Coba lagi dalam satu menit.',
            ]);
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::where('nomor_anggota', $credentials['nomor_anggota'])->first();

        if ($user === null || ! $user->canLogin() || ! Hash::check($credentials['password'], $user->password)) {
            $audit->record('login.gagal', 'users', $user?->user_id, null, [
                'nomor_anggota' => $credentials['nomor_anggota'],
            ]);

            throw ValidationException::withMessages([
                'nomor_anggota' => 'Nomor anggota atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user);
        $request->session()->regenerate();

        $audit->record('login.berhasil', 'users', $user->user_id, null, [
            'nomor_anggota' => $user->nomor_anggota,
        ]);

        return redirect()->intended($user->home_route);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
