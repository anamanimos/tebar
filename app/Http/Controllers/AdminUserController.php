<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->orderByDesc('id')
            ->get();

        return view('admin.users', [
            'activeNav' => 'admin.users',
            'users' => $users,
            'payload' => ['source' => 'local'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in(['admin', 'user'])],
        ]);

        User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'is_active' => true,
        ]);

        return back()->with('status', 'User baru berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['admin', 'user'])],
            'is_active' => ['required', 'boolean'],
        ]);

        $user->update($validated);

        return back()->with('status', 'Data user berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()?->id === $user->id) {
            return back()->withErrors(['user' => 'Tidak dapat menghapus akun yang sedang digunakan.']);
        }

        $user->delete();

        return back()->with('status', 'User berhasil dihapus.');
    }

    public function fetchErpUsers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'erp_api_key' => ['nullable', 'string', 'max:255'],
        ]);

        $baseUrl = rtrim((string) Setting::getValue('sso_base_url', 'https://app.damaijaya.my.id'), '/');
        $typedKey = trim((string) ($validated['erp_api_key'] ?? ''));
        $apiKey = $typedKey !== '' ? $typedKey : trim((string) Setting::getValue('sso.api_key', ''));

        if ($apiKey === '') {
            return response()->json([
                'ok' => false,
                'needs_api_key' => true,
                'message' => 'API Key ERP belum diisi. Masukkan API Key dari app.damaijaya.my.id.',
            ], 422);
        }

        if ($typedKey !== '') {
            Setting::setMany(['sso.api_key' => $typedKey], 0);
        }

        $query = ['limit' => 50];
        if (! empty($validated['search'])) {
            $query['search'] = trim((string) $validated['search']);
        }

        $response = Http::timeout(15)
            ->acceptJson()
            ->withHeaders(['X-API-Key' => $apiKey])
            ->get($baseUrl.'/api/v1/users', $query);

        if (! $response->successful()) {
            return response()->json([
                'ok' => false,
                'needs_api_key' => $response->status() === 401,
                'message' => 'Gagal mengambil data user dari '.$baseUrl.' (HTTP '.$response->status().').',
            ], $response->status() === 401 ? 422 : 502);
        }

        $rows = is_array($response->json('data')) ? $response->json('data') : [];
        $existingEmails = User::query()->pluck('email')->map(fn ($e) => strtolower((string) $e))->flip();

        $mapped = collect($rows)
            ->filter(fn ($r) => is_array($r) && ! empty($r['email']))
            ->map(function (array $r) use ($existingEmails): array {
                $email = strtolower(trim((string) $r['email']));
                $erpRole = strtolower(trim((string) ($r['role'] ?? $r['role_name'] ?? '')));

                return [
                    'name' => trim((string) ($r['name'] ?? Str::before($email, '@'))),
                    'email' => $email,
                    'role' => in_array($erpRole, ['admin', 'superadmin', 'super_admin', 'owner'], true) ? 'admin' : 'user',
                    'already_registered' => $existingEmails->has($email),
                ];
            })
            ->values();

        return response()->json(['ok' => true, 'users' => $mapped]);
    }

    public function importErpUsers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'users' => ['required', 'array', 'min:1'],
            'users.*.name' => ['required', 'string', 'max:120'],
            'users.*.email' => ['required', 'email', 'max:190'],
            'users.*.role' => ['required', Rule::in(['admin', 'user'])],
        ]);

        $imported = 0;
        foreach ($validated['users'] as $u) {
            $email = strtolower(trim((string) $u['email']));
            if (User::query()->where('email', $email)->exists()) {
                continue;
            }
            User::query()->create([
                'name' => trim((string) $u['name']),
                'email' => $email,
                'password' => Hash::make(Str::random(32)),
                'role' => $u['role'],
                'is_active' => true,
            ]);
            $imported++;
        }

        return response()->json(['ok' => true, 'imported' => $imported]);
    }
}
