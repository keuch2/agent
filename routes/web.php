<?php

use App\Http\Controllers\Admin\AgentBusinessController;
use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\GuideController;
use App\Http\Controllers\Admin\MailSettingsController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\SuperadminController;
use App\Http\Controllers\Admin\SupportModeController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Portal\ActionController;
use App\Http\Controllers\Portal\BroadcastController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\FollowUpController;
use App\Http\Controllers\Portal\LeadController;
use App\Http\Controllers\Portal\LeadStageController;
use App\Http\Controllers\Portal\OrderController;
use App\Http\Controllers\Portal\ProductController;
use App\Http\Controllers\Portal\ProfileFieldController;
use App\Http\Controllers\Portal\SellerController;
use App\Http\Controllers\Portal\TemplateController;
use App\Http\Controllers\Portal\TopicController;
use App\Http\Controllers\Tenant\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route('dashboard'))->name('home');

// Client portal: what the tenant's n8n agents did, limited by AgentAccess.
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('leads/export', [LeadController::class, 'export'])->name('leads.export');
    Route::get('leads/export-conversations', [LeadController::class, 'exportConversations'])->name('leads.export-conversations');
    Route::get('leads/{lead}', [LeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
    Route::put('leads/{lead}', [LeadController::class, 'update'])->whereNumber('lead')->name('leads.update');
    Route::post('leads/{lead}/sale', [LeadController::class, 'sale'])->whereNumber('lead')->name('leads.sale');
    Route::post('leads/{lead}/lost', [LeadController::class, 'lose'])->whereNumber('lead')->name('leads.lost');
    Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
    Route::post('leads/import', [LeadController::class, 'import'])->name('leads.import');
    Route::post('leads/bulk', [LeadController::class, 'bulk'])->name('leads.bulk');
    Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->whereNumber('lead')->name('leads.destroy');
    Route::put('leads/{lead}/tags', [LeadController::class, 'tags'])->whereNumber('lead')->name('leads.tags');
    Route::delete('lead-tags/{tag}', [LeadController::class, 'destroyTag'])->whereNumber('tag')->name('lead-tags.destroy');
    Route::put('agents/{agent}/lead-stages', [LeadStageController::class, 'update'])->whereNumber('agent')->name('lead-stages.update');

    // The Conversations tab became Leads: old links keep working.
    Route::redirect('conversations', '/leads')->name('conversations.index');
    Route::get('conversations/{conversation}', [LeadController::class, 'fromConversation'])->whereNumber('conversation')->name('conversations.show');

    // WhatsApp broadcasts: Meta templates and mass sends to leads.
    Route::prefix('broadcasts')->name('broadcasts.')->group(function () {
        Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::get('templates/create', [TemplateController::class, 'create'])->name('templates.create');
        Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::post('templates/sync', [TemplateController::class, 'sync'])->name('templates.sync');
        Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->whereNumber('template')->name('templates.destroy');

        Route::get('/', [BroadcastController::class, 'index'])->name('index');
        Route::get('create', [BroadcastController::class, 'create'])->name('create');
        Route::post('/', [BroadcastController::class, 'store'])->name('store');
        Route::get('{broadcast}', [BroadcastController::class, 'show'])->whereNumber('broadcast')->name('show');
        Route::post('{broadcast}/cancel', [BroadcastController::class, 'cancel'])->whereNumber('broadcast')->name('cancel');
        Route::post('{broadcast}/resume', [BroadcastController::class, 'resume'])->whereNumber('broadcast')->name('resume');
    });

    Route::get('actions', [ActionController::class, 'index'])->name('actions.index');
    Route::get('actions/export', [ActionController::class, 'export'])->name('actions.export');

    // Data the tenant loads for its modules (only while the module is on).
    Route::get('catalog', [ProductController::class, 'index'])->name('catalog.index');
    Route::post('catalog', [ProductController::class, 'store'])->name('catalog.store');
    Route::post('catalog/import', [ProductController::class, 'import'])->name('catalog.import');
    Route::post('catalog/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('catalog.update');   // POST: carries files
    Route::delete('catalog/{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('catalog.destroy');
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
    Route::get('sellers', [SellerController::class, 'index'])->name('sellers.index');
    Route::post('sellers', [SellerController::class, 'store'])->name('sellers.store');
    Route::put('sellers/{seller}', [SellerController::class, 'update'])->whereNumber('seller')->name('sellers.update');
    Route::delete('sellers/{seller}', [SellerController::class, 'destroy'])->whereNumber('seller')->name('sellers.destroy');
    Route::post('routing-rules', [SellerController::class, 'storeRule'])->name('routing-rules.store');
    Route::put('routing-rules/{rule}', [SellerController::class, 'updateRule'])->whereNumber('rule')->name('routing-rules.update');
    Route::delete('routing-rules/{rule}', [SellerController::class, 'destroyRule'])->whereNumber('rule')->name('routing-rules.destroy');
    Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
    Route::post('follow-ups', [FollowUpController::class, 'store'])->name('follow-ups.store');
    Route::put('follow-ups/{step}', [FollowUpController::class, 'update'])->whereNumber('step')->name('follow-ups.update');
    Route::delete('follow-ups/{step}', [FollowUpController::class, 'destroy'])->whereNumber('step')->name('follow-ups.destroy');
    Route::get('repurchases', [FollowUpController::class, 'repurchases'])->name('repurchases.index');
    Route::post('repurchases/import', [FollowUpController::class, 'importPurchases'])->name('repurchases.import');
    Route::get('topics', [TopicController::class, 'index'])->name('topics.index');
    Route::post('topics', [TopicController::class, 'store'])->name('topics.store');
    Route::put('topics/{topic}', [TopicController::class, 'update'])->where('topic', '[a-z][a-z0-9_]*')->name('topics.update');
    Route::delete('topics/{topic}', [TopicController::class, 'destroy'])->where('topic', '[a-z][a-z0-9_]*')->name('topics.destroy');
    Route::get('lead-fields', [ProfileFieldController::class, 'index'])->name('lead-fields.index');
    Route::post('lead-fields', [ProfileFieldController::class, 'store'])->name('lead-fields.store');
    Route::put('lead-fields/{field}', [ProfileFieldController::class, 'update'])->where('field', '[a-z][a-z0-9_]*')->name('lead-fields.update');
    Route::delete('lead-fields/{field}', [ProfileFieldController::class, 'destroy'])->where('field', '[a-z][a-z0-9_]*')->name('lead-fields.destroy');

    Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::put('users/{user}/agents', [UserController::class, 'agents'])->name('users.agents');
});

Route::middleware(['auth', 'superadmin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => to_route('admin.tenants.index'))->name('home');
    Route::resource('tenants', TenantController::class)->except(['show', 'destroy']);
    Route::get('tenants/{tenant}/modules', [ModuleController::class, 'edit'])->name('tenants.modules.edit');
    Route::put('tenants/{tenant}/modules', [ModuleController::class, 'update'])->name('tenants.modules.update');
    Route::resource('agents', AgentController::class)->except(['show', 'destroy']);
    Route::get('agents/{agent}/business', [AgentBusinessController::class, 'edit'])->name('agents.business.edit');
    Route::put('agents/{agent}/business', [AgentBusinessController::class, 'update'])->name('agents.business.update');

    Route::post('tenants/{tenant}/support', [SupportModeController::class, 'store'])->name('support.store');
    Route::delete('support', [SupportModeController::class, 'destroy'])->name('support.destroy');

    Route::resource('superadmins', SuperadminController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('guide', GuideController::class)->name('guide');

    Route::get('settings/mail', [MailSettingsController::class, 'edit'])->name('settings.mail.edit');
    Route::put('settings/mail', [MailSettingsController::class, 'update'])->name('settings.mail.update');
    Route::post('settings/mail/test', [MailSettingsController::class, 'test'])->name('settings.mail.test');
});

require __DIR__.'/settings.php';
