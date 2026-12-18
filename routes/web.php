<?php

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\MailSettingsController;
use App\Http\Controllers\Admin\SupportModeController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Portal\ActionController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\LeadController;
use App\Http\Controllers\Portal\LeadStageController;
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
    Route::put('agents/{agent}/lead-stages', [LeadStageController::class, 'update'])->whereNumber('agent')->name('lead-stages.update');

    // The Conversations tab became Leads: old links keep working.
    Route::redirect('conversations', '/leads')->name('conversations.index');
    Route::get('conversations/{conversation}', [LeadController::class, 'fromConversation'])->whereNumber('conversation')->name('conversations.show');

    Route::get('actions', [ActionController::class, 'index'])->name('actions.index');
    Route::get('actions/export', [ActionController::class, 'export'])->name('actions.export');

    Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::put('users/{user}/agents', [UserController::class, 'agents'])->name('users.agents');
});

Route::middleware(['auth', 'superadmin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', fn () => to_route('admin.tenants.index'))->name('home');
    Route::resource('tenants', TenantController::class)->except(['show', 'destroy']);
    Route::resource('agents', AgentController::class)->except(['show', 'destroy']);

    Route::post('tenants/{tenant}/support', [SupportModeController::class, 'store'])->name('support.store');
    Route::delete('support', [SupportModeController::class, 'destroy'])->name('support.destroy');

    Route::get('settings/mail', [MailSettingsController::class, 'edit'])->name('settings.mail.edit');
    Route::put('settings/mail', [MailSettingsController::class, 'update'])->name('settings.mail.update');
    Route::post('settings/mail/test', [MailSettingsController::class, 'test'])->name('settings.mail.test');
});

require __DIR__.'/settings.php';
