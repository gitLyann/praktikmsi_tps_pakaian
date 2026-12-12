<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DemoLoginController extends Controller
{
    public function login(Request $request, string $role): RedirectResponse
    {
        if (! config('demo.enabled')) {
            abort(404);
        }

        $account = config("demo.accounts.{$role}");
        if (! is_array($account)) {
            abort(404);
        }

        $email = (string) ($account['email'] ?? '');
        $password = (string) config('demo.password', '');
        $expectedRole = (string) ($account['role'] ?? '');

        if ($email === '' || $password === '' || $expectedRole === '') {
            abort(404);
        }

        if (! Auth::attempt(['email' => $email, 'password' => $password])) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akun demo belum siap. Jalankan DemoUserSeeder dan pastikan DEMO_PASSWORD sesuai.',
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::user();
        if (! $user || $user->role !== $expectedRole) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Akun demo tidak valid untuk peran ini.',
            ]);
        }

        return redirect()->to((string) ($account['redirect'] ?? '/'));
    }
}
