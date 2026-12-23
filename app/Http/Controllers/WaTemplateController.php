<?php

namespace App\Http\Controllers;

use App\Models\WaTemplate;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WaTemplateController extends Controller
{
    public function __construct(
        private WorkspaceContextResolver $workspaceResolver,
    ) {}

    public function index(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);

        $templates = WaTemplate::tableReady()
            ? WaTemplate::query()
                ->accessibleBy($request->user(), $workspaceId)
                ->orderByDesc('id')
                ->get()
            : collect();

        return view('templates.index', [
            'activeNav' => 'templates',
            'payload' => ['source' => 'local'],
            'templates' => $templates,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validatePayload($request);

        $template = WaTemplate::query()->create([
            'workspace_id' => $this->activeWorkspaceId($request),
            'user_id' => $request->user()?->id,
            'name' => trim($validated['name']),
            'variants' => $validated['variants'],
            'last_index' => 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'template' => $template]);
        }

        return back()->with('toast', 'Template "'.$template->name.'" dibuat.');
    }

    public function update(Request $request, WaTemplate $template): JsonResponse
    {
        $this->authorizeTemplate($request, $template);

        $validated = $this->validatePayload($request);

        $template->update([
            'name' => trim($validated['name']),
            'variants' => $validated['variants'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return response()->json(['ok' => true, 'template' => $template->fresh()]);
    }

    public function destroy(Request $request, WaTemplate $template): JsonResponse
    {
        $this->authorizeTemplate($request, $template);
        $template->delete();

        return response()->json(['ok' => true]);
    }

    public function roll(Request $request, WaTemplate $template): JsonResponse
    {
        $this->authorizeTemplate($request, $template);

        $next = $template->rollNext();

        if ($next === null) {
            return response()->json(['ok' => false, 'message' => 'Template belum punya variant.'], 422);
        }

        $data = [];
        foreach ($request->input('vars', []) as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $data[strtolower($key)] = (string) $value;
            }
        }

        $rendered = WaTemplate::renderText($next['text'], $data);

        return response()->json([
            'ok' => true,
            'index' => $next['index'],
            'variant' => $next['text'],
            'rendered' => $rendered,
            'last_index' => $template->fresh()->last_index,
        ]);
    }

    /**
     * @return array{name: string, variants: array<int, string>}
     */
    private function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*' => ['required', 'string', 'max:4096'],
        ]);

        $variants = array_values(array_filter(
            array_map(fn ($v) => trim((string) $v), $validated['variants']),
            fn ($v) => $v !== ''
        ));

        if ($variants === []) {
            abort(422, 'Minimal 1 variant harus diisi.');
        }

        return ['name' => $validated['name'], 'variants' => $variants];
    }

    private function authorizeTemplate(Request $request, WaTemplate $template): void
    {
        $allowed = WaTemplate::query()
            ->whereKey($template->id)
            ->accessibleBy($request->user(), $this->activeWorkspaceId($request))
            ->exists();

        if (! $allowed) {
            abort(403, 'Anda tidak memiliki akses ke template ini.');
        }
    }

    private function activeWorkspaceId(Request $request): ?string
    {
        $ws = trim($this->workspaceResolver->activeWorkspaceId($request, $request->user()));

        return $ws !== '' ? $ws : null;
    }
}
