<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BulkCanvasController;
use App\Http\Controllers\BulkPostController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DraftController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\IdeaController;
use App\Http\Controllers\IdeaExtensionController;
use App\Http\Controllers\IgDmAutomationController;
use App\Http\Controllers\IgDmExtensionController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InstagramController;
use App\Http\Controllers\McpPhotoController;
use App\Http\Controllers\MenuBuilderController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileApiController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\WhatsappController;
use App\Http\Controllers\WaTemplateController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Public Remote Device Connect Link & GOWA Webhook
Route::get('/connect/{token}', [WhatsappController::class, 'showPublicInvite'])->name('connect.invite.show');
Route::post('/connect/{token}/start', [WhatsappController::class, 'startInviteConnect'])->name('connect.invite.start');
Route::get('/connect/{token}/status', [WhatsappController::class, 'checkInviteStatus'])->name('connect.invite.status');
Route::post('/connect/{token}/pair', [WhatsappController::class, 'requestInvitePairingCode'])->name('connect.invite.pair');
Route::post('/webhooks/gowa', [InboxController::class, 'gowaWebhook'])->name('webhooks.gowa');
Route::post('/webhooks/aiograpi', [AutomationController::class, 'webhook'])->name('webhooks.aiograpi');
Route::post('/api/mcp/{key}', [McpPhotoController::class, 'handleMcp'])->name('api.mcp.handle');
Route::match(['post', 'put'], '/api/mcp/upload/{token}', [McpPhotoController::class, 'handleOneTimeUpload'])->name('api.mcp.upload');

// External Bearer APIs for Chrome Extension & Gemini Canvas (multi-profile safe, CORS enabled)
Route::middleware(\App\Http\Middleware\ExternalApiCors::class)->group(function () {
    Route::options('/api/ext/{any}', [IgDmExtensionController::class, 'preflight'])->where('any', '.*');
    Route::get('/api/ext/dm/context', [IgDmExtensionController::class, 'context'])->name('api.ext.dm.context');
    Route::post('/api/ext/dm/groups', [IgDmExtensionController::class, 'createGroup'])->name('api.ext.dm.groups.store');
    Route::post('/api/ext/dm/targets/add', [IgDmExtensionController::class, 'addTargets'])->name('api.ext.dm.targets.add');
    Route::get('/api/ext/ideas/context', [IdeaExtensionController::class, 'context'])->name('api.ext.ideas.context');
    Route::post('/api/ext/ideas', [IdeaExtensionController::class, 'store'])->name('api.ext.ideas.store');
    Route::post('/api/ext/bulk-canvas/upload', [BulkCanvasController::class, 'uploadByToken'])->name('api.ext.bulk_canvas.upload_by_token');
    Route::get('/api/ext/bulk-canvas/{draftOrToken}', [BulkCanvasController::class, 'show'])->name('api.ext.bulk_canvas.show');
    Route::get('/api/ext/bulk-canvas/{draftOrToken}/reference', [BulkCanvasController::class, 'referenceImage'])->name('api.ext.bulk_canvas.reference');
    Route::post('/api/ext/bulk-canvas/{draftOrToken}/posts/{itemUid}', [BulkCanvasController::class, 'uploadToPost'])->name('api.ext.bulk_canvas.upload_item');
    Route::post('/api/ext/bulk-canvas/{draftOrToken}', [BulkCanvasController::class, 'upload'])->name('api.ext.bulk_canvas.upload');

    // Public Menu JSON endpoints for external companion apps (no auth required, CORS enabled)
    Route::options('/api/public/menus/{any?}', [IgDmExtensionController::class, 'preflight'])->where('any', '.*');
    Route::get('/api/public/menus', [MenuBuilderController::class, 'publicIndex'])->name('api.public.menus.index');
    Route::get('/api/public/menus/{slug}', [MenuBuilderController::class, 'publicShow'])->name('api.public.menus.show');
});

// Auth & SSO Damai Jaya
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
Route::get('/auth/sso', [SsoController::class, 'callback'])->name('sso.callback');
Route::get('/auth/sso/callback', [SsoController::class, 'callback'])->name('sso.oidc.callback');

