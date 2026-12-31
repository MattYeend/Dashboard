<?php

declare(strict_types=1);

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeders that are safe to run in production.
     *
     * Reference data only. Never add seeders that create sample users,
     * customers, orders or other test records.
     */
    private const PRODUCTION_SEEDERS = [
        RolePermissionSeeder::class,
        TaskStatusSeeder::class,
        OrderStatusSeeder::class,
        InvoiceStatusSeeder::class,
        PipelineStatusSeeder::class,
        DealStatusSeeder::class,
        TicketPrioritySeeder::class,
        TicketStatusSeeder::class,
        ProjectStatusSeeder::class,
        TimesheetStatusSeeder::class,
        PurchaseOrderStatusSeeder::class,
        ExpenseStatusSeeder::class,
        ContractStatusSeeder::class,
    ];

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $seeders = [
            OrganisationSeeder::class,
            RolePermissionSeeder::class,
            UserSeeder::class,

            IndustrySeeder::class,
            CompanySeeder::class,
            ContactSeeder::class,
            AddressSeeder::class,

            TaskStatusSeeder::class,
            TaskSeeder::class,

            OrderStatusSeeder::class,
            OrderSeeder::class,
            ProductSeeder::class,
            QuoteStatusSeeder::class,
            QuoteSeeder::class,
            QuoteItemSeeder::class,
            PaymentStatusSeeder::class,

            ContractStatusSeeder::class,

            PurchaseOrderStatusSeeder::class,
            SupplierSeeder::class,
            PurchaseOrderSeeder::class,
            PurchaseOrderItemSeeder::class,

            ExpenseStatusSeeder::class,
            ExpenseSeeder::class,

            ContractSeeder::class,

            ProjectStatusSeeder::class,
            ProjectSeeder::class,

            TimesheetStatusSeeder::class,
            TimesheetSeeder::class,

            CampaignStatusSeeder::class,
            CampaignSeeder::class,
            CampaignRecipientSeeder::class,

            CampaignSegmentSeeder::class,
            EmailTemplateSeeder::class,
            EmailSuppressionSeeder::class,

            PlanSeeder::class,

            CourseSeeder::class,
            LessonSeeder::class,
            QuestionSeeder::class,
            AnswerSeeder::class,
            QuizSeeder::class,

            CategorySeeder::class,
            PostSeeder::class,
            CommentSeeder::class,
            TagSeeder::class,
            RegistrationInterestSeeder::class,

            InvoiceStatusSeeder::class,
            InvoiceSeeder::class,
            InvoiceItemSeeder::class,
            PaymentSeeder::class,

            PipelineStatusSeeder::class,
            PipelineSeeder::class,
            PipelineStageSeeder::class,

            DealStatusSeeder::class,
            DealSeeder::class,

            TicketPrioritySeeder::class,
            TicketStatusSeeder::class,
            LabelSeeder::class,
            TicketSeeder::class,
            PostTicketSeeder::class,

            TimeEntrySeeder::class,

            ActivitySeeder::class,
            InteractionLogSeeder::class,

            NotificationBroadcastSeeder::class,
            SettingSeeder::class,
            ReportSeeder::class,
        ];

        if (app()->environment('production', 'staging')) {
            $seeders = array_values(
                array_intersect($seeders, self::PRODUCTION_SEEDERS)
            );
        }

        $this->call($seeders);
    }
}
