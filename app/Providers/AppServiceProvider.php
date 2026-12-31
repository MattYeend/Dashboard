<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Security\AssertSecureConfigurationAction;
use App\Models\Activity;
use App\Models\Address;
use App\Models\Attachment;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignSegment;
use App\Models\CampaignStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\ContractStatus;
use App\Models\Course;
use App\Models\Deal;
use App\Models\DealStatus;
use App\Models\EmailSuppression;
use App\Models\EmailTemplate;
use App\Models\Expense;
use App\Models\ExpenseStatus;
use App\Models\Industry;
use App\Models\InteractionLog;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceStatus;
use App\Models\Label;
use App\Models\Lesson;
use App\Models\Log;
use App\Models\Milestone;
use App\Models\NotificationBroadcast;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Organisation;
use App\Models\Payment;
use App\Models\PaymentStatus;
use App\Models\Permission;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\PipelineStatus;
use App\Models\Plan;
use App\Models\Post;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatus;
use App\Models\Quiz;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\QuoteStatus;
use App\Models\Report;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\Task;
use App\Models\TaskStatus;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use App\Models\TimeEntry;
use App\Models\Timesheet;
use App\Models\TimesheetStatus;
use App\Models\User;
use App\Observers\UserObserver;
use App\Policies\ActivityPolicy;
use App\Policies\AddressPolicy;
use App\Policies\ApiTokenPolicy;
use App\Policies\AttachmentPolicy;
use App\Policies\CampaignPolicy;
use App\Policies\CampaignRecipientPolicy;
use App\Policies\CampaignSegmentPolicy;
use App\Policies\CampaignStatusPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\CommentPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\ContactPolicy;
use App\Policies\ContractPolicy;
use App\Policies\ContractStatusPolicy;
use App\Policies\CoursePolicy;
use App\Policies\DealPolicy;
use App\Policies\DealStatusPolicy;
use App\Policies\EmailSuppressionPolicy;
use App\Policies\EmailTemplatePolicy;
use App\Policies\ExpensePolicy;
use App\Policies\ExpenseStatusPolicy;
use App\Policies\IndustryPolicy;
use App\Policies\InteractionLogPolicy;
use App\Policies\InvoiceItemPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\InvoiceStatusPolicy;
use App\Policies\LabelPolicy;
use App\Policies\LessonPolicy;
use App\Policies\LogPolicy;
use App\Policies\MilestonePolicy;
use App\Policies\NotificationBroadcastPolicy;
use App\Policies\OrderPolicy;
use App\Policies\OrderStatusPolicy;
use App\Policies\OrganisationPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\PaymentStatusPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\PipelinePolicy;
use App\Policies\PipelineStagePolicy;
use App\Policies\PipelineStatusPolicy;
use App\Policies\PlanPolicy;
use App\Policies\PostPolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\ProjectStatusPolicy;
use App\Policies\PurchaseOrderItemPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\PurchaseOrderStatusPolicy;
use App\Policies\QuizPolicy;
use App\Policies\QuoteItemPolicy;
use App\Policies\QuotePolicy;
use App\Policies\QuoteStatusPolicy;
use App\Policies\ReportPolicy;
use App\Policies\SettingPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\TagPolicy;
use App\Policies\TaskPolicy;
use App\Policies\TaskStatusPolicy;
use App\Policies\TicketPolicy;
use App\Policies\TicketPriorityPolicy;
use App\Policies\TicketStatusPolicy;
use App\Policies\TimeEntryPolicy;
use App\Policies\TimesheetPolicy;
use App\Policies\TimesheetStatusPolicy;
use App\Policies\UserPolicy;
use App\Services\UserRoleCheckerService;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    private const DESTRUCTIVE_COMMANDS = [
        'migrate:fresh', // Drops all tables
        'migrate:refresh', // Rolls back all migrations and re-runs them
        'migrate:reset', // Rolls back all migrations
        'migrate:rollback', // Rolls back a batch of migrations
        'db:wipe', // Drops all databases
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Currently Empty
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app(AssertSecureConfigurationAction::class)->execute();

        Gate::before(function (User $user, string $ability, array $arguments = []) {
            if (self::isApiTokenAbility($arguments)) {
                return null;
            }

            return app(UserRoleCheckerService::class)->isSuperAdmin($user) ? true : null;
        });
        $this->configureDefaults();
        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Address::class, AddressPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
        Gate::policy(CampaignRecipient::class, CampaignRecipientPolicy::class);
        Gate::policy(CampaignSegment::class, CampaignSegmentPolicy::class);
        Gate::policy(CampaignStatus::class, CampaignStatusPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(Contract::class, ContractPolicy::class);
        Gate::policy(ContractStatus::class, ContractStatusPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(Deal::class, DealPolicy::class);
        Gate::policy(DealStatus::class, DealStatusPolicy::class);
        Gate::policy(EmailSuppression::class, EmailSuppressionPolicy::class);
        Gate::policy(EmailTemplate::class, EmailTemplatePolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(ExpenseStatus::class, ExpenseStatusPolicy::class);
        Gate::policy(Industry::class, IndustryPolicy::class);
        Gate::policy(InteractionLog::class, InteractionLogPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(InvoiceItem::class, InvoiceItemPolicy::class);
        Gate::policy(InvoiceStatus::class, InvoiceStatusPolicy::class);
        Gate::policy(Label::class, LabelPolicy::class);
        Gate::policy(Lesson::class, LessonPolicy::class);
        Gate::policy(Log::class, LogPolicy::class);
        Gate::policy(Milestone::class, MilestonePolicy::class);
        Gate::policy(NotificationBroadcast::class, NotificationBroadcastPolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(OrderStatus::class, OrderStatusPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(Organisation::class, OrganisationPolicy::class);
        Gate::policy(PaymentStatus::class, PaymentStatusPolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(PersonalAccessToken::class, ApiTokenPolicy::class);
        Gate::policy(Pipeline::class, PipelinePolicy::class);
        Gate::policy(PipelineStage::class, PipelineStagePolicy::class);
        Gate::policy(PipelineStatus::class, PipelineStatusPolicy::class);
        Gate::policy(Plan::class, PlanPolicy::class);
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(ProjectStatus::class, ProjectStatusPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(PurchaseOrderItem::class, PurchaseOrderItemPolicy::class);
        Gate::policy(PurchaseOrderStatus::class, PurchaseOrderStatusPolicy::class);
        Gate::policy(Quiz::class, QuizPolicy::class);
        Gate::policy(Quote::class, QuotePolicy::class);
        Gate::policy(QuoteItem::class, QuoteItemPolicy::class);
        Gate::policy(QuoteStatus::class, QuoteStatusPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(TaskStatus::class, TaskStatusPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(TicketStatus::class, TicketStatusPolicy::class);
        Gate::policy(TicketPriority::class, TicketPriorityPolicy::class);
        Gate::policy(TimeEntry::class, TimeEntryPolicy::class);
        Gate::policy(Timesheet::class, TimesheetPolicy::class);
        Gate::policy(TimesheetStatus::class, TimesheetStatusPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        Route::bind('invoiceItem', function ($value, $route) {
            return InvoiceItem::where('invoice_id', $route->parameter('invoice'))
                ->findOrFail($value);
        });

        Route::bind('pipelineStage', function ($value, $route) {
            return PipelineStage::where('pipeline_id', $route->parameter('pipeline'))
                ->findOrFail($value);
        });

        Route::bind('quoteItem', function (string $value, $route): QuoteItem {
            return QuoteItem::where('quote_id', $route->parameter('quote'))
                ->findOrFail($value);
        });

        Route::bind('campaignRecipient', function (string $value, $route): CampaignRecipient {
            $campaign = $route->parameter('campaign');
            $campaignId = $campaign instanceof Campaign ? $campaign->getKey() : $campaign;

            return CampaignRecipient::where('campaign_id', $campaignId)
                ->findOrFail($value);
        });

        Route::bind('milestone', function (string $value, $route): Milestone {
            $project = $route->parameter('project');
            $projectId = $project instanceof Project ? $project->getKey() : $project;

            return Milestone::where('project_id', $projectId)
                ->findOrFail($value);
        });

        Relation::morphMap([
            'App\Models\User' => User::class,
            'App\Models\Company' => Company::class,
            'App\Models\Task' => Task::class,
        ]);

        Relation::morphMap(config('questions.questionable_types', []));

        User::observe(UserObserver::class);

        Cashier::useCustomerModel(Organisation::class);
        Cashier::useSubscriptionModel(Subscription::class);

        Gate::define('viewLogViewer', static function (?User $user): bool {
            return $user !== null
                && app(UserRoleCheckerService::class)->isSuperAdmin($user);
        });

        $this->registerPasskeyAuditLogging();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        /**
         * Fail loudly on lazy loading, silently discarded attributes, and
         * missing attributes everywhere except production.
         */
        Model::shouldBeStrict(! app()->isProduction());

        if (app()->isProduction()) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(
                static function (Model $model, string $relation): void {
                    logger()->warning('Lazy loading violation', [
                        'model' => $model::class,
                        'relation' => $relation,
                    ]);
                },
            );
        }

        Password::defaults(
            fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );

        RateLimiter::for('api', function (Request $request) {
            $userId = $request->user()?->id;

            return Limit::perMinute(60)->by($userId ?? $request->ip());
        });

        RateLimiter::for('profile-sensitive', function (Request $request) {
            $userId = $request->user()?->id;

            return Limit::perMinute(5)->by($userId ?? $request->ip());
        });

        RateLimiter::for('audit-export', function (Request $request): Limit {
            return Limit::perMinute(3)->by(
                (string) ($request->user()?->getAuthIdentifier() ?? $request->ip())
            );
        });

        RateLimiter::for('campaign-emails', static function (): Limit {
            return Limit::perMinute((int) config('campaigns.emails_per_minute', 60));
        });

        RateLimiter::for('campaign-unsubscribe', static function (Request $request): Limit {
            return Limit::perMinute(30)->by('campaign-unsubscribe:'.$request->ip());
        });

        RateLimiter::for('campaign-tracking', static function (Request $request): Limit {
            return Limit::perMinute(120)->by('campaign-tracking:'.$request->ip());
        });

        $this->preventDestructiveCommandsInProtectedEnvironments();
    }

    /**
     * Conditionally prevent destructive commands in protected environments.
     */
    protected function preventDestructiveCommandsInProtectedEnvironments(): void
    {
        if (! app()->environment('production', 'staging', 'qa')) {
            return;
        }

        array_map(
            fn ($command) => $this->disableDestructiveCommand($command),
            self::DESTRUCTIVE_COMMANDS
        );
    }

    /**
     * Disable a specific destructive command.
     */
    private function disableDestructiveCommand(string $command): void
    {
        Artisan::command($command, function () use ($command) {
            /** @var Command $this */
            $this->error(
                "The '{$command}' command is disabled in this
                environment for safety."
            );
        });
    }

    /**
     * Whether the ability being checked concerns a PersonalAccessToken.
     *
     * API tokens are personal credentials, so ownership must always be
     * verified by ApiTokenPolicy - even for Super Admins - rather than
     * short-circuited by the blanket role bypass above.
     */
    private static function isApiTokenAbility(array $arguments): bool
    {
        $subject = $arguments[0] ?? null;

        return $subject instanceof PersonalAccessToken
            || $subject === PersonalAccessToken::class;
    }

    /**
     * Register audit logging for passkey creation and revocation.
     *
     * Registration and deletion both happen inside laravel/passkeys' own
     * controller rather than ours, so Eloquent model events are the only
     * hook point available. The passkey model class is resolved from the
     * relation rather than referenced directly, since it belongs to a
     * vendor package. Only the passkey's label is ever logged, never its
     * credential or key material.
     */
    private function registerPasskeyAuditLogging(): void
    {
        $passkeyModel = (new User)->passkeys()->getRelated();

        $passkeyModel::created(function ($passkey): void {
            Log::log(Log::ACTION_CREATE_PASSKEY, [
                'label' => $passkey->name,
            ]);
        });

        $passkeyModel::deleted(function ($passkey): void {
            Log::log(Log::ACTION_REVOKE_PASSKEY, [
                'label' => $passkey->name,
            ]);
        });
    }
}