// Authenticated Application Routes
Route::middleware(['auth', 'active.user'])->group(function () {
    Route::get('/', [AccountController::class, 'home'])->name('home');
    Route::get('/profile/api', [ProfileApiController::class, 'index'])->name('profile.api');
    Route::get('/profile/api/llms.txt', [ProfileApiController::class, 'downloadLlmsTxt'])->name('profile.api.llms_txt');
    Route::get('/profile/api/openapi.json', [ProfileApiController::class, 'downloadOpenApi'])->name('profile.api.openapi');
    Route::post('/profile/api/keys', [ProfileApiController::class, 'storeKey'])->name('profile.api.keys.store');
    Route::post('/profile/api/keys/{apiKey}/toggle', [ProfileApiController::class, 'toggleKey'])->name('profile.api.keys.toggle');
    Route::delete('/profile/api/keys/{apiKey}', [ProfileApiController::class, 'destroyKey'])->name('profile.api.keys.destroy');
    Route::get('/akun', [AccountController::class, 'index'])->name('akun.index');
    Route::get('/akun/connect/callback', [AccountController::class, 'connectCallback'])->name('akun.connect.callback');
    Route::get('/akun/export', [AccountController::class, 'exportCsv'])->name('akun.export');
    Route::get('/api/accounts', [AccountController::class, 'apiIndex'])->name('api.accounts');
    Route::post('/api/accounts/connect-link', [AccountController::class, 'createConnectLink'])->name('api.accounts.connect-link');

    Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('/posts/create', [PostController::class, 'create'])->name('posts.create');
    Route::get('/posts/bulk', [BulkPostController::class, 'index'])->name('posts.bulk');
    Route::get('/posts/export', [PostController::class, 'exportCsv'])->name('posts.export');
    Route::get('/api/posts', [PostController::class, 'apiIndex'])->name('api.posts');
    Route::post('/api/posts', [PostController::class, 'store'])->name('api.posts.store');
    Route::get('/api/posts/recurring', [PostController::class, 'recurringIndex'])->name('api.posts.recurring.index');
    Route::post('/api/posts/recurring/{schedule}/toggle', [PostController::class, 'recurringToggle'])->name('api.posts.recurring.toggle');
    Route::delete('/api/posts/recurring/{schedule}', [PostController::class, 'recurringDestroy'])->name('api.posts.recurring.destroy');
    Route::post('/api/bulk-posts/ai-config', [BulkPostController::class, 'saveAiConfig'])->name('api.bulk.ai-config');
    Route::post('/api/bulk-posts/parse-excel', [BulkPostController::class, 'parseExcel'])->name('api.bulk.parse-excel');
    Route::post('/api/bulk-posts/upload-assets', [BulkPostController::class, 'uploadAssets'])->name('api.bulk.upload-assets');
    Route::post('/api/bulk-posts/upload-manual-images', [BulkPostController::class, 'uploadManualImages'])->name('api.bulk.upload-manual-images');
    Route::post('/api/bulk-posts/use-gallery-images', [BulkPostController::class, 'useGalleryImages'])->name('api.bulk.use-gallery-images');
    Route::post('/api/bulk-posts/verify-media', [BulkPostController::class, 'verifyMedia'])->name('api.bulk.verify-media');
    Route::post('/api/bulk-posts/canvas-link', [BulkCanvasController::class, 'createLink'])->name('api.bulk.canvas-link');
    Route::post('/api/bulk-posts/generate-item', [BulkPostController::class, 'generateItem'])->name('api.bulk.generate-item');
    Route::get('/api/bulk-posts/preview/{assetId}/{file}', [BulkPostController::class, 'previewImage'])->name('api.bulk.preview');
    Route::post('/api/bulk-posts/publish-item', [BulkPostController::class, 'publishItem'])->name('api.bulk.publish-item');
    Route::get('/api/accounts/{accountId}/pinterest-boards', [PostController::class, 'pinterestBoards'])->name('api.accounts.pinterest-boards');
    Route::post('/api/media/upload', [PostController::class, 'uploadMedia'])->name('api.media.upload');
    Route::post('/api/media/upload-from-gallery', [PostController::class, 'uploadFromGallery'])->name('api.media.upload-from-gallery');
    Route::patch('/api/posts/{id}', [PostController::class, 'update'])->name('api.posts.update');
    Route::delete('/api/posts/{id}', [PostController::class, 'destroy'])->name('api.posts.destroy');
    Route::post('/api/posts/bulk-cancel', [PostController::class, 'bulkCancel'])->name('api.posts.bulk-cancel');
    Route::post('/api/posts/bulk-schedule', [PostController::class, 'bulkSchedule'])->name('api.posts.bulk-schedule');
    Route::post('/api/posts/duplicate', [PostController::class, 'duplicate'])->name('api.posts.duplicate');

    Route::get('/api/drafts', [DraftController::class, 'index'])->name('api.drafts.index');
    Route::post('/api/drafts', [DraftController::class, 'store'])->name('api.drafts.store');
    Route::get('/api/drafts/{draft}', [DraftController::class, 'show'])->name('api.drafts.show');
    Route::delete('/api/drafts/{draft}', [DraftController::class, 'destroy'])->name('api.drafts.destroy');

    Route::get('/workspace', [WorkspaceController::class, 'index'])->name('workspace.index');
    Route::post('/workspace', [WorkspaceController::class, 'store'])->name('workspace.store');
    Route::post('/workspace/switch', [WorkspaceController::class, 'switchWorkspace'])->name('workspace.switch');
    Route::patch('/workspace/{id}', [WorkspaceController::class, 'update'])->name('workspace.update');
    Route::delete('/workspace/{id}', [WorkspaceController::class, 'destroy'])->name('workspace.destroy');
    Route::get('/workspace/{id}/members', [WorkspaceController::class, 'members'])->name('workspace.members');
    Route::post('/workspace/{id}/members', [WorkspaceController::class, 'addMember'])->name('workspace.members.add');
    Route::delete('/workspace/{id}/members/{user}', [WorkspaceController::class, 'removeMember'])->name('workspace.members.remove');
    Route::post('/workspace/move-account/{accountId}', [WorkspaceController::class, 'moveAccount'])->name('workspace.move-account');

    Route::middleware('admin')->group(function () {
        Route::post('/api/tebar-config', [AccountController::class, 'saveConfig'])->name('api.tebar-config');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::get('/settings/tebar', [SettingsController::class, 'tebar'])->name('settings.tebar');
        Route::get('/settings/ai', [SettingsController::class, 'ai'])->name('settings.ai');
        Route::post('/settings/ai/routes', [SettingsController::class, 'saveAiRoleRoutes'])->name('settings.ai.routes.save');
        Route::post('/settings/ai/providers', [SettingsController::class, 'storeAiProvider'])->name('settings.ai.providers.store');
        Route::patch('/settings/ai/providers/{aiProvider}', [SettingsController::class, 'updateAiProvider'])->name('settings.ai.providers.update');
        Route::post('/settings/ai/providers/{aiProvider}/default', [SettingsController::class, 'setDefaultAiProvider'])->name('settings.ai.providers.default');
        Route::post('/settings/ai/providers/{aiProvider}/toggle', [SettingsController::class, 'toggleAiProvider'])->name('settings.ai.providers.toggle');
        Route::delete('/settings/ai/providers/{aiProvider}', [SettingsController::class, 'destroyAiProvider'])->name('settings.ai.providers.destroy');
        Route::post('/settings/ai/providers/test', [SettingsController::class, 'testAiProvider'])->name('settings.ai.providers.test');
        Route::get('/settings/storage', [SettingsController::class, 'storage'])->name('settings.storage');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/ai/test-text', [SettingsController::class, 'testAiText'])->name('settings.ai.test-text');
        Route::post('/settings/telegram-test', [SettingsController::class, 'testTelegramStorage'])->name('settings.telegram.test');
    });

    Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');
    Route::get('/api/gallery', [GalleryController::class, 'apiIndex'])->name('api.gallery.index');
    Route::post('/gallery/upload', [GalleryController::class, 'upload'])->name('gallery.upload');
    Route::get('/api/gallery/{mediaAsset}/preview', [GalleryController::class, 'preview'])->name('gallery.preview');
    Route::delete('/gallery/bulk', [GalleryController::class, 'bulkDestroy'])->name('gallery.bulk-destroy');
    Route::delete('/gallery/{mediaAsset}', [GalleryController::class, 'destroy'])->name('gallery.destroy');

    // Ide Konten (Kanban Board)
    Route::get('/ideas', [IdeaController::class, 'index'])->name('ideas.index');
    Route::post('/api/ideas/columns', [IdeaController::class, 'storeColumn'])->name('api.ideas.columns.store');
    Route::patch('/api/ideas/columns/{column}', [IdeaController::class, 'updateColumn'])->name('api.ideas.columns.update');
    Route::delete('/api/ideas/columns/{column}', [IdeaController::class, 'destroyColumn'])->name('api.ideas.columns.destroy');
    Route::post('/api/ideas', [IdeaController::class, 'store'])->name('api.ideas.store');
    Route::patch('/api/ideas/{idea}', [IdeaController::class, 'update'])->name('api.ideas.update');
    Route::post('/api/ideas/{idea}/move', [IdeaController::class, 'move'])->name('api.ideas.move');
    Route::delete('/api/ideas/{idea}', [IdeaController::class, 'destroy'])->name('api.ideas.destroy');

    // Halaman Khusus Log Aktivitas & Engagement Warm-Up
    Route::get('/logs', [ActivityLogController::class, 'index'])->name('logs.index');
    Route::get('/api/logs', [ActivityLogController::class, 'apiIndex'])->name('api.logs.index');

    // Halaman Statistik Instagram (Aiograpi)
    Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics.index');
    Route::get('/api/statistics', [StatisticsController::class, 'data'])->name('api.statistics.data');
    Route::post('/api/statistics/sync', [StatisticsController::class, 'sync'])->name('api.statistics.sync');
    Route::get('/api/statistics/stories/{storyPk}/viewers', [StatisticsController::class, 'storyViewers'])->name('api.statistics.story_viewers');

    // WhatsApp & Inbox Routes
    Route::post('/api/whatsapp/connect', [WhatsappController::class, 'startConnect'])->name('api.whatsapp.connect');
    Route::get('/api/whatsapp/gowa-devices', [WhatsappController::class, 'listGowaDevices'])->name('api.whatsapp.gowa-devices');
    Route::post('/api/whatsapp/attach-existing', [WhatsappController::class, 'attachExistingDevice'])->name('api.whatsapp.attach-existing');
    Route::post('/api/whatsapp/{connection}/qr', [WhatsappController::class, 'refreshQr'])->name('api.whatsapp.qr');
    Route::post('/api/whatsapp/{connection}/pair', [WhatsappController::class, 'requestPairingCode'])->name('api.whatsapp.pair');
    Route::get('/api/whatsapp/{connection}/status', [WhatsappController::class, 'checkStatus'])->name('api.whatsapp.status');
    Route::post('/api/whatsapp/{connection}/move', [WhatsappController::class, 'moveWorkspace'])->name('api.whatsapp.move');
    Route::delete('/whatsapp/connections/{connection}', [WhatsappController::class, 'destroy'])->name('whatsapp.destroy');
    Route::get('/api/whatsapp/newsletters/available', [WhatsappController::class, 'availableNewsletters'])->name('api.whatsapp.newsletters.available');
    Route::post('/api/whatsapp/newsletters', [WhatsappController::class, 'storeNewsletter'])->name('api.whatsapp.newsletters.store');
    Route::delete('/api/whatsapp/newsletters/{newsletter}', [WhatsappController::class, 'destroyNewsletter'])->name('api.whatsapp.newsletters.destroy');
    Route::post('/api/connect-invites', [WhatsappController::class, 'createInvite'])->name('api.connect-invites.store');

    // Instagram Private API (Aiograpi) Routes
    Route::get('/api/instagram/sessions', [InstagramController::class, 'sessions'])->name('api.instagram.sessions');
    Route::get('/api/instagram/sessions/{sessionName}/export', [InstagramController::class, 'exportServerSession'])->name('api.instagram.sessions.export');
    Route::post('/api/instagram/browser-login/ticket', [InstagramController::class, 'browserLoginTicket'])->name('api.instagram.browser-login.ticket');
    Route::post('/api/instagram/connect', [InstagramController::class, 'connect'])->name('api.instagram.connect');
    Route::post('/api/instagram/{connection}/sync', [InstagramController::class, 'sync'])->name('api.instagram.sync');
    Route::patch('/api/instagram/{connection}/proxy', [InstagramController::class, 'updateProxy'])->name('api.instagram.proxy');
    Route::get('/api/instagram/{connection}/export', [InstagramController::class, 'exportSession'])->name('api.instagram.export');
    Route::post('/api/instagram/{connection}/link-tebar', [InstagramController::class, 'linkTebar'])->name('api.instagram.link-tebar');
    Route::post('/api/instagram/{connection}/move', [InstagramController::class, 'moveWorkspace'])->name('api.instagram.move');
    Route::delete('/instagram/connections/{connection}', [InstagramController::class, 'destroy'])->name('instagram.destroy');

    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
    Route::get('/api/inbox/conversations', [InboxController::class, 'conversations'])->name('api.inbox.conversations');
    Route::get('/api/inbox/conversations/{conversation}', [InboxController::class, 'show'])->name('api.inbox.show');
    Route::post('/api/inbox/conversations/{conversation}/reply', [InboxController::class, 'reply'])->name('api.inbox.reply');
    Route::patch('/api/inbox/conversations/{conversation}/status', [InboxController::class, 'updateStatus'])->name('api.inbox.status');

    // Contacts
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::get('/contacts/export', [ContactController::class, 'exportCsv'])->name('contacts.export');
    Route::post('/contacts/import', [ContactController::class, 'import'])->name('contacts.import');
    Route::get('/contacts/import/template', [ContactController::class, 'templateCsv'])->name('contacts.template');
    Route::post('/contacts/bulk', [ContactController::class, 'bulkDestroy'])->name('contacts.bulk-destroy');
    Route::patch('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    // AI Agents & Knowledge
    Route::get('/templates', [WaTemplateController::class, 'index'])->name('templates.index');
    Route::post('/templates', [WaTemplateController::class, 'store'])->name('templates.store');
    Route::patch('/templates/{template}', [WaTemplateController::class, 'update'])->name('templates.update');
    Route::delete('/templates/{template}', [WaTemplateController::class, 'destroy'])->name('templates.destroy');
    Route::post('/templates/{template}/roll', [WaTemplateController::class, 'roll'])->name('templates.roll');
    Route::get('/agents', [AgentController::class, 'index'])->name('agents.index');
    Route::post('/agents', [AgentController::class, 'store'])->name('agents.store');
    Route::get('/agents/knowledge', [AgentController::class, 'knowledge'])->name('agents.knowledge');
    Route::post('/agents/knowledge', [AgentController::class, 'storeKnowledge'])->name('agents.knowledge.store');
    Route::delete('/agents/knowledge/{item}', [AgentController::class, 'destroyKnowledge'])->name('agents.knowledge.destroy');
    Route::post('/agents/generate-instructions', [AgentController::class, 'generateInstructions'])->name('agents.generate-instructions');
    Route::get('/agents/{agent}', [AgentController::class, 'show'])->name('agents.show');
    Route::patch('/agents/{agent}', [AgentController::class, 'update'])->name('agents.update');
    Route::delete('/agents/{agent}', [AgentController::class, 'destroy'])->name('agents.destroy');
    Route::post('/agents/{agent}/test', [AgentController::class, 'testChat'])->name('agents.test');

    // Per-Platform Automations (Instagram Aiograpi & WhatsApp GOWA)
    Route::get('/automations', [AutomationController::class, 'index'])->name('automations.index');
    Route::get('/api/automations/status', [AutomationController::class, 'status'])->name('api.automations.status');
    Route::post('/api/automations/workspace-profile', [AutomationController::class, 'saveWorkspaceProfile'])->name('api.automations.business_profile.save');
    Route::post('/api/automations/instagram/rules', [AutomationController::class, 'saveInstagramRule'])->name('api.automations.ig.save');
    Route::post('/api/automations/instagram/rules/stop', [AutomationController::class, 'stopInstagramRule'])->name('api.automations.ig.stop');

    // Instagram Grouping (Target Groups & Riset Keyword) + DM Automation (Aiograpi) inside /automations
    Route::get('/automations/instagram-grouping', [IgDmAutomationController::class, 'targetsIndex'])->name('dm.targets.index');
    Route::get('/automations/instagram-grouping/{group}', [IgDmAutomationController::class, 'targetsShow'])->name('dm.targets.show');
    Route::get('/automations/dm', [IgDmAutomationController::class, 'index'])->name('dm.index');
    Route::get('/automations/dm/campaigns/create', [IgDmAutomationController::class, 'createCampaign'])->name('dm.campaigns.create');
    Route::get('/automations/dm/campaigns/{campaign}', [IgDmAutomationController::class, 'campaignShow'])->name('dm.campaigns.show');
    Route::get('/automations/dm/results', [IgDmAutomationController::class, 'resultsIndex'])->name('dm.results');
    Route::get('/automations/dm/export', [IgDmAutomationController::class, 'exportCsv'])->name('dm.export');
    Route::get('/automations/dm/extension/download', [IgDmAutomationController::class, 'downloadExtensionZip'])->name('dm.extension.download');

    // Backward-compatible /automations/dm/targets* & /dm-automation* aliases
    Route::get('/automations/dm/targets', [IgDmAutomationController::class, 'targetsIndex']);
    Route::get('/automations/dm/targets/{group}', [IgDmAutomationController::class, 'targetsShow']);
    Route::get('/dm-automation', [IgDmAutomationController::class, 'index']);
    Route::get('/dm-automation/targets', [IgDmAutomationController::class, 'targetsIndex']);
    Route::get('/dm-automation/targets/{group}', [IgDmAutomationController::class, 'targetsShow']);
    Route::get('/dm-automation/campaigns/create', [IgDmAutomationController::class, 'createCampaign']);
    Route::get('/dm-automation/campaigns/{campaign}', [IgDmAutomationController::class, 'campaignShow']);
    Route::get('/dm-automation/results', [IgDmAutomationController::class, 'resultsIndex']);
    Route::get('/dm-automation/export', [IgDmAutomationController::class, 'exportCsv']);
    Route::get('/dm-automation/extension/download', [IgDmAutomationController::class, 'downloadExtensionZip']);

    Route::get('/api/dm-automation/extension/tokens', [IgDmAutomationController::class, 'extensionTokensIndex'])->name('api.dm.ext.tokens.index');
    Route::post('/api/dm-automation/extension/tokens', [IgDmAutomationController::class, 'storeExtensionToken'])->name('api.dm.ext.tokens.store');
    Route::delete('/api/dm-automation/extension/tokens/{token}', [IgDmAutomationController::class, 'destroyExtensionToken'])->name('api.dm.ext.tokens.destroy');

    Route::get('/api/dm-automation/avatar', [IgDmAutomationController::class, 'proxyAvatar'])->name('api.dm.avatar');
    Route::post('/api/dm-automation/search', [IgDmAutomationController::class, 'search'])->name('api.dm.search');
    Route::post('/api/dm-automation/ai-variants', [IgDmAutomationController::class, 'generateAiVariants'])->name('api.dm.ai_variants');
    Route::post('/api/dm-automation/targets/groups', [IgDmAutomationController::class, 'storeTargetGroup'])->name('api.dm.groups.store');
    Route::patch('/api/dm-automation/targets/groups/{group}', [IgDmAutomationController::class, 'updateTargetGroup'])->name('api.dm.groups.update');
    Route::post('/api/dm-automation/targets/groups/{group}/ai-filter', [IgDmAutomationController::class, 'aiFilterTargetGroup'])->name('api.dm.groups.ai_filter');
    Route::patch('/api/dm-automation/targets/groups/{group}/items/{item}', [IgDmAutomationController::class, 'toggleTargetGroupItem'])->name('api.dm.groups.items.toggle');
    Route::delete('/api/dm-automation/targets/groups/{group}/items/{item}', [IgDmAutomationController::class, 'destroyTargetGroupItem'])->name('api.dm.groups.items.destroy');
    Route::delete('/api/dm-automation/targets/groups/{group}', [IgDmAutomationController::class, 'destroyTargetGroup'])->name('api.dm.groups.destroy');
    Route::post('/api/dm-automation/campaigns', [IgDmAutomationController::class, 'storeCampaign'])->name('api.dm.campaigns.store');
    Route::get('/api/dm-automation/campaigns/{campaign}', [IgDmAutomationController::class, 'campaignDetailJson'])->name('api.dm.campaigns.show');
    Route::post('/api/dm-automation/campaigns/{campaign}/status', [IgDmAutomationController::class, 'updateStatus'])->name('api.dm.campaigns.status');
    Route::post('/api/dm-automation/campaigns/{campaign}/targets/{target}/send', [IgDmAutomationController::class, 'sendTargetManually'])->name('api.dm.campaigns.targets.send');
    Route::post('/api/dm-automation/campaigns/{campaign}/targets/{target}/mark-sent', [IgDmAutomationController::class, 'markTargetSentManually'])->name('api.dm.campaigns.targets.mark_sent');
    Route::delete('/api/dm-automation/campaigns/{campaign}', [IgDmAutomationController::class, 'destroyCampaign'])->name('api.dm.campaigns.destroy');
    Route::get('/api/dm-automation/stats', [IgDmAutomationController::class, 'stats'])->name('api.dm.stats');
    Route::post('/api/dm-automation/optout', [IgDmAutomationController::class, 'toggleOptout'])->name('api.dm.optout');

    // Admin User, ERP SSO & WhatsApp GOWA Management
    Route::middleware('admin')->group(function () {
        Route::get('/admin/whatsapp', [SettingsController::class, 'adminWhatsapp'])->name('admin.whatsapp');
        Route::post('/admin/whatsapp', [SettingsController::class, 'saveAdminWhatsapp'])->name('admin.whatsapp.update');
        Route::post('/admin/whatsapp/test', [SettingsController::class, 'testAdminWhatsapp'])->name('admin.whatsapp.test');

        Route::get('/admin/instagram', [SettingsController::class, 'adminInstagram'])->name('admin.instagram');
        Route::post('/admin/instagram', [SettingsController::class, 'saveAdminInstagram'])->name('admin.instagram.update');
        Route::post('/admin/instagram/test', [SettingsController::class, 'testAdminInstagram'])->name('admin.instagram.test');
        Route::post('/admin/instagram/alerts/start', [SettingsController::class, 'startAdminInstagramAlerts'])->name('admin.instagram.alerts.start');
        Route::post('/admin/instagram/alerts/stop', [SettingsController::class, 'stopAdminInstagramAlerts'])->name('admin.instagram.alerts.stop');

        Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users');
        Route::post('/admin/users', [AdminUserController::class, 'store'])->name('admin.users.store');
        Route::patch('/admin/users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
        Route::post('/admin/users/erp', [AdminUserController::class, 'fetchErpUsers'])->name('admin.users.erp');
        Route::post('/admin/users/import-erp', [AdminUserController::class, 'importErpUsers'])->name('admin.users.import-erp');

        Route::redirect('/admin', '/admin/sso')->name('admin.index');

        Route::get('/admin/sso', [SsoController::class, 'adminSso'])->name('admin.sso');
        Route::post('/admin/sso', [SsoController::class, 'saveAdminSso'])->name('admin.sso.save');
        Route::post('/admin/sso/test', [SsoController::class, 'testConnection'])->name('admin.sso.test');

        Route::get('/admin/menus', [MenuBuilderController::class, 'index'])->name('admin.menus');
        Route::post('/api/admin/menus', [MenuBuilderController::class, 'save'])->name('api.admin.menus.save');
        Route::delete('/api/admin/menus/{slug}', [MenuBuilderController::class, 'destroy'])->name('api.admin.menus.destroy');

        // Terima Gambar Claude / ChatGPT (MCP Connector) — Panel Admin
        Route::get('/admin/claude-media', [McpPhotoController::class, 'index'])->name('admin.claude-media');
        Route::get('/claude-media', [McpPhotoController::class, 'index'])->name('claude.media.index');
        Route::get('/api/claude-media', [McpPhotoController::class, 'listJson'])->name('api.claude.media.list');
        Route::post('/api/claude-media/regenerate-key', [McpPhotoController::class, 'regenerateKey'])->name('api.claude.media.regenerate');
    });
});
