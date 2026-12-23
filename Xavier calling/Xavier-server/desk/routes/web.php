<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AccountSwitchController;
use App\Http\Middleware\UseStaffAccount;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\LabController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MovoiceController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\PublicIntakeController;
use App\Http\Controllers\VoiceModeController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/enquire', [PublicIntakeController::class, 'show']);
Route::get('/privacy-policy', [PublicIntakeController::class, 'privacyPolicy']);
Route::get('/terms-and-conditions', [PublicIntakeController::class, 'terms']);
Route::post('/movoice/webhook', [MovoiceController::class, 'webhook']);
Route::get('/enquire/qr', [PublicIntakeController::class, 'qr']);
Route::post('/enquire', [PublicIntakeController::class, 'store']);
Route::get('/r/{code}', [PublicIntakeController::class, 'referral']);
Route::match(['get', 'post'], '/hooks/facebook', [WebhookController::class, 'facebook']);
Route::match(['get', 'post'], '/hooks/google', [WebhookController::class, 'google']);
Route::match(['get', 'post'], '/hooks/whatsapp', [WebhookController::class, 'whatsapp']);

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store']);
Route::get('/register', [RegisterController::class, 'show']);
Route::post('/register', [RegisterController::class, 'store']);
Route::get('/forgot', [RegisterController::class, 'forgot']);

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth');
Route::middleware(['auth', 'admin'])->group(function () {
    Route::post('/account/staff/{id}', [AccountSwitchController::class, 'enter']);
    Route::post('/account/return', [AccountSwitchController::class, 'leave']);
});

