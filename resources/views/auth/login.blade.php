<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <title>Masuk — TEBAR</title>
  <link rel="icon" type="image/png" href="{{ asset('assets/images/tebar-icon.png') }}?v={{ filemtime(public_path('assets/images/tebar-icon.png')) }}" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Schibsted+Grotesk:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}?v={{ filemtime(public_path('assets/css/theme.css')) }}" />
  <style>
    .auth-body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; background:#f8fafc; padding:16px; }
    .auth-shell { width:100%; max-width:420px; }
    .auth-card { padding:28px; border-radius:16px; background:#fff; border:1px solid var(--border-subtle, #e2e8f0); box-shadow:0 12px 32px rgba(15,23,42,0.06); }
    .auth-sub { font-size:13px; color:var(--muted-text, #64748b); }
    .auth-form { display:flex; flex-direction:column; gap:14px; }
    .field-group label { display:block; font-size:13px; font-weight:600; margin-bottom:6px; color:var(--heading, #0f172a); }
    .field-control { width:100%; height:40px; padding:0 12px; border:1px solid var(--border, #cbd5e1); border-radius:10px; font-family:'JetBrains Mono', monospace; font-size:13px; box-sizing:border-box; }
    .auth-remember { display:flex; align-items:center; gap:8px; font-size:13px; color:var(--muted-text, #475569); cursor:pointer; }
    .auth-submit-btn { width:100%; height:40px; justify-content:center; font-size:14px; font-weight:600; }
    .auth-divider { display:flex; align-items:center; gap:10px; margin:16px 0; color:var(--muted-text, #94a3b8); font-size:12px; }
    .auth-divider::before, .auth-divider::after { content:''; flex:1; height:1px; background:var(--border-subtle, #e2e8f0); }
    .auth-sso-btn { display:flex; align-items:center; justify-content:center; gap:8px; width:100%; height:40px; border:1px solid var(--border, #cbd5e1); border-radius:10px; background:#f8fafc; color:var(--heading, #0f172a); font-weight:600; font-size:13.5px; text-decoration:none; }
    .auth-sso-btn:hover { background:#f1f5f9; }
  </style>
</head>
<body class="auth-body">
  <main class="auth-shell">
    <div class="card auth-card">
      <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:18px;">
        <div style="display:flex;align-items:center;gap:10px;">
          <img src="{{ asset('assets/images/tebar-icon.png') }}?v={{ filemtime(public_path('assets/images/tebar-icon.png')) }}" alt="TEBAR" style="height:40px;width:40px;object-fit:contain;" />
          <strong style="font-size:20px;font-weight:800;letter-spacing:-0.4px;color:var(--heading, #0f172a);">TEBAR</strong>
        </div>
        <p class="auth-sub" style="margin:0;">Kelola akun sosial media, postingan, dan WhatsApp Inbox Anda</p>
      </div>

      @if ($errors->any())
        <div class="alert-banner is-danger" role="alert" style="margin-bottom:14px;">{{ $errors->first() }}</div>
      @elseif (session('error'))
        <div class="alert-banner is-danger" role="alert" style="margin-bottom:14px;">{{ session('error') }}</div>
      @elseif (session('status'))
        <div class="alert-banner is-success" role="status" style="margin-bottom:14px;">{{ session('status') }}</div>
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

      <div class="auth-divider"><span>atau masuk dengan</span></div>
      <a href="{{ route('sso.redirect') }}" id="btn-sso-login" class="auth-sso-btn">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M12 2 4 5v6.09c0 5.05 3.41 9.76 8 10.91 4.59-1.15 8-5.86 8-10.91V5l-8-3z"/>
          <path d="m9 12 2 2 4-4"/>
        </svg>
        <span>Masuk dengan ERP Damai Jaya</span>
      </a>
    </div>
  </main>
</body>
</html>
