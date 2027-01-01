<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Archive,
    Banknote,
    Bookmark,
    BookOpen,
    Building2,
    CalendarDays,
    ClipboardCheck,
    ClipboardList,
    Clock,
    Contact2,
    CreditCard,
    FileBarChart,
    FileSignature,
    FileText,
    FolderGit2,
    FolderKanban,
    GraduationCap,
    History,
    MessageSquareWarning,
    HandCoins,
    KeyRound,
    LayoutGrid,
    Mail,
    MailX,
    MapPin,
    Megaphone,
    Newspaper,
    Package,
    PackageCheck,
    Receipt,
    ReceiptText,
    Send,
    Settings,
    ShieldCheck,
    SquareCheckBig,
    Tag,
    Ticket,
    Truck,
    UserCog,
    User2,
    UserPlus,
    Workflow,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as activityLogsIndex } from '@/routes/activity-logs';
import { index as backupsIndex } from '@/routes/backups';
import { index as calendarIndex } from '@/routes/calendar';
import { index as contractStatusesIndex } from '@/routes/contract-statuses';
import { index as contractsIndex } from '@/routes/contracts';
import { index as coursesIndex } from '@/routes/courses';
import { board as dealsBoard } from '@/routes/deals';
import { index as lessonsIndex } from '@/routes/lessons';
import { index as notificationBroadcastsIndex } from '@/routes/notification-broadcasts';
import { index as postsIndex } from '@/routes/posts';
import { show as profileShow } from '@/routes/profile';
import { index as quizzesIndex } from '@/routes/quizzes';
import { index as systemIndex } from '@/routes/system';
import type { NavGroup, NavItem } from '@/types';

const pinnedNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'My Profile',
        href: profileShow(),
        icon: UserCog,
    },
];

