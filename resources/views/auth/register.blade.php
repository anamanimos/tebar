<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <title>Daftar Akun — TEBAR</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Schibsted+Grotesk:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}?v={{ filemtime(public_path('assets/css/theme.css')) }}" />
</head>
<body class="auth-body">
  <main class="auth-shell">
    <div class="card auth-card">
      <div class="auth-brand-row">
        <div class="auth-brand-mark">TB</div>
        <div>
          <h1 class="auth-title">Daftar Akun TEBAR</h1>
          <p class="auth-sub">Setiap akun memiliki pengaturan API Tebar, AI, &amp; Telegram Storage sendiri serta dapat membuat workspace</p>
        </div>
      </div>

      @if ($errors->any())
        <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
          <div class="api-notice-left">
            <span>{{ $errors->first() }}</span>
          </div>
        </div>
      @endif

      <form method="POST" action="{{ route('register.store') }}" id="auth-register-form" class="auth-form">
        @csrf
        <div class="field-group">
          <label for="reg-name">Nama Lengkap</label>
          <input type="text" id="reg-name" name="name" value="{{ old('name') }}" class="field-control" placeholder="Contoh: Budi Santoso" required autofocus />
        </div>

        <div class="field-group">
          <label for="reg-email">Email</label>
          <input type="email" id="reg-email" name="email" value="{{ old('email') }}" class="field-control" placeholder="nama@email.com" required />
        </div>

        <div class="field-group">
          <label for="reg-password">Password</label>
          <input type="password" id="reg-password" name="password" class="field-control" placeholder="Minimal 6 karakter" required minlength="6" />
        </div>

        <div class="field-group">
          <label for="reg-password-confirm">Konfirmasi Password</label>
          <input type="password" id="reg-password-confirm" name="password_confirmation" class="field-control" placeholder="Ulangi password" required minlength="6" />
        </div>

        <button type="submit" class="btn-primary auth-submit-btn">Daftar &amp; Masuk</button>
      </form>

      <div class="auth-footer">
        <span>Sudah memiliki akun?</span>
        <a href="{{ route('login') }}" class="auth-link">Masuk di sini</a>
      </div>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    (function () {
      const form = document.getElementById('auth-register-form');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const swalBase = {
        buttonsStyling: false,
        customClass: {
          popup: 'tebar-swal-popup',
          title: 'tebar-swal-title',
          htmlContainer: 'tebar-swal-html',
          actions: 'tebar-swal-actions',
          confirmButton: 'tebar-swal-confirm'
        }
      };

      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        if (typeof Swal !== 'undefined') {
          Swal.fire({
            ...swalBase,
            width: 380,
            title: 'Mendaftarkan Akun...',
            text: 'Menyiapkan workspace & pengaturan Anda...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
          });
        }

        try {
          const res = await fetch(form.getAttribute('action'), {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: new FormData(form)
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok) {
            const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
            const msg = firstErr || data?.message || 'Pendaftaran gagal.';
            if (typeof Swal !== 'undefined') {
              await Swal.fire({ ...swalBase, icon: 'error', title: 'Pendaftaran Gagal', text: msg });
            } else {
              alert(msg);
            }
            return;
          }

          if (typeof Swal !== 'undefined') {
            await Swal.fire({
              ...swalBase,
              icon: 'success',
              title: 'Akun Terdaftar',
              text: data.message || 'Selamat datang!'
            });
          }
          window.location.href = data.redirect || @json(route('home'));
        } catch (err) {
          if (typeof Swal !== 'undefined') {
            await Swal.fire({ ...swalBase, icon: 'error', title: 'Error Jaringan', text: err.message });
          }
        } finally {
          if (btn) btn.disabled = false;
        }
      });
    })();
  </script>
</body>
</html>