Route::middleware(['auth', UseStaffAccount::class])->group(function () {
    Route::post('/voice/token', [VoiceModeController::class, 'token']);
    Route::get('/', [PanelController::class, 'index']);
    Route::get('/search', [PanelController::class, 'search']);
    Route::get('/live', [LiveController::class, 'index']);
    Route::get('/live/feed', [LiveController::class, 'feed']);

    Route::middleware('permission:desk.tasks')->group(function () {
        Route::get('/employee', [EmployeeController::class, 'tasks']);
    });
    Route::middleware('permission:desk.leads')->group(function () {
        Route::get('/employee/leads', [EmployeeController::class, 'leads']);
        Route::get('/employee/leads/export', [EmployeeController::class, 'exportLeads']);
        Route::post('/employee/leads/import', [EmployeeController::class, 'importLeads']);
        Route::post('/employee/leads/assign', [EmployeeController::class, 'assignLeads']);
        Route::get('/employee/history/export', [EmployeeController::class, 'exportHistory']);
        Route::get('/employee/history', [EmployeeController::class, 'history']);
        Route::post('/employee/leads', [EmployeeController::class, 'storeLead']);
        Route::get('/employee/leads/{id}', [EmployeeController::class, 'showLead']);
        Route::post('/employee/leads/{id}', [EmployeeController::class, 'updateLead']);
        Route::post('/employee/leads/{id}/assign', [EmployeeController::class, 'assignLead']);
        Route::post('/employee/leads/{id}/delete', [EmployeeController::class, 'destroyLead']);
        Route::post('/employee/leads/{id}/notes', [EmployeeController::class, 'addNote']);
        Route::post('/employee/leads/{id}/notes/{noteId}', [EmployeeController::class, 'updateNote']);
        Route::post('/employee/leads/{id}/notes/{noteId}/delete', [EmployeeController::class, 'destroyNote']);
        Route::post('/employee/leads/{id}/dial', [EmployeeController::class, 'placeCall']);
        Route::post('/employee/leads/{id}/movoice', [MovoiceController::class, 'start'])->middleware('throttle:6,1');
        Route::get('/employee/leads/{id}/movoice/status', [MovoiceController::class, 'status']);
        Route::post('/employee/leads/{id}/admit', [EmployeeController::class, 'admit']);
        Route::post('/employee/leads/{id}/visit', [EmployeeController::class, 'bookVisit']);
        Route::post('/employee/tts/speak', [EmployeeController::class, 'speakTts']);
    });
    Route::middleware('permission:desk.followups')->group(function () {
        Route::get('/employee/follow-ups', [EmployeeController::class, 'followUps']);
        Route::get('/employee/follow-ups/export', [EmployeeController::class, 'exportFollowUps']);
        Route::post('/employee/follow-ups', [EmployeeController::class, 'storeFollowUp']);
        Route::post('/employee/follow-ups/{id}/done', [EmployeeController::class, 'completeFollowUp']);
        Route::post('/employee/follow-ups/{id}/reschedule', [EmployeeController::class, 'rescheduleFollowUp']);
        Route::post('/employee/follow-ups/{id}/cancel', [EmployeeController::class, 'cancelFollowUp']);
        Route::post('/employee/follow-ups/{id}', [EmployeeController::class, 'updateFollowUp']);
        Route::post('/employee/follow-ups/{id}/delete', [EmployeeController::class, 'destroyFollowUp']);
        Route::get('/employee/reminders', [EmployeeController::class, 'reminders']);
    });
    Route::middleware('permission:desk.calls')->group(function () {
        Route::get('/employee/calls', [EmployeeController::class, 'calls']);
        Route::get('/employee/calls/export', [EmployeeController::class, 'exportCalls']);
        Route::post('/employee/calls/{id}/delete', [EmployeeController::class, 'destroyCall']);
        Route::get('/employee/calls/{id}', [EmployeeController::class, 'showCall']);
    });
    Route::middleware('permission:desk.visits')->group(function () {
        Route::get('/employee/visits', [EmployeeController::class, 'visits']);
        Route::post('/employee/visits', [EmployeeController::class, 'storeVisit']);
        Route::post('/employee/visits/{id}', [EmployeeController::class, 'updateVisit']);
        Route::post('/employee/visits/{id}/delete', [EmployeeController::class, 'destroyVisit']);
    });
    Route::middleware('permission:desk.messages')->get('/employee/messages', [EmployeeController::class, 'messages']);
    Route::middleware('permission:desk.morning')->match(['get', 'post'], '/employee/morning', [EmployeeController::class, 'morning']);

    Route::prefix('admin')->group(function () {
        Route::middleware('admin')->group(function () {
            Route::get('/permissions', [AdminController::class, 'permissions']);
            Route::post('/permissions/users', [AdminController::class, 'storeAccessUser']);
            Route::post('/permissions/{id}', [AdminController::class, 'saveAccess']);
        });
        Route::middleware('permission:admin.panel')->get('/', [AdminController::class, 'home']);
        Route::middleware('permission:admin.team')->group(function () {
            Route::get('/employees', [AdminController::class, 'employees']);
            Route::post('/employees', [AdminController::class, 'storeEmployee']);
            Route::post('/employees/{id}/approve', [AdminController::class, 'approveEmployee']);
            Route::post('/employees/{id}/decline', [AdminController::class, 'declineEmployee']);
            Route::post('/counsellors/{id}', [AdminController::class, 'saveCounsellor']);
        });
        Route::middleware('permission:admin.allocate')->group(function () {
            Route::get('/allocation', [AdminController::class, 'allocation']);
            Route::post('/allocation', [AdminController::class, 'assign']);
        });
        Route::middleware('permission:admin.campaigns')->group(function () {
            Route::get('/campaigns', [AdminController::class, 'campaigns']);
            Route::post('/campaigns/{id}', [AdminController::class, 'setCampaign']);
        });
        Route::middleware('permission:admin.settings')->group(function () {
            Route::get('/settings', [AdminController::class, 'settings']);
            Route::post('/settings', [AdminController::class, 'saveSettings']);
        });
        Route::middleware('permission:admin.import')->group(function () {
            Route::get('/import', [AdminController::class, 'import']);
            Route::post('/import/scan', [AdminController::class, 'scanImport']);
            Route::post('/import', [AdminController::class, 'storeImport']);
        });
        Route::middleware('permission:admin.knowledge')->group(function () {
            Route::get('/knowledge', [KnowledgeController::class, 'index']);
            Route::post('/knowledge/courses', [KnowledgeController::class, 'saveCourse']);
            Route::post('/knowledge/articles', [KnowledgeController::class, 'saveArticle']);
        });
        Route::middleware('permission:admin.lab')->group(function () {
            Route::get('/lab', [LabController::class, 'index']);
            Route::post('/lab/token', [LabController::class, 'token']);
            Route::post('/lab/leads', [LabController::class, 'storeLead']);
        });
    });
});


Route::prefix('counsellor')->middleware(['auth', \App\Http\Middleware\CounsellorOnly::class])->group(function () {
    Route::get('/', [\App\Http\Controllers\CounsellorController::class, 'index']);
    Route::post('/{id}/log', [\App\Http\Controllers\CounsellorController::class, 'logCall'])->middleware('permission:desk.calls');
    Route::post('/{id}/ai', [MovoiceController::class, 'start'])->middleware(['permission:desk.calls', 'throttle:6,1'])->name('connect.ai');
    Route::post('/{id}/note', [EmployeeController::class, 'addNote']);
    Route::post('/{id}/visit', [EmployeeController::class, 'bookVisit'])->middleware('permission:desk.visits');
    Route::middleware('permission:desk.followups')->group(function () {
        Route::post('/reminders', [EmployeeController::class, 'storeFollowUp']);
        Route::post('/reminders/{id}/done', [EmployeeController::class, 'completeFollowUp']);
        Route::post('/reminders/{id}/move', [EmployeeController::class, 'rescheduleFollowUp']);
        Route::post('/reminders/{id}/cancel', [EmployeeController::class, 'cancelFollowUp']);
    });
});