const navGroups: NavGroup[] = [
    {
        title: 'CRM',
        items: [
            {
                title: 'Contacts',
                href: '/contacts',
                icon: Contact2,
            },
            {
                title: 'Companies',
                href: '/companies',
                icon: FolderGit2,
                children: [
                    { title: 'All Companies', href: '/companies' },
                    { title: 'Industries', href: '/industries' },
                ],
            },
            {
                title: 'Organisations',
                href: '/organisations',
                icon: Building2,
            },
            {
                title: 'Addresses',
                href: '/addresses',
                icon: MapPin,
            },
        ],
    },
    {
        title: 'Sales',
        items: [
            {
                title: 'Pipelines',
                href: '/pipelines',
                icon: Workflow,
                children: [
                    { title: 'All Pipelines', href: '/pipelines' },
                    { title: 'Pipeline Statuses', href: '/pipeline-statuses' },
                ],
            },
            {
                title: 'Deals',
                href: '/deals',
                icon: HandCoins,
                children: [
                    { title: 'All Deals', href: '/deals' },
                    { title: 'Board', href: dealsBoard() },
                    { title: 'Deal Statuses', href: '/deal-statuses' },
                ],
            },
            {
                title: 'Quotes',
                href: '/quotes',
                icon: FileText,
                children: [
                    { title: 'All Quotes', href: '/quotes' },
                    { title: 'Quote Statuses', href: '/quote-statuses' },
                ],
            },
            {
                title: 'Contracts',
                href: contractsIndex().url,
                icon: FileSignature,
                children: [
                    { title: 'All Contracts', href: contractsIndex().url },
                    {
                        title: 'Contract Statuses',
                        href: contractStatusesIndex().url,
                    },
                ],
            },
            {
                title: 'Invoices',
                href: '/invoices',
                icon: Receipt,
                children: [
                    { title: 'All Invoices', href: '/invoices' },
                    { title: 'Invoice Statuses', href: '/invoice-statuses' },
                ],
            },
            {
                title: 'Payments',
                href: '/payments',
                icon: Banknote,
            },
            {
                title: 'Orders',
                href: '/orders',
                icon: ClipboardList,
                children: [
                    { title: 'All Orders', href: '/orders' },
                    { title: 'Order Statuses', href: '/order-statuses' },
                ],
            },
            {
                title: 'Products',
                href: '/products',
                icon: Package,
            },
            {
                title: 'Purchase Orders',
                href: '/purchase-orders',
                icon: PackageCheck,
                children: [
                    { title: 'All Purchase Orders', href: '/purchase-orders' },
                    {
                        title: 'Purchase Order Statuses',
                        href: '/purchase-order-statuses',
                    },
                ],
            },
            {
                title: 'Expenses',
                href: '/expenses',
                icon: ReceiptText,
                children: [
                    { title: 'All Expenses', href: '/expenses' },
                    { title: 'Expense Statuses', href: '/expense-statuses' },
                ],
            },
            {
                title: 'Suppliers',
                href: '/suppliers',
                icon: Truck,
            },
            {
                title: 'Campaigns',
                href: '/campaigns',
                icon: Send,
                children: [
                    { title: 'All Campaigns', href: '/campaigns' },
                    {
                        title: 'Campaign Recipients',
                        href: '/campaign-recipients',
                    },
                    { title: 'Campaign Segments', href: '/campaign-segments' },
                    { title: 'Campaign Statuses', href: '/campaign-statuses' },
                ],
            },
            {
                title: 'Email Templates',
                href: '/email-templates',
                icon: Mail,
            },
            {
                title: 'Email Suppressions',
                href: '/email-suppressions',
                icon: MailX,
            },
        ],
    },
    {
        title: 'Learning',
        items: [
            { title: 'Courses', href: coursesIndex().url, icon: GraduationCap },
            { title: 'Lessons', href: lessonsIndex().url, icon: BookOpen },
            {
                title: 'Quizzes',
                href: quizzesIndex().url,
                icon: ClipboardCheck,
            },
        ],
    },
    {
        title: 'Operations',
        items: [
            {
                title: 'Calendar',
                href: calendarIndex(),
                icon: CalendarDays,
            },
            {
                title: 'Tasks',
                href: '/tasks',
                icon: SquareCheckBig,
                children: [
                    { title: 'All Tasks', href: '/tasks' },
                    { title: 'Task Statuses', href: '/task-statuses' },
                ],
            },
            {
                title: 'Timesheets',
                href: '/timesheets',
                icon: Clock,
                children: [
                    { title: 'My Timesheet', href: '/timesheets/week' },
                    { title: 'All Timesheets', href: '/timesheets' },
                    { title: 'Time Entries', href: '/time-entries' },
                    {
                        title: 'Timesheet Statuses',
                        href: '/timesheet-statuses',
                    },
                ],
            },
            {
                title: 'Projects',
                href: '/projects',
                icon: FolderKanban,
                children: [
                    { title: 'All Projects', href: '/projects' },
                    { title: 'Project Statuses', href: '/project-statuses' },
                ],
            },
            {
                title: 'Posts',
                href: '/posts',
                icon: Newspaper,
                children: [
                    { title: 'All Posts', href: '/posts' },
                    {
                        title: 'Knowledge Base',
                        href: postsIndex.url({
                            query: { visibility: 'public' },
                        }),
                    },
                    { title: 'Categories', href: '/categories' },
                ],
            },
            {
                title: 'Tickets',
                href: '/tickets',
                icon: Ticket,
                children: [
                    { title: 'All Tickets', href: '/tickets' },
                    { title: 'Ticket Statuses', href: '/ticket-statuses' },
                    { title: 'Ticket Priorities', href: '/ticket-priorities' },
                ],
            },
            {
                title: 'Reports',
                href: '/reports',
                icon: FileBarChart,
            },
            {
                title: 'Labels',
                href: '/labels',
                icon: Bookmark,
            },
            {
                title: 'Tags',
                href: '/tags',
                icon: Tag,
            },
        ],
    },
    {
        title: 'Administration',
        items: [
            {
                title: 'Users',
                href: '/users',
                icon: User2,
            },
            {
                title: 'Permissions',
                href: '/permissions',
                icon: ShieldCheck,
                children: [
                    { title: 'All Permissions', href: '/permissions' },
                    { title: 'Assignment Matrix', href: '/permissions/matrix' },
                ],
            },
            {
                title: 'Notification Broadcasts',
                href: notificationBroadcastsIndex(),
                icon: Megaphone,
            },
            {
                title: 'API Tokens',
                href: '/api-tokens',
                icon: KeyRound,
            },
            {
                title: 'Plans',
                href: '/plans',
                icon: CreditCard,
            },
            {
                title: 'Registration Interests',
                href: '/registration-interests',
                icon: UserPlus,
            },
            {
                title: 'Activity Logs',
                href: activityLogsIndex(),
                icon: History,
            },
            {
                title: 'System',
                href: systemIndex(),
                icon: Settings,
            },
            {
                title: 'Backups',
                href: backupsIndex(),
                icon: Archive,
            },
        ],
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/MattYeend/Dashboard',
        icon: FolderGit2,
    },
    {
        title: 'Report an Issue',
        href: 'https://github.com/MattYeend/Dashboard/issues',
        icon: MessageSquareWarning,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="pinnedNavItems" :groups="navGroups" />
        </SidebarContent>

        <SidebarFooter>
            <div class="px-2 pb-2">
                <a
                    href="https://github.com/sponsors/MattYeend"
                    target="_blank"
                    rel="noopener noreferrer"
                    title="Sponsor MattYeend"
                >
                    <img
                        src="https://img.shields.io/badge/Sponsor-MattYeend-ea4aaa?logo=github-sponsors"
                        alt="Sponsor MattYeend"
                        height="32"
                        loading="lazy"
                    />
                </a>
            </div>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
