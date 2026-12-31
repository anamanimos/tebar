@extends('layouts.app')

@section('title', 'Automations — TEBAR')

@section('breadcrumb')
  <a href="{{ route('home') }}">Beranda</a>
  <span class="sep">&rsaquo;</span>
  <span>Interaksi</span>
  <span class="sep">&rsaquo;</span>
  <span class="current">Automations</span>
@endsection

@section('mobile-header')
  <header class="mobile-header">
    <div>
      <h1 style="margin:0;font-size:20px;font-weight:700;color:var(--foreground);">Automations</h1>
      <p style="margin:2px 0 0;font-size:11.5px;color:var(--muted-text);">Balas komentar dan DM secara otomatis</p>
    </div>
    <button type="button" class="btn-secondary js-sync-webhooks" style="height:32px;padding:0 11px;font-size:12px;">Sync</button>
  </header>
@endsection

@section('content')
  <style>
    .auto-platform-tabs {
      display: flex;
      align-items: center;
      gap: 6px;
      border-bottom: 1px solid var(--border);
      margin-bottom: 18px;
      overflow-x: auto;
      padding-bottom: 1px;
    }
    .auto-platform-tab {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 9px 14px;
      font-size: 13px;
      font-weight: 600;
      color: var(--muted-text);
      background: transparent;
      border: none;
      border-bottom: 2px solid transparent;
      cursor: pointer;
      white-space: nowrap;
      transition: all 140ms ease;
    }
    .auto-platform-tab:hover {
      color: var(--heading);
    }
    .auto-platform-tab.is-active {
      color: var(--primary);
      border-bottom-color: var(--primary);
    }
    .auto-panel[hidden] {
      display: none !important;
    }
    .auto-section-label {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      font-weight: 600;
      color: var(--muted-text);
      margin: 0 0 8px 0;
    }
    .auto-cards-2col {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
    }
    @media (max-width: 860px) {
      .auto-cards-2col {
        grid-template-columns: 1fr;
      }
    }
    .auto-cols-wrap {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 16px;
      align-items: start;
    }
    @media (max-width: 860px) {
      .auto-cols-wrap {
        grid-template-columns: 1fr;
      }
    }
    .auto-stack {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .auto-preset-card {
      width: 100%;
      text-align: left;
      background: var(--surface, #ffffff);
      border: 1px solid var(--border, #e2e8f0);
      border-radius: 12px;
      padding: 14px 16px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      transition: border-color 140ms ease, box-shadow 140ms ease, background-color 140ms ease;
    }
    .auto-preset-card:hover {
      border-color: #16a34a;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
    }
    .auto-preset-card.is-active {
      border-color: #16a34a;
      background: #fcfffd;
    }
    .auto-preset-body {
      min-width: 0;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .auto-preset-title {
      font-size: 13.5px;
      font-weight: 700;
      color: var(--heading);
      display: flex;
      align-items: center;
      gap: 7px;
      flex-wrap: wrap;
    }
    .auto-preset-sub {
      font-size: 12px;
      color: var(--muted-text);
    }
    .auto-preset-bubble {
      display: inline-block;
      align-self: flex-start;
      margin-top: 4px;
      padding: 6px 11px;
      border-radius: 10px;
      background: #f1f5f9;
      color: var(--heading);
      font-size: 12px;
      line-height: 1.45;
      max-width: 100%;
    }
    .auto-active-pill {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 2px 7px;
      border-radius: 999px;
      font-size: 10.5px;
      font-weight: 700;
      background: #ecfdf5;
      color: #065f46;
      border: 1px solid #a7f3d0;
    }
    .auto-switch {
      position: relative;
      display: inline-block;
      width: 38px;
      height: 22px;
      flex-shrink: 0;
    }
    .auto-switch input { opacity: 0; width: 0; height: 0; }
    .auto-switch-slider {
      position: absolute;
      cursor: pointer;
      inset: 0;
      background: #cbd5e1;
      border-radius: 999px;
      transition: .2s;
    }
    .auto-switch-slider:before {
      content: "";
      position: absolute;
      height: 16px;
      width: 16px;
      left: 3px;
      bottom: 3px;
      background: #fff;
      border-radius: 50%;
      transition: .2s;
      box-shadow: 0 1px 2px rgba(0, 0, 0, .2);
    }
    .auto-switch input:checked + .auto-switch-slider {
      background: #16a34a;
    }
    .auto-switch input:checked + .auto-switch-slider:before {
      transform: translateX(16px);
    }

    /* Static Modal matching Reference Screenshot 2 */
    .auto-modal-card {
      max-width: 820px;
      width: 100%;
      max-height: calc(100vh - 34px);
      display: flex;
      flex-direction: column;
      border-radius: 14px;
    }
    .auto-modal-split {
      display: grid;
      grid-template-columns: minmax(0, 1.35fr) minmax(240px, 0.85fr);
      gap: 20px;
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      padding: 18px 22px;
    }
    @media (max-width: 780px) {
      .auto-modal-split {
        grid-template-columns: 1fr;
      }
    }
    .auto-acct-picker-wrap {
      position: relative;
      flex-shrink: 0;
    }
    .auto-acct-pill-btn {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      height: 32px;
      padding: 0 10px 0 6px;
      border-radius: 9px;
      border: 1px solid var(--border, #e2e8f0);
      background: #ffffff;
      color: var(--heading);
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      max-width: 225px;
    }
    .auto-acct-pill-btn:hover {
      border-color: #94a3b8;
    }
    .auto-acct-popover {
      position: absolute;
      right: 0;
      top: calc(100% + 6px);
      width: 280px;
      background: #ffffff;
      border: 1px solid var(--border, #e2e8f0);
      border-radius: 11px;
      box-shadow: 0 16px 36px rgba(15, 23, 42, 0.16);
      padding: 8px;
      z-index: 40;
      display: none;
    }
    .auto-acct-popover.is-open {
      display: block;
    }
    .auto-acct-popover-list {
      max-height: 195px;
      overflow-y: auto;
      display: flex;
      flex-direction: column;
      gap: 2px;
      margin-top: 6px;
    }
    .auto-acct-opt {
      width: 100%;
      border: none;
      background: transparent;
      border-radius: 8px;
      padding: 7px 8px;
      display: flex;
      align-items: center;
      gap: 8px;
      text-align: left;
      cursor: pointer;
    }
    .auto-acct-opt:hover {
      background: #f8fafc;
    }
    .auto-acct-opt.is-selected {
      background: #ecfdf5;
    }
    .auto-seg-3 {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 3px;
      padding: 3px;
      border-radius: 9px;
      background: #f1f5f9;
    }
    .auto-seg-3 button {
      height: 30px;
      border: none;
      border-radius: 7px;
      background: transparent;
      font-size: 12px;
      font-weight: 600;
      color: #64748b;
      cursor: pointer;
    }
    .auto-seg-3 button.is-active {
      background: #ffffff;
      color: var(--heading);
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
    }
    .auto-action-row {
      padding: 11px 13px;
      border-radius: 10px;
      border: 1px solid var(--border, #e2e8f0);
      background: #ffffff;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .auto-action-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }
    .auto-preview-box {
      border: 1px solid var(--border, #e2e8f0);
      border-radius: 12px;
      background: #ffffff;
      overflow: hidden;
    }
    .auto-preview-head {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 10px 12px;
      border-bottom: 1px solid var(--border-subtle, #f1f5f9);
      font-size: 12.5px;
      font-weight: 700;
      color: var(--heading);
    }
    .auto-preview-body {
      padding: 12px;
      display: flex;
      flex-direction: column;
      gap: 9px;
      min-height: 185px;
      background: #fafbfc;
    }
    .auto-bubble-in {
      align-self: flex-end;
      background: #00795E;
      color: #ffffff;
      font-size: 12px;
      padding: 7px 12px;
      border-radius: 14px 14px 4px 14px;
      max-width: 85%;
    }
    .auto-bubble-out {
      align-self: flex-start;
      background: #f1f5f9;
      color: var(--heading);
      font-size: 12px;
      line-height: 1.45;
      padding: 9px 12px;
      border-radius: 14px 14px 14px 4px;
      max-width: 92%;
      white-space: pre-line;
    }
    .auto-bubble-sys {
      align-self: center;
      background: #eef2ff;
      color: #3730a3;
      font-size: 11px;
      font-weight: 600;
      padding: 4px 10px;
      border-radius: 999px;
    }
  </style>

  @php
    $scrollLikeStats = $scrollLikeStats ?? [];
    $igAccountsState = $igConnections->map(function ($conn) use ($rulesMap, $remoteStatus, $agents, $templates, $scrollLikeStats) {
        $handle = '@'.($conn->username ?: $conn->session_name);
        $remoteSess = $remoteStatus['by_session'][$conn->session_name] ?? ['realtime' => [], 'followers' => []];

        $flRule = $rulesMap[$conn->id.':new_follower'] ?? null;
        $flRemoteOn = ! empty($remoteSess['followers']['enabled']);
        $flOn = $flRule ? (bool) $flRule->is_enabled : $flRemoteOn;
        $flVariants = is_array($flRule?->message_variants)
            ? array_values($flRule->message_variants)
            : ["Halo Kak @{{nama}}, terima kasih sudah follow {$handle}! Ada yang bisa kami bantu?"];

        $rtRule = $rulesMap[$conn->id.':auto_reply_dm'] ?? null;
        $rtRemoteOn = ! empty($remoteSess['realtime']['enabled']);
        $rtOn = $rtRule ? (bool) $rtRule->is_enabled : $rtRemoteOn;
        $rtVariants = is_array($rtRule?->message_variants)
            ? array_values($rtRule->message_variants)
            : ["Halo Kak @{{nama}}, terima kasih sudah menghubungi {$handle}! Kami akan membalas secepatnya ya."];
        $rtKeywords = is_array($rtRule?->keyword_filters) ? implode(', ', $rtRule->keyword_filters) : '';

        $rtAgentName = $rtRule?->agent_id ? $agents->firstWhere('id', $rtRule->agent_id)?->name : null;

        $slRule = $rulesMap[$conn->id.':scroll_like'] ?? null;
        $slStat = $scrollLikeStats[(int) $conn->id] ?? ['hour' => 0, 'day' => 0];

        $grRule = $rulesMap[$conn->id.':auto_growth'] ?? null;
        $grStat = $growthStats[(int) $conn->id] ?? ['follow_hour' => 0, 'like_hour' => 0];
        $grSourcesText = collect(is_array($grRule?->discovery_sources) ? $grRule->discovery_sources : [])
            ->map(fn ($s) => is_array($s) ? trim(($s['keyword'] ?? '').' | '.($s['source'] ?? 'hashtag_recent')) : '')
            ->filter()
            ->implode("\n");

        return [
            'id' => (int) $conn->id,
            'session_name' => (string) $conn->session_name,
            'handle' => $handle,
            'display_name' => (string) ($conn->display_name ?: $handle),
            'avatar_url' => $conn->avatar_url ? route('api.dm.avatar', ['u' => $conn->avatar_url, 'n' => ltrim($handle, '@')]) : '',
            'initial' => strtoupper(substr(ltrim($handle, '@'), 0, 1) ?: 'I'),
            'status' => (string) $conn->status,
            'has_proxy' => trim((string) ($conn->proxy ?? '')) !== '',
            'new_follower' => [
                'is_enabled' => $flOn,
                'remote_enabled' => $flRemoteOn,
                'interval_minutes' => (int) ($flRule?->interval_minutes ?? 60),
                'fetch_amount' => (int) ($flRule?->fetch_amount ?? 50),
                'wa_template_id' => $flRule?->wa_template_id ? (string) $flRule->wa_template_id : '',
                'variants' => $flVariants,
                'seed_existing' => $flRule ? (bool) $flRule->seed_existing : true,
                'skip_already_dmed' => $flRule ? (bool) $flRule->skip_already_dmed : true,
                'last_triggered_wib' => $flRule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_error' => $flRule?->last_error,
            ],
            'auto_reply_dm' => [
                'is_enabled' => $rtOn,
                'remote_enabled' => $rtRemoteOn,
                'reply_mode' => (string) ($rtRule?->reply_mode ?? 'template'),
                'agent_id' => $rtRule?->agent_id ? (string) $rtRule->agent_id : '',
                'agent_name' => $rtAgentName,
                'wa_template_id' => $rtRule?->wa_template_id ? (string) $rtRule->wa_template_id : '',
                'variants' => $rtVariants,
                'keyword_filters_text' => $rtKeywords,
                'ignore_self' => $rtRule ? (bool) $rtRule->ignore_self : true,
                'cooldown_minutes' => (int) ($rtRule?->cooldown_minutes ?? 1440),
                'last_triggered_wib' => $rtRule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_error' => $rtRule?->last_error,
            ],
            'scroll_like' => [
                'is_enabled' => $slRule ? (bool) $slRule->is_enabled : false,
                'scroll_source' => (string) ($slRule?->scroll_source ?? 'feed'),
                'scroll_hashtag' => (string) ($slRule?->scroll_hashtag ?? ''),
                'max_likes_per_hour' => (int) ($slRule?->max_likes_per_hour ?? 10),
                'max_likes_per_day' => (int) ($slRule?->max_likes_per_day ?? 60),
                'delay_min_seconds' => (int) ($slRule?->delay_min_seconds ?? 180),
                'delay_max_seconds' => (int) ($slRule?->delay_max_seconds ?? 480),
                'active_hours_enabled' => $slRule ? (bool) $slRule->active_hours_enabled : true,
                'active_start_time' => (string) ($slRule?->active_start_time ?? '08:00'),
                'active_end_time' => (string) ($slRule?->active_end_time ?? '21:00'),
                'likes_last_hour' => (int) ($slStat['hour'] ?? 0),
                'likes_today' => (int) ($slStat['day'] ?? 0),
                'ai_filter_enabled' => $slRule ? (bool) $slRule->ai_filter_enabled : false,
                'ai_filter_prompt' => (string) ($slRule?->ai_filter_prompt ?? ''),
                'ai_min_score' => (int) ($slRule?->ai_min_score ?? 70),
                'blacklist_text' => is_array($slRule?->blacklist_keywords) ? implode(', ', $slRule->blacklist_keywords) : '',
                'next_run_wib' => $slRule?->next_run_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_triggered_wib' => $slRule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_error' => $slRule?->last_error,
            ],
            'auto_growth' => [
                'is_enabled' => $grRule ? (bool) $grRule->is_enabled : false,
                'follow' => is_array($grRule?->growth_actions) ? ! empty($grRule->growth_actions['follow']) : true,
                'like' => is_array($grRule?->growth_actions) ? ! empty($grRule->growth_actions['like']) : true,
                'likes_per_target' => (int) ($grRule?->likes_per_target ?? 2),
                'sources_text' => $grSourcesText,
                'target_group_id' => $grRule?->target_group_id ? (string) $grRule->target_group_id : '',
                'auto_create_group' => $grRule ? (bool) ($grRule->auto_create_group ?? true) : true,
                'ai_filter_enabled' => $grRule ? (bool) ($grRule->ai_filter_enabled ?? true) : true,
                'ai_filter_prompt' => (string) ($grRule?->ai_filter_prompt ?? ($businessProfile?->buildDefaultRelevancePrompt() ?? '')),
                'ai_min_score' => (int) ($grRule?->ai_min_score ?? 70),
                'blacklist_text' => is_array($grRule?->blacklist_keywords) ? implode(', ', $grRule->blacklist_keywords) : '',
                'skip_private_accounts' => $grRule ? (bool) ($grRule->skip_private_accounts ?? true) : true,
                'max_follows_per_hour' => (int) ($grRule?->max_follows_per_hour ?? 5),
                'max_follows_per_day' => (int) ($grRule?->max_follows_per_day ?? 25),
                'max_likes_per_hour' => (int) ($grRule?->max_likes_per_hour ?? 10),
                'max_likes_per_day' => (int) ($grRule?->max_likes_per_day ?? 60),
                'delay_min_seconds' => (int) ($grRule?->delay_min_seconds ?? 180),
                'delay_max_seconds' => (int) ($grRule?->delay_max_seconds ?? 420),
                'active_hours_enabled' => $grRule ? (bool) $grRule->active_hours_enabled : true,
                'active_start_time' => (string) ($grRule?->active_start_time ?? '08:00'),
                'active_end_time' => (string) ($grRule?->active_end_time ?? '21:00'),
                'follows_last_hour' => (int) ($grStat['follow_hour'] ?? 0),
                'likes_last_hour' => (int) ($grStat['like_hour'] ?? 0),
                'next_run_wib' => $grRule?->next_run_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_triggered_wib' => $grRule?->last_triggered_at?->setTimezone('Asia/Jakarta')->format('d M H:i').' WIB',
                'last_error' => $grRule?->last_error,
            ],
        ];
    })->values()->all();

    $activeAiDm = array_values(array_filter($igAccountsState, fn ($a) => $a['auto_reply_dm']['is_enabled'] && $a['auto_reply_dm']['reply_mode'] === 'agent'));
    $activeKwDm = array_values(array_filter($igAccountsState, fn ($a) => $a['auto_reply_dm']['is_enabled'] && $a['auto_reply_dm']['reply_mode'] === 'template' && trim($a['auto_reply_dm']['keyword_filters_text']) !== ''));
    $activeFirstDm = array_values(array_filter($igAccountsState, fn ($a) => $a['auto_reply_dm']['is_enabled'] && $a['auto_reply_dm']['reply_mode'] === 'template' && trim($a['auto_reply_dm']['keyword_filters_text']) === ''));
    $activeNewFollower = array_values(array_filter($igAccountsState, fn ($a) => $a['new_follower']['is_enabled']));
    $activeScrollFeed = array_values(array_filter($igAccountsState, fn ($a) => $a['scroll_like']['is_enabled'] && $a['scroll_like']['scroll_source'] === 'feed'));
    $activeScrollExplore = array_values(array_filter($igAccountsState, fn ($a) => $a['scroll_like']['is_enabled'] && $a['scroll_like']['scroll_source'] !== 'feed'));
    $activeAutoGrowth = array_values(array_filter($igAccountsState, fn ($a) => $a['auto_growth']['is_enabled']));

    $bizProfileState = $businessProfile ? [
        'business_name' => (string) ($businessProfile->business_name ?? ''),
        'industry' => (string) ($businessProfile->industry ?? ''),
        'business_description' => (string) ($businessProfile->business_description ?? ''),
        'ideal_audience' => (string) ($businessProfile->ideal_audience ?? ''),
        'avoid_audience' => (string) ($businessProfile->avoid_audience ?? ''),
        'target_locations' => (string) ($businessProfile->target_locations ?? ''),
        'brand_tone' => (string) ($businessProfile->brand_tone ?? ''),
        'suggested_keywords' => is_array($businessProfile->suggested_keywords) ? $businessProfile->suggested_keywords : [],
        'ai_strategy_summary' => (string) ($businessProfile->ai_strategy_summary ?? ''),
        'default_relevance_prompt' => $businessProfile->buildDefaultRelevancePrompt(),
    ] : null;

    $dmSummary = $dmStatsData['summary'] ?? [];
    $dmCampaigns = $dmStatsData['campaigns'] ?? [];
    $dmGroups = $dmTargetGroups ?? [];
    $dmSendersCount = (int) ($dmSendersCount ?? 0);
  @endphp

  <!-- Clean Page Header matching Reference Screenshot 1 -->
  <div class="section-header-bar" style="margin-bottom:14px;">
    <div>
      <h1 class="section-title" style="font-size:21px;margin:0;">Automations</h1>
      <p class="section-sub" style="margin:3px 0 0;">Balas DM, sambut follower baru, warm-up, dan jalankan Campaign DM Automation.</p>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
      <a href="{{ route('templates.index') }}" class="btn-secondary" style="height:34px;padding:0 12px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
        <span>Template</span>
      </a>
      <button type="button" class="btn-secondary js-sync-webhooks" style="height:34px;padding:0 12px;font-size:12.5px;">Sync Status</button>
    </div>
  </div>

  <!-- Per-Platform Tabs -->
  <nav class="auto-platform-tabs" role="tablist" aria-label="Platform Automation">
    <button type="button" class="auto-platform-tab {{ $activePlatform === 'instagram' ? 'is-active' : '' }}" data-auto-platform="instagram">
      <span>Instagram (Aiograpi)</span>
      <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ count($igAccountsState) }} akun</span>
    </button>
    <button type="button" class="auto-platform-tab {{ $activePlatform === 'whatsapp' ? 'is-active' : '' }}" data-auto-platform="whatsapp">
      <span>WhatsApp (GOWA)</span>
      <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ $waConnections->count() }} akun</span>
    </button>
  </nav>

  <!-- PLATFORM 1: INSTAGRAM (AIOGRAPI) -->
  <div id="auto-panel-instagram" class="auto-panel" @if($activePlatform !== 'instagram') hidden @endif>
    <div style="margin-bottom:14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
      <div>
        <h2 style="margin:0;font-size:15.5px;font-weight:700;color:var(--heading);">Automation Instagram</h2>
        <p style="margin:2px 0 0;font-size:12.5px;color:var(--muted-text);">Pilih satu kartu di bawah, pilih akun Instagram di modal, sesuaikan balasannya, lalu aktifkan.</p>
      </div>
    </div>

    <!-- Detail Bisnis Workspace & AI Keyword Advisor Card -->
    <section class="card" style="padding:14px 18px;margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;background:linear-gradient(135deg,#f8fafc 0%,#eff6ff 100%);border-color:var(--border-blue-tint);">
      <div style="min-width:0;flex:1;">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
          <strong style="font-size:13.5px;color:var(--heading);">
            Detail Bisnis Workspace: {{ !empty($bizProfileState['business_name']) ? $bizProfileState['business_name'] : 'Belum Diatur' }}
          </strong>
          @if (!empty($bizProfileState['industry']))
            <span class="badge-type">{{ $bizProfileState['industry'] }}</span>
          @endif
          @if (!empty($bizProfileState['suggested_keywords']))
            <span class="auto-active-pill">{{ count($bizProfileState['suggested_keywords']) }} saran keyword AI</span>
          @endif
        </div>
        <p style="margin:3px 0 0;font-size:12px;color:var(--muted-text);">
          {{ !empty($bizProfileState['ideal_audience'])
              ? 'Target: '.\Illuminate\Support\Str::limit($bizProfileState['ideal_audience'], 130)
              : 'Lengkapi detail bisnis workspace agar AI otomatis menyarankan kata kunci Auto-Follow, Auto-Like, & filter prospek relevan.' }}
        </p>
      </div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <button type="button" class="btn-secondary" id="btn-open-biz-profile-modal" style="height:33px;padding:0 13px;font-size:12.5px;background:#fff;">
          {{ $bizProfileState ? 'Kelola Detail Bisnis & Saran AI' : '+ Atur Detail Bisnis & Saran AI' }}
        </button>
      </div>
    </section>

    @if (empty($igAccountsState))
      <section class="card" style="padding:28px 20px;text-align:center;margin-bottom:18px;">
        <strong style="font-size:14px;color:var(--heading);display:block;margin-bottom:4px;">Belum ada akun Instagram Aiograpi di workspace ini</strong>
        <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted-text);">Hubungkan akun Instagram lewat Session ID atau Session JSON di halaman Akun untuk mulai mengaktifkan automasi.</p>
        <a href="{{ route('akun.index') }}" class="btn-primary" style="height:34px;padding:0 14px;font-size:12.5px;text-decoration:none;display:inline-flex;align-items:center;">Hubungkan Akun Instagram</a>
      </section>
    @endif

    <!-- Group 1: Dijawab AI (matching Screenshot 1) -->
    <div style="margin-bottom:18px;">
      <div class="auto-section-label">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l1.9 4.5L18.5 9l-4.6 1.5L12 15l-1.9-4.5L5.5 9l4.6-1.5L12 3z"/></svg>
        <span>Dijawab AI</span>
      </div>

      <div class="auto-cards-2col">
        <button type="button" class="auto-preset-card js-open-preset {{ count($activeAiDm) > 0 ? 'is-active' : '' }}" data-preset="ai_dm" {{ empty($igAccountsState) ? 'disabled' : '' }}>
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Balas semua DM dengan AI</span>
              @if (count($activeAiDm) > 0)
                <span class="auto-active-pill">{{ count($activeAiDm) }} aktif</span>
              @endif
            </div>
            <div class="auto-preset-sub">DM apa saja yang masuk secara realtime (MQTT)</div>
            <span class="auto-preset-bubble">&#10023; Agent menjawab dari instruksi dan Knowledge-nya</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>

        <button type="button" class="auto-preset-card js-open-preset" data-preset="ai_dm_lead" {{ empty($igAccountsState) ? 'disabled' : '' }}>
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Agent AI CS &amp; Penjualan DM</span>
            </div>
            <div class="auto-preset-sub">DM bertopik harga, stok, atau pemesanan produk</div>
            <span class="auto-preset-bubble">&#10023; Agent membalas + cek kata kunci pemicu &amp; handoff</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>
      </div>
    </div>

    <!-- Group 2: Two Columns like Screenshot 1 (Follower Baru & DM) -->
    <div class="auto-cols-wrap" style="margin-bottom:20px;">
      <!-- Kolom Kiri: Auto DM Follower Baru -->
      <div>
        <div class="auto-section-label">Follower Baru (Auto DM)</div>
        <div class="auto-stack">
          <button type="button" class="auto-preset-card js-open-preset {{ count($activeNewFollower) > 0 ? 'is-active' : '' }}" data-preset="follower_welcome" {{ empty($igAccountsState) ? 'disabled' : '' }}>
            <div class="auto-preset-body">
              <div class="auto-preset-title">
                <span>Sambut follower baru (Auto DM)</span>
                @if (count($activeNewFollower) > 0)
                  <span class="auto-active-pill">{{ count($activeNewFollower) }} aktif</span>
                @endif
              </div>
              <div class="auto-preset-sub">Setiap ada follower baru terdeteksi (seed_existing aktif)</div>
              <span class="auto-preset-bubble">Halo Kak @{{nama}}, terima kasih sudah follow! Ada yang bisa kami bantu?</span>
            </div>
            <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
          </button>

          <button type="button" class="auto-preset-card js-open-preset" data-preset="follower_promo" {{ empty($igAccountsState) ? 'disabled' : '' }}>
            <div class="auto-preset-body">
              <div class="auto-preset-title">
                <span>Kirim katalog ke follower baru</span>
              </div>
              <div class="auto-preset-sub">Follower baru, sapaan ramah + info katalog</div>
              <span class="auto-preset-bubble">Makasih sudah follow kami! Kalau butuh katalog atau info produk, tinggal balas DM ini ya &#128071;</span>
            </div>
            <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
          </button>
        </div>
      </div>

      <!-- Kolom Kanan: DM Masuk -->
      <div>
        <div class="auto-section-label">DM Masuk (Teks / Template)</div>
        <div class="auto-stack">
          <button type="button" class="auto-preset-card js-open-preset {{ count($activeKwDm) > 0 ? 'is-active' : '' }}" data-preset="dm_keyword" {{ empty($igAccountsState) ? 'disabled' : '' }}>
            <div class="auto-preset-body">
              <div class="auto-preset-title">
                <span>Balas otomatis DM dengan kata kunci</span>
                @if (count($activeKwDm) > 0)
                  <span class="auto-active-pill">{{ count($activeKwDm) }} aktif</span>
                @endif
              </div>
              <div class="auto-preset-sub">DM &ldquo;harga&rdquo;, &ldquo;katalog&rdquo;, &ldquo;order&rdquo;</div>
              <span class="auto-preset-bubble">Halo kak, terima kasih sudah tanya! Untuk info harga &amp; katalog lengkap...</span>
            </div>
            <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
          </button>

          <button type="button" class="auto-preset-card js-open-preset {{ count($activeFirstDm) > 0 ? 'is-active' : '' }}" data-preset="dm_first" {{ empty($igAccountsState) ? 'disabled' : '' }}>
            <div class="auto-preset-body">
              <div class="auto-preset-title">
                <span>Sambut DM pertama</span>
                @if (count($activeFirstDm) > 0)
                  <span class="auto-active-pill">{{ count($activeFirstDm) }} aktif</span>
                @endif
              </div>
              <div class="auto-preset-sub">DM apa saja, sekali sehari per pengirim</div>
              <span class="auto-preset-bubble">Halo kak, terima kasih sudah menghubungi kami! Kami akan membalas secepatnya ya.</span>
            </div>
            <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Group 3: Engagement & Warm-Up (Scroll Feed/Explore/Reels & Auto-Like) -->
    <div style="margin-bottom:20px;">
      <div class="auto-section-label">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
        <span>Engagement &amp; Warm-Up (Scroll &amp; Auto-Like)</span>
      </div>

      <div class="auto-cards-2col">
        <button type="button" class="auto-preset-card js-open-preset {{ count($activeScrollFeed) > 0 ? 'is-active' : '' }}" data-preset="scroll_feed" {{ empty($igAccountsState) ? 'disabled' : '' }}>
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Scroll Beranda &amp; Auto-Like</span>
              @if (count($activeScrollFeed) > 0)
                <span class="auto-active-pill">{{ count($activeScrollFeed) }} aktif</span>
              @endif
            </div>
            <div class="auto-preset-sub">Maks 10 like/jam · jeda acak 3–8 mnt · jam aktif WIB</div>
            <span class="auto-preset-bubble">&hearts; Scroll beranda otomatis dan menyukai postingan baru secara natural</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>

        <button type="button" class="auto-preset-card js-open-preset {{ count($activeScrollExplore) > 0 ? 'is-active' : '' }}" data-preset="scroll_explore" {{ empty($igAccountsState) ? 'disabled' : '' }}>
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Scroll Explore / Reels / Hashtag &amp; Like</span>
              @if (count($activeScrollExplore) > 0)
                <span class="auto-active-pill">{{ count($activeScrollExplore) }} aktif</span>
              @endif
            </div>
            <div class="auto-preset-sub">Explore, Reels, atau #hashtag pilihan · waktu acak + jam aktif</div>
            <span class="auto-preset-bubble">&hearts; Tingkatkan jangkauan &amp; pemanasan akun sesuai niche</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>

        <button type="button" class="auto-preset-card js-open-preset {{ count($activeAutoGrowth) > 0 ? 'is-active' : '' }}" data-preset="auto_growth" {{ empty($igAccountsState) ? 'disabled' : '' }}>
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Auto-Follow &amp; Auto-Like Target Relevan (AI Filter)</span>
              @if (count($activeAutoGrowth) > 0)
                <span class="auto-active-pill">{{ count($activeAutoGrowth) }} aktif</span>
              @endif
            </div>
            <div class="auto-preset-sub">Riset keyword &rarr; saring AI &rarr; auto buat Grup Target &rarr; Follow &amp; Like aman</div>
            <span class="auto-preset-bubble">&#10023; Otomatis mencari prospek sesuai Detail Bisnis Workspace</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </button>
      </div>
    </div>

    <!-- Group 4: DM Automation (Campaign Broadcast & Riset Grup Target) -->
    <div style="margin-bottom:20px;">
      <div class="auto-section-label">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
        <span>DM Automation (Broadcast Campaign &amp; Riset Target)</span>
      </div>

      <div class="auto-cards-2col">
        <a href="{{ route('dm.index') }}" class="auto-preset-card {{ ($dmSummary['running_campaigns'] ?? 0) > 0 ? 'is-active' : '' }}" style="text-decoration:none;">
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Kelola Campaign DM Automation</span>
              @if (($dmSummary['running_campaigns'] ?? 0) > 0)
                <span class="auto-active-pill">{{ $dmSummary['running_campaigns'] }} berjalan</span>
              @endif
            </div>
            <div class="auto-preset-sub">{{ count($dmCampaigns) }} campaign &middot; {{ $dmSummary['total_sent'] ?? 0 }} DM terkirim &middot; batas aman per jam &amp; jeda acak</div>
            <span class="auto-preset-bubble">&#9993; Buka halaman DM Automation (Instagram): campaign, progress, kirim manual, &amp; statistik</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </a>

        <a href="{{ route('dm.targets.index') }}" class="auto-preset-card" style="text-decoration:none;">
          <div class="auto-preset-body">
            <div class="auto-preset-title">
              <span>Riset Keyword &amp; Grup Target DM</span>
              <span class="badge-type" style="font-size:11px;padding:1px 7px;">{{ count($dmGroups) }} grup</span>
            </div>
            <div class="auto-preset-sub">Cari akun per keyword, lokasi, likers, komentar, atau Chrome Extension</div>
            <span class="auto-preset-bubble">&#127919; Kurasi daftar target IG &amp; siap dipakai ke campaign</span>
          </div>
          <span style="color:var(--muted-text);font-size:16px;">&rsaquo;</span>
        </a>
      </div>
    </div>

    <!-- Compact Log Section (Collapsible / Searchable) -->
    <div id="ig-auto-logs-section" @if($logs->isEmpty()) hidden @endif>
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px;flex-wrap:wrap;">
        <h3 style="margin:0;font-size:14.5px;font-weight:700;color:var(--heading);">Riwayat Eksekusi Instagram</h3>
        <span style="font-size:12px;color:var(--muted-text);">Webhook: <code class="font-mono">{{ $webhookUrl }}</code></span>
      </div>

      @include('partials.filter-toolbar', [
        'searchId' => 'search-ig-auto-logs',
        'searchPlaceholder' => 'Cari @username, pesan masuk, atau balasan...',
        'modalTitle' => 'Filter Log Automation Instagram',
      ])

      <section class="card">
        <div class="table-wrap">
          <table class="hidro-table" id="ig-auto-logs-table" @if($logs->isEmpty()) style="display:none;" @endif>
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Event &amp; Akun</th>
                <th>Target / Pengirim</th>
                <th>Pesan Masuk &rarr; Balasan</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="ig-auto-logs-tbody">
              @foreach ($logs as $log)
                @php
                  $evLabel = match ($log->event_type) {
                      'follower.new' => 'Follower Baru',
                      'scroll.like' => 'Scroll & Like',
                      'growth.follow' => 'Auto-Follow',
                      'growth.like' => 'Auto-Like Target',
                      'growth.discovery' => 'Discovery AI',
                      default => 'DM Masuk',
                  };
                  $accLabel = $log->connection ? '@'.($log->connection->username ?: $log->connection->session_name) : '-';
                  $actorLabel = $log->actor_username ? '@'.ltrim($log->actor_username, '@') : ($log->actor_ig_user_id ?: '-');
                @endphp
                <tr
                  data-search="{{ strtolower($accLabel.' '.$actorLabel.' '.($log->incoming_text ?? '').' '.($log->reply_text ?? '')) }}"
                  data-event="{{ $log->event_type }}"
                  data-status="{{ $log->status }}"
                >
                  <td style="font-size:11.5px;color:var(--muted-text);white-space:nowrap;">{{ $log->executed_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</td>
                  <td>
                    <span class="badge-type">{{ $evLabel }}</span>
                    <div style="font-size:11.5px;color:var(--muted-text);margin-top:2px;">{{ $accLabel }}</div>
                  </td>
                  <td><strong style="font-size:12.5px;color:var(--heading);">{{ $actorLabel }}</strong></td>
                  <td style="max-width:340px;font-size:12px;">
                    @if ($log->incoming_text)
                      <div style="color:var(--muted-text);">In: {{ $log->incoming_text }}</div>
                    @endif
                    @if ($log->reply_text)
                      <div style="color:var(--heading);margin-top:2px;">Out: {{ $log->reply_text }}</div>
                    @endif
                    @if ($log->error_message)
                      <div style="color:#b91c1c;font-size:11px;margin-top:2px;">{{ $log->error_message }}</div>
                    @endif
                  </td>
                  <td>
                    @if ($log->status === 'sent')
                      <span class="badge-status connected"><span class="dot"></span><span>Terkirim</span></span>
                    @elseif ($log->status === 'failed')
                      <span class="badge-status offline"><span class="dot"></span><span>Gagal</span></span>
                    @else
                      <span class="badge-type">{{ ucfirst($log->status) }}</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>

          <div class="empty-state" id="ig-auto-logs-empty" @if($logs->isNotEmpty()) hidden @endif>
            <strong>Belum ada riwayat webhook Automation Instagram</strong>
            <span>Klik salah satu kartu automation di atas lalu aktifkan pada akun Instagram Anda.</span>
          </div>
        </div>
        <div class="table-footer">
          <span id="ig-auto-logs-footer-count">{{ $logs->count() }} log ditampilkan</span>
          <span class="font-mono">{{ ($remoteStatus['ok'] ?? false) ? 'Server Aiograpi Tersinkron' : 'Cek Status Aiograpi' }}</span>
        </div>
      </section>
    </div>
  </div>

  <!-- PLATFORM 2: WHATSAPP (GOWA) -->
  <div id="auto-panel-whatsapp" class="auto-panel" @if($activePlatform !== 'whatsapp') hidden @endif>
    <section class="card" style="padding:18px 20px;">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
          <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--heading);">Auto Respon WhatsApp (Agent AI &amp; GOWA)</h3>
          <p style="margin:2px 0 0;font-size:12px;color:var(--muted-text);">Perangkat WhatsApp di workspace ini dan Agent AI yang membalas pesan masuk otomatis.</p>
        </div>
        <a href="{{ route('agents.index') }}" class="btn-primary" style="height:32px;padding:0 13px;font-size:12px;text-decoration:none;display:inline-flex;align-items:center;">Kelola Agent AI</a>
      </div>

      @if ($waConnections->isEmpty())
        <div class="empty-state" style="padding:26px 14px;">
          <strong>Belum ada akun WhatsApp GOWA terhubung</strong>
          <span>Hubungkan perangkat WhatsApp di halaman Akun lalu pasang Agent AI untuk auto-reply pesan masuk.</span>
        </div>
      @else
        <div class="table-wrap">
          <table class="hidro-table">
            <thead>
              <tr>
                <th>Perangkat WhatsApp</th>
                <th>Status Koneksi</th>
                <th>Agent Auto-Respon Terpasang</th>
                <th style="text-align:right;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($waConnections as $wa)
                @php
                  $matchedAgents = $agents->filter(fn ($a) => in_array((int) $wa->id, array_map('intval', $a->wa_connection_ids ?? []), true));
                @endphp
                <tr>
                  <td>
                    <strong style="color:var(--heading);">{{ $wa->display_name ?: $wa->device_id }}</strong>
                    <div class="font-mono" style="font-size:11.5px;color:var(--muted-text);">{{ $wa->phone ?: $wa->device_id }}</div>
                  </td>
                  <td>
                    @if ($wa->status === 'connected')
                      <span class="badge-status connected"><span class="dot"></span><span>Terhubung</span></span>
                    @else
                      <span class="badge-status offline"><span class="dot"></span><span>{{ ucfirst($wa->status ?: 'Offline') }}</span></span>
                    @endif
                  </td>
                  <td>
                    @if ($matchedAgents->isEmpty())
                      <span style="font-size:12px;color:var(--muted-text);">Belum ada Agent terpasang</span>
                    @else
                      <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        @foreach ($matchedAgents as $ma)
                          <a href="{{ route('agents.show', $ma) }}" class="badge-type" style="text-decoration:none;{{ $ma->is_active ? 'background:#ecfdf5;color:#065f46;border-color:#a7f3d0;' : '' }}">
                            {{ $ma->name }} &middot; {{ $ma->is_active ? 'Aktif' : 'Nonaktif' }}
                          </a>
                        @endforeach
                      </div>
                    @endif
                  </td>
                  <td style="text-align:right;">
                    <a href="{{ route('agents.index') }}" class="btn-secondary" style="height:28px;padding:0 10px;font-size:11.5px;text-decoration:none;">Atur di Agent</a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>
  </div>

  <!-- MODAL STATIC 2-KOLOM + ACCOUNT PICKER (MATCHING REFERENCE SCREENSHOT 2) -->
  <div class="modal-backdrop" id="ig-automation-modal" role="dialog" aria-modal="true" aria-labelledby="ig-auto-modal-title" data-backdrop="static">
    <div class="modal-card auto-modal-card">
      <div class="modal-head" style="padding:16px 22px;">
        <div>
          <div style="font-size:11.5px;font-weight:600;color:var(--muted-text);" id="ig-auto-modal-eyebrow">Balasan DM otomatis</div>
          <h3 id="ig-auto-modal-title" style="margin:2px 0 0;font-size:17px;">Balas semua DM dengan AI</h3>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-ig-auto-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <div class="auto-modal-split">
        <!-- Kolom Kiri: Pengaturan & Account Picker -->
        <div style="display:flex;flex-direction:column;gap:14px;min-width:0;">
          <!-- Trigger + Account Picker Pill (inside modal) -->
          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;">
            <div style="min-width:0;">
              <div style="font-size:13px;font-weight:700;color:var(--heading);" id="modal-trigger-heading">Ketika ada DM yang masuk ke akun ini</div>
              <div style="font-size:11.5px;color:var(--muted-text);margin-top:3px;line-height:1.45;" id="modal-trigger-sub">Pesan yang cocok akan langsung dibalas via webhook realtime Aiograpi.</div>
            </div>

            <div class="auto-acct-picker-wrap">
              <button type="button" class="auto-acct-pill-btn" id="btn-ig-account-picker" aria-expanded="false">
                <span id="picker-pill-avatar" class="ws-row-initial" style="width:20px;height:20px;font-size:10px;flex-shrink:0;">I</span>
                <span id="picker-pill-handle" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">@akun</span>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="flex-shrink:0;"><path d="m6 9 6 6 6-6"/></svg>
              </button>

              <div class="auto-acct-popover" id="ig-auto-account-picker">
                <input type="search" id="ig-picker-search" class="field-control" placeholder="Cari akun Instagram..." autocomplete="off" style="height:30px;font-size:12px;" />
                <div class="auto-acct-popover-list" id="ig-picker-options-list"></div>
              </div>
            </div>
          </div>

          <div id="modal-rule-last-error" style="display:none;padding:8px 11px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:11.5px;"></div>

          <!-- Paling sering (Segmented Cooldown / Interval) -->
          <div id="modal-box-freq">
            <div style="font-size:12.5px;font-weight:700;color:var(--heading);margin-bottom:6px;" id="modal-freq-label">Paling sering</div>
            <div class="auto-seg-3" id="modal-freq-segments"></div>
            <div style="font-size:11.5px;color:var(--muted-text);margin-top:5px;" id="modal-freq-hint">Orang yang mengirim banyak DM hanya dibalas sekali dalam rentang ini.</div>
          </div>

          <!-- Lakukan -->
          <div style="display:flex;flex-direction:column;gap:8px;">
            <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Lakukan</div>

            <!-- Agent AI Card (for Auto Respon DM) -->
            <div class="auto-action-row" id="modal-box-agent">
              <div class="auto-action-head">
                <div>
                  <div style="font-size:13px;font-weight:700;color:var(--heading);">&#10023; Balas dengan AI</div>
                  <div style="font-size:11.5px;color:var(--muted-text);margin-top:1px;">
                    @if ($agents->isEmpty())
                      Belum ada agent. Buat agent dulu, lalu pilih di sini.
                    @else
                      Agent AI menjawab otomatis memakai instruksi &amp; Knowledge.
                    @endif
                  </div>
                </div>
                <label class="auto-switch">
                  <input type="checkbox" id="modal-use-ai" />
                  <span class="auto-switch-slider"></span>
                </label>
              </div>
              @if ($agents->isEmpty())
                <div>
                  <a href="{{ route('agents.index') }}" style="font-size:12px;font-weight:700;color:var(--heading);text-decoration:underline;">Buat agent</a>
                </div>
              @else
                <div id="modal-agent-select-wrap" style="display:none;">
                  <select id="modal-rt-agent" class="field-control" style="height:34px;">
                    <option value="">-- Pilih Agent AI --</option>
                    @foreach ($agents as $ag)
                      <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->is_active ? 'Aktif' : 'Nonaktif' }})</option>
                    @endforeach
                  </select>
                </div>
              @endif
            </div>

            <!-- Filter Kata Kunci (optional for DM Reply) -->
            <div class="auto-action-row" id="modal-box-keywords">
              <div class="field-group" style="margin:0;">
                <label for="modal-rt-keywords" style="font-size:12.5px;font-weight:700;color:var(--heading);">Kata kunci pemicu (opsional, pisah koma)</label>
                <input type="text" id="modal-rt-keywords" class="field-control" placeholder="Kosong = balas semua DM masuk (cth: harga, katalog)" style="height:34px;" />
              </div>
              <label style="display:inline-flex;align-items:center;gap:7px;font-size:11.5px;color:var(--body);cursor:pointer;">
                <input type="checkbox" id="modal-rt-ignore-self" checked style="width:14px;height:14px;accent-color:var(--primary);" />
                <span>Abaikan pesan keluar dari akun sendiri (<code>ignore_self</code>)</span>
              </label>
            </div>

            <!-- Opsi Follower Baru (for New Follower DM) -->
            <div class="auto-action-row" id="modal-box-follower-opts" style="display:none;">
              <div class="auto-action-head">
                <div>
                  <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Catat follower lama saat mulai (<code>seed_existing</code>)</div>
                  <div style="font-size:11px;color:var(--muted-text);">Mencegah DM massal ke follower lama ketika pertama kali diaktifkan.</div>
                </div>
                <label class="auto-switch">
                  <input type="checkbox" id="modal-fl-seed" checked />
                  <span class="auto-switch-slider"></span>
                </label>
              </div>
              <div class="auto-action-head" style="padding-top:6px;border-top:1px solid var(--border-subtle);">
                <div>
                  <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Lewati akun yang sudah pernah di-DM</div>
                  <div style="font-size:11px;color:var(--muted-text);">Tidak mengirim ulang jika akun/sesi pengirim ini sudah pernah DM target yang sama (beda akun/workspace/sesi tetap boleh).</div>
                </div>
                <label class="auto-switch">
                  <input type="checkbox" id="modal-fl-skip-dmed" checked />
                  <span class="auto-switch-slider"></span>
                </label>
              </div>
            </div>

            <!-- Opsi Scroll & Auto-Like (rate limit + random delay + active hours WIB) -->
            <div id="modal-box-scroll-opts" style="display:none;flex-direction:column;gap:10px;">
              <div class="auto-action-row">
                <div class="field-group" style="margin:0;">
                  <label for="modal-sl-source" style="font-size:12.5px;font-weight:700;color:var(--heading);">Sumber Scroll Postingan</label>
                  <select id="modal-sl-source" class="field-control" style="height:34px;">
                    <option value="feed">Beranda (Home Feed)</option>
                    <option value="explore">Explore Reels</option>
                    <option value="reels">Reels Feed</option>
                    <option value="hashtag">Hashtag Tertentu (#tag)</option>
                  </select>
                </div>
                <div id="modal-sl-hashtag-wrap" style="display:none;">
                  <label for="modal-sl-hashtag" style="display:block;font-size:12px;font-weight:600;color:var(--heading);margin-bottom:4px;">Hashtag Target (tanpa #)</label>
                  <input type="text" id="modal-sl-hashtag" class="field-control" placeholder="cth: seragammalang" style="height:34px;" />
                </div>
              </div>

              <div class="auto-action-row">
                <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Batasan Aman &amp; Jeda Acak</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                  <div>
                    <label for="modal-sl-max-hour" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Maks Like / Jam</label>
                    <input type="number" id="modal-sl-max-hour" class="field-control" min="1" max="60" value="10" style="height:34px;" />
                  </div>
                  <div>
                    <label for="modal-sl-max-day" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Maks Like / Hari</label>
                    <input type="number" id="modal-sl-max-day" class="field-control" min="1" max="500" value="60" style="height:34px;" />
                  </div>
                  <div>
                    <label for="modal-sl-delay-min" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Jeda Min (detik)</label>
                    <input type="number" id="modal-sl-delay-min" class="field-control" min="30" max="3600" value="180" style="height:34px;" />
                  </div>
                  <div>
                    <label for="modal-sl-delay-max" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Jeda Maks (detik)</label>
                    <input type="number" id="modal-sl-delay-max" class="field-control" min="30" max="7200" value="480" style="height:34px;" />
                  </div>
                </div>
                <div style="font-size:11px;color:var(--muted-text);" id="modal-sl-rate-hint">Sistem otomatis melompati iklan &amp; post yang sudah pernah di-like.</div>
              </div>

              <div class="auto-action-row">
                <div class="auto-action-head">
                  <div>
                    <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Jam Aktif (WIB)</div>
                    <div style="font-size:11px;color:var(--muted-text);">Hanya berjalan di rentang jam aktif harian agar pola terlihat natural.</div>
                  </div>
                  <label class="auto-switch">
                    <input type="checkbox" id="modal-sl-active-enabled" checked />
                    <span class="auto-switch-slider"></span>
                  </label>
                </div>
                <div id="modal-sl-active-times-wrap" style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                  <div>
                    <label for="modal-sl-start-time" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Jam Mulai</label>
                    <input type="time" id="modal-sl-start-time" class="field-control" value="08:00" style="height:34px;" />
                  </div>
                  <div>
                    <label for="modal-sl-end-time" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Jam Selesai</label>
                    <input type="time" id="modal-sl-end-time" class="field-control" value="21:00" style="height:34px;" />
                  </div>
                </div>
              </div>

              <div class="auto-action-row">
                <div class="auto-action-head">
                  <div>
                    <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Filter Relevansi AI (Opsional)</div>
                    <div style="font-size:11px;color:var(--muted-text);">Saring caption &amp; profil sebelum Auto-Like agar tidak menyukai spam/kompetitor.</div>
                  </div>
                  <label class="auto-switch">
                    <input type="checkbox" id="modal-sl-ai-enabled" />
                    <span class="auto-switch-slider"></span>
                  </label>
                </div>
                <div id="modal-sl-ai-wrap" style="display:none;flex-direction:column;gap:8px;">
                  <div>
                    <label for="modal-sl-ai-prompt" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Kriteria Postingan yang Disukai</label>
                    <textarea id="modal-sl-ai-prompt" class="field-control" style="min-height:58px;padding:7px 9px;font-size:12px;" placeholder="cth: Sukai postingan sekolah, kantor, atau acara yang butuh seragam. Tolak sesama konveksi."></textarea>
                  </div>
                  <div>
                    <label for="modal-sl-blacklist" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Kata Blacklist Cepat (pisah koma)</label>
                    <input type="text" id="modal-sl-blacklist" class="field-control" style="height:32px;font-size:12px;" placeholder="cth: konveksi, reseller, slot, grosir" />
                  </div>
                </div>
              </div>
            </div>

            <!-- Opsi Auto-Follow & Auto-Like + Auto-Grouping (AI Filter) -->
            <div id="modal-box-growth-opts" style="display:none;flex-direction:column;gap:10px;">
              <div class="auto-action-row">
                <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Aksi Otomatis per Target Lolos Filter</div>
                <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;">
                    <input type="checkbox" id="modal-gr-do-follow" checked style="width:15px;height:15px;accent-color:var(--primary);" />
                    <span>Auto Follow</span>
                  </label>
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;cursor:pointer;">
                    <input type="checkbox" id="modal-gr-do-like" checked style="width:15px;height:15px;accent-color:var(--primary);" />
                    <span>Auto Like Post Terbaru</span>
                  </label>
                  <div style="display:inline-flex;align-items:center;gap:5px;font-size:12px;color:var(--muted-text);">
                    <span>Jumlah Like:</span>
                    <input type="number" id="modal-gr-likes-per-target" class="field-control" min="1" max="3" value="2" style="width:54px;height:28px;font-size:12px;" />
                  </div>
                </div>
              </div>

              <div class="auto-action-row">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                  <label for="modal-gr-sources" style="font-size:12.5px;font-weight:700;color:var(--heading);">Kata Kunci Target (1 per baris)</label>
                  <button type="button" class="filter-clear-link" id="btn-gr-use-ai-keywords" style="font-size:11.5px;font-weight:600;">&#10023; Isi dari Saran AI Workspace</button>
                </div>
                <textarea id="modal-gr-sources" class="field-control" style="min-height:76px;padding:8px 10px;font-size:12px;font-family:var(--font-mono);" placeholder="seragammalang | hashtag_recent&#10;hrdjakarta | search_users&#10;osissma | hashtag_top"></textarea>
                <div style="font-size:11px;color:var(--muted-text);">Format opsional: <code>kata kunci | sumber</code> (<code>hashtag_recent</code>, <code>hashtag_top</code>, <code>search_users</code>, <code>media_search</code>, <code>user_followers</code>).</div>
              </div>

              <div class="auto-action-row">
                <label for="modal-gr-group-id" style="font-size:12.5px;font-weight:700;color:var(--heading);">Grup Target Otomatis (Instagram Grouping)</label>
                <select id="modal-gr-group-id" class="field-control" style="height:34px;font-size:12.5px;">
                  <option value="">-- Buat Grup Target Otomatis untuk Akun Ini --</option>
                  @foreach ($dmGroups as $grp)
                    <option value="{{ $grp['id'] }}">{{ $grp['name'] }} ({{ $grp['selected_count'] }}/{{ $grp['total_count'] }})</option>
                  @endforeach
                </select>
                <div style="font-size:11px;color:var(--muted-text);">Akun yang lolos filter AI otomatis disimpan ke grup ini &rarr; bisa dipakai langsung untuk Campaign DM.</div>
              </div>

              <div class="auto-action-row">
                <div class="auto-action-head">
                  <div>
                    <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Filter Relevansi AI</div>
                    <div style="font-size:11px;color:var(--muted-text);">Hanya akun dengan skor AI &ge; threshold yang masuk grup &amp; di-follow/like.</div>
                  </div>
                  <label class="auto-switch">
                    <input type="checkbox" id="modal-gr-ai-enabled" checked />
                    <span class="auto-switch-slider"></span>
                  </label>
                </div>
                <div>
                  <label for="modal-gr-ai-prompt" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Kriteria Akun Target Relevan</label>
                  <textarea id="modal-gr-ai-prompt" class="field-control" style="min-height:62px;padding:7px 9px;font-size:12px;" placeholder="Jelaskan target akun yang relevan & yang harus ditolak AI..."></textarea>
                </div>
                <div style="display:grid;grid-template-columns:1fr 120px;gap:8px;">
                  <div>
                    <label for="modal-gr-blacklist" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Blacklist Kata (pisah koma)</label>
                    <input type="text" id="modal-gr-blacklist" class="field-control" style="height:32px;font-size:12px;" placeholder="konveksi, reseller, slot" />
                  </div>
                  <div>
                    <label for="modal-gr-ai-min-score" style="display:block;font-size:11.5px;color:var(--muted-text);margin-bottom:3px;">Min Skor AI</label>
                    <input type="number" id="modal-gr-ai-min-score" class="field-control" min="30" max="95" value="70" style="height:32px;font-size:12px;" />
                  </div>
                </div>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:11.5px;color:var(--body);cursor:pointer;">
                  <input type="checkbox" id="modal-gr-skip-private" checked style="width:14px;height:14px;accent-color:var(--primary);" />
                  <span>Lewati akun Instagram Private secara otomatis</span>
                </label>
              </div>

              <div class="auto-action-row">
                <div style="font-size:12.5px;font-weight:700;color:var(--heading);">Batas Keamanan Follow, Like &amp; Jam Aktif WIB</div>
                <div style="display:grid;grid-template-columns:repeat(3, 1fr);gap:8px;">
                  <div>
                    <label for="modal-gr-follow-hour" style="display:block;font-size:11px;color:var(--muted-text);margin-bottom:2px;">Follow/Jam</label>
                    <input type="number" id="modal-gr-follow-hour" class="field-control" min="1" max="30" value="5" style="height:32px;font-size:12px;" />
                  </div>
                  <div>
                    <label for="modal-gr-follow-day" style="display:block;font-size:11px;color:var(--muted-text);margin-bottom:2px;">Follow/Hari</label>
                    <input type="number" id="modal-gr-follow-day" class="field-control" min="1" max="150" value="25" style="height:32px;font-size:12px;" />
                  </div>
                  <div>
                    <label for="modal-gr-like-hour" style="display:block;font-size:11px;color:var(--muted-text);margin-bottom:2px;">Like/Jam</label>
                    <input type="number" id="modal-gr-like-hour" class="field-control" min="1" max="60" value="10" style="height:32px;font-size:12px;" />
                  </div>
                  <div>
                    <label for="modal-gr-like-day" style="display:block;font-size:11px;color:var(--muted-text);margin-bottom:2px;">Like/Hari</label>
                    <input type="number" id="modal-gr-like-day" class="field-control" min="1" max="300" value="60" style="height:32px;font-size:12px;" />
                  </div>
                  <div>
                    <label for="modal-gr-delay-min" style="display:block;font-size:11px;color:var(--muted-text);margin-bottom:2px;">Jeda Min (dtk)</label>
                    <input type="number" id="modal-gr-delay-min" class="field-control" min="45" max="3600" value="180" style="height:32px;font-size:12px;" />
                  </div>
                  <div>
                    <label for="modal-gr-delay-max" style="display:block;font-size:11px;color:var(--muted-text);margin-bottom:2px;">Jeda Maks (dtk)</label>
                    <input type="number" id="modal-gr-delay-max" class="field-control" min="45" max="7200" value="420" style="height:32px;font-size:12px;" />
                  </div>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding-top:4px;">
                  <label style="display:inline-flex;align-items:center;gap:6px;font-size:11.5px;color:var(--body);cursor:pointer;">
                    <input type="checkbox" id="modal-gr-active-enabled" checked style="width:14px;height:14px;accent-color:var(--primary);" />
                    <span>Aktif jam (WIB):</span>
                  </label>
                  <div style="display:flex;align-items:center;gap:6px;">
                    <input type="time" id="modal-gr-start-time" class="field-control" value="08:00" style="height:30px;font-size:12px;width:100px;" />
                    <span style="font-size:11.5px;color:var(--muted-text);">&ndash;</span>
                    <input type="time" id="modal-gr-end-time" class="field-control" value="21:00" style="height:30px;font-size:12px;width:100px;" />
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Kirim DM -->
          <div id="modal-box-dm-text" style="display:flex;flex-direction:column;gap:8px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
              <span style="font-size:12.5px;font-weight:700;color:var(--heading);">Kirim DM</span>
              <select id="modal-template-id" class="field-control" style="width:auto;max-width:210px;height:28px;font-size:11.5px;padding:0 8px;">
                <option value="">Teks Kustom</option>
                @foreach ($templates as $tpl)
                  <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                @endforeach
              </select>
            </div>

            <div id="modal-variants-container" style="display:flex;flex-direction:column;gap:7px;"></div>

            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:11.5px;color:var(--muted-text);">
              <span>Variabel: <code>@{{nama}}</code>, <code>@{{username}}</code>, <code>@{{akun}}</code></span>
              <span id="modal-char-count">0/1000</span>
            </div>

            <div>
              <button type="button" class="filter-clear-link" id="btn-modal-add-variant" style="font-size:12px;font-weight:600;color:var(--heading);">+ Tambah variasi kalimat</button>
            </div>
          </div>
        </div>

        <!-- Kolom Kanan: Pratinjau Live DM (matching Screenshot 2) -->
        <div>
          <div style="font-size:12.5px;font-weight:700;color:var(--heading);margin-bottom:8px;">Pratinjau</div>
          <div class="auto-preview-box">
            <div class="auto-preview-head">
              <span id="preview-avatar" class="ws-row-initial" style="width:24px;height:24px;font-size:10.5px;flex-shrink:0;">I</span>
              <span id="preview-handle" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">@akun</span>
            </div>
            <div class="auto-preview-body" id="auto-preview-body"></div>
          </div>
          <div style="margin-top:10px;font-size:11px;color:var(--muted-text);line-height:1.45;" id="preview-server-status">
            Status webhook Aiograpi: <strong>Nonaktif</strong>
          </div>
        </div>
      </div>

      <div class="modal-foot" style="justify-content:space-between;padding:12px 22px;border-top:1px solid var(--border-subtle);">
        <div>
          <button type="button" class="btn-secondary" id="btn-stop-ig-auto-modal" style="color:#b91c1c;display:none;">Matikan</button>
        </div>
        <div style="display:flex;gap:8px;">
          <button type="button" class="btn-secondary" id="btn-cancel-ig-auto-modal">Batal</button>
          <button type="button" class="btn-primary" id="btn-save-ig-auto-modal" style="background:#00795E;border-color:#00795E;">Simpan dan aktifkan</button>
        </div>
      </div>
    </div>
  </div>

  <!-- MODAL DETAIL BISNIS WORKSPACE & AI KEYWORD ADVISOR -->
  <div class="modal-backdrop" id="workspace-business-modal" role="dialog" aria-modal="true" aria-labelledby="biz-modal-title" data-backdrop="static">
    <div class="modal-card" style="max-width:740px;width:100%;max-height:90vh;display:flex;flex-direction:column;">
      <div class="modal-head" style="padding:16px 22px;flex-shrink:0;">
        <div>
          <div style="font-size:11.5px;font-weight:600;color:var(--muted-text);">AI Growth &amp; Targeting Advisor</div>
          <h3 id="biz-modal-title" style="margin:2px 0 0;font-size:17px;">Detail Bisnis Workspace &amp; Saran Kata Kunci AI</h3>
        </div>
        <button type="button" class="btn-icon" style="width:30px;height:30px;flex-shrink:0;" id="btn-close-biz-modal" aria-label="Tutup">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <div class="modal-body" style="padding:18px 22px;gap:12px;overflow-y:auto;">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="field-group">
            <label for="biz-name">Nama Bisnis / Brand *</label>
            <input type="text" id="biz-name" class="field-control" value="{{ $bizProfileState['business_name'] ?? '' }}" placeholder="cth: Seragam Malang / PT Maju Jaya" />
          </div>
          <div class="field-group">
            <label for="biz-industry">Bidang Usaha</label>
            <input type="text" id="biz-industry" class="field-control" value="{{ $bizProfileState['industry'] ?? '' }}" placeholder="cth: Konveksi Seragam & Wearpack" />
          </div>
        </div>

        <div class="field-group">
          <label for="biz-desc">Deskripsi Produk / Jasa &amp; Keunggulan *</label>
          <textarea id="biz-desc" class="field-control" style="min-height:68px;padding:8px 10px;" placeholder="Jelaskan apa yang dijual, minimal order, dan keunggulan utama...">{{ $bizProfileState['business_description'] ?? '' }}</textarea>
        </div>

        <div class="field-group">
          <label for="biz-ideal">Target Audiens Ideal (Akun yang Ingin Didekati) *</label>
          <textarea id="biz-ideal" class="field-control" style="min-height:60px;padding:8px 10px;" placeholder="cth: Kepala sekolah, pembina OSIS/Pramuka, HRD pabrik, panitia event, klinik...">{{ $bizProfileState['ideal_audience'] ?? '' }}</textarea>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="field-group">
            <label for="biz-avoid">Akun yang Harus Ditolak / Blacklist</label>
            <input type="text" id="biz-avoid" class="field-control" value="{{ $bizProfileState['avoid_audience'] ?? '' }}" placeholder="cth: Sesama konveksi, toko kain, reseller, spam" />
          </div>
          <div class="field-group">
            <label for="biz-loc">Area / Lokasi Fokus (Opsional)</label>
            <input type="text" id="biz-loc" class="field-control" value="{{ $bizProfileState['target_locations'] ?? '' }}" placeholder="cth: Malang, Surabaya, Jawa Timur" />
          </div>
        </div>

        <div id="biz-ai-result-box" style="padding:12px 14px;border-radius:10px;border:1px solid var(--border-blue-tint);background:var(--surface-blue-tint);{{ empty($bizProfileState['suggested_keywords']) ? 'display:none;' : '' }}">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
            <strong style="font-size:12.5px;color:var(--primary);">&#10023; Saran Strategi &amp; Kata Kunci AI</strong>
            <button type="button" class="btn-primary" id="btn-biz-apply-to-growth" style="height:28px;padding:0 11px;font-size:11.5px;">Terapkan ke Auto-Follow &amp; Like &rarr;</button>
          </div>
          <p id="biz-ai-summary" style="margin:0 0 8px;font-size:12px;color:var(--heading);line-height:1.45;">{{ $bizProfileState['ai_strategy_summary'] ?? '' }}</p>
          <div id="biz-ai-keywords-list" style="display:flex;flex-wrap:wrap;gap:6px;">
            @foreach (($bizProfileState['suggested_keywords'] ?? []) as $kwItem)
              <span class="badge-type" style="background:#fff;font-size:11.5px;">{{ $kwItem['keyword'] ?? '' }} &middot; {{ $kwItem['source'] ?? '' }} ({{ $kwItem['recommended_action'] ?? 'follow_and_like' }})</span>
            @endforeach
          </div>
        </div>
      </div>

      <div class="modal-foot" style="justify-content:space-between;padding:12px 22px;border-top:1px solid var(--border-subtle);flex-shrink:0;">
        <button type="button" class="btn-secondary" id="btn-cancel-biz-modal">Tutup</button>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <button type="button" class="btn-secondary" id="btn-save-biz-only">Simpan Detail Saja</button>
          <button type="button" class="btn-primary" id="btn-save-biz-with-ai">&#10023; Simpan &amp; Minta Saran AI</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    (() => {
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const saveUrl = @json(route('api.automations.ig.save'));
      const stopUrl = @json(route('api.automations.ig.stop'));
      const statusUrl = @json(route('api.automations.status'));
      const saveBizUrl = @json(route('api.automations.business_profile.save'));
      const igAccounts = @json($igAccountsState);
      let bizProfile = @json($bizProfileState);
      const swalClass = { popup: 'tebar-swal-popup', title: 'tebar-swal-title', htmlContainer: 'tebar-swal-html', actions: 'tebar-swal-actions', confirmButton: 'btn-primary', cancelButton: 'btn-secondary' };

      const PRESETS = {
        ai_dm: {
          eyebrow: 'Balasan DM otomatis',
          title: 'Balas semua DM dengan AI',
          type: 'auto_reply_dm',
          triggerHeading: 'Ketika ada DM yang tidak dijawab automation lain',
          triggerSub: 'Dilewati bila cocok dengan aturan lain atau kamu baru membalas manual.',
          replyMode: 'agent',
          cooldown: 1440,
          keywords: '',
          variants: ['Halo kak, terima kasih sudah menghubungi kami! Kami akan membalas secepatnya ya.'],
        },
        ai_dm_lead: {
          eyebrow: 'Balasan DM otomatis',
          title: 'Agent AI CS & Penjualan DM',
          type: 'auto_reply_dm',
          triggerHeading: 'Ketika ada DM bertopik harga, katalog, atau order',
          triggerSub: 'Agent AI membalas otomatis sesuai Knowledge produk Anda.',
          replyMode: 'agent',
          cooldown: 60,
          keywords: 'harga, katalog, pesan, order',
          variants: ['Halo kak! Boleh sebutkan kebutuhan seragamnya? Admin AI siap bantu.'],
        },
        follower_welcome: {
          eyebrow: 'Auto DM Follower Baru',
          title: 'Sambut follower baru (Auto DM)',
          type: 'new_follower',
          triggerHeading: 'Ketika ada akun baru yang mem-follow akun ini',
          triggerSub: 'Memakai seed_existing agar hanya follower baru setelah aktif yang menerima DM.',
          replyMode: 'template',
          interval: 60,
          variants: ['Halo Kak @{{nama}}, terima kasih sudah follow @{{akun}}! Ada yang bisa kami bantu?'],
        },
        follower_promo: {
          eyebrow: 'Auto DM Follower Baru',
          title: 'Kirim katalog ke follower baru',
          type: 'new_follower',
          triggerHeading: 'Ketika ada follower baru di Instagram',
          triggerSub: 'Mengirim pesan sambutan berisi informasi katalog dan layanan.',
          replyMode: 'template',
          interval: 60,
          variants: ['Makasih sudah follow kami Kak @{{nama}}! Kalau butuh katalog atau info produk, tinggal balas DM ini ya 👇'],
        },
        dm_keyword: {
          eyebrow: 'Balasan DM otomatis',
          title: 'Balas otomatis DM dengan kata kunci',
          type: 'auto_reply_dm',
          triggerHeading: 'Ketika ada DM mengandung kata kunci tertentu',
          triggerSub: 'Hanya membalas DM yang mengandung salah satu kata kunci di bawah.',
          replyMode: 'template',
          cooldown: 1440,
          keywords: 'harga, katalog, order',
          variants: ['Halo kak, terima kasih sudah tanya! Untuk info harga & katalog lengkap silakan balas kebutuhan Kakak ya.'],
        },
        dm_first: {
          eyebrow: 'Balasan DM otomatis',
          title: 'Sambut DM pertama',
          type: 'auto_reply_dm',
          triggerHeading: 'Ketika ada DM masuk pertama kali',
          triggerSub: 'Orang yang mengirim banyak DM hanya dibalas sekali dalam rentang waktu terpilih.',
          replyMode: 'template',
          cooldown: 1440,
          keywords: '',
          variants: ['Halo kak, terima kasih sudah menghubungi kami! Kami akan membalas secepatnya ya.'],
        },
        scroll_feed: {
          eyebrow: 'Engagement & Warm-Up',
          title: 'Scroll Beranda & Auto-Like',
          type: 'scroll_like',
          triggerHeading: 'Scroll beranda otomatis secara berkala',
          triggerSub: 'Berjalan terjadwal lewat Scheduler Laravel dengan batas per jam, jeda acak, & jam aktif WIB.',
          scrollSource: 'feed',
          maxHour: 10,
          maxDay: 60,
          delayMin: 180,
          delayMax: 480,
          activeEnabled: true,
          activeStart: '08:00',
          activeEnd: '21:00',
        },
        scroll_explore: {
          eyebrow: 'Engagement & Warm-Up',
          title: 'Scroll Explore / Reels / Hashtag & Like',
          type: 'scroll_like',
          triggerHeading: 'Scroll Explore / Reels / #Hashtag otomatis',
          triggerSub: 'Menyukai postingan relevan secara acak agar aktivitas akun tetap natural.',
          scrollSource: 'explore',
          maxHour: 8,
          maxDay: 50,
          delayMin: 240,
          delayMax: 540,
          activeEnabled: true,
          activeStart: '09:00',
          activeEnd: '21:00',
        },
        auto_growth: {
          eyebrow: 'AI Growth Engine & Auto-Grouping',
          title: 'Auto-Follow & Auto-Like Target Relevan',
          type: 'auto_growth',
          triggerHeading: 'Cari target sesuai keyword & filter relevansi AI',
          triggerSub: 'Kandidat yang lolos AI otomatis masuk Grup Target & di-Follow/Like bertahap sesuai jam aktif WIB.',
          follow: true,
          like: true,
          likesPerTarget: 2,
          minScore: 70,
          followHour: 5,
          followDay: 25,
          likeHour: 10,
          likeDay: 60,
          delayMin: 180,
          delayMax: 420,
          activeEnabled: true,
          activeStart: '08:00',
          activeEnd: '21:00',
        },
      };

      const DM_FREQ_OPTIONS = [
        { value: 60, label: 'Tiap jam' },
        { value: 1440, label: 'Sekali sehari' },
        { value: 10080, label: 'Sekali seminggu' },
      ];
      const FOLLOWER_FREQ_OPTIONS = [
        { value: 15, label: 'Tiap 15 mnt' },
        { value: 60, label: 'Tiap jam' },
        { value: 360, label: 'Tiap 6 jam' },
      ];

      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }

      // 1. Platform Tabs
      document.querySelectorAll('[data-auto-platform]').forEach((tab) => {
        tab.addEventListener('click', () => {
          const p = tab.dataset.autoPlatform;
          document.querySelectorAll('[data-auto-platform]').forEach((b) => b.classList.toggle('is-active', b.dataset.autoPlatform === p));
          document.querySelectorAll('.auto-panel').forEach((panel) => {
            panel.hidden = panel.id !== `auto-panel-${p}`;
          });
        });
      });

      // 2. Modal & Account Picker State
      const modal = document.getElementById('ig-automation-modal');
      const modalCard = modal?.querySelector('.modal-card');
      const pickerBtn = document.getElementById('btn-ig-account-picker');
      const pickerPopover = document.getElementById('ig-auto-account-picker');
      const pickerSearch = document.getElementById('ig-picker-search');
      const pickerList = document.getElementById('ig-picker-options-list');
      const variantsContainer = document.getElementById('modal-variants-container');
      const useAiSwitch = document.getElementById('modal-use-ai');
      const agentSelectWrap = document.getElementById('modal-agent-select-wrap');
      const saveBtn = document.getElementById('btn-save-ig-auto-modal');
      const stopBtn = document.getElementById('btn-stop-ig-auto-modal');

      let activePresetKey = 'ai_dm';
      let activeConnId = igAccounts[0]?.id ?? null;
      let activeType = 'auto_reply_dm';
      let selectedFreqValue = 1440;
      let modalVariants = [''];

      function getCurrentAccount() {
        return igAccounts.find((a) => Number(a.id) === Number(activeConnId)) || igAccounts[0] || null;
      }

      function renderVariantsInputs() {
        if (!variantsContainer) return;
        variantsContainer.innerHTML = modalVariants.map((txt, idx) => `
          <div style="display:flex;gap:6px;align-items:flex-start;">
            <textarea class="field-control js-modal-var-ta" data-vidx="${idx}" maxlength="1000" style="flex:1;min-height:76px;padding:9px 11px;resize:vertical;">${esc(txt)}</textarea>
            ${modalVariants.length > 1 ? `<button type="button" class="btn-icon js-rm-modal-var" data-vidx="${idx}" title="Hapus variasi" style="width:28px;height:28px;color:#b91c1c;margin-top:2px;">&times;</button>` : ''}
          </div>
        `).join('');

        variantsContainer.querySelectorAll('.js-modal-var-ta').forEach((ta) => {
          ta.addEventListener('input', () => {
            const i = Number(ta.dataset.vidx);
            modalVariants[i] = ta.value;
            updateCharAndPreview();
          });
        });
        variantsContainer.querySelectorAll('.js-rm-modal-var').forEach((btn) => {
          btn.addEventListener('click', () => {
            const i = Number(btn.dataset.vidx);
            modalVariants.splice(i, 1);
            if (modalVariants.length === 0) modalVariants = [''];
            renderVariantsInputs();
            updateCharAndPreview();
          });
        });
        updateCharAndPreview();
      }

      function renderFreqSegments() {
        const container = document.getElementById('modal-freq-segments');
        if (!container) return;
        const opts = activeType === 'new_follower' ? FOLLOWER_FREQ_OPTIONS : DM_FREQ_OPTIONS;
        if (!opts.some((o) => o.value === Number(selectedFreqValue))) {
          selectedFreqValue = opts[1].value;
        }
        container.innerHTML = opts.map((o) => `
          <button type="button" class="${Number(selectedFreqValue) === o.value ? 'is-active' : ''}" data-freq-val="${o.value}">${o.label}</button>
        `).join('');
        container.querySelectorAll('button').forEach((b) => {
          b.addEventListener('click', () => {
            selectedFreqValue = Number(b.dataset.freqVal);
            renderFreqSegments();
          });
        });
      }

      function updateCharAndPreview() {
        const firstText = String(modalVariants[0] || '');
        const ccEl = document.getElementById('modal-char-count');
        if (ccEl) ccEl.textContent = `${firstText.length}/1000`;

        const acc = getCurrentAccount();
        const handle = acc ? acc.handle : '@instagram';
        const rendered = firstText
          .replace(/\{\{\s*nama\s*\}\}/gi, 'Budi')
          .replace(/\{\{\s*username\s*\}\}/gi, '@budi_pelanggan')
          .replace(/\{\{\s*akun\s*\}\}/gi, handle)
          .trim();

        const body = document.getElementById('auto-preview-body');
        if (!body) return;

        if (activeType === 'auto_growth') {
          const doFollow = Boolean(document.getElementById('modal-gr-do-follow')?.checked);
          const doLike = Boolean(document.getElementById('modal-gr-do-like')?.checked);
          const aiOn = Boolean(document.getElementById('modal-gr-ai-enabled')?.checked);
          const minScore = Number(document.getElementById('modal-gr-ai-min-score')?.value || 70);
          const fH = Number(document.getElementById('modal-gr-follow-hour')?.value || 5);
          const lH = Number(document.getElementById('modal-gr-like-hour')?.value || 10);
          const dMin = Number(document.getElementById('modal-gr-delay-min')?.value || 180);
          const dMax = Number(document.getElementById('modal-gr-delay-max')?.value || 420);
          const srcLines = (document.getElementById('modal-gr-sources')?.value || '').split(/\r?\n/).map((s) => s.trim()).filter(Boolean);
          const grStat = acc?.auto_growth || {};

          body.innerHTML = `
            <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:10px 11px;display:flex;flex-direction:column;gap:7px;">
              <div style="display:flex;align-items:center;justify-content:space-between;font-size:11.5px;font-weight:700;color:var(--heading);">
                <span>${srcLines.length} Keyword Target</span>
                <span style="color:var(--primary);">${aiOn ? `AI Skor &ge; ${minScore}` : 'Filter Cepat'}</span>
              </div>
              <div style="font-size:11.5px;color:var(--body);line-height:1.5;">
                Aksi: <strong>${[doFollow ? 'Follow' : '', doLike ? 'Like Post' : ''].filter(Boolean).join(' + ') || '-'}</strong><br />
                Kuota: <strong>${fH} follow/jam</strong> &middot; <strong>${lH} like/jam</strong><br />
                Jeda acak: <strong>${dMin}&ndash;${dMax} detik</strong>
              </div>
            </div>
            <div class="auto-bubble-sys">1 jam terakhir: ${Number(grStat.follows_last_hour || 0)} follow &middot; ${Number(grStat.likes_last_hour || 0)} like</div>
          `;
          return;
        }

        if (activeType === 'scroll_like') {
          const src = document.getElementById('modal-sl-source')?.value || 'feed';
          const tag = (document.getElementById('modal-sl-hashtag')?.value || '').replace(/^#/, '').trim();
          const maxH = Number(document.getElementById('modal-sl-max-hour')?.value || 10);
          const maxD = Number(document.getElementById('modal-sl-max-day')?.value || 60);
          const dMin = Number(document.getElementById('modal-sl-delay-min')?.value || 180);
          const dMax = Number(document.getElementById('modal-sl-delay-max')?.value || 480);
          const actOn = Boolean(document.getElementById('modal-sl-active-enabled')?.checked ?? true);
          const st = document.getElementById('modal-sl-start-time')?.value || '08:00';
          const en = document.getElementById('modal-sl-end-time')?.value || '21:00';
          const slStat = acc?.scroll_like || {};
          const srcLabel = src === 'explore' ? 'Explore Reels' : (src === 'reels' ? 'Reels Feed' : (src === 'hashtag' ? `#${tag || 'hashtag'}` : 'Beranda (Home Feed)'));

          body.innerHTML = `
            <div style="background:#fff;border:1px solid var(--border);border-radius:10px;padding:10px 11px;display:flex;flex-direction:column;gap:7px;">
              <div style="display:flex;align-items:center;justify-content:space-between;font-size:11.5px;font-weight:700;color:var(--heading);">
                <span>${esc(srcLabel)}</span>
                <span style="color:#e11d48;font-size:13px;">&hearts; Auto-Like</span>
              </div>
              <div style="height:56px;border-radius:8px;background:linear-gradient(135deg,#f1f5f9,#e2e8f0);display:flex;align-items:center;justify-content:center;color:var(--muted-text);font-size:11px;">
                Simulasi Scroll Postingan Acak
              </div>
              <div style="font-size:11.5px;color:var(--body);line-height:1.45;">
                Maks <strong>${maxH}/jam</strong> &middot; <strong>${maxD}/hari</strong><br />
                Jeda acak: <strong>${dMin}&ndash;${dMax} detik</strong><br />
                Jam aktif: <strong>${actOn ? `${esc(st)} &ndash; ${esc(en)} WIB` : '24 Jam'}</strong>
              </div>
            </div>
            <div class="auto-bubble-sys">Terpakai: ${Number(slStat.likes_last_hour || 0)}/${maxH} (1 jam) &middot; ${Number(slStat.likes_today || 0)}/${maxD} (hari ini)</div>
          `;
          return;
        }

        if (activeType === 'new_follower') {
          body.innerHTML = `
            <div class="auto-bubble-sys">@budi_pelanggan mulai mengikuti Anda</div>
            <div class="auto-bubble-out">${esc(rendered || 'Tulis pesan sambutan follower baru...')}</div>
          `;
        } else {
          const kwRaw = (document.getElementById('modal-rt-keywords')?.value || '').trim();
          const sampleIn = kwRaw ? `Halo kak, mau tanya ${kwRaw.split(',')[0].trim()}` : 'Halo, mau tanya dong';
          const useAi = Boolean(useAiSwitch?.checked);
          const agSel = document.getElementById('modal-rt-agent');
          const agLabel = agSel?.selectedOptions?.[0]?.textContent || 'Agent AI';

          const outHtml = useAi
            ? `&#10023; <strong>${esc(agLabel)}</strong> akan membalas otomatis memakai instruksi &amp; Knowledge.`
            : esc(rendered || 'Tulis teks balasan otomatis...');

          body.innerHTML = `
            <div class="auto-bubble-in">${esc(sampleIn)}</div>
            <div class="auto-bubble-out">${outHtml}</div>
          `;
        }
      }

      function renderAccountPickerOptions() {
        if (!pickerList) return;
        const q = (pickerSearch?.value || '').trim().toLowerCase();
        const filtered = igAccounts.filter((a) => !q || `${a.handle} ${a.display_name} ${a.session_name}`.toLowerCase().includes(q));

        if (filtered.length === 0) {
          pickerList.innerHTML = '<div style="padding:12px;text-align:center;font-size:12px;color:var(--muted-text);">Akun tidak ditemukan.</div>';
          return;
        }

        pickerList.innerHTML = filtered.map((acc) => {
          const isSel = Number(acc.id) === Number(activeConnId);
          const ruleOn = activeType === 'new_follower'
            ? acc.new_follower.is_enabled
            : (activeType === 'scroll_like'
              ? acc.scroll_like?.is_enabled
              : (activeType === 'auto_growth' ? acc.auto_growth?.is_enabled : acc.auto_reply_dm.is_enabled));
          return `
            <button type="button" class="auto-acct-opt ${isSel ? 'is-selected' : ''}" data-pick-id="${acc.id}">
              <span class="ws-row-initial" style="width:26px;height:26px;font-size:11px;flex-shrink:0;">${esc(acc.initial)}</span>
              <span style="flex:1;min-width:0;">
                <span style="display:block;font-size:12px;font-weight:700;color:var(--heading);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${esc(acc.handle)}</span>
                <span style="display:block;font-size:10.5px;color:var(--muted-text);">${acc.status === 'active' ? 'Sesi Aktif' : 'Perlu Cek'} &middot; ${acc.has_proxy ? 'Proxy OK' : 'No Proxy'}</span>
              </span>
              ${ruleOn ? '<span class="auto-active-pill">Aktif</span>' : ''}
            </button>
          `;
        }).join('');

        pickerList.querySelectorAll('.auto-acct-opt').forEach((opt) => {
          opt.addEventListener('click', () => {
            activeConnId = Number(opt.dataset.pickId);
            pickerPopover?.classList.remove('is-open');
            hydrateModalForAccount(false);
          });
        });
      }

      function hydrateModalForAccount(applyPresetDefaults) {
        const preset = PRESETS[activePresetKey] || PRESETS.ai_dm;
        const acc = getCurrentAccount();
        if (!acc) return;

        activeType = preset.type;
        const isFollow = activeType === 'new_follower';
        const isScroll = activeType === 'scroll_like';
        const isGrowth = activeType === 'auto_growth';
        const existing = isFollow
          ? acc.new_follower
          : (isScroll ? acc.scroll_like : (isGrowth ? acc.auto_growth : acc.auto_reply_dm));

        document.getElementById('ig-auto-modal-eyebrow').textContent = preset.eyebrow;
        document.getElementById('ig-auto-modal-title').textContent = preset.title;
        document.getElementById('modal-trigger-heading').textContent = preset.triggerHeading;
        document.getElementById('modal-trigger-sub').textContent = preset.triggerSub;

        document.getElementById('picker-pill-handle').textContent = acc.handle;
        document.getElementById('picker-pill-avatar').textContent = acc.initial;
        document.getElementById('preview-handle').textContent = acc.handle;
        document.getElementById('preview-avatar').textContent = acc.initial;

        document.getElementById('modal-box-freq').style.display = (isScroll || isGrowth) ? 'none' : 'block';
        document.getElementById('modal-box-agent').style.display = (!isFollow && !isScroll && !isGrowth) ? 'flex' : 'none';
        document.getElementById('modal-box-keywords').style.display = (!isFollow && !isScroll && !isGrowth) ? 'flex' : 'none';
        document.getElementById('modal-box-follower-opts').style.display = isFollow ? 'flex' : 'none';
        document.getElementById('modal-box-scroll-opts').style.display = isScroll ? 'flex' : 'none';
        document.getElementById('modal-box-growth-opts').style.display = isGrowth ? 'flex' : 'none';
        document.getElementById('modal-box-dm-text').style.display = (isScroll || isGrowth) ? 'none' : 'flex';
        document.getElementById('modal-freq-label').textContent = isFollow ? 'Interval pengecekan follower' : 'Paling sering';
        document.getElementById('modal-freq-hint').textContent = isFollow
          ? 'Seberapa sering server memeriksa daftar follower baru di Instagram.'
          : 'Orang yang mengirim banyak DM hanya dibalas sekali dalam rentang ini.';

        const errEl = document.getElementById('modal-rule-last-error');
        if (errEl) {
          errEl.style.display = existing.last_error ? 'block' : 'none';
          errEl.textContent = existing.last_error || '';
        }

        const srvEl = document.getElementById('preview-server-status');
        if (srvEl) {
          if (isScroll || isGrowth) {
            srvEl.innerHTML = `Status Scheduler (${isGrowth ? 'Auto-Growth AI' : 'Scroll & Like'}): <strong>${existing.is_enabled ? 'Aktif' : 'Nonaktif'}</strong>`
              + (existing.is_enabled && existing.next_run_wib && existing.next_run_wib !== ' WIB' ? ` &middot; Jadwal berikutnya: ${esc(existing.next_run_wib)}` : '');
          } else {
            srvEl.innerHTML = `Status webhook Aiograpi: <strong>${existing.remote_enabled ? 'Aktif' : 'Nonaktif'}</strong>`
              + (existing.last_triggered_wib && existing.last_triggered_wib !== ' WIB' ? ` &middot; Terakhir: ${esc(existing.last_triggered_wib)}` : '');
          }
        }

        if (stopBtn) {
          stopBtn.style.display = existing.is_enabled ? 'inline-flex' : 'none';
        }

        // Load saved config when rule is already enabled, otherwise use clicked preset defaults
        const useSaved = existing.is_enabled || !applyPresetDefaults;
        if (isGrowth) {
          document.getElementById('modal-gr-do-follow').checked = Boolean(useSaved ? existing.follow : preset.follow);
          document.getElementById('modal-gr-do-like').checked = Boolean(useSaved ? existing.like : preset.like);
          document.getElementById('modal-gr-likes-per-target').value = useSaved ? (existing.likes_per_target || 2) : (preset.likesPerTarget || 2);
          const aiSugText = (bizProfile?.suggested_keywords || []).map((s) => `${s.keyword} | ${s.source || 'hashtag_recent'}`).join('\n');
          document.getElementById('modal-gr-sources').value = existing.sources_text || aiSugText || '';
          document.getElementById('modal-gr-group-id').value = existing.target_group_id || '';
          document.getElementById('modal-gr-ai-enabled').checked = Boolean(existing.ai_filter_enabled ?? true);
          document.getElementById('modal-gr-ai-prompt').value = existing.ai_filter_prompt || bizProfile?.default_relevance_prompt || '';
          document.getElementById('modal-gr-ai-min-score').value = existing.ai_min_score || preset.minScore || 70;
          document.getElementById('modal-gr-blacklist').value = existing.blacklist_text || '';
          document.getElementById('modal-gr-skip-private').checked = Boolean(existing.skip_private_accounts ?? true);
          document.getElementById('modal-gr-follow-hour').value = existing.max_follows_per_hour || 5;
          document.getElementById('modal-gr-follow-day').value = existing.max_follows_per_day || 25;
          document.getElementById('modal-gr-like-hour').value = existing.max_likes_per_hour || 10;
          document.getElementById('modal-gr-like-day').value = existing.max_likes_per_day || 60;
          document.getElementById('modal-gr-delay-min').value = existing.delay_min_seconds || 180;
          document.getElementById('modal-gr-delay-max').value = existing.delay_max_seconds || 420;
          document.getElementById('modal-gr-active-enabled').checked = Boolean(existing.active_hours_enabled ?? true);
          document.getElementById('modal-gr-start-time').value = existing.active_start_time || '08:00';
          document.getElementById('modal-gr-end-time').value = existing.active_end_time || '21:00';
        } else if (isScroll) {
          const src = useSaved ? (existing.scroll_source || 'feed') : (preset.scrollSource || 'feed');
          document.getElementById('modal-sl-source').value = src;
          document.getElementById('modal-sl-hashtag').value = existing.scroll_hashtag || '';
          document.getElementById('modal-sl-hashtag-wrap').style.display = src === 'hashtag' ? 'block' : 'none';
          document.getElementById('modal-sl-max-hour').value = useSaved ? (existing.max_likes_per_hour || 10) : (preset.maxHour || 10);
          document.getElementById('modal-sl-max-day').value = useSaved ? (existing.max_likes_per_day || 60) : (preset.maxDay || 60);
          document.getElementById('modal-sl-delay-min').value = useSaved ? (existing.delay_min_seconds || 180) : (preset.delayMin || 180);
          document.getElementById('modal-sl-delay-max').value = useSaved ? (existing.delay_max_seconds || 480) : (preset.delayMax || 480);
          const actOn = useSaved ? Boolean(existing.active_hours_enabled ?? true) : Boolean(preset.activeEnabled ?? true);
          document.getElementById('modal-sl-active-enabled').checked = actOn;
          document.getElementById('modal-sl-active-times-wrap').style.display = actOn ? 'grid' : 'none';
          document.getElementById('modal-sl-start-time').value = useSaved ? (existing.active_start_time || '08:00') : (preset.activeStart || '08:00');
          document.getElementById('modal-sl-end-time').value = useSaved ? (existing.active_end_time || '21:00') : (preset.activeEnd || '21:00');
          const slAiOn = Boolean(existing.ai_filter_enabled ?? false);
          document.getElementById('modal-sl-ai-enabled').checked = slAiOn;
          document.getElementById('modal-sl-ai-wrap').style.display = slAiOn ? 'flex' : 'none';
          document.getElementById('modal-sl-ai-prompt').value = existing.ai_filter_prompt || bizProfile?.default_relevance_prompt || '';
          document.getElementById('modal-sl-blacklist').value = existing.blacklist_text || '';
        } else if (isFollow) {
          selectedFreqValue = useSaved ? (existing.interval_minutes || 60) : (preset.interval || 60);
          document.getElementById('modal-fl-seed').checked = Boolean(existing.seed_existing);
          document.getElementById('modal-fl-skip-dmed').checked = Boolean(existing.skip_already_dmed);
          document.getElementById('modal-template-id').value = existing.wa_template_id || '';
          modalVariants = useSaved && Array.isArray(existing.variants) && existing.variants.length > 0
            ? existing.variants.slice()
            : preset.variants.slice();
        } else {
          selectedFreqValue = useSaved ? (existing.cooldown_minutes || 1440) : (preset.cooldown || 1440);
          const wantAi = useSaved ? existing.reply_mode === 'agent' : preset.replyMode === 'agent';
          if (useAiSwitch) useAiSwitch.checked = wantAi;
          if (agentSelectWrap) agentSelectWrap.style.display = wantAi ? 'block' : 'none';
          const agSel = document.getElementById('modal-rt-agent');
          if (agSel) {
            if (existing.agent_id) agSel.value = existing.agent_id;
            else if (wantAi && agSel.options.length > 1 && !agSel.value) agSel.selectedIndex = 1;
          }
          document.getElementById('modal-rt-keywords').value = useSaved
            ? (existing.keyword_filters_text || '')
            : (preset.keywords ?? '');
          document.getElementById('modal-rt-ignore-self').checked = Boolean(existing.ignore_self);
          document.getElementById('modal-template-id').value = existing.wa_template_id || '';
          modalVariants = useSaved && Array.isArray(existing.variants) && existing.variants.length > 0
            ? existing.variants.slice()
            : preset.variants.slice();
        }

        renderFreqSegments();
        renderVariantsInputs();
        renderAccountPickerOptions();
      }

      document.querySelectorAll('.js-open-preset').forEach((card) => {
        card.addEventListener('click', () => {
          if (igAccounts.length === 0) return;
          activePresetKey = card.dataset.preset || 'ai_dm';
          if (!activeConnId) activeConnId = igAccounts[0].id;
          hydrateModalForAccount(true);
          modal?.classList.add('open');
        });
      });

      function closeModal() {
        pickerPopover?.classList.remove('is-open');
        modal?.classList.remove('open');
      }

      document.getElementById('btn-close-ig-auto-modal')?.addEventListener('click', closeModal);
      document.getElementById('btn-cancel-ig-auto-modal')?.addEventListener('click', closeModal);
      modal?.addEventListener('click', (e) => {
        if (e.target === modal && modalCard) {
          modalCard.classList.remove('dm-static-nudge');
          void modalCard.offsetWidth;
          modalCard.classList.add('dm-static-nudge');
        }
        if (pickerPopover?.classList.contains('is-open') && !pickerPopover.contains(e.target) && !pickerBtn?.contains(e.target)) {
          pickerPopover.classList.remove('is-open');
        }
      });

      pickerBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        renderAccountPickerOptions();
        pickerPopover?.classList.toggle('is-open');
        if (pickerPopover?.classList.contains('is-open')) {
          setTimeout(() => pickerSearch?.focus(), 40);
        }
      });
      pickerSearch?.addEventListener('input', renderAccountPickerOptions);

      useAiSwitch?.addEventListener('change', () => {
        const on = Boolean(useAiSwitch.checked);
        if (agentSelectWrap) agentSelectWrap.style.display = on ? 'block' : 'none';
        const agSel = document.getElementById('modal-rt-agent');
        if (on && agSel && !agSel.value && agSel.options.length > 1) agSel.selectedIndex = 1;
        updateCharAndPreview();
      });

      document.getElementById('modal-rt-agent')?.addEventListener('change', updateCharAndPreview);
      document.getElementById('modal-rt-keywords')?.addEventListener('input', updateCharAndPreview);

      document.getElementById('modal-sl-source')?.addEventListener('change', (e) => {
        const src = e.target.value;
        const wrap = document.getElementById('modal-sl-hashtag-wrap');
        if (wrap) wrap.style.display = src === 'hashtag' ? 'block' : 'none';
        updateCharAndPreview();
      });
      document.getElementById('modal-sl-active-enabled')?.addEventListener('change', (e) => {
        const wrap = document.getElementById('modal-sl-active-times-wrap');
        if (wrap) wrap.style.display = e.target.checked ? 'grid' : 'none';
        updateCharAndPreview();
      });
      document.getElementById('modal-sl-ai-enabled')?.addEventListener('change', (e) => {
        const wrap = document.getElementById('modal-sl-ai-wrap');
        if (wrap) wrap.style.display = e.target.checked ? 'flex' : 'none';
      });
      ['modal-sl-hashtag', 'modal-sl-max-hour', 'modal-sl-max-day', 'modal-sl-delay-min', 'modal-sl-delay-max', 'modal-sl-start-time', 'modal-sl-end-time',
       'modal-gr-do-follow', 'modal-gr-do-like', 'modal-gr-sources', 'modal-gr-ai-enabled', 'modal-gr-ai-min-score', 'modal-gr-follow-hour', 'modal-gr-like-hour', 'modal-gr-delay-min', 'modal-gr-delay-max'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', updateCharAndPreview);
        document.getElementById(id)?.addEventListener('change', updateCharAndPreview);
      });

      document.getElementById('btn-gr-use-ai-keywords')?.addEventListener('click', () => {
        const kws = bizProfile?.suggested_keywords || [];
        if (kws.length === 0) {
          Swal.fire({ icon: 'info', title: 'Belum Ada Saran AI', text: 'Isi Detail Bisnis Workspace lalu klik "Simpan & Minta Saran AI" terlebih dahulu.', buttonsStyling: false, customClass: swalClass });
          return;
        }
        const ta = document.getElementById('modal-gr-sources');
        if (ta) {
          ta.value = kws.map((s) => `${s.keyword} | ${s.source || 'hashtag_recent'}`).join('\n');
          updateCharAndPreview();
        }
      });

      // Business Profile & AI Advisor Modal
      const bizModal = document.getElementById('workspace-business-modal');
      const bizCard = bizModal?.querySelector('.modal-card');
      const btnCloseBizModal = document.getElementById('btn-close-biz-modal');
      const btnCancelBizModal = document.getElementById('btn-cancel-biz-modal');
      const btnSaveBizOnly = document.getElementById('btn-save-biz-only');
      const btnSaveBizAi = document.getElementById('btn-save-biz-with-ai');
      const btnApplyBizGrowth = document.getElementById('btn-biz-apply-to-growth');
      const autoBizInputIds = ['biz-name', 'biz-industry', 'biz-desc', 'biz-ideal', 'biz-avoid', 'biz-loc'];
      let isSavingBiz = false;

      document.getElementById('btn-open-biz-profile-modal')?.addEventListener('click', () => {
        if (!isSavingBiz) bizModal?.classList.add('open');
      });
      btnCloseBizModal?.addEventListener('click', () => { if (!isSavingBiz) bizModal?.classList.remove('open'); });
      btnCancelBizModal?.addEventListener('click', () => { if (!isSavingBiz) bizModal?.classList.remove('open'); });
      bizModal?.addEventListener('click', (e) => {
        if (e.target === bizModal && bizCard) {
          bizCard.classList.remove('dm-static-nudge');
          void bizCard.offsetWidth;
          bizCard.classList.add('dm-static-nudge');
        }
      });

      function setAutoBizLoading(loading, generateAi) {
        isSavingBiz = loading;
        [btnSaveBizOnly, btnSaveBizAi, btnCancelBizModal, btnCloseBizModal, btnApplyBizGrowth].forEach((el) => {
          if (el) el.disabled = loading;
        });
        autoBizInputIds.forEach((id) => {
          const el = document.getElementById(id);
          if (el) el.disabled = loading;
        });
        if (btnSaveBizOnly) {
          btnSaveBizOnly.innerHTML = loading && !generateAi
            ? '<span class="tebar-inline-spinner" aria-hidden="true"></span><span>Menyimpan...</span>'
            : 'Simpan Detail Saja';
        }
        if (btnSaveBizAi) {
          btnSaveBizAi.innerHTML = loading && generateAi
            ? '<span class="tebar-inline-spinner" aria-hidden="true"></span><span>Menganalisis AI...</span>'
            : '&#10023; Simpan &amp; Minta Saran AI';
        }
      }

      async function saveBizProfile(generateAi) {
        if (isSavingBiz) return;
        const payload = {
          business_name: document.getElementById('biz-name')?.value?.trim() || '',
          industry: document.getElementById('biz-industry')?.value?.trim() || '',
          business_description: document.getElementById('biz-desc')?.value?.trim() || '',
          ideal_audience: document.getElementById('biz-ideal')?.value?.trim() || '',
          avoid_audience: document.getElementById('biz-avoid')?.value?.trim() || '',
          target_locations: document.getElementById('biz-loc')?.value?.trim() || '',
          generate_ai: generateAi,
        };
        setAutoBizLoading(true, generateAi);
        try {
          const r = await fetch(saveBizUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal menyimpan detail bisnis workspace.');

          bizProfile = d.profile;
          if (d.ai_suggestion) {
            const box = document.getElementById('biz-ai-result-box');
            const sumEl = document.getElementById('biz-ai-summary');
            const kwEl = document.getElementById('biz-ai-keywords-list');
            if (box) box.style.display = 'block';
            if (sumEl) sumEl.textContent = d.ai_suggestion.summary || '';
            if (kwEl) {
              kwEl.innerHTML = (d.ai_suggestion.suggestions || []).map((k) =>
                `<span class="badge-type" style="background:#fff;font-size:11.5px;">${esc(k.keyword)} &middot; ${esc(k.source)} (${esc(k.recommended_action)})</span>`
              ).join('');
            }
          }
          Swal.fire({
            toast: true, position: 'top-end', backdrop: false, icon: 'success',
            title: d.message || 'Tersimpan', showConfirmButton: false, timer: 2200, timerProgressBar: true,
            buttonsStyling: false, customClass: { container: 'tebar-swal-toast-container', popup: 'tebar-swal-popup tebar-swal-toast', title: 'tebar-swal-title' },
          });
        } catch (err) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: err.message, buttonsStyling: false, customClass: swalClass });
        } finally {
          setAutoBizLoading(false, generateAi);
        }
      }
      btnSaveBizOnly?.addEventListener('click', () => saveBizProfile(false));
      btnSaveBizAi?.addEventListener('click', () => saveBizProfile(true));
      btnApplyBizGrowth?.addEventListener('click', () => {
        if (isSavingBiz || igAccounts.length === 0) return;
        bizModal?.classList.remove('open');
        activePresetKey = 'auto_growth';
        if (!activeConnId) activeConnId = igAccounts[0].id;
        hydrateModalForAccount(true);
        modal?.classList.add('open');
      });

      document.getElementById('btn-modal-add-variant')?.addEventListener('click', () => {
        modalVariants.push('');
        renderVariantsInputs();
      });

      saveBtn?.addEventListener('click', async () => {
        const acc = getCurrentAccount();
        if (!acc) return;

        const isFollow = activeType === 'new_follower';
        const isScroll = activeType === 'scroll_like';
        const isGrowth = activeType === 'auto_growth';
        const useAi = !isFollow && !isScroll && !isGrowth && Boolean(useAiSwitch?.checked);
        const cleanVars = modalVariants.map((s) => s.trim()).filter(Boolean);
        const cleanKw = (document.getElementById('modal-rt-keywords')?.value || '')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean);

        const parseGrowthSources = () => (document.getElementById('modal-gr-sources')?.value || '')
          .split(/\r?\n/)
          .map((line) => line.trim())
          .filter(Boolean)
          .map((line) => {
            const parts = line.split('|').map((s) => s.trim());
            return { keyword: parts[0].replace(/^#/, ''), source: parts[1] || 'hashtag_recent' };
          })
          .filter((s) => s.keyword !== '');

        const payload = isGrowth ? {
          instagram_connection_id: acc.id,
          type: 'auto_growth',
          is_enabled: true,
          growth_actions: {
            follow: Boolean(document.getElementById('modal-gr-do-follow')?.checked),
            like: Boolean(document.getElementById('modal-gr-do-like')?.checked),
          },
          likes_per_target: Number(document.getElementById('modal-gr-likes-per-target')?.value || 2),
          discovery_sources: parseGrowthSources(),
          target_group_id: document.getElementById('modal-gr-group-id')?.value ? Number(document.getElementById('modal-gr-group-id').value) : null,
          auto_create_group: true,
          ai_filter_enabled: Boolean(document.getElementById('modal-gr-ai-enabled')?.checked ?? true),
          ai_filter_prompt: (document.getElementById('modal-gr-ai-prompt')?.value || '').trim() || null,
          ai_min_score: Number(document.getElementById('modal-gr-ai-min-score')?.value || 70),
          blacklist_keywords: (document.getElementById('modal-gr-blacklist')?.value || '').split(',').map((s) => s.trim()).filter(Boolean),
          skip_private_accounts: Boolean(document.getElementById('modal-gr-skip-private')?.checked ?? true),
          max_follows_per_hour: Number(document.getElementById('modal-gr-follow-hour')?.value || 5),
          max_follows_per_day: Number(document.getElementById('modal-gr-follow-day')?.value || 25),
          max_likes_per_hour: Number(document.getElementById('modal-gr-like-hour')?.value || 10),
          max_likes_per_day: Number(document.getElementById('modal-gr-like-day')?.value || 60),
          delay_min_seconds: Number(document.getElementById('modal-gr-delay-min')?.value || 180),
          delay_max_seconds: Number(document.getElementById('modal-gr-delay-max')?.value || 420),
          active_hours_enabled: Boolean(document.getElementById('modal-gr-active-enabled')?.checked ?? true),
          active_start_time: document.getElementById('modal-gr-start-time')?.value || '08:00',
          active_end_time: document.getElementById('modal-gr-end-time')?.value || '21:00',
        } : (isScroll ? {
          instagram_connection_id: acc.id,
          type: 'scroll_like',
          is_enabled: true,
          scroll_source: document.getElementById('modal-sl-source')?.value || 'feed',
          scroll_hashtag: (document.getElementById('modal-sl-hashtag')?.value || '').replace(/^#/, '').trim() || null,
          max_likes_per_hour: Number(document.getElementById('modal-sl-max-hour')?.value || 10),
          max_likes_per_day: Number(document.getElementById('modal-sl-max-day')?.value || 60),
          delay_min_seconds: Number(document.getElementById('modal-sl-delay-min')?.value || 180),
          delay_max_seconds: Number(document.getElementById('modal-sl-delay-max')?.value || 480),
          active_hours_enabled: Boolean(document.getElementById('modal-sl-active-enabled')?.checked ?? true),
          active_start_time: document.getElementById('modal-sl-start-time')?.value || '08:00',
          active_end_time: document.getElementById('modal-sl-end-time')?.value || '21:00',
          ai_filter_enabled: Boolean(document.getElementById('modal-sl-ai-enabled')?.checked),
          ai_filter_prompt: (document.getElementById('modal-sl-ai-prompt')?.value || '').trim() || null,
          blacklist_keywords: (document.getElementById('modal-sl-blacklist')?.value || '').split(',').map((s) => s.trim()).filter(Boolean),
        } : {
          instagram_connection_id: acc.id,
          type: activeType,
          is_enabled: true,
          reply_mode: useAi ? 'agent' : 'template',
          agent_id: useAi && document.getElementById('modal-rt-agent')?.value ? Number(document.getElementById('modal-rt-agent').value) : null,
          wa_template_id: document.getElementById('modal-template-id')?.value ? Number(document.getElementById('modal-template-id').value) : null,
          message_variants: cleanVars,
          keyword_filters: cleanKw,
          interval_minutes: isFollow ? Number(selectedFreqValue || 60) : 60,
          fetch_amount: 50,
          seed_existing: Boolean(document.getElementById('modal-fl-seed')?.checked ?? true),
          skip_already_dmed: Boolean(document.getElementById('modal-fl-skip-dmed')?.checked ?? true),
          ignore_self: Boolean(document.getElementById('modal-rt-ignore-self')?.checked ?? true),
          cooldown_minutes: !isFollow ? Number(selectedFreqValue || 1440) : 0,
        });

        saveBtn.disabled = true;
        saveBtn.textContent = 'Menyimpan...';
        try {
          const r = await fetch(saveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
          });
          const d = await r.json().catch(() => ({}));
          if (!r.ok || !d.ok) throw new Error(d.message || 'Gagal mengaktifkan automation.');

          closeModal();
          await Swal.fire({
            toast: true,
            position: 'top-end',
            backdrop: false,
            icon: 'success',
            title: d.message || 'Automation diaktifkan',
            showConfirmButton: false,
            timer: 2000,
            timerProgressBar: true,
            buttonsStyling: false,
            customClass: {
              container: 'tebar-swal-toast-container',
              popup: 'tebar-swal-popup tebar-swal-toast',
              title: 'tebar-swal-title',
            },
          });
          window.location.reload();
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Gagal Mengaktifkan',
            text: err.message,
            buttonsStyling: false,
            customClass: swalClass,
          });
        } finally {
          saveBtn.disabled = false;
          saveBtn.textContent = 'Simpan dan aktifkan';
        }
      });

      stopBtn?.addEventListener('click', async () => {
        const acc = getCurrentAccount();
        if (!acc) return;

        const stopLabel = activeType === 'new_follower'
          ? 'Auto DM Follower Baru'
          : (activeType === 'scroll_like'
            ? 'Scroll & Auto-Like'
            : (activeType === 'auto_growth' ? 'Auto-Follow & Auto-Like (AI Filter)' : 'Auto Respon DM'));

        const c = await Swal.fire({
          icon: 'warning',
          title: 'Matikan Automation Ini?',
          text: `Hentikan ${stopLabel} untuk ${acc.handle}?`,
          showCancelButton: true,
          confirmButtonText: 'Ya, Matikan',
          cancelButtonText: 'Batal',
          buttonsStyling: false,
          customClass: swalClass,
        });
        if (!c.isConfirmed) return;

        const r = await fetch(stopUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
          body: JSON.stringify({ instagram_connection_id: acc.id, type: activeType }),
        });
        const d = await r.json().catch(() => ({}));
        if (r.ok && d.ok) {
          closeModal();
          await Swal.fire({
            toast: true,
            position: 'top-end',
            backdrop: false,
            icon: 'success',
            title: d.message || 'Automation dimatikan',
            showConfirmButton: false,
            timer: 1800,
            timerProgressBar: true,
            buttonsStyling: false,
            customClass: {
              container: 'tebar-swal-toast-container',
              popup: 'tebar-swal-popup tebar-swal-toast',
              title: 'tebar-swal-title',
            },
          });
          window.location.reload();
        } else {
          Swal.fire({ icon: 'error', title: 'Gagal Mematikan', text: d.message || 'Terjadi kesalahan.', buttonsStyling: false, customClass: swalClass });
        }
      });

      document.querySelectorAll('.js-sync-webhooks').forEach((btn) => {
        btn.addEventListener('click', async () => {
          btn.disabled = true;
          try {
            await fetch(statusUrl, { headers: { Accept: 'application/json' } });
            window.location.reload();
          } finally {
            btn.disabled = false;
          }
        });
      });

      // 3. Log Filter & Search
      const logRows = Array.from(document.querySelectorAll('#ig-auto-logs-tbody tr'));
      const logTable = document.getElementById('ig-auto-logs-table');
      const logEmpty = document.getElementById('ig-auto-logs-empty');
      const logFooter = document.getElementById('ig-auto-logs-footer-count');
      const filterState = { search: '', event: [], status: [] };

      function applyLogFilter() {
        const q = (filterState.search || '').toLowerCase();
        const ev = filterState.event || [];
        const st = filterState.status || [];
        let visible = 0;

        logRows.forEach((tr) => {
          const okQ = !q || (tr.dataset.search || '').includes(q);
          const okEv = ev.length === 0 || ev.includes(tr.dataset.event);
          const okSt = st.length === 0 || st.includes(tr.dataset.status);
          const show = okQ && okEv && okSt;
          tr.style.display = show ? '' : 'none';
          if (show) visible++;
        });

        if (logTable) logTable.style.display = visible === 0 ? 'none' : '';
        if (logEmpty) logEmpty.hidden = visible > 0;
        if (logFooter) logFooter.textContent = `${visible} dari ${logRows.length} log ditampilkan`;
      }

      const openFilterBtn = document.getElementById('btn-open-filter');
      const badgeEl = document.getElementById('filter-count-badge');
      const chipsEl = document.getElementById('active-filter-chips');
      const filterModal = document.getElementById('multiselect-filter-modal');
      const sectionsEl = document.getElementById('filter-modal-sections');
      const searchEl = document.getElementById('search-ig-auto-logs');
      let draft = { event: [], status: [] };

      function renderFilterSections() {
        if (!sectionsEl) return;
        const groups = [
          {
            key: 'event',
            title: 'Jenis Event',
            options: [
              { key: 'follower.new', label: 'Follower Baru', count: logRows.filter((r) => r.dataset.event === 'follower.new').length },
              { key: 'dm.message', label: 'DM Masuk', count: logRows.filter((r) => r.dataset.event === 'dm.message').length },
              { key: 'scroll.like', label: 'Scroll & Like', count: logRows.filter((r) => r.dataset.event === 'scroll.like').length },
              { key: 'growth.follow', label: 'Auto-Follow', count: logRows.filter((r) => r.dataset.event === 'growth.follow').length },
              { key: 'growth.like', label: 'Auto-Like Target', count: logRows.filter((r) => r.dataset.event === 'growth.like').length },
              { key: 'growth.discovery', label: 'Discovery AI', count: logRows.filter((r) => r.dataset.event === 'growth.discovery').length },
            ],
          },
          {
            key: 'status',
            title: 'Status',
            options: [
              { key: 'sent', label: 'Terkirim', count: logRows.filter((r) => r.dataset.status === 'sent').length },
              { key: 'skipped', label: 'Dilewati', count: logRows.filter((r) => r.dataset.status === 'skipped').length },
              { key: 'failed', label: 'Gagal', count: logRows.filter((r) => r.dataset.status === 'failed').length },
            ],
          },
        ];

        sectionsEl.innerHTML = groups.map((g) => `
          <div class="filter-section">
            <div class="filter-section-head"><span>${g.title}</span></div>
            <div class="filter-options-grid">
              ${g.options.map((o) => `
                <label class="filter-option-card ${(draft[g.key] || []).includes(o.key) ? 'is-checked' : ''}">
                  <input type="checkbox" data-fgrp="${g.key}" value="${o.key}" ${(draft[g.key] || []).includes(o.key) ? 'checked' : ''} />
                  <span style="flex:1;font-size:12.5px;font-weight:500;">${o.label}</span>
                  <span class="badge-type" style="font-size:11px;">${o.count}</span>
                </label>
              `).join('')}
            </div>
          </div>
        `).join('');

        sectionsEl.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
          cb.addEventListener('change', () => {
            const k = cb.dataset.fgrp;
            const cur = new Set(draft[k] || []);
            if (cb.checked) cur.add(cb.value);
            else cur.delete(cb.value);
            draft[k] = Array.from(cur);
            renderFilterSections();
          });
        });
      }

      if (openFilterBtn && filterModal) {
        openFilterBtn.addEventListener('click', () => {
          draft = { event: filterState.event.slice(), status: filterState.status.slice() };
          renderFilterSections();
          filterModal.classList.add('open');
        });
        document.getElementById('btn-close-filter-modal')?.addEventListener('click', () => filterModal.classList.remove('open'));
        document.getElementById('btn-cancel-filter')?.addEventListener('click', () => filterModal.classList.remove('open'));
        document.getElementById('btn-reset-filters')?.addEventListener('click', () => {
          filterState.event = [];
          filterState.status = [];
          filterModal.classList.remove('open');
          if (badgeEl) badgeEl.hidden = true;
          if (chipsEl) chipsEl.hidden = true;
          applyLogFilter();
        });
        document.getElementById('btn-apply-filter')?.addEventListener('click', () => {
          filterState.event = draft.event.slice();
          filterState.status = draft.status.slice();
          const total = filterState.event.length + filterState.status.length;
          if (badgeEl) {
            badgeEl.textContent = String(total);
            badgeEl.hidden = total === 0;
          }
          filterModal.classList.remove('open');
          applyLogFilter();
        });
      }

      searchEl?.addEventListener('input', () => {
        filterState.search = searchEl.value.trim();
        applyLogFilter();
      });
    })();
  </script>
@endsection
