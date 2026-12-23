<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => 'Email atau kata sandi yang Anda masukkan tidak sesuai.',
                ]);
        }

        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null || ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => 'Akun Anda sedang tidak aktif. Silakan hubungi administrator SIkERJA.',
                ]);
        }

        $request->session()->regenerate();

        [$defaultRoute, $welcomeMessage] = match ($user->role) {
            'pemerintah' => [
                route('government.workforce-statistics.index'),
                'Selamat datang di portal Admin Pemerintah SIkERJA.',
            ],
            'perusahaan' => [
                route('company.profile.index'),
                'Selamat datang kembali di Portal Perusahaan SIkERJA.',
            ],
            default => [
                route('jobseeker.profile.index'),
                'Selamat datang kembali di Portal Pencari Kerja SIkERJA.',
            ],
        };

        return redirect()
            ->intended($defaultRoute)
            ->with('status', $welcomeMessage);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('status', 'Anda telah keluar dari SIkERJA.');
    }
}
