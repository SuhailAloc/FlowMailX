<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePlatformAdministrator;
use App\Http\Middleware\EnsureWorkspaceMember;
use App\Modules\Campaigns\CampaignController;
use App\Modules\Campaigns\TemplateController;
use App\Modules\Contacts\ContactController;
use App\Modules\Contacts\GroupController;
use App\Modules\Contacts\UnsubscribeController;
use App\Modules\Identity\AuthController;
use App\Modules\Organizations\ClientWorkspaceController;
use App\Modules\Organizations\DashboardController;
use App\Modules\Organizations\SenderSettingsController;
use App\Modules\Organizations\TeamController;
use App\Modules\PlatformAdmin\PlatformAdminController;
use App\Modules\Reporting\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/unsubscribe/{contact}', [UnsubscribeController::class, 'confirm'])
    ->middleware('signed')
    ->name('unsubscribe.confirm');
Route::post('/unsubscribe/{contact}', [UnsubscribeController::class, 'process'])
    ->middleware('signed')
    ->name('unsubscribe.process');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:8,1')->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/account/password', [AuthController::class, 'passwordForm'])->name('password.edit');
    Route::put('/account/password', [AuthController::class, 'updatePassword'])->name('password.update');

    Route::middleware(EnsurePasswordChanged::class)->group(function (): void {
        Route::get('/', function () {
            $workspace = request()->user()->workspaces()->where('status', 'active')->first();

            return $workspace
                ? redirect()->route('workspace.dashboard', $workspace)
                : redirect()->route('platform.workspaces');
        })->name('home');

        Route::prefix('platform')
            ->name('platform.')
            ->middleware(EnsurePlatformAdministrator::class)
            ->group(function (): void {
                Route::get('/workspaces', [PlatformAdminController::class, 'index'])->name('workspaces');
                Route::post('/workspaces', [PlatformAdminController::class, 'storeWorkspace'])->name('workspaces.store');
                Route::patch('/workspaces/{workspace}/status', [PlatformAdminController::class, 'updateStatus'])->name('workspaces.status');
            });

        Route::prefix('app/{workspace:slug}')
            ->name('workspace.')
            ->middleware(EnsureWorkspaceMember::class)
            ->group(function (): void {
                Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
                Route::get('/contacts', [ContactController::class, 'index'])->name('contacts');
                Route::post('/contacts', [ContactController::class, 'store'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('contacts.store');
                Route::get('/contacts/import-template', [ContactController::class, 'downloadTemplate'])
                    ->name('contacts.import-template');
                Route::get('/contacts/import-template/csv', [ContactController::class, 'downloadCsvTemplate'])
                    ->name('contacts.import-template.csv');
                Route::post('/contacts/import', [ContactController::class, 'import'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('contacts.import');
                Route::post('/contacts/{contact}/suppress', [ContactController::class, 'suppress'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('contacts.suppress');
                Route::get('/groups', [GroupController::class, 'index'])->name('groups');
                Route::get('/templates', [TemplateController::class, 'index'])->name('templates');
                Route::post('/templates', [TemplateController::class, 'store'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('templates.store');
                Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns');
                Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
                Route::post('/campaigns', [CampaignController::class, 'store'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('campaigns.store');
                Route::post('/campaigns/{campaign}/simulate', [CampaignController::class, 'simulate'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('campaigns.simulate');
                Route::post('/campaigns/{campaign}/send', [CampaignController::class, 'send'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('campaigns.send');
                Route::post('/campaigns/{campaign}/schedule', [CampaignController::class, 'schedule'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('campaigns.schedule');
                Route::post('/campaigns/{campaign}/cancel-schedule', [CampaignController::class, 'cancelSchedule'])
                    ->middleware('workspace.role:admin,editor')
                    ->name('campaigns.cancel-schedule');
                Route::get('/history', [ReportController::class, 'history'])->name('history');
                Route::get('/team', [TeamController::class, 'index'])
                    ->middleware('workspace.role:admin')
                    ->name('team');
                Route::post('/team', [TeamController::class, 'store'])
                    ->middleware('workspace.role:admin')
                    ->name('team.store');
                Route::get('/clients', [ClientWorkspaceController::class, 'index'])
                    ->middleware('workspace.role:admin')
                    ->name('clients');
                Route::post('/clients', [ClientWorkspaceController::class, 'store'])
                    ->middleware('workspace.role:admin')
                    ->name('clients.store');
                Route::get('/settings/sender', [SenderSettingsController::class, 'edit'])
                    ->middleware('workspace.role:admin')
                    ->name('settings.sender');
                Route::patch('/settings/sender', [SenderSettingsController::class, 'update'])
                    ->middleware('workspace.role:admin')
                    ->name('settings.sender.update');
            });
    });
});
