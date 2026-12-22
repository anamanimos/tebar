<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <title>Masuk — TEBAR</title>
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
          <h1 class="auth-title">Masuk ke TEBAR</h1>
          <p class="auth-sub">Kelola workspace, akun sosial, dan jadwal publikasi Anda</p>
        </div>
      </div>

      @if ($errors->any())
        <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
          <div class="api-notice-left">
            <span>{{ $errors->first() }}</span>
          </div>
        </div>
      @elseif (session('error'))
        <div class="api-notice is-error" role="alert" style="margin-bottom:14px;">
          <div class="api-notice-left">
            <span>{{ session('error') }}</span>
          </div>
        </div>
      @elseif (session('toast'))
        <div class="api-notice is-ok" role="status" style="margin-bottom:14px;">
          <div class="api-notice-left">
            <span>{{ session('toast') }}</span>
          </div>
        </div>
      @endif

      <form method="POST" action="{{ route('login.attempt') }}" id="auth-login-form" class="auth-form">
        @csrf
        <div class="field-group">
          <label for="login-email">Email</label>
          <input type="email" id="login-email" name="email" value="{{ old('email') }}" class="field-control" placeholder="nama@email.com" required autofocus />
        </div>

        <div class="field-group">
          <label for="login-password">Password</label>
          <input type="password" id="login-password" name="password" class="field-control" placeholder="••••••••" required />
        </div>

        <label class="auth-remember">
          <input type="checkbox" name="remember" value="1" />
          <span>Ingat sesi login ini</span>
        </label>

        <button type="submit" class="btn-primary auth-submit-btn">Masuk</button>
      </form>

      @if ($ssoEnabled ?? true)
        <div class="auth-divider"><span>atau masuk dengan</span></div>
        <a href="{{ route('sso.redirect') }}" id="btn-sso-login" class="auth-sso-btn">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 2 4 5v6.09c0 5.05 3.41 9.76 8 10.91 4.59-1.15 8-5.86 8-10.91V5l-8-3z"/>
            <path d="m9 12 2 2 4-4"/>
          </svg>
          <span>Masuk dengan SSO Damai Jaya</span>
        </a>
      @endif

      <div class="auth-footer">
        <span>Belum punya akun?</span>
        <a href="{{ route('register') }}" class="auth-link">Daftar Akun Baru</a>
      </div>
    </div>
  </main>

  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    (function () {
      const form = document.getElementById('auth-login-form');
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

      const ssoBtn = document.getElementById('btn-sso-login');
      ssoBtn?.addEventListener('click', () => {
        if (typeof Swal !== 'undefined') {
          Swal.fire({
            ...swalBase,
            width: 390,
            title: 'Menghubungkan ke SSO...',
            text: 'Mengarahkan ke server {{ $ssoHost ?? "app.damaijaya.my.id" }}...',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
          });
        }
      });

      form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        if (typeof Swal !== 'undefined') {
          Swal.fire({
            ...swalBase,
            width: 380,
            title: 'Memverifikasi Login...',
            text: 'Mohon tunggu sebentar...',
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
            const msg = firstErr || data?.message || 'Email atau password salah.';
            if (typeof Swal !== 'undefined') {
              await Swal.fire({ ...swalBase, icon: 'error', title: 'Login Gagal', text: msg });
            } else {
              alert(msg);
            }
            return;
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
