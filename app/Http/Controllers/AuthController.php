<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        $ssoCfg = SsoController::resolveConfig();

        return view('auth.login', [
            'ssoEnabled' => $ssoCfg['enabled'],
            'ssoConfigured' => $ssoCfg['uuid'] !== '',
            'ssoHost' => parse_url($ssoCfg['url'], PHP_URL_HOST) ?: 'app.damaijaya.my.id',
        ]);
    }

    public function login(Request $request): RedirectResponse|JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower(trim((string) $credentials['email']));
        $remember = $request->boolean('remember');

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password']], $remember)) {
            $msg = 'Email atau password tidak sesuai.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->withErrors(['email' => $msg])->onlyInput('email');
        }

        $user = Auth::user();
        if ($user && ! $user->is_active) {
            Auth::logout();
            $msg = 'Akun Anda sedang dinonaktifkan oleh Admin.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 403);
            }

            return back()->withErrors(['email' => $msg])->onlyInput('email');
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->forget(['tebar_api_key', 'tebar_profile_id', 'tebar_bulk_ai']);
        }

        $redirect = redirect()->intended(route('home'))->getTargetUrl();
        $msg = 'Login berhasil. Selamat datang, '.($user?->name ?? 'User').'!';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'redirect' => $redirect,
            ]);
        }

        return redirect()->intended(route('home'))->with('toast', $msg);
    }

    public function showRegister(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = User::query()->create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => User::ROLE_USER,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->forget(['tebar_api_key', 'tebar_profile_id', 'tebar_bulk_ai']);
        }

        $msg = "Akun berhasil didaftarkan. Selamat datang, {$user->name}!";
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'redirect' => route('home'),
            ], 201);
        }

        return redirect()->route('home')->with('toast', $msg);
    }

    public function logout(Request $request): RedirectResponse|JsonResponse
    {
        Auth::logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Berhasil keluar dari sesi.',
                'redirect' => route('login'),
            ]);
        }

        return redirect()->route('login')->with('toast', 'Anda telah keluar.');
    }
}
