<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AddressController;
use App\Http\Controllers\AnswerController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignRecipientController;
use App\Http\Controllers\CampaignSegmentController;
use App\Http\Controllers\CampaignStatusController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractStatusController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CustomDashboardWidgetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardWidgetPreferenceController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DealStatusController;
use App\Http\Controllers\EmailSuppressionController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseStatusController;
use App\Http\Controllers\IndustryController;
use App\Http\Controllers\InteractionLogController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceItemController;
use App\Http\Controllers\InvoiceStatusController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\Logs\LogController;
use App\Http\Controllers\Logs\LogExportController;
use App\Http\Controllers\MilestoneController;
use App\Http\Controllers\NotificationBroadcastController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderStatusController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\OrganisationSelectController;
use App\Http\Controllers\OrganisationSwitchController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentStatusController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PermissionMatrixController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\PipelineStageController;
use App\Http\Controllers\PipelineStatusController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PlatformReportingController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectStatusController;
use App\Http\Controllers\Public\CampaignTrackingController;
use App\Http\Controllers\Public\CampaignUnsubscribeController;
use App\Http\Controllers\Public\HelpCentreController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseOrderItemController;
use App\Http\Controllers\PurchaseOrderStatusController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\QuoteItemController;
use App\Http\Controllers\QuoteStatusController;
use App\Http\Controllers\RegistrationInterestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\Settings\ProfileController as SettingsProfileController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskStatusController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketPriorityController;
use App\Http\Controllers\TicketStatusController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\TimesheetStatusController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Welcome')->name('home');

