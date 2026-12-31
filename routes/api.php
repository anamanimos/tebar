<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\ApiV1Controller;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BulkCanvasController;
use App\Http\Controllers\BulkPostController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DraftController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\IdeaController;
use App\Http\Controllers\IgDmAutomationController;
use App\Http\Controllers\IgDmExtensionController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InstagramController;
use App\Http\Controllers\McpPhotoController;
use App\Http\Controllers\MenuBuilderController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\WaTemplateController;
use App\Http\Controllers\WhatsappController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\ExternalApiCors;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| TEBAR Unified REST API v1 (/api/v1/*)
|--------------------------------------------------------------------------
| Stateless API Key authenticated routes covering all website features.
| Headers: Authorization: Bearer tbr_live_... OR X-API-Key: tbr_live_...
| Optional workspace override: X-Workspace-Id: <workspace_id>
*/

Route::prefix('v1')->middleware([ExternalApiCors::class])->group(function () {
    Route::options('/{any?}', [IgDmExtensionController::class, 'preflight'])->where('any', '.*');

    // Public AI-readable API documentation (llms.txt & OpenAPI 3.0.3 JSON, zero user secrets)
    Route::get('/llms.txt', [ApiV1Controller::class, 'llmsTxt'])->name('api.v1.llms_txt');
    Route::get('/openapi.json', [ApiV1Controller::class, 'openApiJson'])->name('api.v1.openapi');

    // Core identity, dashboard & live JSON schema
    Route::middleware('api.key')->group(function () {
        Route::get('/me', [ApiV1Controller::class, 'me'])->name('api.v1.me');
        Route::get('/schema', [ApiV1Controller::class, 'schema'])->name('api.v1.schema');
        Route::get('/dashboard', [ApiV1Controller::class, 'dashboard'])->name('api.v1.dashboard');
    });

    // Workspaces & Members
    Route::middleware('api.key:workspaces')->group(function () {
        Route::get('/workspaces', [ApiV1Controller::class, 'workspacesIndex'])->name('api.v1.workspaces.index');
        Route::post('/workspaces', [ApiV1Controller::class, 'workspacesStore'])->name('api.v1.workspaces.store');
        Route::patch('/workspaces/{id}', [ApiV1Controller::class, 'workspacesUpdate'])->name('api.v1.workspaces.update');
        Route::delete('/workspaces/{id}', [ApiV1Controller::class, 'workspacesDestroy'])->name('api.v1.workspaces.destroy');
        Route::post('/workspaces/move-account/{accountId}', [ApiV1Controller::class, 'workspacesMoveAccount'])->name('api.v1.workspaces.move_account');
        Route::get('/workspaces/{id}/members', [WorkspaceController::class, 'members'])->name('api.v1.workspaces.members');
        Route::post('/workspaces/{id}/members', [WorkspaceController::class, 'addMember'])->name('api.v1.workspaces.members.add');
        Route::delete('/workspaces/{id}/members/{user}', [WorkspaceController::class, 'removeMember'])->name('api.v1.workspaces.members.remove');
    });

    // Connected Accounts, Instagram (Aiograpi) & WhatsApp (GOWA)
    Route::middleware('api.key:accounts')->group(function () {
        Route::get('/accounts', [AccountController::class, 'apiIndex'])->name('api.v1.accounts.index');

        // Instagram (Aiograpi)
        Route::get('/instagram/sessions', [InstagramController::class, 'sessions'])->name('api.v1.instagram.sessions');
        Route::get('/instagram/sessions/{sessionName}/export', [InstagramController::class, 'exportServerSession'])->name('api.v1.instagram.sessions.export');
        Route::post('/instagram/browser-login/ticket', [InstagramController::class, 'browserLoginTicket'])->name('api.v1.instagram.browser_ticket');
        Route::post('/instagram/connect', [InstagramController::class, 'connect'])->name('api.v1.instagram.connect');
        Route::post('/instagram/{connection}/sync', [InstagramController::class, 'sync'])->name('api.v1.instagram.sync');
        Route::patch('/instagram/{connection}/proxy', [InstagramController::class, 'updateProxy'])->name('api.v1.instagram.proxy');
        Route::get('/instagram/{connection}/export', [InstagramController::class, 'exportSession'])->name('api.v1.instagram.export');
        Route::post('/instagram/{connection}/link-tebar', [InstagramController::class, 'linkTebar'])->name('api.v1.instagram.link_tebar');
        Route::post('/instagram/{connection}/move', [InstagramController::class, 'moveWorkspace'])->name('api.v1.instagram.move');
        Route::delete('/instagram/{connection}', [InstagramController::class, 'destroy'])->name('api.v1.instagram.destroy');

        // WhatsApp (GOWA)
        Route::post('/whatsapp/connect', [WhatsappController::class, 'startConnect'])->name('api.v1.whatsapp.connect');
        Route::get('/whatsapp/gowa-devices', [WhatsappController::class, 'listGowaDevices'])->name('api.v1.whatsapp.gowa_devices');
        Route::post('/whatsapp/attach-existing', [WhatsappController::class, 'attachExistingDevice'])->name('api.v1.whatsapp.attach_existing');
        Route::get('/whatsapp/newsletters/available', [WhatsappController::class, 'availableNewsletters'])->name('api.v1.whatsapp.newsletters.available');
        Route::post('/whatsapp/newsletters', [WhatsappController::class, 'storeNewsletter'])->name('api.v1.whatsapp.newsletters.store');
        Route::delete('/whatsapp/newsletters/{newsletter}', [WhatsappController::class, 'destroyNewsletter'])->name('api.v1.whatsapp.newsletters.destroy');
        Route::post('/whatsapp/{connection}/qr', [WhatsappController::class, 'refreshQr'])->name('api.v1.whatsapp.qr');
        Route::post('/whatsapp/{connection}/pair', [WhatsappController::class, 'requestPairingCode'])->name('api.v1.whatsapp.pair');
        Route::get('/whatsapp/{connection}/status', [WhatsappController::class, 'checkStatus'])->name('api.v1.whatsapp.status');
        Route::post('/whatsapp/{connection}/move', [WhatsappController::class, 'moveWorkspace'])->name('api.v1.whatsapp.move');
        Route::delete('/whatsapp/{connection}', [WhatsappController::class, 'destroy'])->name('api.v1.whatsapp.destroy');
        Route::post('/connect-invites', [WhatsappController::class, 'createInvite'])->name('api.v1.connect_invites.store');
    });

    // Posts, Media Upload & Recurring Schedules
    Route::middleware('api.key:posts')->group(function () {
        Route::get('/posts/recurring', [PostController::class, 'recurringIndex'])->name('api.v1.posts.recurring.index');
        Route::post('/posts/recurring/{schedule}/toggle', [PostController::class, 'recurringToggle'])->name('api.v1.posts.recurring.toggle');
        Route::delete('/posts/recurring/{schedule}', [PostController::class, 'recurringDestroy'])->name('api.v1.posts.recurring.destroy');
        Route::post('/posts/bulk-cancel', [PostController::class, 'bulkCancel'])->name('api.v1.posts.bulk_cancel');
        Route::post('/posts/bulk-schedule', [PostController::class, 'bulkSchedule'])->name('api.v1.posts.bulk_schedule');
        Route::post('/posts/duplicate', [PostController::class, 'duplicate'])->name('api.v1.posts.duplicate');
        Route::get('/posts', [PostController::class, 'apiIndex'])->name('api.v1.posts.index');
        Route::post('/posts', [PostController::class, 'store'])->name('api.v1.posts.store');
        Route::patch('/posts/{id}', [PostController::class, 'update'])->name('api.v1.posts.update');
        Route::delete('/posts/{id}', [PostController::class, 'destroy'])->name('api.v1.posts.destroy');

        Route::get('/accounts/{accountId}/pinterest-boards', [PostController::class, 'pinterestBoards'])->name('api.v1.accounts.pinterest_boards');
        Route::post('/media/upload', [PostController::class, 'uploadMedia'])->name('api.v1.media.upload');
        Route::post('/media/upload-from-gallery', [PostController::class, 'uploadFromGallery'])->name('api.v1.media.upload_from_gallery');
    });

    // Bulk Posts, Local Drafts & Canvas Link
    Route::middleware('api.key:bulk')->group(function () {
        Route::get('/drafts', [DraftController::class, 'index'])->name('api.v1.drafts.index');
        Route::post('/drafts', [DraftController::class, 'store'])->name('api.v1.drafts.store');
        Route::get('/drafts/{draft}', [ApiV1Controller::class, 'draftShow'])->name('api.v1.drafts.show');
        Route::delete('/drafts/{draft}', [ApiV1Controller::class, 'draftDestroy'])->name('api.v1.drafts.destroy');

        Route::post('/bulk-posts/ai-config', [BulkPostController::class, 'saveAiConfig'])->name('api.v1.bulk.ai_config');
        Route::post('/bulk-posts/parse-excel', [BulkPostController::class, 'parseExcel'])->name('api.v1.bulk.parse_excel');
        Route::post('/bulk-posts/upload-assets', [BulkPostController::class, 'uploadAssets'])->name('api.v1.bulk.upload_assets');
        Route::post('/bulk-posts/upload-manual-images', [BulkPostController::class, 'uploadManualImages'])->name('api.v1.bulk.upload_manual_images');
        Route::post('/bulk-posts/use-gallery-images', [BulkPostController::class, 'useGalleryImages'])->name('api.v1.bulk.use_gallery_images');
        Route::post('/bulk-posts/verify-media', [BulkPostController::class, 'verifyMedia'])->name('api.v1.bulk.verify_media');
        Route::post('/bulk-posts/canvas-link', [BulkCanvasController::class, 'createLink'])->name('api.v1.bulk.canvas_link');
        Route::post('/bulk-posts/generate-item', [BulkPostController::class, 'generateItem'])->name('api.v1.bulk.generate_item');
        Route::post('/bulk-posts/publish-item', [BulkPostController::class, 'publishItem'])->name('api.v1.bulk.publish_item');
    });

    // Gallery Media
    Route::middleware('api.key:gallery')->group(function () {
        Route::get('/gallery', [GalleryController::class, 'apiIndex'])->name('api.v1.gallery.index');
        Route::post('/gallery/upload', [GalleryController::class, 'upload'])->name('api.v1.gallery.upload');
        Route::delete('/gallery/bulk', [ApiV1Controller::class, 'galleryBulkDestroy'])->name('api.v1.gallery.bulk_destroy');
        Route::get('/gallery/{mediaAsset}/preview', [ApiV1Controller::class, 'galleryPreview'])->name('api.v1.gallery.preview');
        Route::delete('/gallery/{mediaAsset}', [ApiV1Controller::class, 'galleryDestroy'])->name('api.v1.gallery.destroy');
    });

    // Content Ideas (Kanban)
    Route::middleware('api.key:ideas')->group(function () {
        Route::get('/ideas', [ApiV1Controller::class, 'ideasIndex'])->name('api.v1.ideas.index');
        Route::post('/ideas/columns', [IdeaController::class, 'storeColumn'])->name('api.v1.ideas.columns.store');
        Route::patch('/ideas/columns/{column}', [IdeaController::class, 'updateColumn'])->name('api.v1.ideas.columns.update');
        Route::delete('/ideas/columns/{column}', [IdeaController::class, 'destroyColumn'])->name('api.v1.ideas.columns.destroy');
        Route::post('/ideas', [IdeaController::class, 'store'])->name('api.v1.ideas.store');
        Route::patch('/ideas/{idea}', [IdeaController::class, 'update'])->name('api.v1.ideas.update');
        Route::post('/ideas/{idea}/move', [IdeaController::class, 'move'])->name('api.v1.ideas.move');
        Route::delete('/ideas/{idea}', [IdeaController::class, 'destroy'])->name('api.v1.ideas.destroy');
    });

    // WhatsApp Inbox
    Route::middleware('api.key:inbox')->group(function () {
        Route::get('/inbox/conversations', [InboxController::class, 'conversations'])->name('api.v1.inbox.conversations');
        Route::get('/inbox/conversations/{conversation}', [InboxController::class, 'show'])->name('api.v1.inbox.show');
        Route::post('/inbox/conversations/{conversation}/reply', [InboxController::class, 'reply'])->name('api.v1.inbox.reply');
        Route::patch('/inbox/conversations/{conversation}/status', [InboxController::class, 'updateStatus'])->name('api.v1.inbox.status');
    });

    // Contacts
    Route::middleware('api.key:contacts')->group(function () {
        Route::get('/contacts', [ApiV1Controller::class, 'contactsIndex'])->name('api.v1.contacts.index');
        Route::post('/contacts', [ContactController::class, 'store'])->name('api.v1.contacts.store');
        Route::post('/contacts/bulk-destroy', [ContactController::class, 'bulkDestroy'])->name('api.v1.contacts.bulk_destroy');
        Route::post('/contacts/import', [ContactController::class, 'import'])->name('api.v1.contacts.import');
        Route::patch('/contacts/{contact}', [ContactController::class, 'update'])->name('api.v1.contacts.update');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('api.v1.contacts.destroy');
    });

    // WhatsApp Templates
    Route::middleware('api.key:templates')->group(function () {
        Route::get('/templates', [ApiV1Controller::class, 'templatesIndex'])->name('api.v1.templates.index');
        Route::post('/templates', [WaTemplateController::class, 'store'])->name('api.v1.templates.store');
        Route::patch('/templates/{template}', [WaTemplateController::class, 'update'])->name('api.v1.templates.update');
        Route::delete('/templates/{template}', [WaTemplateController::class, 'destroy'])->name('api.v1.templates.destroy');
        Route::post('/templates/{template}/roll', [WaTemplateController::class, 'roll'])->name('api.v1.templates.roll');
    });

    // AI Agents & Knowledge Base
    Route::middleware('api.key:agents')->group(function () {
        Route::get('/agents/knowledge', [ApiV1Controller::class, 'knowledgeIndex'])->name('api.v1.agents.knowledge.index');
        Route::post('/agents/knowledge', [AgentController::class, 'storeKnowledge'])->name('api.v1.agents.knowledge.store');
        Route::delete('/agents/knowledge/{item}', [AgentController::class, 'destroyKnowledge'])->name('api.v1.agents.knowledge.destroy');
        Route::post('/agents/generate-instructions', [AgentController::class, 'generateInstructions'])->name('api.v1.agents.generate_instructions');
        Route::get('/agents', [ApiV1Controller::class, 'agentsIndex'])->name('api.v1.agents.index');
        Route::post('/agents', [AgentController::class, 'store'])->name('api.v1.agents.store');
        Route::get('/agents/{agent}', [ApiV1Controller::class, 'agentsShow'])->name('api.v1.agents.show');
        Route::patch('/agents/{agent}', [AgentController::class, 'update'])->name('api.v1.agents.update');
        Route::delete('/agents/{agent}', [AgentController::class, 'destroy'])->name('api.v1.agents.destroy');
        Route::post('/agents/{agent}/test', [AgentController::class, 'testChat'])->name('api.v1.agents.test');
    });

    // Automations, Workspace Growth Profile & IG DM Automation
    Route::middleware('api.key:automations')->group(function () {
        Route::get('/automations/status', [AutomationController::class, 'status'])->name('api.v1.automations.status');
        Route::post('/automations/workspace-profile', [AutomationController::class, 'saveWorkspaceProfile'])->name('api.v1.automations.workspace_profile');
        Route::post('/automations/instagram/rules', [AutomationController::class, 'saveInstagramRule'])->name('api.v1.automations.ig_rules.save');
        Route::post('/automations/instagram/rules/stop', [AutomationController::class, 'stopInstagramRule'])->name('api.v1.automations.ig_rules.stop');

        Route::get('/dm-automation/stats', [IgDmAutomationController::class, 'stats'])->name('api.v1.dm.stats');
        Route::post('/dm-automation/search', [IgDmAutomationController::class, 'search'])->name('api.v1.dm.search');
        Route::post('/dm-automation/ai-variants', [IgDmAutomationController::class, 'generateAiVariants'])->name('api.v1.dm.ai_variants');
        Route::get('/dm-automation/targets/groups', [ApiV1Controller::class, 'dmGroupsIndex'])->name('api.v1.dm.groups.index');
        Route::post('/dm-automation/targets/groups', [IgDmAutomationController::class, 'storeTargetGroup'])->name('api.v1.dm.groups.store');
        Route::get('/dm-automation/targets/groups/{group}', [ApiV1Controller::class, 'dmGroupShow'])->name('api.v1.dm.groups.show');
        Route::patch('/dm-automation/targets/groups/{group}', [IgDmAutomationController::class, 'updateTargetGroup'])->name('api.v1.dm.groups.update');
        Route::post('/dm-automation/targets/groups/{group}/ai-filter', [IgDmAutomationController::class, 'aiFilterTargetGroup'])->name('api.v1.dm.groups.ai_filter');
        Route::patch('/dm-automation/targets/groups/{group}/items/{item}', [IgDmAutomationController::class, 'toggleTargetGroupItem'])->name('api.v1.dm.groups.items.toggle');
        Route::delete('/dm-automation/targets/groups/{group}/items/{item}', [IgDmAutomationController::class, 'destroyTargetGroupItem'])->name('api.v1.dm.groups.items.destroy');
        Route::delete('/dm-automation/targets/groups/{group}', [IgDmAutomationController::class, 'destroyTargetGroup'])->name('api.v1.dm.groups.destroy');
        Route::get('/dm-automation/campaigns', [ApiV1Controller::class, 'dmCampaignsIndex'])->name('api.v1.dm.campaigns.index');
        Route::post('/dm-automation/campaigns', [IgDmAutomationController::class, 'storeCampaign'])->name('api.v1.dm.campaigns.store');
        Route::get('/dm-automation/campaigns/{campaign}', [IgDmAutomationController::class, 'campaignDetailJson'])->name('api.v1.dm.campaigns.show');
        Route::post('/dm-automation/campaigns/{campaign}/status', [IgDmAutomationController::class, 'updateStatus'])->name('api.v1.dm.campaigns.status');
        Route::post('/dm-automation/campaigns/{campaign}/targets/{target}/send', [IgDmAutomationController::class, 'sendTargetManually'])->name('api.v1.dm.campaigns.targets.send');
        Route::post('/dm-automation/campaigns/{campaign}/targets/{target}/mark-sent', [IgDmAutomationController::class, 'markTargetSentManually'])->name('api.v1.dm.campaigns.targets.mark_sent');
        Route::delete('/dm-automation/campaigns/{campaign}', [IgDmAutomationController::class, 'destroyCampaign'])->name('api.v1.dm.campaigns.destroy');
        Route::post('/dm-automation/optout', [IgDmAutomationController::class, 'toggleOptout'])->name('api.v1.dm.optout');
    });

    // Instagram Statistics
    Route::middleware('api.key:statistics')->group(function () {
        Route::get('/statistics', [StatisticsController::class, 'data'])->name('api.v1.statistics.data');
        Route::post('/statistics/sync', [StatisticsController::class, 'sync'])->name('api.v1.statistics.sync');
        Route::get('/statistics/stories/{storyPk}/viewers', [StatisticsController::class, 'storyViewers'])->name('api.v1.statistics.story_viewers');
    });

    // Activity Logs
    Route::middleware('api.key:logs')->group(function () {
        Route::get('/logs', [ActivityLogController::class, 'apiIndex'])->name('api.v1.logs.index');
    });

    // Companion Menus (read for any key with menus scope; write requires admin user + menus scope)
    Route::middleware('api.key:menus')->group(function () {
        Route::get('/menus', [MenuBuilderController::class, 'publicIndex'])->name('api.v1.menus.index');
        Route::get('/menus/{slug}', [MenuBuilderController::class, 'publicShow'])->name('api.v1.menus.show');
        Route::middleware('admin')->group(function () {
            Route::post('/menus', [MenuBuilderController::class, 'save'])->name('api.v1.menus.save');
            Route::delete('/menus/{slug}', [MenuBuilderController::class, 'destroy'])->name('api.v1.menus.destroy');
        });
    });

    // Administrator Endpoints (requires API key with `admin` scope owned by an Admin user)
    Route::prefix('admin')->middleware(['api.key:admin', 'admin'])->group(function () {
        Route::get('/users', [ApiV1Controller::class, 'adminUsersIndex'])->name('api.v1.admin.users.index');
        Route::post('/users', [ApiV1Controller::class, 'adminUsersStore'])->name('api.v1.admin.users.store');
        Route::patch('/users/{user}', [ApiV1Controller::class, 'adminUsersUpdate'])->name('api.v1.admin.users.update');
        Route::delete('/users/{user}', [ApiV1Controller::class, 'adminUsersDestroy'])->name('api.v1.admin.users.destroy');
        Route::post('/users/erp', [AdminUserController::class, 'fetchErpUsers'])->name('api.v1.admin.users.erp');
        Route::post('/users/import-erp', [AdminUserController::class, 'importErpUsers'])->name('api.v1.admin.users.import_erp');

        Route::get('/settings', [ApiV1Controller::class, 'adminSettingsShow'])->name('api.v1.admin.settings.show');
        Route::post('/settings/ai/providers', [SettingsController::class, 'storeAiProvider'])->name('api.v1.admin.settings.ai.providers.store');
        Route::patch('/settings/ai/providers/{aiProvider}', [SettingsController::class, 'updateAiProvider'])->name('api.v1.admin.settings.ai.providers.update');
        Route::post('/settings/ai/providers/{aiProvider}/default', [SettingsController::class, 'setDefaultAiProvider'])->name('api.v1.admin.settings.ai.providers.default');
        Route::post('/settings/ai/providers/{aiProvider}/toggle', [SettingsController::class, 'toggleAiProvider'])->name('api.v1.admin.settings.ai.providers.toggle');
        Route::delete('/settings/ai/providers/{aiProvider}', [SettingsController::class, 'destroyAiProvider'])->name('api.v1.admin.settings.ai.providers.destroy');
        Route::post('/settings/ai/routes', [SettingsController::class, 'saveAiRoleRoutes'])->name('api.v1.admin.settings.ai.routes.save');
        Route::post('/settings/ai/test', [SettingsController::class, 'testAiProvider'])->name('api.v1.admin.settings.ai.test');
        Route::post('/whatsapp/test', [SettingsController::class, 'testAdminWhatsapp'])->name('api.v1.admin.whatsapp.test');
        Route::post('/instagram/test', [SettingsController::class, 'testAdminInstagram'])->name('api.v1.admin.instagram.test');
        Route::post('/instagram/alerts/start', [SettingsController::class, 'startAdminInstagramAlerts'])->name('api.v1.admin.instagram.alerts.start');
        Route::post('/instagram/alerts/stop', [SettingsController::class, 'stopAdminInstagramAlerts'])->name('api.v1.admin.instagram.alerts.stop');

        Route::get('/claude-media', [McpPhotoController::class, 'listJson'])->name('api.v1.admin.claude_media.list');
        Route::post('/claude-media/regenerate-key', [McpPhotoController::class, 'regenerateKey'])->name('api.v1.admin.claude_media.regenerate');
    });
});
