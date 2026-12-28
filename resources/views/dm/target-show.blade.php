@extends('layouts.app')

@section('title', 'Detail Grup Target — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <a href="{{ route('dm.targets.index') }}">Grup Target</a>
  <span class="sep">&rsaquo;</span>
  <span class="current">{{ $group->name }}</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:18px;font-weight:700;color:var(--foreground);">{{ $group->name }}</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">{{ $group->items->count() }} target</p>
    </div>
    <a href="{{ route('dm.index', ['group_id' => $group->id]) }}" class="btn-primary" style="height:32px;padding:0 12px;font-size:12px;">Buat Campaign</a>
  </header>
@endsection

@section('content')
  @include('dm._nav', ['subtitle' => 'Kurasi akun di dalam Grup Target ini kapan saja sebelum dipakai untuk Campaign DM.'])

  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
    <div>
      <a href="{{ route('dm.targets.index') }}" style="font-size:12.5px;color:var(--muted-text);text-decoration:none;">&larr; Kembali ke Daftar Grup Target</a>
      <h2 style="margin:4px 0 2px;font-size:20px;font-weight:800;color:var(--heading);">{{ $group->name }}</h2>
      <div style="font-size:12px;color:var(--muted-text);">
        Keyword: <strong>{{ $group->keyword ?: '-' }}</strong>
        &middot; Sumber: {{ $group->search_source }}
        &middot; <strong id="grp-selected-total">{{ $group->items->where('is_selected', true)->count() }}</strong> dari {{ $group->items->count() }} akun terpilih siap DM
      </div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('dm.targets.index') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;">+ Tambah Target dari Keyword</a>
      <a href="{{ route('dm.index', ['group_id' => $group->id]) }}" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;">Buat Campaign dari Grup Ini</a>
    </div>
  </div>

  <section class="card" style="overflow:hidden;">
    <div class="table-wrap">
      <table class="hidro-table">
        <thead>
          <tr>
            <th style="width:46px;">Masuk</th>
            <th>Akun Instagram</th>
            <th>Bio / Catatan</th>
            <th>Riwayat DM</th>
            <th style="text-align:right;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($group->items as $item)
            <tr data-item-row="{{ $item->id }}">
              <td>
                <input type="checkbox" class="js-item-toggle" data-id="{{ $item->id }}" {{ $item->is_selected ? 'checked' : '' }} style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;" />
              </td>
              <td>
                <div style="display:flex;align-items:center;gap:9px;">
                  @if ($item->avatar_url)
                    <img src="{{ $item->avatar_url }}" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;" />
                  @else
                    <div style="width:34px;height:34px;border-radius:50%;background:#e2e8f0;color:#334155;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;">{{ strtoupper(substr($item->username, 0, 1)) }}</div>
                  @endif
                  <div>
                    <div style="font-weight:700;color:var(--heading);">
                      {{ '@'.$item->username }}
                      @if ($item->is_private)
                        <span class="badge-type" style="color:#b45309;background:#fffbeb;">Privat</span>
                      @endif
                    </div>
                    <div style="font-size:11.5px;color:var(--muted-text);">{{ $item->full_name ?: '' }}</div>
                  </div>
                </div>
              </td>
              <td style="max-width:300px;font-size:12px;color:var(--muted-text);">
                <div style="white-space:normal;">{{ $item->biography ?: '—' }}</div>
              </td>
              <td style="font-size:12px;">
                @if (isset($sentMap[$item->ig_user_id]))
                  <span class="badge-type" style="color:#1d4ed8;background:#eff6ff;">Sudah di-DM ({{ $sentMap[$item->ig_user_id] }})</span>
                @else
                  <span style="color:var(--muted-text);">Belum pernah di-DM</span>
                @endif
              </td>
              <td style="text-align:right;">
                <button type="button" class="btn-secondary js-item-del" data-id="{{ $item->id }}" data-user="{{ $item->username }}" style="height:28px;padding:0 10px;font-size:11.5px;color:#b91c1c;">Hapus</button>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5" style="text-align:center;padding:28px;color:var(--muted-text);">Belum ada target di dalam grup ini.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const baseUrl = @json(url('/api/dm-automation/targets/groups/'.$group->id.'/items'));
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      function syncCount() {
        const cnt = document.querySelectorAll('.js-item-toggle:checked').length;
        const el = document.getElementById('grp-selected-total');
        if (el) el.textContent = String(cnt);
      }

      document.querySelectorAll('.js-item-toggle').forEach((cb) => {
        cb.addEventListener('change', async () => {
          const r = await fetch(`${baseUrl}/${cb.dataset.id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ is_selected: cb.checked }),
          });
          if (!r.ok) cb.checked = !cb.checked;
          syncCount();
        });
      });

      document.querySelectorAll('.js-item-del').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const c = await Swal.fire({
            icon: 'warning',
            title: 'Hapus Target dari Grup?',
            text: `Keluarkan @${btn.dataset.user} dari grup ini?`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            buttonsStyling: false,
            customClass: swalClass,
          });
          if (!c.isConfirmed) return;
          const r = await fetch(`${baseUrl}/${btn.dataset.id}`, {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          });
          if (r.ok) {
            document.querySelector(`tr[data-item-row="${btn.dataset.id}"]`)?.remove();
            syncCount();
          }
        });
      });
    })();
  </script>
@endsection