Route::post('stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
    ->name('stripe.webhook');

Route::get('register', fn () => Inertia::render('auth/RegisterInterest'))
    ->name('register');
Route::post('register', [RegistrationInterestController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('register.store');
Route::get('register/thanks', fn () => Inertia::render('auth/RegisterThanks'))
    ->name('register.thanks');

Route::prefix('c')->name('campaigns.')->group(function () {
    Route::middleware('throttle:campaign-unsubscribe')->group(function () {
        Route::get('/u/{token}', [CampaignUnsubscribeController::class, 'show'])
            ->middleware('signed')
            ->name('unsubscribe');
        Route::post('/u/{token}', [CampaignUnsubscribeController::class, 'store'])
            ->middleware('signed')
            ->name('unsubscribe.store');
    });

    Route::get('/o/{token}.gif', [CampaignTrackingController::class, 'open'])
        ->middleware('throttle:campaign-tracking')
        ->name('open');
});

Route::prefix('help/{organisation}')
    ->name('help.')
    ->where(['organisation' => '[a-z0-9\-]+'])
    ->middleware(['throttle:60,1,help', 'public.organisation'])
    ->group(function () {
        Route::get('/', [HelpCentreController::class, 'index'])->name('index');
        Route::get('/search', [HelpCentreController::class, 'search'])->name('search');
        Route::get('/{slug}', [HelpCentreController::class, 'show'])
            ->where('slug', '[a-z0-9\-]+')
            ->name('show');
        Route::post('/{slug}/feedback', [HelpCentreController::class, 'feedback'])
            ->middleware('throttle:10,1,help-feedback')
            ->name('feedback');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/organisations/select', [OrganisationSelectController::class, 'index'])->name('organisations.select');

    Route::get('/organisations/invitations/{token}/accept', [OrganisationController::class, 'acceptInvitation'])
        ->middleware('signed')
        ->name('organisations.invitations.accept');

    Route::prefix('organisations')->name('organisations.')->group(function () {
        Route::post('/{organisation}/invitations', [OrganisationController::class, 'invite'])->name('invitations.store');
        Route::post('/{organisation}/invitations/bulk/preview', [OrganisationController::class, 'previewBulkInvite'])->name('invitations.bulk-preview');
        Route::post('/{organisation}/invitations/bulk', [OrganisationController::class, 'inviteBulk'])->name('invitations.bulk-store');
        Route::delete('/{organisation}/members/{user}', [OrganisationController::class, 'removeMember'])->name('members.destroy');
        Route::post('/bulk/delete', [OrganisationController::class, 'bulkDelete'])->name('bulk.delete');
        Route::post('/bulk/restore', [OrganisationController::class, 'bulkRestore'])->name('bulk.restore');
        Route::post('/{id}/restore', [OrganisationController::class, 'restore'])->name('restore');
        Route::delete('/{id}/force', [OrganisationController::class, 'forceDelete'])->name('force-delete');

        Route::get('/', [OrganisationController::class, 'index'])->name('index');
        Route::get('/create', [OrganisationController::class, 'create'])->name('create');
        Route::post('/', [OrganisationController::class, 'store'])->name('store');
        Route::get('/{organisation}', [OrganisationController::class, 'show'])->name('show');
        Route::get('/{organisation}/edit', [OrganisationController::class, 'edit'])->name('edit');
        Route::match(['put', 'patch'], '/{organisation}', [OrganisationController::class, 'update'])->name('update');
        Route::get('/{organisation}/settings', [OrganisationController::class, 'settings'])->name('settings');
        Route::match(['put', 'patch'], '/{organisation}/settings', [OrganisationController::class, 'updateSettings'])->name('update-settings');
        Route::get('/{organisation}/billing', [OrganisationController::class, 'billing'])->name('billing');
        Route::delete('/{organisation}', [OrganisationController::class, 'destroy'])->name('destroy');

        Route::middleware('organisation.route')->group(function () {
            Route::get('/{organisation}/data-privacy', [OrganisationController::class, 'dataPrivacy'])->name('data-privacy');
            Route::post('/{organisation}/data-privacy/export', [OrganisationController::class, 'exportData'])->name('data-privacy.export');
            Route::post('/{organisation}/data-privacy/request-deletion', [OrganisationController::class, 'requestDeletion'])->name('data-privacy.request-deletion');
            Route::get('/{organisation}/data-privacy/exports/{export}', [OrganisationController::class, 'downloadExport'])->name('data-privacy.download');
        });
    });

    Route::prefix('platform')->name('platform.')->middleware(['auth', 'verified', 'platform_admin'])->group(function () {
        Route::get('/reporting', [PlatformReportingController::class, 'index'])->name('reporting');
    });

    Route::middleware('tenant')->group(function () {
        Route::post('/organisations/{organisation}/switch', [OrganisationSwitchController::class, 'update'])->name('organisations.switch');
        Route::get('dashboard', [DashboardController::class, 'index'])
            ->middleware(['can:view dashboard'])
            ->name('dashboard');

        Route::prefix('dashboard')->name('dashboard.')->group(function () {
            Route::get('/statistics', [DashboardController::class, 'statistics'])
                ->middleware('can:view statistics')
                ->name('statistics');

            Route::get('/charts', [DashboardController::class, 'charts'])
                ->middleware('can:view charts')
                ->name('charts');

            Route::get('/export', [DashboardController::class, 'export'])
                ->middleware('can:export dashboard data')
                ->name('export-data');
        });

        Route::prefix('dashboard/widgets')->name('dashboard.widgets.')->group(function () {
            Route::get('/', [DashboardWidgetPreferenceController::class, 'index'])->name('index');
            Route::put('/', [DashboardWidgetPreferenceController::class, 'update'])->name('update');
        });

        Route::prefix('dashboard/custom-widgets')->name('dashboard.custom-widgets.')->group(function () {
            Route::get('/metrics', [CustomDashboardWidgetController::class, 'metrics'])->name('metrics');
            Route::post('/', [CustomDashboardWidgetController::class, 'store'])->name('store');
            Route::put('/{customDashboardWidget}', [CustomDashboardWidgetController::class, 'update'])->name('update');
            Route::delete('/{customDashboardWidget}', [CustomDashboardWidgetController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('can:view notifications')->prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/unread', [NotificationController::class, 'unread'])->name('unread');
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
        });

        Route::middleware('can:view notifications')->prefix('notification-broadcasts')->name('notification-broadcasts.')->group(function () {
            Route::get('/', [NotificationBroadcastController::class, 'index'])->name('index');
            Route::get('/{notification_broadcast}', [NotificationBroadcastController::class, 'show'])->name('show');

            Route::middleware('can:create notifications')->group(function () {
                Route::get('/create', [NotificationBroadcastController::class, 'create'])->name('create');
                Route::post('/', [NotificationBroadcastController::class, 'store'])->name('store');
            });

            Route::middleware('can:edit notifications')->group(function () {
                Route::get('/{notification_broadcast}/edit', [NotificationBroadcastController::class, 'edit'])->name('edit');
                Route::match(['put', 'patch'], '/{notification_broadcast}', [NotificationBroadcastController::class, 'update'])->name('update');
            });

            Route::middleware('can:delete notifications')->group(function () {
                Route::post('/bulk/delete', [NotificationBroadcastController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [NotificationBroadcastController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [NotificationBroadcastController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force', [NotificationBroadcastController::class, 'forceDelete'])->name('force-delete');
                Route::delete('/{notification_broadcast}', [NotificationBroadcastController::class, 'destroy'])->name('destroy');
            });

            Route::middleware('can:send notifications')->group(function () {
                Route::post('/{notification_broadcast}/send', [NotificationBroadcastController::class, 'send'])->name('send');
            });
        });

        Route::get('/profile', [SettingsProfileController::class, 'show'])->name('profile.show');
        Route::get('/users/{user}/profile', [SettingsProfileController::class, 'showOther'])->name('profile.show-other');

        Route::prefix('users')->name('users.')->group(function () {
            Route::post('/bulk/delete', [UserController::class, 'bulkDelete'])
                ->middleware('password.confirm')
                ->name('bulk.delete');
            Route::post('/bulk/restore', [UserController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [UserController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [UserController::class, 'forceDelete'])
                ->middleware('password.confirm')
                ->name('force-delete');

            Route::post('/{user}/impersonate', [UserController::class, 'impersonate'])
                ->middleware(['password.confirm', 'throttle:10,1'])
                ->name('impersonate');
            Route::post('/impersonate/stop', [UserController::class, 'stopImpersonating'])->name('impersonate.stop');

            Route::get('/mentionable', [UserController::class, 'mentionable'])->name('mentionable');

            Route::get('/export', [UserController::class, 'export'])->name('export');
            Route::post('/import', [UserController::class, 'import'])->name('import');
            Route::post('/import/preview', [UserController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [UserController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::get('/create', [UserController::class, 'create'])->name('create');
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::get('/{user}', [UserController::class, 'show'])->name('show');
            Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{user}', [UserController::class, 'update'])->name('update');
            Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('contacts')->name('contacts.')->group(function () {
            Route::get('/contactable-options', [ContactController::class, 'contactableOptions'])->name('contactable-options');

            Route::post('/bulk/delete', [ContactController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ContactController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ContactController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [ContactController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [ContactController::class, 'export'])->name('export');
            Route::post('/import', [ContactController::class, 'import'])->name('import');
            Route::post('/import/preview', [ContactController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [ContactController::class, 'importCommit'])->name('import.commit');

            Route::get('/duplicates', [ContactController::class, 'duplicates'])->name('duplicates');
            Route::post('/{contact}/merge/{duplicate}', [ContactController::class, 'merge'])->name('merge');

            Route::get('/', [ContactController::class, 'index'])->name('index');
            Route::get('/create', [ContactController::class, 'create'])->name('create');
            Route::post('/', [ContactController::class, 'store'])->name('store');
            Route::get('/{contact}', [ContactController::class, 'show'])->name('show');
            Route::get('/{contact}/edit', [ContactController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{contact}', [ContactController::class, 'update'])->name('update');
            Route::delete('/{contact}', [ContactController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('task-statuses')->name('task-statuses.')->group(function () {
            Route::post('/bulk/delete', [TaskStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TaskStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TaskStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TaskStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [TaskStatusController::class, 'export'])->name('export');
            Route::post('/import', [TaskStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [TaskStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [TaskStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [TaskStatusController::class, 'index'])->name('index');
            Route::get('/create', [TaskStatusController::class, 'create'])->name('create');
            Route::post('/', [TaskStatusController::class, 'store'])->name('store');
            Route::get('/{task_status}', [TaskStatusController::class, 'show'])->name('show');
            Route::get('/{task_status}/edit', [TaskStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{task_status}', [TaskStatusController::class, 'update'])->name('update');
            Route::delete('/{task_status}', [TaskStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('tasks')->name('tasks.')->group(function () {
            Route::post('/bulk/delete', [TaskController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TaskController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TaskController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TaskController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [TaskController::class, 'export'])->name('export');
            Route::post('/import', [TaskController::class, 'import'])->name('import');
            Route::post('/import/preview', [TaskController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [TaskController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [TaskController::class, 'index'])->name('index');
            Route::get('/create', [TaskController::class, 'create'])->name('create');
            Route::post('/', [TaskController::class, 'store'])->name('store');
            Route::get('/{task}', [TaskController::class, 'show'])->name('show');
            Route::get('/{task}/edit', [TaskController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{task}', [TaskController::class, 'update'])->name('update');
            Route::delete('/{task}', [TaskController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('order-statuses')->name('order-statuses.')->group(function () {
            Route::post('/bulk/delete', [OrderStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [OrderStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [OrderStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [OrderStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [OrderStatusController::class, 'export'])->name('export');
            Route::post('/import', [OrderStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [OrderStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [OrderStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [OrderStatusController::class, 'index'])->name('index');
            Route::get('/create', [OrderStatusController::class, 'create'])->name('create');
            Route::post('/', [OrderStatusController::class, 'store'])->name('store');
            Route::get('/{order_status}', [OrderStatusController::class, 'show'])->name('show');
            Route::get('/{order_status}/edit', [OrderStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{order_status}', [OrderStatusController::class, 'update'])->name('update');
            Route::delete('/{order_status}', [OrderStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('orders')->name('orders.')->group(function () {
            Route::get('/orderable-options', [OrderController::class, 'orderableOptions'])->name('orderable-options');

            Route::post('/bulk/delete', [OrderController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [OrderController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [OrderController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [OrderController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [OrderController::class, 'export'])->name('export');
            Route::post('/import', [OrderController::class, 'import'])->name('import');
            Route::post('/import/preview', [OrderController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [OrderController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [OrderController::class, 'index'])->name('index');
            Route::get('/create', [OrderController::class, 'create'])->name('create');
            Route::post('/', [OrderController::class, 'store'])->name('store');
            Route::get('/{order}', [OrderController::class, 'show'])->name('show');
            Route::get('/{order}/edit', [OrderController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{order}', [OrderController::class, 'update'])->name('update');
            Route::delete('/{order}', [OrderController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('industries')->name('industries.')->group(function () {
            Route::post('/bulk/delete', [IndustryController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [IndustryController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [IndustryController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [IndustryController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [IndustryController::class, 'export'])->name('export');
            Route::post('/import', [IndustryController::class, 'import'])->name('import');
            Route::post('/import/preview', [IndustryController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [IndustryController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [IndustryController::class, 'index'])->name('index');
            Route::get('/create', [IndustryController::class, 'create'])->name('create');
            Route::post('/', [IndustryController::class, 'store'])->name('store');
            Route::get('/{industry}', [IndustryController::class, 'show'])->name('show');
            Route::get('/{industry}/edit', [IndustryController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{industry}', [IndustryController::class, 'update'])->name('update');
            Route::delete('/{industry}', [IndustryController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('companies')->name('companies.')->group(function () {
            Route::post('/bulk/delete', [CompanyController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CompanyController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CompanyController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CompanyController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [CompanyController::class, 'export'])->name('export');
            Route::post('/import', [CompanyController::class, 'import'])->name('import');
            Route::post('/import/preview', [CompanyController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [CompanyController::class, 'importCommit'])->name('import.commit');

            Route::get('/duplicates', [CompanyController::class, 'duplicates'])->name('duplicates');
            Route::post('/{company}/merge/{duplicate}', [CompanyController::class, 'merge'])->name('merge');

            Route::get('/', [CompanyController::class, 'index'])->name('index');
            Route::get('/create', [CompanyController::class, 'create'])->name('create');
            Route::post('/', [CompanyController::class, 'store'])->name('store');
            Route::get('/{company}', [CompanyController::class, 'show'])->name('show');
            Route::get('/{company}/edit', [CompanyController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{company}', [CompanyController::class, 'update'])->name('update');
            Route::delete('/{company}', [CompanyController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('plans')->name('plans.')->group(function () {
            Route::post('/bulk/delete', [PlanController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PlanController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PlanController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PlanController::class, 'forceDelete'])->name('force-delete');

            Route::get('/', [PlanController::class, 'index'])->name('index');
            Route::get('/create', [PlanController::class, 'create'])->name('create');
            Route::post('/', [PlanController::class, 'store'])->name('store');
            Route::get('/{plan}', [PlanController::class, 'show'])->name('show');
            Route::get('/{plan}/edit', [PlanController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{plan}', [PlanController::class, 'update'])->name('update');
            Route::delete('/{plan}', [PlanController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('addresses')->name('addresses.')->group(function () {
            Route::get('/addressable-options', [AddressController::class, 'addressableOptions'])->name('addressable-options');

            Route::post('/bulk/delete', [AddressController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [AddressController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [AddressController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [AddressController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [AddressController::class, 'export'])->name('export');
            Route::post('/import', [AddressController::class, 'import'])->name('import');
            Route::post('/import/preview', [AddressController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [AddressController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [AddressController::class, 'index'])->name('index');
            Route::get('/create', [AddressController::class, 'create'])->name('create');
            Route::post('/', [AddressController::class, 'store'])->name('store');
            Route::get('/{address}', [AddressController::class, 'show'])->name('show');
            Route::get('/{address}/edit', [AddressController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{address}', [AddressController::class, 'update'])->name('update');
            Route::delete('/{address}', [AddressController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('api-tokens')->name('api-tokens.')->middleware('not.impersonating')->group(function () {
            Route::get('/', [ApiTokenController::class, 'index'])->name('index');
            Route::post('/', [ApiTokenController::class, 'store'])->name('store');
            Route::match(['put', 'patch'], '/{apiToken}', [ApiTokenController::class, 'update'])->name('update');
            Route::delete('/{apiToken}', [ApiTokenController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('categories')->name('categories.')->group(function () {
            Route::post('/bulk/delete', [CategoryController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CategoryController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CategoryController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CategoryController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [CategoryController::class, 'export'])->name('export');
            Route::post('/import', [CategoryController::class, 'import'])->name('import');
            Route::post('/import/preview', [CategoryController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [CategoryController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [CategoryController::class, 'index'])->name('index');
            Route::get('/create', [CategoryController::class, 'create'])->name('create');
            Route::post('/', [CategoryController::class, 'store'])->name('store');
            Route::get('/{category}', [CategoryController::class, 'show'])->name('show');
            Route::get('/{category}/edit', [CategoryController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{category}', [CategoryController::class, 'update'])->name('update');
            Route::delete('/{category}', [CategoryController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('posts')->name('posts.')->group(function () {
            Route::post('/{post}/publish', [PostController::class, 'publish'])->name('publish');
            Route::post('/{post}/unpublish', [PostController::class, 'unpublish'])->name('unpublish');
            Route::post('/bulk/delete', [PostController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PostController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PostController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PostController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [PostController::class, 'export'])->name('export');
            Route::post('/import', [PostController::class, 'import'])->name('import');
            Route::post('/import/preview', [PostController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [PostController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [PostController::class, 'index'])->name('index');
            Route::get('/create', [PostController::class, 'create'])->name('create');
            Route::post('/', [PostController::class, 'store'])->name('store');
            Route::get('/{post}', [PostController::class, 'show'])->name('show');
            Route::get('/{post}/edit', [PostController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{post}', [PostController::class, 'update'])->name('update');
            Route::delete('/{post}', [PostController::class, 'destroy'])->name('destroy');

            Route::post('/{post}/like', [PostController::class, 'like'])->name('like');
            Route::delete('/{post}/like', [PostController::class, 'unlike'])->name('unlike');
        });

        Route::prefix('invoice-statuses')->name('invoice-statuses.')->group(function () {
            Route::post('/bulk/delete', [InvoiceStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [InvoiceStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [InvoiceStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [InvoiceStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [InvoiceStatusController::class, 'export'])->name('export');
            Route::post('/import', [InvoiceStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [InvoiceStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [InvoiceStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [InvoiceStatusController::class, 'index'])->name('index');
            Route::get('/create', [InvoiceStatusController::class, 'create'])->name('create');
            Route::post('/', [InvoiceStatusController::class, 'store'])->name('store');
            Route::get('/{invoice_status}', [InvoiceStatusController::class, 'show'])->name('show');
            Route::get('/{invoice_status}/edit', [InvoiceStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{invoice_status}', [InvoiceStatusController::class, 'update'])->name('update');
            Route::delete('/{invoice_status}', [InvoiceStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('tags')->name('tags.')->group(function () {
            Route::post('/bulk/delete', [TagController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TagController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TagController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TagController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [TagController::class, 'export'])->name('export');
            Route::post('/import', [TagController::class, 'import'])->name('import');
            Route::post('/import/preview', [TagController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [TagController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [TagController::class, 'index'])->name('index');
            Route::get('/create', [TagController::class, 'create'])->name('create');
            Route::post('/', [TagController::class, 'store'])->name('store');
            Route::get('/{tag}', [TagController::class, 'show'])->name('show');
            Route::get('/{tag}/edit', [TagController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{tag}', [TagController::class, 'update'])->name('update');
            Route::delete('/{tag}', [TagController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('registration-interests')->name('registration-interests.')->group(function () {
            Route::post('/bulk/delete', [RegistrationInterestController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [RegistrationInterestController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [RegistrationInterestController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [RegistrationInterestController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [RegistrationInterestController::class, 'export'])->name('export');

            Route::get('/', [RegistrationInterestController::class, 'index'])->name('index');
            Route::get('/{registration_interest}', [RegistrationInterestController::class, 'show'])->name('show');
            Route::delete('/{registration_interest}', [RegistrationInterestController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('reports')->name('reports.')->group(function () {
            Route::post('/bulk/delete', [ReportController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ReportController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ReportController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [ReportController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [ReportController::class, 'export'])->name('export');
            Route::post('/import', [ReportController::class, 'import'])->name('import');
            Route::post('/import/preview', [ReportController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [ReportController::class, 'importCommit'])->name('import.commit');
            Route::post('/{report}/run', [ReportController::class, 'run'])->name('run');

            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('/create', [ReportController::class, 'create'])->name('create');
            Route::post('/', [ReportController::class, 'store'])->name('store');
            Route::get('/{report}', [ReportController::class, 'show'])->name('show');
            Route::get('/{report}/edit', [ReportController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{report}', [ReportController::class, 'update'])->name('update');
            Route::delete('/{report}', [ReportController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('invoices')->name('invoices.')->group(function () {
            Route::post('/bulk/delete', [InvoiceController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [InvoiceController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [InvoiceController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [InvoiceController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [InvoiceController::class, 'export'])->name('export');
            Route::post('/import', [InvoiceController::class, 'import'])->name('import');
            Route::post('/import/preview', [InvoiceController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [InvoiceController::class, 'importCommit'])->name('import.commit');

            Route::post('/{invoice}/send', [InvoiceController::class, 'send'])->name('send');
            Route::post('/{invoice}/mark-as-paid', [InvoiceController::class, 'markAsPaid'])->name('mark-as-paid');
            Route::post('/{invoice}/mark-as-unpaid', [InvoiceController::class, 'markAsUnpaid'])->name('mark-as-unpaid');
            Route::get('/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])->name('pdf');

            Route::get('/', [InvoiceController::class, 'index'])->name('index');
            Route::get('/create', [InvoiceController::class, 'create'])->name('create');
            Route::post('/', [InvoiceController::class, 'store'])->name('store');
            Route::get('/{invoice}', [InvoiceController::class, 'show'])->name('show');
            Route::get('/{invoice}/edit', [InvoiceController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{invoice}', [InvoiceController::class, 'update'])->name('update');
            Route::delete('/{invoice}', [InvoiceController::class, 'destroy'])->name('destroy');

            Route::prefix('/{invoice}/items')->name('items.')->scopeBindings()->group(function () {
                Route::post('/bulk/delete', [InvoiceItemController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [InvoiceItemController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [InvoiceItemController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force', [InvoiceItemController::class, 'forceDelete'])->name('force-delete');

                Route::get('/export', [InvoiceItemController::class, 'export'])->name('export');
                Route::post('/import', [InvoiceItemController::class, 'import'])->name('import');
                Route::post('/import/preview', [InvoiceItemController::class, 'importPreview'])->name('import.preview');
                Route::post('/import/commit', [InvoiceItemController::class, 'importCommit'])->name('import.commit');

                Route::get('/', [InvoiceItemController::class, 'index'])->name('index');
                Route::get('/create', [InvoiceItemController::class, 'create'])->name('create');
                Route::post('/', [InvoiceItemController::class, 'store'])->name('store');
                Route::get('/{invoiceItem}', [InvoiceItemController::class, 'show'])->name('show');
                Route::get('/{invoiceItem}/edit', [InvoiceItemController::class, 'edit'])->name('edit');
                Route::match(['put', 'patch'], '/{invoiceItem}', [InvoiceItemController::class, 'update'])->name('update');
                Route::delete('/{invoiceItem}', [InvoiceItemController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('pipeline-statuses')->name('pipeline-statuses.')->group(function () {
            Route::post('/bulk/delete', [PipelineStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PipelineStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PipelineStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PipelineStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [PipelineStatusController::class, 'export'])->name('export');
            Route::post('/import', [PipelineStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [PipelineStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [PipelineStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [PipelineStatusController::class, 'index'])->name('index');
            Route::get('/create', [PipelineStatusController::class, 'create'])->name('create');
            Route::post('/', [PipelineStatusController::class, 'store'])->name('store');
            Route::get('/{pipeline_status}', [PipelineStatusController::class, 'show'])->name('show');
            Route::get('/{pipeline_status}/edit', [PipelineStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{pipeline_status}', [PipelineStatusController::class, 'update'])->name('update');
            Route::delete('/{pipeline_status}', [PipelineStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('pipelines')->name('pipelines.')->group(function () {
            Route::post('/bulk/delete', [PipelineController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PipelineController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PipelineController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PipelineController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [PipelineController::class, 'export'])->name('export');
            Route::post('/import', [PipelineController::class, 'import'])->name('import');
            Route::post('/import/preview', [PipelineController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [PipelineController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [PipelineController::class, 'index'])->name('index');
            Route::get('/create', [PipelineController::class, 'create'])->name('create');
            Route::post('/', [PipelineController::class, 'store'])->name('store');
            Route::get('/{pipeline}', [PipelineController::class, 'show'])->name('show');
            Route::get('/{pipeline}/edit', [PipelineController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{pipeline}', [PipelineController::class, 'update'])->name('update');
            Route::delete('/{pipeline}', [PipelineController::class, 'destroy'])->name('destroy');

            Route::prefix('/{pipeline}/stages')->name('stages.')->scopeBindings()->group(function () {
                Route::post('/bulk/delete', [PipelineStageController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [PipelineStageController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [PipelineStageController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force', [PipelineStageController::class, 'forceDelete'])->name('force-delete');

                Route::get('/export', [PipelineStageController::class, 'export'])->name('export');
                Route::post('/import', [PipelineStageController::class, 'import'])->name('import');
                Route::post('/import/preview', [PipelineStageController::class, 'importPreview'])->name('import.preview');
                Route::post('/import/commit', [PipelineStageController::class, 'importCommit'])->name('import.commit');

                Route::get('/', [PipelineStageController::class, 'index'])->name('index');
                Route::get('/create', [PipelineStageController::class, 'create'])->name('create');
                Route::post('/', [PipelineStageController::class, 'store'])->name('store');
                Route::get('/{stage}', [PipelineStageController::class, 'show'])->name('show');
                Route::get('/{stage}/edit', [PipelineStageController::class, 'edit'])->name('edit');
                Route::match(['put', 'patch'], '/{stage}', [PipelineStageController::class, 'update'])->name('update');
                Route::delete('/{stage}', [PipelineStageController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('deal-statuses')->name('deal-statuses.')->group(function () {
            Route::post('/bulk/delete', [DealStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [DealStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [DealStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [DealStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [DealStatusController::class, 'export'])->name('export');
            Route::post('/import', [DealStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [DealStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [DealStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [DealStatusController::class, 'index'])->name('index');
            Route::get('/create', [DealStatusController::class, 'create'])->name('create');
            Route::post('/', [DealStatusController::class, 'store'])->name('store');
            Route::get('/{deal_status}', [DealStatusController::class, 'show'])->name('show');
            Route::get('/{deal_status}/edit', [DealStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{deal_status}', [DealStatusController::class, 'update'])->name('update');
            Route::delete('/{deal_status}', [DealStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('deals')->name('deals.')->group(function () {
            Route::get('/board', [DealController::class, 'board'])->name('board');

            Route::post('/bulk/delete', [DealController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [DealController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [DealController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [DealController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [DealController::class, 'export'])->name('export');
            Route::post('/import', [DealController::class, 'import'])->name('import');
            Route::post('/import/preview', [DealController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [DealController::class, 'importCommit'])->name('import.commit');

            Route::patch('/{deal}/stage', [DealController::class, 'updateStage'])->name('update-stage');

            Route::get('/', [DealController::class, 'index'])->name('index');
            Route::get('/create', [DealController::class, 'create'])->name('create');
            Route::post('/', [DealController::class, 'store'])->name('store');
            Route::get('/{deal}', [DealController::class, 'show'])->name('show');
            Route::get('/{deal}/edit', [DealController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{deal}', [DealController::class, 'update'])->name('update');
            Route::delete('/{deal}', [DealController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('ticket-statuses')->name('ticket-statuses.')->group(function () {
            Route::post('/bulk/delete', [TicketStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TicketStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TicketStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TicketStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [TicketStatusController::class, 'export'])->name('export');
            Route::post('/import', [TicketStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [TicketStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [TicketStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [TicketStatusController::class, 'index'])->name('index');
            Route::get('/create', [TicketStatusController::class, 'create'])->name('create');
            Route::post('/', [TicketStatusController::class, 'store'])->name('store');
            Route::get('/{ticket_status}', [TicketStatusController::class, 'show'])->name('show');
            Route::get('/{ticket_status}/edit', [TicketStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{ticket_status}', [TicketStatusController::class, 'update'])->name('update');
            Route::delete('/{ticket_status}', [TicketStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('ticket-priorities')->name('ticket-priorities.')->group(function () {
            Route::post('/bulk/delete', [TicketPriorityController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TicketPriorityController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TicketPriorityController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TicketPriorityController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [TicketPriorityController::class, 'export'])->name('export');
            Route::post('/import', [TicketPriorityController::class, 'import'])->name('import');
            Route::post('/import/preview', [TicketPriorityController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [TicketPriorityController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [TicketPriorityController::class, 'index'])->name('index');
            Route::get('/create', [TicketPriorityController::class, 'create'])->name('create');
            Route::post('/', [TicketPriorityController::class, 'store'])->name('store');
            Route::get('/{ticket_priority}', [TicketPriorityController::class, 'show'])->name('show');
            Route::get('/{ticket_priority}/edit', [TicketPriorityController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{ticket_priority}', [TicketPriorityController::class, 'update'])->name('update');
            Route::delete('/{ticket_priority}', [TicketPriorityController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('comments')->name('comments.')->group(function () {
            Route::get('/commentable-options', [CommentController::class, 'commentableOptions'])->name('commentable-options');

            Route::post('/bulk/delete', [CommentController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CommentController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CommentController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CommentController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [CommentController::class, 'export'])->name('export');
            Route::post('/import', [CommentController::class, 'import'])->name('import');
            Route::post('/import/preview', [CommentController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [CommentController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [CommentController::class, 'index'])->name('index');
            Route::post('/', [CommentController::class, 'store'])->name('store');
            Route::get('/{comment}', [CommentController::class, 'show'])->name('show');
            Route::match(['put', 'patch'], '/{comment}', [CommentController::class, 'update'])->name('update');
            Route::delete('/{comment}', [CommentController::class, 'destroy'])->name('destroy');

            Route::post('/{comment}/like', [CommentController::class, 'like'])->name('like');
            Route::delete('/{comment}/like', [CommentController::class, 'unlike'])->name('unlike');
        });

        Route::prefix('labels')->name('labels.')->group(function () {
            Route::post('/bulk/delete', [LabelController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [LabelController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [LabelController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [LabelController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [LabelController::class, 'export'])->name('export');
            Route::post('/import', [LabelController::class, 'import'])->name('import');
            Route::post('/import/preview', [LabelController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [LabelController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [LabelController::class, 'index'])->name('index');
            Route::get('/create', [LabelController::class, 'create'])->name('create');
            Route::post('/', [LabelController::class, 'store'])->name('store');
            Route::get('/{label}', [LabelController::class, 'show'])->name('show');
            Route::get('/{label}/edit', [LabelController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{label}', [LabelController::class, 'update'])->name('update');
            Route::delete('/{label}', [LabelController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('tickets')->name('tickets.')->group(function () {
            Route::post('/{ticket}/articles', [TicketController::class, 'linkArticle'])->name('articles.link');
            Route::delete('/{ticket}/articles/{post}', [TicketController::class, 'unlinkArticle'])->name('articles.unlink');
            Route::post('/bulk/delete', [TicketController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TicketController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TicketController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TicketController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [TicketController::class, 'export'])->name('export');
            Route::post('/import', [TicketController::class, 'import'])->name('import');
            Route::post('/import/preview', [TicketController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [TicketController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [TicketController::class, 'index'])->name('index');
            Route::get('/create', [TicketController::class, 'create'])->name('create');
            Route::post('/', [TicketController::class, 'store'])->name('store');
            Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
            Route::get('/{ticket}/edit', [TicketController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{ticket}', [TicketController::class, 'update'])->name('update');
            Route::post('/{ticket}/resolve', [TicketController::class, 'resolve'])->name('resolve');
            Route::post('/{ticket}/unresolve', [TicketController::class, 'unresolve'])->name('unresolve');
            Route::delete('/{ticket}', [TicketController::class, 'destroy'])->name('destroy');
            Route::get('/{ticket}/article-suggestions', [TicketController::class, 'suggestArticles'])->name('articles.suggest');
        });

        Route::prefix('activities')->name('activities.')->group(function () {
            Route::post('/bulk/delete', [ActivityController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ActivityController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ActivityController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [ActivityController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [ActivityController::class, 'export'])->name('export');

            Route::get('/', [ActivityController::class, 'index'])->name('index');
            Route::post('/', [ActivityController::class, 'store'])->name('store');
            Route::match(['put', 'patch'], '/{activity}', [ActivityController::class, 'update'])->name('update');
            Route::delete('/{activity}', [ActivityController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('interaction-logs')->name('interaction-logs.')->group(function () {
            Route::delete('/{id}/force', [InteractionLogController::class, 'forceDelete'])->name('force-delete');
            Route::post('/', [InteractionLogController::class, 'store'])->name('store');
            Route::match(['put', 'patch'], '/{interaction_log}', [InteractionLogController::class, 'update'])->name('update');
            Route::delete('/{interaction_log}', [InteractionLogController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('system')->name('system.')->middleware('not.impersonating')->group(function () {
            Route::get('/', [SystemController::class, 'index'])
                ->middleware('can:view system info')
                ->name('index');

            Route::post('/cache/clear', [SystemController::class, 'clearCache'])
                ->middleware('can:clear cache')
                ->name('cache.clear');

            Route::post('/maintenance/enable', [SystemController::class, 'enableMaintenance'])
                ->middleware('can:run maintenance')
                ->name('maintenance.enable');

            Route::post('/maintenance/disable', [SystemController::class, 'disableMaintenance'])
                ->middleware('can:run maintenance')
                ->name('maintenance.disable');
        });

        Route::prefix('backups')->name('backups.')->middleware('not.impersonating')->group(function () {
            Route::get('/', [BackupController::class, 'index'])
                ->middleware('can:view backups')
                ->name('index');

            Route::post('/', [BackupController::class, 'store'])
                ->middleware('can:create backups')
                ->name('store');

            Route::post('/upload', [BackupController::class, 'upload'])
                ->middleware(['can:import backups', 'password.confirm', 'throttle:5,1'])
                ->name('upload');

            Route::get('/{filename}/download', [BackupController::class, 'download'])
                ->where('filename', '[A-Za-z0-9_\-\.]+\.zip')
                ->middleware('can:export backups')
                ->name('download');

            Route::post('/{filename}/restore', [BackupController::class, 'restore'])
                ->where('filename', '[A-Za-z0-9_\-\.]+\.zip')
                ->middleware(['can:restore backups', 'password.confirm', 'throttle:3,1'])
                ->name('restore');

            Route::delete('/{filename}', [BackupController::class, 'destroy'])
                ->where('filename', '[A-Za-z0-9_\-\.]+\.zip')
                ->middleware(['can:delete backups', 'password.confirm', 'throttle:5,1'])
                ->name('destroy');
        });

        Route::get('/search', [SearchController::class, 'index'])
            ->middleware('throttle:30,1')
            ->name('search');

        Route::prefix('calendar')->name('calendar.')->group(function () {
            Route::get('/', [CalendarController::class, 'index'])->name('index');
            Route::get('/events', [CalendarController::class, 'events'])->name('events');
        });

        Route::prefix('attachments')->name('attachments.')->group(function () {
            Route::post('/', [AttachmentController::class, 'store'])->name('store');
            Route::get('/{attachment}/download', [AttachmentController::class, 'download'])->name('download');
            Route::delete('/{attachment}', [AttachmentController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('permissions')->name('permissions.')->middleware('not.impersonating')->group(function () {
            Route::get('/matrix', [PermissionMatrixController::class, 'index'])->name('matrix.index');
            Route::patch('/matrix', [PermissionMatrixController::class, 'update'])->name('matrix.update');

            Route::post('/bulk/delete', [PermissionController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PermissionController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PermissionController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PermissionController::class, 'forceDelete'])->name('force-delete');

            Route::get('/', [PermissionController::class, 'index'])->name('index');
            Route::get('/create', [PermissionController::class, 'create'])->name('create');
            Route::post('/', [PermissionController::class, 'store'])->name('store');
            Route::get('/{id}', [PermissionController::class, 'show'])->name('show');
            Route::get('/{id}/edit', [PermissionController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{permission}', [PermissionController::class, 'update'])->name('update');
            Route::patch('/{permission}/assign-roles', [PermissionController::class, 'assignRoles'])->name('assign-roles');
            Route::delete('/{permission}', [PermissionController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('activity-logs')->name('activity-logs.')->group(function () {
            Route::post('/bulk/delete', [ActivityLogController::class, 'bulkDelete'])->name('bulk.delete');
            Route::get('/export', [ActivityLogController::class, 'export'])->name('export');
            Route::get('/', [ActivityLogController::class, 'index'])->name('index');
            Route::delete('/{log}', [ActivityLogController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('audit-trail')->name('audit-trail.')->group(function () {
            Route::get('/export', [LogExportController::class, 'export'])
                ->middleware('throttle:audit-export')
                ->name('export');
            Route::get('/', [LogController::class, 'index'])->name('index');
            Route::get('/{log}', [LogController::class, 'show'])->whereNumber('log')->name('show');
        });

        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [SettingController::class, 'index'])->name('index');
            Route::get('/general', [SettingController::class, 'general'])->name('general');
            Route::put('/general', [SettingController::class, 'updateGeneral'])->name('general.update');

            Route::get('/system', [SettingController::class, 'system'])->name('system');
            Route::put('/system', [SettingController::class, 'updateSystem'])->name('system.update');

            Route::get('/security-policy', [SettingController::class, 'securityPolicy'])->name('security-policy');
            Route::put('/security', [SettingController::class, 'updateSecurity'])->name('security.update');
        });

        Route::prefix('courses')->name('courses.')->group(function () {
            Route::get('/export', [CourseController::class, 'export'])->name('export');
            Route::post('/import', [CourseController::class, 'import'])->name('import');
            Route::post('/import/preview', [CourseController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [CourseController::class, 'importCommit'])->name('import.commit');
            Route::post('/bulk/delete', [CourseController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CourseController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CourseController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CourseController::class, 'forceDelete'])->name('force-delete');

            Route::get('/', [CourseController::class, 'index'])->name('index');
            Route::get('/create', [CourseController::class, 'create'])->name('create');
            Route::post('/', [CourseController::class, 'store'])->name('store');
            Route::get('/{course}', [CourseController::class, 'show'])->name('show');
            Route::get('/{course}/edit', [CourseController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{course}', [CourseController::class, 'update'])->name('update');
            Route::delete('/{course}', [CourseController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('lessons')->name('lessons.')->group(function () {
            Route::get('/export', [LessonController::class, 'export'])->name('export');
            Route::post('/bulk/delete', [LessonController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [LessonController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/reorder', [LessonController::class, 'reorder'])->name('reorder');
            Route::post('/{id}/restore', [LessonController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [LessonController::class, 'forceDelete'])->name('force-delete');

            Route::get('/', [LessonController::class, 'index'])->name('index');
            Route::get('/create', [LessonController::class, 'create'])->name('create');
            Route::post('/', [LessonController::class, 'store'])->name('store');
            Route::get('/{lesson}', [LessonController::class, 'show'])->name('show');
            Route::get('/{lesson}/edit', [LessonController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{lesson}', [LessonController::class, 'update'])->name('update');
            Route::delete('/{lesson}', [LessonController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('quizzes')->name('quizzes.')->group(function () {
            Route::get('/export', [QuizController::class, 'export'])->name('export');
            Route::post('/import', [QuizController::class, 'import'])->name('import');
            Route::post('/import/preview', [QuizController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [QuizController::class, 'importCommit'])->name('import.commit');
            Route::post('/bulk/delete', [QuizController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [QuizController::class, 'bulkRestore'])->name('bulk.restore');
            Route::get('/course-lessons', [QuizController::class, 'courseLessons'])->name('course-lessons');
            Route::post('/{id}/restore', [QuizController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [QuizController::class, 'forceDelete'])->name('force-delete');

            Route::get('/', [QuizController::class, 'index'])->name('index');
            Route::get('/create', [QuizController::class, 'create'])->name('create');
            Route::post('/', [QuizController::class, 'store'])->name('store');
            Route::get('/{quiz}', [QuizController::class, 'show'])->name('show');
            Route::get('/{quiz}/edit', [QuizController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{quiz}', [QuizController::class, 'update'])->name('update');
            Route::delete('/{quiz}', [QuizController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('questions')->name('questions.')->group(function () {
            Route::post('/bulk/delete', [QuestionController::class, 'bulkDelete'])->middleware('throttle:30,1')->name('bulk.delete');
            Route::post('/bulk/restore', [QuestionController::class, 'bulkRestore'])->middleware('throttle:30,1')->name('bulk.restore');
            Route::post('/{id}/restore', [QuestionController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [QuestionController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [QuestionController::class, 'export'])->name('export');
            Route::post('/import', [QuestionController::class, 'import'])->name('import');
            Route::post('/import/preview', [QuestionController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [QuestionController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [QuestionController::class, 'index'])->name('index');
            Route::get('/create', [QuestionController::class, 'create'])->name('create');
            Route::post('/', [QuestionController::class, 'store'])->name('store');
            Route::get('/{question}', [QuestionController::class, 'show'])->withTrashed()->name('show');
            Route::get('/{question}/edit', [QuestionController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{question}', [QuestionController::class, 'update'])->name('update');
            Route::delete('/{question}', [QuestionController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('answers')->name('answers.')->group(function () {
            Route::post('/bulk/delete', [AnswerController::class, 'bulkDelete'])->middleware('throttle:30,1')->name('bulk.delete');
            Route::post('/bulk/restore', [AnswerController::class, 'bulkRestore'])->middleware('throttle:30,1')->name('bulk.restore');
            Route::post('/{id}/restore', [AnswerController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [AnswerController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [AnswerController::class, 'export'])->middleware('throttle:10,1')->name('export');
            Route::post('/import', [AnswerController::class, 'import'])->middleware('throttle:10,1')->name('import');
            Route::post('/import/preview', [AnswerController::class, 'importPreview'])->middleware('throttle:10,1')->name('import.preview');
            Route::post('/import/commit', [AnswerController::class, 'importCommit'])->middleware('throttle:10,1')->name('import.commit');

            Route::get('/', [AnswerController::class, 'index'])->name('index');
            Route::get('/create', [AnswerController::class, 'create'])->name('create');
            Route::post('/', [AnswerController::class, 'store'])->name('store');
            Route::get('/{answer}', [AnswerController::class, 'show'])->name('show');
            Route::get('/{answer}/edit', [AnswerController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{answer}', [AnswerController::class, 'update'])->name('update');
            Route::delete('/{answer}', [AnswerController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('products')->name('products.')->group(function () {
            Route::post('/bulk/delete', [ProductController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ProductController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ProductController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [ProductController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [ProductController::class, 'import'])->name('import');
            Route::post('/import/preview', [ProductController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ProductController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ProductController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::get('/create', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::get('/{product}', [ProductController::class, 'show'])->name('show');
            Route::get('/{product}/edit', [ProductController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{product}', [ProductController::class, 'update'])->name('update');
            Route::delete('/{product}', [ProductController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('quote-statuses')->name('quote-statuses.')->group(function () {
            Route::post('/bulk/delete', [QuoteStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [QuoteStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [QuoteStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [QuoteStatusController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [QuoteStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [QuoteStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [QuoteStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [QuoteStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [QuoteStatusController::class, 'index'])->name('index');
            Route::get('/create', [QuoteStatusController::class, 'create'])->name('create');
            Route::post('/', [QuoteStatusController::class, 'store'])->name('store');
            Route::get('/{quoteStatus}', [QuoteStatusController::class, 'show'])->name('show');
            Route::get('/{quoteStatus}/edit', [QuoteStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{quoteStatus}', [QuoteStatusController::class, 'update'])->name('update');
            Route::delete('/{quoteStatus}', [QuoteStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('purchase-order-statuses')->name('purchase-order-statuses.')->group(function () {
            Route::post('/bulk/delete', [PurchaseOrderStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PurchaseOrderStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PurchaseOrderStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PurchaseOrderStatusController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [PurchaseOrderStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [PurchaseOrderStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [PurchaseOrderStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [PurchaseOrderStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [PurchaseOrderStatusController::class, 'index'])->name('index');
            Route::get('/create', [PurchaseOrderStatusController::class, 'create'])->name('create');
            Route::post('/', [PurchaseOrderStatusController::class, 'store'])->name('store');
            Route::get('/{purchaseOrderStatus}', [PurchaseOrderStatusController::class, 'show'])->name('show');
            Route::get('/{purchaseOrderStatus}/edit', [PurchaseOrderStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{purchaseOrderStatus}', [PurchaseOrderStatusController::class, 'update'])->name('update');
            Route::delete('/{purchaseOrderStatus}', [PurchaseOrderStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('suppliers')->name('suppliers.')->group(function () {
            Route::post('/bulk/delete', [SupplierController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [SupplierController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [SupplierController::class, 'restore'])->whereNumber('id')->name('restore');
            Route::delete('/{id}/force', [SupplierController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');

            Route::post('/import', [SupplierController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [SupplierController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [SupplierController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [SupplierController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [SupplierController::class, 'index'])->name('index');
            Route::get('/create', [SupplierController::class, 'create'])->name('create');
            Route::post('/', [SupplierController::class, 'store'])->name('store');
            Route::get('/{supplier}', [SupplierController::class, 'show'])->name('show');
            Route::get('/{supplier}/edit', [SupplierController::class, 'edit'])->name('edit');
            Route::put('/{supplier}', [SupplierController::class, 'update'])->name('update');
            Route::patch('/{supplier}', [SupplierController::class, 'update'])->name('patch');
            Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('quotes')->name('quotes.')->group(function () {
            Route::post('/bulk/delete', [QuoteController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [QuoteController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [QuoteController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [QuoteController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [QuoteController::class, 'import'])->name('import');
            Route::post('/import/preview', [QuoteController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [QuoteController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [QuoteController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');
            Route::get('/quotable-options/{type}', [QuoteController::class, 'quotableOptions'])
                ->middleware('throttle:60,1')
                ->name('quotable-options');

            Route::get('/', [QuoteController::class, 'index'])->name('index');
            Route::get('/create', [QuoteController::class, 'create'])->name('create');
            Route::post('/', [QuoteController::class, 'store'])->name('store');
            Route::get('/{quote}', [QuoteController::class, 'show'])->name('show');
            Route::get('/{quote}/edit', [QuoteController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{quote}', [QuoteController::class, 'update'])->name('update');
            Route::delete('/{quote}', [QuoteController::class, 'destroy'])->name('destroy');

            Route::post('/{quote}/send', [QuoteController::class, 'send'])
                ->middleware('throttle:20,1')
                ->name('send');
            Route::post('/{quote}/accept', [QuoteController::class, 'accept'])
                ->middleware('throttle:20,1')
                ->name('accept');
            Route::post('/{quote}/decline', [QuoteController::class, 'decline'])
                ->middleware('throttle:20,1')
                ->name('decline');
            Route::post('/{quote}/convert', [QuoteController::class, 'convert'])
                ->middleware('throttle:20,1')
                ->name('convert');

            Route::prefix('/{quote}/items')->name('items.')->scopeBindings()->group(function () {
                Route::post('/bulk/delete', [QuoteItemController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [QuoteItemController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [QuoteItemController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force', [QuoteItemController::class, 'forceDelete'])->name('force-delete');

                Route::post('/import', [QuoteItemController::class, 'import'])->name('import');
                Route::post('/import/preview', [QuoteItemController::class, 'importPreview'])
                    ->middleware('throttle:10,1')
                    ->name('import.preview');
                Route::post('/import/commit', [QuoteItemController::class, 'importCommit'])
                    ->middleware('throttle:10,1')
                    ->name('import.commit');
                Route::get('/export', [QuoteItemController::class, 'export'])
                    ->middleware('throttle:10,1')
                    ->name('export');

                Route::get('/', [QuoteItemController::class, 'index'])->name('index');
                Route::get('/create', [QuoteItemController::class, 'create'])->name('create');
                Route::post('/', [QuoteItemController::class, 'store'])
                    ->middleware('throttle:60,1')
                    ->name('store');
                Route::get('/{quoteItem}', [QuoteItemController::class, 'show'])->name('show');
                Route::get('/{quoteItem}/edit', [QuoteItemController::class, 'edit'])->name('edit');
                Route::match(['put', 'patch'], '/{quoteItem}', [QuoteItemController::class, 'update'])->name('update');
                Route::delete('/{quoteItem}', [QuoteItemController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('payment-statuses')->name('payment-statuses.')->group(function () {
            Route::post('/bulk/delete', [PaymentStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PaymentStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PaymentStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PaymentStatusController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [PaymentStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [PaymentStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [PaymentStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [PaymentStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [PaymentStatusController::class, 'index'])->name('index');
            Route::get('/create', [PaymentStatusController::class, 'create'])->name('create');
            Route::post('/', [PaymentStatusController::class, 'store'])->name('store');
            Route::get('/{paymentStatus}', [PaymentStatusController::class, 'show'])->name('show');
            Route::get('/{paymentStatus}/edit', [PaymentStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{paymentStatus}', [PaymentStatusController::class, 'update'])->name('update');
            Route::delete('/{paymentStatus}', [PaymentStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('payments')->name('payments.')->group(function () {
            Route::post('/bulk/delete', [PaymentController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PaymentController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PaymentController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PaymentController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [PaymentController::class, 'import'])->name('import');
            Route::post('/import/preview', [PaymentController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [PaymentController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [PaymentController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [PaymentController::class, 'index'])->name('index');
            Route::get('/create', [PaymentController::class, 'create'])->name('create');
            Route::post('/', [PaymentController::class, 'store'])
                ->middleware('throttle:30,1')
                ->name('store');
            Route::post('/{payment}/refund', [PaymentController::class, 'refund'])
                ->middleware('throttle:10,1')
                ->name('refund');
            Route::get('/{payment}', [PaymentController::class, 'show'])->name('show');
            Route::get('/{payment}/edit', [PaymentController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{payment}', [PaymentController::class, 'update'])->name('update');
            Route::delete('/{payment}', [PaymentController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('campaign-statuses')->name('campaign-statuses.')->group(function () {
            Route::post('/bulk/delete', [CampaignStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CampaignStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CampaignStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CampaignStatusController::class, 'forceDelete'])->name('force-delete');

            Route::get('/export', [CampaignStatusController::class, 'export'])->name('export');
            Route::post('/import', [CampaignStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [CampaignStatusController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [CampaignStatusController::class, 'importCommit'])->name('import.commit');

            Route::get('/', [CampaignStatusController::class, 'index'])->name('index');
            Route::get('/create', [CampaignStatusController::class, 'create'])->name('create');
            Route::post('/', [CampaignStatusController::class, 'store'])->name('store');
            Route::get('/{campaign_status}', [CampaignStatusController::class, 'show'])->name('show');
            Route::get('/{campaign_status}/edit', [CampaignStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{campaign_status}', [CampaignStatusController::class, 'update'])->name('update');
            Route::delete('/{campaign_status}', [CampaignStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('email-templates')->name('email-templates.')->group(function () {
            Route::post('/bulk/delete', [EmailTemplateController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [EmailTemplateController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [EmailTemplateController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [EmailTemplateController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [EmailTemplateController::class, 'import'])->name('import');
            Route::post('/import/preview', [EmailTemplateController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [EmailTemplateController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [EmailTemplateController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [EmailTemplateController::class, 'index'])->name('index');
            Route::get('/create', [EmailTemplateController::class, 'create'])->name('create');
            Route::post('/', [EmailTemplateController::class, 'store'])->name('store');
            Route::get('/{email_template}', [EmailTemplateController::class, 'show'])->name('show');
            Route::get('/{email_template}/edit', [EmailTemplateController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{email_template}', [EmailTemplateController::class, 'update'])->name('update');
            Route::delete('/{email_template}', [EmailTemplateController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('campaigns')->name('campaigns.')->group(function () {
            Route::post('/bulk/delete', [CampaignController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CampaignController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CampaignController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CampaignController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [CampaignController::class, 'import'])->name('import');
            Route::post('/import/preview', [CampaignController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [CampaignController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [CampaignController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [CampaignController::class, 'index'])->name('index');
            Route::get('/create', [CampaignController::class, 'create'])->name('create');
            Route::post('/', [CampaignController::class, 'store'])->name('store');
            Route::get('/{campaign}', [CampaignController::class, 'show'])->name('show');
            Route::get('/{campaign}/edit', [CampaignController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{campaign}', [CampaignController::class, 'update'])->name('update');
            Route::delete('/{campaign}', [CampaignController::class, 'destroy'])->name('destroy');

            Route::post('/{campaign}/schedule', [CampaignController::class, 'schedule'])
                ->middleware('throttle:20,1')
                ->name('schedule');
            Route::post('/{campaign}/pause', [CampaignController::class, 'pause'])
                ->middleware('throttle:20,1')
                ->name('pause');
            Route::post('/{campaign}/resume', [CampaignController::class, 'resume'])
                ->middleware('throttle:20,1')
                ->name('resume');
            Route::post('/{campaign}/cancel', [CampaignController::class, 'cancel'])
                ->middleware('throttle:20,1')
                ->name('cancel');

            Route::prefix('/{campaign}/campaign-recipients')->name('campaign-recipients.')->scopeBindings()->group(function () {
                Route::post('/bulk/delete', [CampaignRecipientController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [CampaignRecipientController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [CampaignRecipientController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force', [CampaignRecipientController::class, 'forceDelete'])->name('force-delete');

                Route::get('/export', [CampaignRecipientController::class, 'export'])
                    ->middleware('throttle:10,1')
                    ->name('export');

                Route::get('/', [CampaignRecipientController::class, 'index'])->name('index');
                Route::get('/{campaign_recipient}', [CampaignRecipientController::class, 'show'])->name('show');
                Route::delete('/{campaign_recipient}', [CampaignRecipientController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('campaign-segments')->name('campaign-segments.')->group(function () {
            Route::post('/bulk/delete', [CampaignSegmentController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [CampaignSegmentController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [CampaignSegmentController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [CampaignSegmentController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [CampaignSegmentController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [CampaignSegmentController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [CampaignSegmentController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [CampaignSegmentController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [CampaignSegmentController::class, 'index'])->name('index');
            Route::get('/create', [CampaignSegmentController::class, 'create'])->name('create');
            Route::post('/', [CampaignSegmentController::class, 'store'])->name('store');
            Route::get('/{campaign_segment}', [CampaignSegmentController::class, 'show'])->name('show');
            Route::get('/{campaign_segment}/edit', [CampaignSegmentController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{campaign_segment}', [CampaignSegmentController::class, 'update'])->name('update');
            Route::delete('/{campaign_segment}', [CampaignSegmentController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('email-suppressions')->name('email-suppressions.')->group(function () {
            Route::post('/bulk/delete', [EmailSuppressionController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [EmailSuppressionController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [EmailSuppressionController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [EmailSuppressionController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [EmailSuppressionController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [EmailSuppressionController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [EmailSuppressionController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [EmailSuppressionController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [EmailSuppressionController::class, 'index'])->name('index');
            Route::get('/create', [EmailSuppressionController::class, 'create'])->name('create');
            Route::post('/', [EmailSuppressionController::class, 'store'])->name('store');
            Route::get('/{email_suppression}', [EmailSuppressionController::class, 'show'])->name('show');
            Route::get('/{email_suppression}/edit', [EmailSuppressionController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{email_suppression}', [EmailSuppressionController::class, 'update'])->name('update');
            Route::delete('/{email_suppression}', [EmailSuppressionController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('project-statuses')->name('project-statuses.')->group(function () {
            Route::post('/bulk/delete', [ProjectStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ProjectStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ProjectStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [ProjectStatusController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [ProjectStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [ProjectStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ProjectStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ProjectStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [ProjectStatusController::class, 'index'])->name('index');
            Route::get('/create', [ProjectStatusController::class, 'create'])->name('create');
            Route::post('/', [ProjectStatusController::class, 'store'])->name('store');
            Route::get('/{project_status}', [ProjectStatusController::class, 'show'])->name('show');
            Route::get('/{project_status}/edit', [ProjectStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{project_status}', [ProjectStatusController::class, 'update'])->name('update');
            Route::delete('/{project_status}', [ProjectStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('projects')->name('projects.')->group(function () {
            Route::post('/bulk/delete', [ProjectController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ProjectController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ProjectController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [ProjectController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [ProjectController::class, 'import'])->name('import');
            Route::post('/import/preview', [ProjectController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ProjectController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ProjectController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [ProjectController::class, 'index'])->name('index');
            Route::get('/create', [ProjectController::class, 'create'])->name('create');
            Route::post('/', [ProjectController::class, 'store'])->name('store');
            Route::get('/{project}', [ProjectController::class, 'show'])->name('show');
            Route::get('/{project}/edit', [ProjectController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{project}', [ProjectController::class, 'update'])->name('update');
            Route::delete('/{project}', [ProjectController::class, 'destroy'])->name('destroy');

            Route::prefix('/{project}/milestones')->name('milestones.')->scopeBindings()->group(function () {
                Route::post('/bulk/delete', [MilestoneController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [MilestoneController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [MilestoneController::class, 'restore'])->name('restore');
                Route::delete('/{id}/force', [MilestoneController::class, 'forceDelete'])->name('force-delete');

                Route::post('/import', [MilestoneController::class, 'import'])->name('import');
                Route::post('/import/preview', [MilestoneController::class, 'importPreview'])
                    ->middleware('throttle:10,1')
                    ->name('import.preview');
                Route::post('/import/commit', [MilestoneController::class, 'importCommit'])
                    ->middleware('throttle:10,1')
                    ->name('import.commit');
                Route::get('/export', [MilestoneController::class, 'export'])
                    ->middleware('throttle:10,1')
                    ->name('export');

                Route::get('/', [MilestoneController::class, 'index'])->name('index');
                Route::get('/create', [MilestoneController::class, 'create'])->name('create');
                Route::post('/', [MilestoneController::class, 'store'])
                    ->middleware('throttle:60,1')
                    ->name('store');
                Route::get('/{milestone}', [MilestoneController::class, 'show'])->name('show');
                Route::get('/{milestone}/edit', [MilestoneController::class, 'edit'])->name('edit');
                Route::match(['put', 'patch'], '/{milestone}', [MilestoneController::class, 'update'])->name('update');
                Route::delete('/{milestone}', [MilestoneController::class, 'destroy'])->name('destroy');

                Route::post('/{milestone}/complete', [MilestoneController::class, 'complete'])
                    ->middleware('throttle:20,1')
                    ->name('complete');
            });
        });

        Route::prefix('timesheet-statuses')->name('timesheet-statuses.')->group(function () {
            Route::post('/bulk/delete', [TimesheetStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TimesheetStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TimesheetStatusController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TimesheetStatusController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [TimesheetStatusController::class, 'import'])->name('import');
            Route::post('/import/preview', [TimesheetStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [TimesheetStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [TimesheetStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [TimesheetStatusController::class, 'index'])->name('index');
            Route::get('/create', [TimesheetStatusController::class, 'create'])->name('create');
            Route::post('/', [TimesheetStatusController::class, 'store'])->name('store');
            Route::get('/{timesheet_status}', [TimesheetStatusController::class, 'show'])->name('show');
            Route::get('/{timesheet_status}/edit', [TimesheetStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{timesheet_status}', [TimesheetStatusController::class, 'update'])->name('update');
            Route::delete('/{timesheet_status}', [TimesheetStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('timesheets')->name('timesheets.')->group(function () {
            Route::post('/bulk/delete', [TimesheetController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TimesheetController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TimesheetController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TimesheetController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [TimesheetController::class, 'import'])->name('import');
            Route::post('/import/preview', [TimesheetController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [TimesheetController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [TimesheetController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/week/{date?}', [TimesheetController::class, 'week'])
                ->where('date', '\d{4}-\d{2}-\d{2}')
                ->name('week');
            Route::put('/week/{date}', [TimesheetController::class, 'saveWeek'])
                ->where('date', '\d{4}-\d{2}-\d{2}')
                ->middleware('throttle:30,1')
                ->name('week.save');
            Route::post('/{timesheet}/submit', [TimesheetController::class, 'submit'])
                ->middleware('throttle:30,1')
                ->name('submit');
            Route::post('/{timesheet}/approve', [TimesheetController::class, 'approve'])
                ->middleware('throttle:30,1')
                ->name('approve');
            Route::post('/{timesheet}/reject', [TimesheetController::class, 'reject'])
                ->middleware('throttle:30,1')
                ->name('reject');

            Route::get('/', [TimesheetController::class, 'index'])->name('index');
            Route::get('/create', [TimesheetController::class, 'create'])->name('create');
            Route::post('/', [TimesheetController::class, 'store'])->name('store');
            Route::get('/{timesheet}', [TimesheetController::class, 'show'])->name('show');
            Route::get('/{timesheet}/edit', [TimesheetController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{timesheet}', [TimesheetController::class, 'update'])->name('update');
            Route::delete('/{timesheet}', [TimesheetController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('time-entries')->name('time-entries.')->group(function () {
            Route::post('/bulk/delete', [TimeEntryController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [TimeEntryController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [TimeEntryController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [TimeEntryController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [TimeEntryController::class, 'import'])->name('import');
            Route::post('/import/preview', [TimeEntryController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [TimeEntryController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [TimeEntryController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/timeable-options', [TimeEntryController::class, 'timeableOptions'])
                ->middleware('throttle:60,1')
                ->name('timeable-options');

            Route::get('/', [TimeEntryController::class, 'index'])->name('index');
            Route::get('/create', [TimeEntryController::class, 'create'])->name('create');
            Route::post('/', [TimeEntryController::class, 'store'])->name('store');
            Route::get('/{time_entry}', [TimeEntryController::class, 'show'])->name('show');
            Route::get('/{time_entry}/edit', [TimeEntryController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{time_entry}', [TimeEntryController::class, 'update'])->name('update');
            Route::delete('/{time_entry}', [TimeEntryController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('purchase-orders')->name('purchase-orders.')->group(function () {
            Route::post('/bulk/delete', [PurchaseOrderController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [PurchaseOrderController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [PurchaseOrderController::class, 'restore'])->name('restore');
            Route::delete('/{id}/force', [PurchaseOrderController::class, 'forceDelete'])->name('force-delete');

            Route::post('/import', [PurchaseOrderController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [PurchaseOrderController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [PurchaseOrderController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [PurchaseOrderController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
            Route::get('/create', [PurchaseOrderController::class, 'create'])->name('create');
            Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
            Route::get('/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('show');
            Route::get('/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('update');
            Route::delete('/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])->name('destroy');

            Route::post('/{purchaseOrder}/send', [PurchaseOrderController::class, 'send'])
                ->middleware('throttle:20,1,po-send')
                ->name('send');
            Route::post('/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])
                ->middleware('throttle:20,1,po-receive')
                ->name('receive');
            Route::post('/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])
                ->middleware('throttle:20,1,po-cancel')
                ->name('cancel');

            Route::prefix('/{purchaseOrder}/purchase-order-items')->name('purchase-order-items.')->scopeBindings()->group(function () {
                Route::post('/bulk/delete', [PurchaseOrderItemController::class, 'bulkDelete'])->name('bulk.delete');
                Route::post('/bulk/restore', [PurchaseOrderItemController::class, 'bulkRestore'])->name('bulk.restore');
                Route::post('/{id}/restore', [PurchaseOrderItemController::class, 'restore'])->whereNumber('id')->name('restore');
                Route::delete('/{id}/force', [PurchaseOrderItemController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');

                Route::post('/import', [PurchaseOrderItemController::class, 'import'])
                    ->middleware('throttle:10,1')
                    ->name('import');
                Route::post('/import/preview', [PurchaseOrderItemController::class, 'importPreview'])
                    ->middleware('throttle:10,1')
                    ->name('import.preview');
                Route::post('/import/commit', [PurchaseOrderItemController::class, 'importCommit'])
                    ->middleware('throttle:10,1')
                    ->name('import.commit');
                Route::get('/export', [PurchaseOrderItemController::class, 'export'])
                    ->middleware('throttle:10,1')
                    ->name('export');

                Route::get('/', [PurchaseOrderItemController::class, 'index'])->name('index');
                Route::get('/create', [PurchaseOrderItemController::class, 'create'])->name('create');
                Route::post('/', [PurchaseOrderItemController::class, 'store'])
                    ->middleware('throttle:60,1')
                    ->name('store');
                Route::get('/{purchaseOrderItem}', [PurchaseOrderItemController::class, 'show'])->name('show');
                Route::get('/{purchaseOrderItem}/edit', [PurchaseOrderItemController::class, 'edit'])->name('edit');
                Route::match(['put', 'patch'], '/{purchaseOrderItem}', [PurchaseOrderItemController::class, 'update'])->name('update');
                Route::delete('/{purchaseOrderItem}', [PurchaseOrderItemController::class, 'destroy'])->name('destroy');
            });
        });

        Route::prefix('expenses')->name('expenses.')->group(function () {
            Route::post('/bulk/delete', [ExpenseController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ExpenseController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ExpenseController::class, 'restore'])->whereNumber('id')->name('restore');
            Route::delete('/{id}/force', [ExpenseController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');

            Route::post('/import', [ExpenseController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [ExpenseController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ExpenseController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ExpenseController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [ExpenseController::class, 'index'])->name('index');
            Route::get('/create', [ExpenseController::class, 'create'])->name('create');
            Route::post('/', [ExpenseController::class, 'store'])->name('store');
            Route::get('/{expense}', [ExpenseController::class, 'show'])->name('show');
            Route::get('/{expense}/edit', [ExpenseController::class, 'edit'])->name('edit');
            Route::put('/{expense}', [ExpenseController::class, 'update'])->name('update');
            Route::patch('/{expense}', [ExpenseController::class, 'update'])->name('patch');
            Route::delete('/{expense}', [ExpenseController::class, 'destroy'])->name('destroy');

            Route::middleware('throttle:30,1')->group(function () {
                Route::post('/{expense}/submit', [ExpenseController::class, 'submit'])->name('submit');
                Route::post('/{expense}/approve', [ExpenseController::class, 'approve'])->name('approve');
                Route::post('/{expense}/reject', [ExpenseController::class, 'reject'])->name('reject');
                Route::post('/{expense}/reimburse', [ExpenseController::class, 'reimburse'])->name('reimburse');
            });
        });

        Route::prefix('expense-statuses')->name('expense-statuses.')->group(function () {
            Route::post('/bulk/delete', [ExpenseStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ExpenseStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ExpenseStatusController::class, 'restore'])->whereNumber('id')->name('restore');
            Route::delete('/{id}/force', [ExpenseStatusController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');

            Route::post('/import', [ExpenseStatusController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [ExpenseStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ExpenseStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ExpenseStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [ExpenseStatusController::class, 'index'])->name('index');
            Route::get('/create', [ExpenseStatusController::class, 'create'])->name('create');
            Route::post('/', [ExpenseStatusController::class, 'store'])->name('store');
            Route::get('/{expenseStatus}', [ExpenseStatusController::class, 'show'])->name('show');
            Route::get('/{expenseStatus}/edit', [ExpenseStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{expenseStatus}', [ExpenseStatusController::class, 'update'])->name('update');
            Route::delete('/{expenseStatus}', [ExpenseStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('contract-statuses')->name('contract-statuses.')->group(function () {
            Route::post('/bulk/delete', [ContractStatusController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ContractStatusController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ContractStatusController::class, 'restore'])->whereNumber('id')->name('restore');
            Route::delete('/{id}/force', [ContractStatusController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');

            Route::post('/import', [ContractStatusController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [ContractStatusController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ContractStatusController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ContractStatusController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');

            Route::get('/', [ContractStatusController::class, 'index'])->name('index');
            Route::get('/create', [ContractStatusController::class, 'create'])->name('create');
            Route::post('/', [ContractStatusController::class, 'store'])->name('store');
            Route::get('/{contractStatus}', [ContractStatusController::class, 'show'])->name('show');
            Route::get('/{contractStatus}/edit', [ContractStatusController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{contractStatus}', [ContractStatusController::class, 'update'])->name('update');
            Route::delete('/{contractStatus}', [ContractStatusController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('contracts')->name('contracts.')->group(function () {
            Route::post('/bulk/delete', [ContractController::class, 'bulkDelete'])->name('bulk.delete');
            Route::post('/bulk/restore', [ContractController::class, 'bulkRestore'])->name('bulk.restore');
            Route::post('/{id}/restore', [ContractController::class, 'restore'])->whereNumber('id')->name('restore');
            Route::delete('/{id}/force', [ContractController::class, 'forceDelete'])->whereNumber('id')->name('force-delete');

            Route::post('/import', [ContractController::class, 'import'])
                ->middleware('throttle:10,1')
                ->name('import');
            Route::post('/import/preview', [ContractController::class, 'importPreview'])
                ->middleware('throttle:10,1')
                ->name('import.preview');
            Route::post('/import/commit', [ContractController::class, 'importCommit'])
                ->middleware('throttle:10,1')
                ->name('import.commit');
            Route::get('/export', [ContractController::class, 'export'])
                ->middleware('throttle:10,1')
                ->name('export');
            Route::get('/contractable-options/{type}', [ContractController::class, 'contractableOptions'])
                ->middleware('throttle:60,1')
                ->name('contractable-options');

            Route::get('/', [ContractController::class, 'index'])->name('index');
            Route::get('/create', [ContractController::class, 'create'])->name('create');
            Route::post('/', [ContractController::class, 'store'])->name('store');
            Route::get('/{contract}', [ContractController::class, 'show'])->name('show');
            Route::get('/{contract}/edit', [ContractController::class, 'edit'])->name('edit');
            Route::match(['put', 'patch'], '/{contract}', [ContractController::class, 'update'])->name('update');
            Route::delete('/{contract}', [ContractController::class, 'destroy'])->name('destroy');
        });
    });
});

require __DIR__.'/settings.php';
