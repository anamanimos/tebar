<?php

namespace App\Http\Controllers;

use App\Models\CompanionMenu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MenuBuilderController extends Controller
{
    public function index(Request $request): View
    {
        $menus = CompanionMenu::tableReady()
            ? CompanionMenu::query()->orderBy('name')->orderBy('id')->get()
            : collect();

        $requestedSlug = trim((string) $request->query('slug', ''));
        $activeMenu = $requestedSlug !== ''
            ? $menus->firstWhere('slug', $requestedSlug)
            : $menus->first();

        return view('admin.menus', [
            'activeNav' => 'admin.menus',
            'menus' => $menus,
            'activeMenu' => $activeMenu,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'original_slug' => ['nullable', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_public' => ['nullable', 'boolean'],
            'items' => ['required', 'array'],
        ]);

        $slug = Str::slug((string) $validated['slug'], '-');
        if ($slug === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Slug menu hanya boleh berisi huruf, angka, dan tanda hubung (-).',
            ], 422);
        }

        $originalSlug = trim((string) ($validated['original_slug'] ?? ''));
        $existing = $originalSlug !== ''
            ? CompanionMenu::query()->where('slug', $originalSlug)->first()
            : null;

        if (! $existing) {
            $existing = CompanionMenu::query()->where('slug', $slug)->first();
        } else {
            $conflict = CompanionMenu::query()
                ->where('slug', $slug)
                ->where('id', '!=', $existing->id)
                ->exists();
            if ($conflict) {
                return response()->json([
                    'ok' => false,
                    'message' => "Slug \"{$slug}\" sudah digunakan oleh menu lain.",
                ], 422);
            }
        }

        $normalizedItems = CompanionMenu::normalizeTree((array) $validated['items']);

        $attrs = [
            'slug' => $slug,
            'name' => trim((string) $validated['name']),
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'items' => $normalizedItems,
            'is_public' => array_key_exists('is_public', $validated) ? (bool) $validated['is_public'] : true,
            'updated_by' => $request->user()?->id,
        ];

        if ($existing) {
            $existing->update($attrs);
            $menu = $existing->fresh();
        } else {
            $menu = CompanionMenu::query()->create($attrs);
        }

        return response()->json([
            'ok' => true,
            'menu' => [
                'id' => (int) $menu->id,
                'slug' => (string) $menu->slug,
                'name' => (string) $menu->name,
                'description' => $menu->description,
                'is_public' => (bool) $menu->is_public,
                'items' => $menu->items ?? [],
                'public_url' => route('api.public.menus.show', ['slug' => $menu->slug]),
                'updated_wib' => $menu->updated_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i').' WIB',
            ],
            'message' => "Menu \"{$menu->name}\" tersimpan dan siap diambil dari endpoint publik.",
        ], $existing ? 200 : 201);
    }

    public function destroy(string $slug): JsonResponse
    {
        $menu = CompanionMenu::query()->where('slug', $slug)->first();
        if (! $menu) {
            return response()->json(['ok' => false, 'message' => 'Menu tidak ditemukan.'], 404);
        }

        $name = $menu->name;
        $menu->delete();

        return response()->json([
            'ok' => true,
            'message' => "Menu \"{$name}\" berhasil dihapus.",
        ]);
    }

    /**
     * Public endpoint (no auth, CORS enabled) listing all public companion menus.
     */
    public function publicIndex(): JsonResponse
    {
        if (! CompanionMenu::tableReady()) {
            return response()->json(['ok' => true, 'menus' => []]);
        }

        $menus = CompanionMenu::query()
            ->where('is_public', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CompanionMenu $m) => $m->toPublicPayload())
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'menus' => $menus,
        ]);
    }

    /**
     * Public endpoint (no auth, CORS enabled) returning one companion menu's JSON structure.
     */
    public function publicShow(Request $request, string $slug): JsonResponse
    {
        if (! CompanionMenu::tableReady()) {
            return response()->json(['ok' => false, 'message' => 'Menu tidak ditemukan.'], 404);
        }

        $menu = CompanionMenu::query()
            ->where('slug', trim($slug))
            ->where('is_public', true)
            ->first();

        if (! $menu) {
            return response()->json(['ok' => false, 'message' => 'Menu tidak ditemukan atau tidak publik.'], 404);
        }

        if ($request->boolean('raw')) {
            return response()->json($menu->items ?? []);
        }

        return response()->json($menu->toPublicPayload());
    }
}
