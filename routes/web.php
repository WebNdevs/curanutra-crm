<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\ConversationController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\KnowledgeController;
use App\Http\Controllers\Web\LeadController;
use App\Http\Controllers\Web\OperationsController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\RuleController;
use App\Http\Controllers\Web\SettingsController;
use App\Http\Controllers\Web\TeamController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'role:admin,supervisor,agent,analyst'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('crm.overview');
    Route::get('/profile', [ProfileController::class, 'show'])->name('crm.profile.show');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1')->name('crm.profile.password');

    Route::get('/leads', [LeadController::class, 'index'])->name('crm.leads.index');
    Route::get('/leads/export', [LeadController::class, 'exportCsv'])->name('crm.leads.export');
    Route::post('/leads', [LeadController::class, 'store'])->name('crm.leads.store');
    Route::get('/leads/{id}', [LeadController::class, 'show'])->whereNumber('id')->name('crm.leads.show');
    Route::post('/leads/{id}/contact', [LeadController::class, 'updateContact'])->whereNumber('id')->name('crm.leads.contact');
    Route::post('/leads/{id}/status', [LeadController::class, 'updateStatus'])->whereNumber('id')->name('crm.leads.status');
    Route::post('/leads/{id}/assign', [LeadController::class, 'assign'])->whereNumber('id')->name('crm.leads.assign');
    Route::post('/leads/{id}/notes', [LeadController::class, 'addNote'])->whereNumber('id')->name('crm.leads.notes');
    Route::post('/leads/{id}/consents', [LeadController::class, 'recordConsent'])->whereNumber('id')->name('crm.leads.consents');
    Route::post('/leads/{id}/conversation', [LeadController::class, 'openConversation'])->whereNumber('id')->name('crm.leads.conversation');

    Route::get('/conversations', [ConversationController::class, 'index'])->name('crm.conversations.index');
    Route::post('/conversations/{id}/reply', [ConversationController::class, 'reply'])->whereNumber('id')->name('crm.conversations.reply');
    Route::post('/conversations/{id}/mode', [ConversationController::class, 'switchMode'])->whereNumber('id')->name('crm.conversations.mode');

    Route::middleware('role:admin,supervisor')->group(function () {
        Route::get('/team', [TeamController::class, 'index'])->name('crm.team.index');
        Route::post('/team/profiles', [TeamController::class, 'storeProfile'])->name('crm.team.profiles.store');
        Route::delete('/team/profiles/{id}', [TeamController::class, 'destroyProfile'])->whereNumber('id')->name('crm.team.profiles.destroy');

        Route::get('/rules', [RuleController::class, 'index'])->name('crm.rules.index');
        Route::post('/rules', [RuleController::class, 'store'])->name('crm.rules.store');
        Route::post('/rules/{id}/toggle', [RuleController::class, 'toggle'])->whereNumber('id')->name('crm.rules.toggle');

        Route::get('/knowledge', [KnowledgeController::class, 'index'])->name('crm.knowledge.index');
        Route::post('/knowledge', [KnowledgeController::class, 'store'])->name('crm.knowledge.store');
        Route::post('/knowledge/bulk-action', [KnowledgeController::class, 'bulkAction'])->name('crm.knowledge.bulk');
        Route::put('/knowledge/{id}', [KnowledgeController::class, 'update'])->whereNumber('id')->name('crm.knowledge.update');
        Route::delete('/knowledge/{id}', [KnowledgeController::class, 'destroy'])->whereNumber('id')->name('crm.knowledge.destroy');
        Route::post('/knowledge/{id}/status', [KnowledgeController::class, 'updateStatus'])->whereNumber('id')->name('crm.knowledge.status');
        Route::post('/knowledge/products', [KnowledgeController::class, 'storeProduct'])->name('crm.knowledge.products.store');
        Route::post('/knowledge/products/sync', [KnowledgeController::class, 'syncWooCommerce'])->name('crm.knowledge.products.sync');

        Route::post('/operations/outbox/{id}/requeue', [OperationsController::class, 'requeueOutbox'])->whereNumber('id')->name('crm.operations.outbox.requeue');
        Route::post('/operations/webhooks/{id}/requeue', [OperationsController::class, 'requeueWebhook'])->whereNumber('id')->name('crm.operations.webhooks.requeue');
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('/team/users', [TeamController::class, 'storeUser'])->name('crm.team.users.store');
        Route::put('/team/users/{id}', [TeamController::class, 'updateUser'])->whereNumber('id')->name('crm.team.users.update');
        Route::post('/team/users/{id}/toggle-active', [TeamController::class, 'toggleUserActive'])->whereNumber('id')->name('crm.team.users.toggle');
        Route::delete('/team/users/{id}', [TeamController::class, 'destroyUser'])->whereNumber('id')->name('crm.team.users.destroy');

        Route::get('/settings', [SettingsController::class, 'index'])->name('crm.settings.index');
        Route::post('/settings', [SettingsController::class, 'update'])->name('crm.settings.update');
        Route::post('/settings/tokens', [SettingsController::class, 'createToken'])->name('crm.settings.tokens.store');
        Route::post('/settings/tokens/{id}/revoke', [SettingsController::class, 'revokeToken'])->whereNumber('id')->name('crm.settings.tokens.revoke');
    });

    Route::middleware('role:admin,supervisor,analyst')->group(function () {
        Route::get('/operations', [OperationsController::class, 'index'])->name('crm.operations.index');
    });
});
