<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Services\SpreadsheetReaderService;
use App\Services\WorkspaceContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ContactController extends Controller
{
    public function __construct(
        private WorkspaceContextResolver $workspaceResolver,
        private SpreadsheetReaderService $spreadsheetReader,
    ) {}

    public function index(Request $request): View
    {
        $workspaceId = $this->activeWorkspaceId($request);

        $contacts = Contact::tableReady()
            ? Contact::query()
                ->accessibleBy($request->user(), $workspaceId)
                ->orderByDesc('id')
                ->limit(2000)
                ->get()
            : collect();

        return view('contacts.index', [
            'activeNav' => 'contacts',
            'payload' => ['source' => 'local'],
            'contacts' => $contacts,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'tags' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $contact = Contact::query()->create([
            'workspace_id' => $this->activeWorkspaceId($request),
            'user_id' => $request->user()?->id,
            'name' => trim($validated['name']),
            'phone' => $this->normalizePhone($validated['phone'] ?? ''),
            'email' => isset($validated['email']) ? trim($validated['email']) : null,
            'tags' => $this->parseTags($validated['tags'] ?? ''),
            'notes' => isset($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'contact' => $contact]);
        }

        return back()->with('toast', 'Kontak "'.$contact->name.'" ditambahkan.');
    }

    public function update(Request $request, Contact $contact): JsonResponse
    {
        $this->authorizeContact($request, $contact);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'tags' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $contact->update([
            'name' => trim($validated['name']),
            'phone' => $this->normalizePhone($validated['phone'] ?? ''),
            'email' => isset($validated['email']) ? trim($validated['email']) : null,
            'tags' => $this->parseTags($validated['tags'] ?? ''),
            'notes' => isset($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return response()->json(['ok' => true, 'contact' => $contact->fresh()]);
    }

    public function destroy(Request $request, Contact $contact): JsonResponse
    {
        $this->authorizeContact($request, $contact);
        $contact->delete();

        return response()->json(['ok' => true]);
    }

    public function bulkDestroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $workspaceId = $this->activeWorkspaceId($request);

        $deleted = Contact::query()
            ->accessibleBy($request->user(), $workspaceId)
            ->whereIn('id', $validated['ids'])
            ->delete();

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    public function exportCsv(Request $request)
    {
        $workspaceId = $this->activeWorkspaceId($request);

        $contacts = Contact::tableReady()
            ? Contact::query()
                ->accessibleBy($request->user(), $workspaceId)
                ->orderBy('id')
                ->get()
            : collect();

        $filename = 'contacts-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($contacts): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'phone', 'email', 'tags', 'notes']);

            foreach ($contacts as $contact) {
                fputcsv($out, [
                    $contact->name,
                    $contact->phone,
                    $contact->email,
                    is_array($contact->tags) ? implode(';', $contact->tags) : '',
                    $contact->notes,
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function templateCsv()
    {
        $filename = 'template-import-kontak.csv';

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'phone', 'email', 'tags', 'notes']);
            fputcsv($out, ['Budi Santoso', '081234567890', 'budi@email.com', 'customer;reguler', 'Pelanggan dari Jakarta']);
            fputcsv($out, ['Siti Aminah', '628987654321', 'siti@email.com', 'reseller', 'Reseller Bandung']);
            fputcsv($out, ['Andi Wijaya', '08117772233', '', 'prospek', '']);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:5120'],
            'mode' => ['required', 'string', 'in:append,replace'],
        ]);

        $file = $request->file('file');

        try {
            $parsed = $this->spreadsheetReader->parseFile($file->getRealPath(), $file->getClientOriginalExtension() ?: 'csv');
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $rows = $parsed['raw_rows'];
        if ($rows === []) {
            return response()->json(['ok' => false, 'message' => 'File kosong atau tidak berisi data.'], 422);
        }

        // Detect header row
        $first = array_map(fn ($v) => strtolower(trim((string) $v)), $rows[0]);
        $headerMap = $this->detectHeaderMap($first);
        $dataRows = $headerMap !== null
            ? array_slice($rows, 1)
            : $rows;
        $columns = $headerMap ?? ['name' => 0, 'phone' => 1, 'email' => 2, 'tags' => 3, 'notes' => 4];

        $workspaceId = $this->activeWorkspaceId($request);
        $userId = $request->user()?->id;

        $imported = 0;
        $skipped = 0;

        DB::beginTransaction();
        try {
            if ($validated['mode'] === 'replace') {
                Contact::query()
                    ->accessibleBy($request->user(), $workspaceId)
                    ->delete();
            }

            foreach ($dataRows as $row) {
                $name = trim((string) ($row[$columns['name']] ?? ''));
                $phoneRaw = trim((string) ($row[$columns['phone']] ?? ''));
                $phone = $this->normalizePhone($phoneRaw);

                if ($name === '' && $phone === '') {
                    $skipped++;

                    continue;
                }

                if ($name === '') {
                    $name = '+'.$phone;
                }

                $email = trim((string) ($row[$columns['email']] ?? ''));
                if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $email = '';
                }

                $tags = $this->parseTags((string) ($row[$columns['tags']] ?? ''));
                $notes = trim((string) ($row[$columns['notes']] ?? ''));

                $existing = $phone !== ''
                    ? Contact::query()
                        ->accessibleBy($request->user(), $workspaceId)
                        ->where('phone', $phone)
                        ->first()
                    : null;

                if ($existing) {
                    $existing->update([
                        'name' => $name !== '' ? $name : $existing->name,
                        'email' => $email !== '' ? $email : $existing->email,
                        'tags' => $tags !== [] ? $tags : $existing->tags,
                        'notes' => $notes !== '' ? $notes : $existing->notes,
                    ]);
                    $imported++;

                    continue;
                }

                Contact::query()->create([
                    'workspace_id' => $workspaceId,
                    'user_id' => $userId,
                    'name' => $name,
                    'phone' => $phone !== '' ? $phone : null,
                    'email' => $email !== '' ? $email : null,
                    'tags' => $tags,
                    'notes' => $notes !== '' ? $notes : null,
                ]);
                $imported++;
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            return response()->json(['ok' => false, 'message' => 'Import gagal: '.$e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'imported' => $imported,
            'skipped' => $skipped,
            'total' => count($dataRows),
        ]);
    }

    /**
     * @param  array<int, string>  $header
     * @return array<string, int>|null
     */
    private function detectHeaderMap(array $header): ?array
    {
        $map = [];

        foreach ($header as $idx => $value) {
            $v = preg_replace('/[^a-z_]/', '', strtolower(trim($value)));
            if (in_array($v, ['name', 'nama', 'contact_name'], true)) {
                $map['name'] = $idx;
            } elseif (in_array($v, ['phone', 'telepon', 'no_hp', 'hp', 'whatsapp', 'wa', 'mobile', 'phone_number'], true)) {
                $map['phone'] = $idx;
            } elseif (in_array($v, ['email', 'surel'], true)) {
                $map['email'] = $idx;
            } elseif (in_array($v, ['tags', 'tag', 'label'], true)) {
                $map['tags'] = $idx;
            } elseif (in_array($v, ['notes', 'catatan', 'note', 'keterangan'], true)) {
                $map['notes'] = $idx;
            }
        }

        return (isset($map['name']) || isset($map['phone'])) ? $map : null;
    }

    /**
     * @return array<int, string>
     */
    private function parseTags(string $raw): array
    {
        $tags = preg_split('/[;,]+/', $raw) ?: [];

        return array_values(array_unique(array_filter(array_map(fn ($t) => trim($t), $tags), fn ($t) => $t !== '')));
    }

    private function normalizePhone(string $phone): string
    {
        return Contact::normalizePhone($phone);
    }

    private function authorizeContact(Request $request, Contact $contact): void
    {
        $allowed = Contact::query()
            ->whereKey($contact->id)
            ->accessibleBy($request->user(), $this->activeWorkspaceId($request))
            ->exists();

        if (! $allowed) {
            abort(403, 'Anda tidak memiliki akses ke kontak ini.');
        }
    }

    private function activeWorkspaceId(Request $request): ?string
    {
        $ws = trim($this->workspaceResolver->activeWorkspaceId($request, $request->user()));

        return $ws !== '' ? $ws : null;
    }
}
