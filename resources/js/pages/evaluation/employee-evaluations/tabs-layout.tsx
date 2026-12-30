import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

const tabs = [
    { id: 'head-office', name: 'Head Office Evaluation', href: '/evaluation/employee-evaluations/head-office' },
    { id: 'branch-managers', name: 'Branch Managers Evaluation', href: '/evaluation/employee-evaluations/branch-managers' },
    { id: 'champions', name: 'Champions Evaluation', href: '/evaluation/employee-evaluations/champions' },
    { id: 'consolidated', name: 'Regional, Production & Maintenance Managers Evaluation', href: '/evaluation/employee-evaluations/consolidated' },
];

export default function EmployeeEvaluationTabsLayout({
    title,
    activeTab,
    children,
}: {
    title: string;
    activeTab: string;
    children: React.ReactNode;
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Employee Evaluations', href: '/evaluation/employee-evaluations' },
        { title, href: tabs.find((tab) => tab.id === activeTab)?.href ?? '/evaluation/employee-evaluations' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="border-b border-slate-200 bg-white px-6 dark:border-slate-800 dark:bg-slate-950">
                <nav className="-mb-px flex min-w-max space-x-8 overflow-x-auto" aria-label="Tabs">
                    {tabs.map((tab) => {
                        const isActive = tab.id === activeTab;
                        return (
                            <Link
                                key={tab.id}
                                href={tab.href}
                                className={`whitespace-nowrap border-b-2 px-1 py-4 text-sm font-medium transition-colors ${
                                    isActive
                                        ? 'border-blue-500 text-blue-600 dark:border-blue-400 dark:text-blue-400'
                                        : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-300'
                                }`}
                            >
                                {tab.name}
                            </Link>
                        );
                    })}
                </nav>
            </div>
            {children}
        </AppLayout>
    );
}
