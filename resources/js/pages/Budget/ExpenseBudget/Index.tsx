import TablePagination from '@/components/table-pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermission } from '@/hooks/user-permissions';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { Pagination } from '@/types/pagination';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, Filter, History, Pencil, Plus, RefreshCw, Trash2, X } from 'lucide-react';
import { debounce } from 'lodash';
import { useState, useMemo, useEffect, useCallback } from 'react';
import { usePopup } from '@/hooks/use-popup';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'View Expense Budget', href: '/budget/expense-budget' },
];

type BranchOption = {
    id: number;
    name: string;
    branch_code: string | null;
};

type DepartmentOption = {
    id: number;
    name: string;
};

type ExpenseItemOption = {
    id: number;
    name: string;
};

type FiscalYearOption = {
    id: number;
    name: string;
};

type FiscalMonthOption = {
    id: number;
    name: string;
    fiscal_year_id: number;
};

type SubmitterOption = {
    id: number;
    name: string;
};

type UsageTone = 'within' | 'near' | 'over';

type UsageSummary = {
    amount: string | number;
    percent: number | null;
    tone: UsageTone;
};

type ExpenseBudgetRow = {
    id: number;
    fiscal_year_id: number;
    fiscal_month_id: number;
    fiscal_year: string | null;
    fiscal_month: string | null;
    branch_id: number;
    department_id: number | null;
    branch: string | null;
    department: string | null;
    expense_item_id: number;
    expense_item: string | null;
    planned_budget: string | number;
    usage_amount: string | number;
    usage_percent: number | null;
    usage_tone: UsageTone;
    submitted_by: string | null;
    can_view_history: boolean;
};

type EditFormState = {
    fiscal_year_id: string;
    fiscal_month_id: string;
    branch_id: string;
    department_id: string;
    expense_item_id: number;
    planned_budget: string;
};

type ActivityLogEntry = {
    id: number;
    action: string;
    summary: string;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    meta: Record<string, unknown> | null;
    created_at: string;
    user: { id: number; name: string } | null;
};

type ActivityLogResponse = {
    item: {
        id: number;
        expense_item: string | null;
        planned_budget: string | number | null;
        fiscal_year: string | null;
        fiscal_month: string | null;
        branch: string | null;
        department: string | null;
    };
    logs: ActivityLogEntry[];
};

interface ExpenseBudgetList extends Pagination {
    data: ExpenseBudgetRow[];
}

type IndexProps = {
    items: ExpenseBudgetList;
    branches: BranchOption[];
    departments: DepartmentOption[];
    expenseItems: ExpenseItemOption[];
    submitters: SubmitterOption[];
    fiscalYears: FiscalYearOption[];
    fiscalMonths: FiscalMonthOption[];
    request?: {
        search?: string;
        branch_id?: string;
        department_id?: string;
        fiscal_month_id?: string;
        fiscal_year_id?: string;
        submitted_by?: string;
    };
    totalPlannedBudget?: string | number | null;
    totalUsage?: UsageSummary | null;
    usageNearFromPercent?: number;
    currentFiscalYearId?: number | null;
    currentFiscalMonthId?: number | null;
    canSyncJournalizedExpenses?: boolean;
    journalizedSync?: {
        status: 'running' | 'succeeded' | 'failed';
        started_at: string | null;
        finished_at: string | null;
        triggered_by: string | null;
        output_excerpt: string | null;
    } | null;
};

function usageToneClass(tone: UsageTone): string {
    if (tone === 'over') {
        return 'bg-red-100 text-red-800 dark:bg-red-950/70 dark:text-red-200';
    }

    if (tone === 'near') {
        return 'bg-amber-100 text-amber-900 dark:bg-amber-950/70 dark:text-amber-200';
    }

    return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200';
}

function formatUsagePercent(percent: number | null): string {
    if (percent === null) {
        return 'Over budget';
    }

    return `${new Intl.NumberFormat('en-US', {
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    }).format(percent)}%`;
}

function formatCurrency(value: string | number | null | undefined): string {
    const amount = Number(value ?? 0);

    return new Intl.NumberFormat('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number.isNaN(amount) ? 0 : amount);
}

function formatBudgetInput(value: string): string {
    const sanitized = value.replace(/[^\d.]/g, '');
    const [integerPart = '', ...decimalParts] = sanitized.split('.');
    const decimalPart = decimalParts.join('').slice(0, 2);
    const formattedInteger = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    if (decimalParts.length > 0) {
        return `${formattedInteger}.${decimalPart}`;
    }

    return formattedInteger;
}

function parseFormattedNumber(value: string): number {
    const cleaned = value.replace(/,/g, '').trim();
    return Number.parseFloat(cleaned);
}

function formatActivityAction(action: string): string {
    return action
        .split('_')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

function getActivityIcon(action: string) {
    if (action.includes('created')) {
        return Plus;
    }

    if (action.includes('deleted')) {
        return Trash2;
    }

    if (action.includes('updated')) {
        return Pencil;
    }

    return History;
}

function formatActivityTimestamp(value: string): string {
    return new Date(value).toLocaleString();
}

function buildFilterParams(
    search: string,
    selectedBranch: string,
    selectedDepartment: string,
    selectedFiscalMonth: string,
    selectedFiscalYear: string,
    selectedSubmitter: string,
): Record<string, string> {
    const params: Record<string, string> = {};

    if (search) {
        params.search = search;
    }
    if (selectedBranch !== 'all') {
        params.branch_id = selectedBranch;
    }
    if (selectedDepartment !== 'all') {
        params.department_id = selectedDepartment;
    }
    params.fiscal_month_id = selectedFiscalMonth;
    params.fiscal_year_id = selectedFiscalYear;
    if (selectedSubmitter !== 'all') {
        params.submitted_by = selectedSubmitter;
    }

    return params;
}

function isHeadOfficeBranch(branch: BranchOption | null | undefined): boolean {
    if (!branch) {
        return false;
    }

    if (branch.branch_code?.toUpperCase() === 'HO') {
        return true;
    }

    return branch.name.includes('Head Office');
}

export default function ExpenseBudgetIndex({
    items,
    branches,
    departments,
    expenseItems,
    submitters,
    fiscalYears,
    fiscalMonths,
    request,
    totalPlannedBudget,
    totalUsage,
    usageNearFromPercent = 80,
    currentFiscalYearId = null,
    currentFiscalMonthId = null,
    canSyncJournalizedExpenses = false,
    journalizedSync = null,
}: IndexProps) {
    const { flash } = usePage<{ flash: { message?: string; success?: string; error?: string } }>().props;
    const { canManageExpenseBudget } = usePermission();
    const { triggerPopup, PopupComponent } = usePopup();

    const [search, setSearch] = useState<string>(request?.search ?? '');
    const [selectedBranch, setSelectedBranch] = useState<string>(request?.branch_id ?? 'all');
    const [selectedDepartment, setSelectedDepartment] = useState<string>(request?.department_id ?? 'all');
    const [selectedFiscalMonth, setSelectedFiscalMonth] = useState<string>(request?.fiscal_month_id ?? 'all');
    const [selectedFiscalYear, setSelectedFiscalYear] = useState<string>(request?.fiscal_year_id ?? 'all');
    const [selectedSubmitter, setSelectedSubmitter] = useState<string>(request?.submitted_by ?? 'all');
    const [deleteItemId, setDeleteItemId] = useState<number | null>(null);
    const [historyItem, setHistoryItem] = useState<ExpenseBudgetRow | null>(null);
    const [historyData, setHistoryData] = useState<ActivityLogResponse | null>(null);
    const [historyLoading, setHistoryLoading] = useState(false);
    const [editingItem, setEditingItem] = useState<ExpenseBudgetRow | null>(null);
    const [editForm, setEditForm] = useState<EditFormState | null>(null);
    const [editProcessing, setEditProcessing] = useState(false);
    const [openEditBranch, setOpenEditBranch] = useState(false);
    const [openEditDepartment, setOpenEditDepartment] = useState(false);
    const [openEditExpenseItem, setOpenEditExpenseItem] = useState(false);
    const [openBranchFilter, setOpenBranchFilter] = useState(false);
    const [openDepartmentFilter, setOpenDepartmentFilter] = useState(false);
    const [openSubmitterFilter, setOpenSubmitterFilter] = useState(false);
    const [syncing, setSyncing] = useState(false);

    const selectedBranchOption = useMemo(
        () => (selectedBranch === 'all' ? null : branches.find((branch) => branch.id.toString() === selectedBranch) ?? null),
        [selectedBranch, branches],
    );

    const selectedDepartmentOption = useMemo(
        () => (selectedDepartment === 'all' ? null : (departments.find((d) => d.id.toString() === selectedDepartment) ?? null)),
        [selectedDepartment, departments],
    );

    const canFilterByDepartment = isHeadOfficeBranch(selectedBranchOption);

    const selectedSubmitterOption = useMemo(
        () => (selectedSubmitter === 'all' ? null : (submitters.find((s) => s.id.toString() === selectedSubmitter) ?? null)),
        [selectedSubmitter, submitters],
    );

    const editBranchOption = useMemo(
        () =>
            editForm?.branch_id
                ? branches.find((branch) => branch.id.toString() === editForm.branch_id) ?? null
                : null,
        [editForm?.branch_id, branches],
    );

    const canEditDepartment = isHeadOfficeBranch(editBranchOption);

    const filteredFiscalMonths = useMemo(() => {
        if (selectedFiscalYear === 'all') {
            return fiscalMonths;
        }

        return fiscalMonths.filter((month) => String(month.fiscal_year_id) === selectedFiscalYear);
    }, [fiscalMonths, selectedFiscalYear]);

    const editFilteredFiscalMonths = useMemo(() => {
        if (!editForm?.fiscal_year_id) {
            return fiscalMonths;
        }

        return fiscalMonths.filter((month) => String(month.fiscal_year_id) === editForm.fiscal_year_id);
    }, [editForm?.fiscal_year_id, fiscalMonths]);

    const selectedEditExpenseItem = useMemo(
        () => expenseItems.find((item) => item.id === editForm?.expense_item_id) ?? null,
        [editForm?.expense_item_id, expenseItems],
    );

    useEffect(() => {
        if (flash.success) {
            triggerPopup('Success', flash.success, 'success');
        } else if (flash.message) {
            triggerPopup('Success', flash.message, 'success');
        }

        if (flash.error) {
            triggerPopup('Error', flash.error, 'error');
        }
    }, [flash.error, flash.message, flash.success, triggerPopup]);

    const debouncedSearch = useMemo(
        () =>
            debounce((value: string) => {
                const params = buildFilterParams(
                    value,
                    selectedBranch,
                    selectedDepartment,
                    selectedFiscalMonth,
                    selectedFiscalYear,
                    selectedSubmitter,
                );
                router.get('/budget/expense-budget', params, { preserveState: true, replace: true });
            }, 300),
        [selectedBranch, selectedDepartment, selectedFiscalMonth, selectedFiscalYear, selectedSubmitter],
    );

    function handleSearchChange(e: React.ChangeEvent<HTMLInputElement>) {
        const val = e.target.value;
        setSearch(val);
        debouncedSearch(val);
    }

    function handleBranchFilterSelect(val: string) {
        setSelectedBranch(val);
        setOpenBranchFilter(false);
        const params = buildFilterParams(
            search,
            val,
            selectedDepartment,
            selectedFiscalMonth,
            selectedFiscalYear,
            selectedSubmitter,
        );
        router.get('/budget/expense-budget', params, { preserveState: true, replace: true });
    }

    function handleDepartmentFilterSelect(val: string) {
        setSelectedDepartment(val);
        setOpenDepartmentFilter(false);
        const params = buildFilterParams(
            search,
            selectedBranch,
            val,
            selectedFiscalMonth,
            selectedFiscalYear,
            selectedSubmitter,
        );
        router.get('/budget/expense-budget', params, { preserveState: true, replace: true });
    }

    function handleFiscalYearChange(val: string) {
        setSelectedFiscalYear(val);
        setSelectedFiscalMonth('all');
        const params = buildFilterParams(
            search,
            selectedBranch,
            selectedDepartment,
            'all',
            val,
            selectedSubmitter,
        );
        router.get('/budget/expense-budget', params, { preserveState: true, replace: true });
    }

    function handleFiscalMonthChange(val: string) {
        setSelectedFiscalMonth(val);
        const params = buildFilterParams(
            search,
            selectedBranch,
            selectedDepartment,
            val,
            selectedFiscalYear,
            selectedSubmitter,
        );
        router.get('/budget/expense-budget', params, { preserveState: true, replace: true });
    }

    function handleSubmitterFilterSelect(val: string) {
        setSelectedSubmitter(val);
        setOpenSubmitterFilter(false);
        const params = buildFilterParams(
            search,
            selectedBranch,
            selectedDepartment,
            selectedFiscalMonth,
            selectedFiscalYear,
            val,
        );
        router.get('/budget/expense-budget', params, { preserveState: true, replace: true });
    }

    function clearFilters() {
        debouncedSearch.cancel();
        const fiscalYear = currentFiscalYearId ? String(currentFiscalYearId) : 'all';
        const fiscalMonth = currentFiscalMonthId ? String(currentFiscalMonthId) : 'all';
        setSearch('');
        setSelectedBranch('all');
        setSelectedDepartment('all');
        setSelectedFiscalMonth(fiscalMonth);
        setSelectedFiscalYear(fiscalYear);
        setSelectedSubmitter('all');
        router.get(
            '/budget/expense-budget',
            {
                fiscal_year_id: fiscalYear,
                fiscal_month_id: fiscalMonth,
            },
            { preserveState: true, replace: true },
        );
    }

    function exportCsv() {
        if (items.data.length === 0) {
            triggerPopup('Error', 'No records found to export.', 'error');
            return;
        }
        const params = buildFilterParams(
            search,
            selectedBranch,
            selectedDepartment,
            selectedFiscalMonth,
            selectedFiscalYear,
            selectedSubmitter,
        );
        const queryString = new URLSearchParams(params as any).toString();
        window.location.href = `/budget/expense-budget/export?${queryString}`;
    }

    function startJournalizedSync() {
        setSyncing(true);
        router.post(
            '/budget/expense-budget/sync-journalized-expense',
            {},
            {
                preserveScroll: true,
                onFinish: () => setSyncing(false),
            },
        );
    }

    function confirmDeleteItem() {
        if (deleteItemId === null) {
            return;
        }

        router.delete(`/budget/expense-budget/items/${deleteItemId}`, {
            onSuccess: () => setDeleteItemId(null),
        });
    }

    async function openHistoryDialog(item: ExpenseBudgetRow) {
        setHistoryItem(item);
        setHistoryData(null);
        setHistoryLoading(true);

        try {
            const response = await fetch(`/budget/expense-budget/items/${item.id}/activity-logs`);

            if (!response.ok) {
                if (response.status === 403) {
                    throw new Error('You can only view activity history for your own branch or department.');
                }

                throw new Error('Failed to load activity history.');
            }

            const data = (await response.json()) as ActivityLogResponse;
            setHistoryData(data);
        } catch (error) {
            triggerPopup('Error', error instanceof Error ? error.message : 'Failed to load activity history.', 'error');
            setHistoryItem(null);
        } finally {
            setHistoryLoading(false);
        }
    }

    function closeHistoryDialog() {
        setHistoryItem(null);
        setHistoryData(null);
        setHistoryLoading(false);
    }

    function openEditDialog(item: ExpenseBudgetRow) {
        setEditingItem(item);
        setEditForm({
            fiscal_year_id: String(item.fiscal_year_id),
            fiscal_month_id: String(item.fiscal_month_id),
            branch_id: String(item.branch_id),
            department_id: item.department_id ? String(item.department_id) : '',
            expense_item_id: item.expense_item_id,
            planned_budget: formatCurrency(item.planned_budget),
        });
        setOpenEditBranch(false);
        setOpenEditDepartment(false);
        setOpenEditExpenseItem(false);
    }

    function closeEditDialog() {
        setEditingItem(null);
        setEditForm(null);
        setOpenEditBranch(false);
        setOpenEditDepartment(false);
        setOpenEditExpenseItem(false);
    }

    function handleEditBranchSelect(branch: BranchOption) {
        if (!editForm) {
            return;
        }

        const headOffice = isHeadOfficeBranch(branch);

        setEditForm({
            ...editForm,
            branch_id: String(branch.id),
            department_id: headOffice ? editForm.department_id : '',
        });
        setOpenEditBranch(false);
    }

    function handleEditDepartmentSelect(department: DepartmentOption) {
        if (!editForm) {
            return;
        }

        setEditForm({
            ...editForm,
            department_id: String(department.id),
        });
        setOpenEditDepartment(false);
    }

    function submitEditItem(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!editingItem || !editForm) {
            return;
        }

        if (canEditDepartment && !editForm.department_id) {
            triggerPopup('Error', 'The department field is required when the selected branch is Head Office.', 'error');
            return;
        }

        const parsedBudget = parseFormattedNumber(editForm.planned_budget);
        if (Number.isNaN(parsedBudget) || parsedBudget < 0) {
            triggerPopup('Error', 'Please enter a valid planned budget.', 'error');
            return;
        }

        setEditProcessing(true);

        router.patch(
            `/budget/expense-budget/items/${editingItem.id}`,
            {
                fiscal_year_id: editForm.fiscal_year_id,
                fiscal_month_id: editForm.fiscal_month_id,
                branch_id: editForm.branch_id,
                department_id: canEditDepartment ? editForm.department_id : null,
                expense_item_id: editForm.expense_item_id,
                planned_budget: parsedBudget,
            },
            {
                preserveScroll: true,
                onSuccess: () => closeEditDialog(),
                onFinish: () => setEditProcessing(false),
            },
        );
    }

    const defaultFiscalYear = currentFiscalYearId ? String(currentFiscalYearId) : 'all';
    const defaultFiscalMonth = currentFiscalMonthId ? String(currentFiscalMonthId) : 'all';
    const hasActiveFilters =
        search !== '' ||
        selectedBranch !== 'all' ||
        selectedDepartment !== 'all' ||
        selectedFiscalMonth !== defaultFiscalMonth ||
        selectedFiscalYear !== defaultFiscalYear ||
        selectedSubmitter !== 'all';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="View Expense Budget" />

            <div className="flex h-full flex-1 flex-col overflow-x-auto px-4 pb-4">
                <Card className="gap-0 py-4">
                    <CardHeader className="gap-3 pb-3">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <CardTitle className="flex items-center gap-2">
                                <Filter className="size-4 text-muted-foreground" />
                                Filters
                            </CardTitle>
                            <div className="flex flex-wrap items-center justify-end gap-3">
                                {canSyncJournalizedExpenses && journalizedSync && (
                                    <p className="max-w-md text-right text-sm text-slate-500 dark:text-slate-400">
                                        {journalizedSync.status === 'running' && (
                                            <>
                                                Sync in progress
                                                {journalizedSync.triggered_by ? `, started by ${journalizedSync.triggered_by}` : ''}
                                                {journalizedSync.started_at ? ` at ${journalizedSync.started_at}` : ''}.
                                            </>
                                        )}
                                        {journalizedSync.status === 'succeeded' && (
                                            <>Last sync succeeded{journalizedSync.finished_at ? ` at ${journalizedSync.finished_at}` : ''}.</>
                                        )}
                                        {journalizedSync.status === 'failed' && (
                                            <>
                                                Last sync failed{journalizedSync.finished_at ? ` at ${journalizedSync.finished_at}` : ''}.
                                                {journalizedSync.output_excerpt ? ` ${journalizedSync.output_excerpt}` : ''}
                                            </>
                                        )}
                                    </p>
                                )}
                                {canSyncJournalizedExpenses && (
                                    <Button
                                        type="button"
                                        disabled={syncing || journalizedSync?.status === 'running'}
                                        onClick={startJournalizedSync}
                                        className="bg-sky-700 text-white shadow-sm hover:bg-sky-800 disabled:opacity-60"
                                    >
                                        <RefreshCw className={cn('mr-1.5 size-4', (syncing || journalizedSync?.status === 'running') && 'animate-spin')} />
                                        {syncing || journalizedSync?.status === 'running' ? 'Syncing…' : 'Sync journalized expenses'}
                                    </Button>
                                )}
                                <Button onClick={exportCsv} className="bg-green-600 text-white hover:bg-green-700">
                                    📥 Export CSV
                                </Button>
                            </div>
                        </div>
                        <div className="flex flex-wrap items-end gap-3">
                            <Input
                                value={search}
                                onChange={handleSearchChange}
                                placeholder="Search by expense item"
                                className="max-w-xs"
                            />
                            <div className="flex flex-wrap gap-2">
                                <Popover open={openBranchFilter} onOpenChange={setOpenBranchFilter}>
                                    <PopoverTrigger asChild>
                                        <Button
                                            variant="outline"
                                            role="combobox"
                                            className="w-[180px] justify-between font-normal"
                                        >
                                            {selectedBranchOption?.name ?? 'All Branches/HO'}
                                            <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                        </Button>
                                    </PopoverTrigger>
                                    <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
                                        <Command>
                                            <CommandInput placeholder="Search branches..." />
                                            <CommandList className="max-h-60">
                                                <CommandEmpty>No branches found.</CommandEmpty>
                                                <CommandGroup>
                                                    <CommandItem
                                                        value="All Branches/HO"
                                                        onSelect={() => handleBranchFilterSelect('all')}
                                                    >
                                                        <Check
                                                            className={cn(
                                                                'mr-2 size-4',
                                                                selectedBranch === 'all' ? 'opacity-100' : 'opacity-0',
                                                            )}
                                                        />
                                                        All Branches/HO
                                                    </CommandItem>
                                                    {branches.map((branch) => (
                                                        <CommandItem
                                                            key={branch.id}
                                                            value={branch.name}
                                                            onSelect={() => handleBranchFilterSelect(branch.id.toString())}
                                                        >
                                                            <Check
                                                                className={cn(
                                                                    'mr-2 size-4',
                                                                    selectedBranch === branch.id.toString()
                                                                        ? 'opacity-100'
                                                                        : 'opacity-0',
                                                                )}
                                                            />
                                                            {branch.name}
                                                        </CommandItem>
                                                    ))}
                                                </CommandGroup>
                                            </CommandList>
                                        </Command>
                                    </PopoverContent>
                                </Popover>

                                <Popover open={openDepartmentFilter} onOpenChange={setOpenDepartmentFilter}>
                                    <div className={cn(!canFilterByDepartment && 'cursor-not-allowed')}>
                                        <PopoverTrigger asChild>
                                            <Button
                                                variant="outline"
                                                role="combobox"
                                                className="w-[180px] justify-between font-normal"
                                                disabled={!canFilterByDepartment}
                                            >
                                                {selectedDepartmentOption?.name ?? 'All Departments'}
                                                <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                            </Button>
                                        </PopoverTrigger>
                                    </div>
                                    <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
                                        <Command>
                                            <CommandInput placeholder="Search departments..." />
                                            <CommandList className="max-h-60">
                                                <CommandEmpty>No departments found.</CommandEmpty>
                                                <CommandGroup>
                                                    <CommandItem
                                                        value="All Departments"
                                                        onSelect={() => handleDepartmentFilterSelect('all')}
                                                    >
                                                        <Check
                                                            className={cn(
                                                                'mr-2 size-4',
                                                                selectedDepartment === 'all' ? 'opacity-100' : 'opacity-0',
                                                            )}
                                                        />
                                                        All Departments
                                                    </CommandItem>
                                                    {departments.map((department) => (
                                                        <CommandItem
                                                            key={department.id}
                                                            value={department.name}
                                                            onSelect={() =>
                                                                handleDepartmentFilterSelect(department.id.toString())
                                                            }
                                                        >
                                                            <Check
                                                                className={cn(
                                                                    'mr-2 size-4',
                                                                    selectedDepartment === department.id.toString()
                                                                        ? 'opacity-100'
                                                                        : 'opacity-0',
                                                                )}
                                                            />
                                                            {department.name}
                                                        </CommandItem>
                                                    ))}
                                                </CommandGroup>
                                            </CommandList>
                                        </Command>
                                    </PopoverContent>
                                </Popover>
                                <Select value={selectedFiscalYear} onValueChange={handleFiscalYearChange}>
                                    <SelectTrigger className="w-[180px]">
                                        <SelectValue placeholder="All Fiscal Years" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All Fiscal Years</SelectItem>
                                        {fiscalYears.map((year) => (
                                            <SelectItem key={year.id} value={year.id.toString()}>
                                                {year.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select value={selectedFiscalMonth} onValueChange={handleFiscalMonthChange}>
                                    <SelectTrigger className="w-[180px]">
                                        <SelectValue placeholder="All Fiscal Months" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">All Fiscal Months</SelectItem>
                                        {filteredFiscalMonths.map((month) => (
                                            <SelectItem key={month.id} value={month.id.toString()}>
                                                {month.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Popover open={openSubmitterFilter} onOpenChange={setOpenSubmitterFilter}>
                                    <PopoverTrigger asChild>
                                        <Button
                                            variant="outline"
                                            role="combobox"
                                            className="w-[180px] justify-between font-normal"
                                        >
                                            {selectedSubmitterOption?.name ?? 'All Submitters'}
                                            <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                        </Button>
                                    </PopoverTrigger>
                                    <PopoverContent className="w-[var(--radix-popover-trigger-width)] p-0" align="start">
                                        <Command>
                                            <CommandInput placeholder="Search submitters..." />
                                            <CommandList className="max-h-60">
                                                <CommandEmpty>No submitters found.</CommandEmpty>
                                                <CommandGroup>
                                                    <CommandItem
                                                        value="All Submitters"
                                                        onSelect={() => handleSubmitterFilterSelect('all')}
                                                    >
                                                        <Check
                                                            className={cn(
                                                                'mr-2 size-4',
                                                                selectedSubmitter === 'all' ? 'opacity-100' : 'opacity-0',
                                                            )}
                                                        />
                                                        All Submitters
                                                    </CommandItem>
                                                    {submitters.map((submitter) => (
                                                        <CommandItem
                                                            key={submitter.id}
                                                            value={submitter.name}
                                                            onSelect={() => handleSubmitterFilterSelect(submitter.id.toString())}
                                                        >
                                                            <Check
                                                                className={cn(
                                                                    'mr-2 size-4',
                                                                    selectedSubmitter === submitter.id.toString()
                                                                        ? 'opacity-100'
                                                                        : 'opacity-0',
                                                                )}
                                                            />
                                                            {submitter.name}
                                                        </CommandItem>
                                                    ))}
                                                </CommandGroup>
                                            </CommandList>
                                        </Command>
                                    </PopoverContent>
                                </Popover>
                                {hasActiveFilters && (
                                    <Button type="button" variant="secondary" onClick={clearFilters}>
                                        <X className="mr-1 size-4" />
                                        Clear Filters
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="pt-3">
                        {totalPlannedBudget !== undefined && totalPlannedBudget !== null && (
                            <div className="mb-4 flex flex-col items-end gap-1 font-semibold text-lg text-slate-700 dark:text-slate-300">
                                <div>Total Planned Budget: {formatCurrency(totalPlannedBudget)}</div>
                                {totalUsage && (
                                    <div className={cn('rounded px-2 py-0.5 text-base', usageToneClass(totalUsage.tone))}>
                                        Total Usage: {formatCurrency(totalUsage.amount)} ({formatUsagePercent(totalUsage.percent)})
                                    </div>
                                )}
                            </div>
                        )}
                        <p className="mb-3 text-sm text-slate-500 dark:text-slate-400">
                            Usage is the journalized expense for that branch, account, and fiscal month. Green is under{' '}
                            {usageNearFromPercent}% of the planned budget, amber is {usageNearFromPercent}% to 100%, and red is over the planned budget.
                        </p>
                        <Table>
                            <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">Fiscal Month</TableHead>
                                    <TableHead className="font-bold text-white">Fiscal Year</TableHead>
                                    <TableHead className="font-bold text-white">Branch</TableHead>
                                    <TableHead className="font-bold text-white">Department</TableHead>
                                    <TableHead className="font-bold text-white">Expense Item</TableHead>
                                    <TableHead className="font-bold text-white">Planned Budget</TableHead>
                                    <TableHead
                                        className="font-bold text-white"
                                        title={`Journalized expense for this branch, account, and month. Green is under ${usageNearFromPercent}% of planned budget, amber is ${usageNearFromPercent}% to 100%, red is over budget.`}
                                    >
                                        Usage(% of budget)
                                    </TableHead>
                                    <TableHead className="font-bold text-white">Submitted By</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {items.data.map((item) => (
                                    <TableRow key={item.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{item.fiscal_month ?? 'N/A'}</TableCell>
                                        <TableCell>{item.fiscal_year ?? 'N/A'}</TableCell>
                                        <TableCell>{item.branch ?? 'N/A'}</TableCell>
                                        <TableCell>{item.department ?? '-'}</TableCell>
                                        <TableCell>{item.expense_item ?? 'N/A'}</TableCell>
                                        <TableCell>{formatCurrency(item.planned_budget)}</TableCell>
                                        <TableCell>
                                            <span
                                                className={cn(
                                                    'inline-flex rounded px-2 py-0.5 font-medium tabular-nums',
                                                    usageToneClass(item.usage_tone),
                                                )}
                                            >
                                                {formatCurrency(item.usage_amount)} ({formatUsagePercent(item.usage_percent)})
                                            </span>
                                        </TableCell>
                                        <TableCell>{item.submitted_by ?? 'N/A'}</TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                {item.can_view_history && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        title="History"
                                                        aria-label="History"
                                                        onClick={() => openHistoryDialog(item)}
                                                    >
                                                        <History className="size-4" />
                                                    </Button>
                                                )}
                                                {canManageExpenseBudget && (
                                                    <>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => openEditDialog(item)}
                                                        >
                                                            Edit
                                                        </Button>
                                                        <Button
                                                            variant="destructive"
                                                            size="sm"
                                                            onClick={() => setDeleteItemId(item.id)}
                                                        >
                                                            Delete
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {items.data.length > 0 ? (
                        <TablePagination total={items.total} from={items.from} to={items.to} links={items.links} />
                    ) : (
                        <div className="flex h-full items-center justify-center py-8">No Results Found!</div>
                    )}
                </Card>
            </div>

            <Dialog open={deleteItemId !== null} onOpenChange={(open) => !open && setDeleteItemId(null)}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-destructive">
                            <Trash2 className="size-5" />
                            Delete Expense Budget Item
                        </DialogTitle>
                        <DialogDescription className="pt-1">
                            Are you sure you want to delete this expense budget row? This action cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2 mt-2">
                        <Button variant="ghost" onClick={() => setDeleteItemId(null)}>
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={confirmDeleteItem}>
                            <Trash2 className="size-4 mr-1.5" />
                            Delete
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={editingItem !== null} onOpenChange={(open) => !open && closeEditDialog()}>
                <DialogContent
                    className="overflow-visible sm:max-w-2xl"
                    onInteractOutside={(event) => {
                        const target = event.target as HTMLElement | null;

                        if (target?.closest('[data-radix-popper-content-wrapper], [data-radix-popover-content]')) {
                            event.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>Edit Expense Budget Item</DialogTitle>
                        <DialogDescription>
                            Update expense budget details for this row.
                        </DialogDescription>
                    </DialogHeader>
                    {editForm && (
                        <form className="space-y-4" onSubmit={submitEditItem}>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="edit-fiscal-year">
                                        Fiscal Year <span className="text-red-500">*</span>
                                    </Label>
                                    <Select
                                        value={editForm.fiscal_year_id}
                                        onValueChange={(value) =>
                                            setEditForm({
                                                ...editForm,
                                                fiscal_year_id: value,
                                                fiscal_month_id: '',
                                            })
                                        }
                                    >
                                        <SelectTrigger id="edit-fiscal-year">
                                            <SelectValue placeholder="Select fiscal year" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {fiscalYears.map((year) => (
                                                <SelectItem key={year.id} value={String(year.id)}>
                                                    {year.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="edit-fiscal-month">
                                        Fiscal Month <span className="text-red-500">*</span>
                                    </Label>
                                    <Select
                                        value={editForm.fiscal_month_id}
                                        onValueChange={(value) =>
                                            setEditForm({ ...editForm, fiscal_month_id: value })
                                        }
                                        disabled={!editForm.fiscal_year_id}
                                    >
                                        <SelectTrigger id="edit-fiscal-month">
                                            <SelectValue
                                                placeholder={
                                                    editForm.fiscal_year_id
                                                        ? 'Select fiscal month'
                                                        : 'Select fiscal year first'
                                                }
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {editFilteredFiscalMonths.map((month) => (
                                                <SelectItem key={month.id} value={String(month.id)}>
                                                    {month.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-2">
                                    <Label>
                                        Branch <span className="text-red-500">*</span>
                                    </Label>
                                    <Popover modal={false} open={openEditBranch} onOpenChange={setOpenEditBranch}>
                                        <PopoverTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                role="combobox"
                                                className="w-full justify-between font-normal"
                                            >
                                                {editBranchOption?.name ?? 'Select branch...'}
                                                <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                            </Button>
                                        </PopoverTrigger>
                                        <PopoverContent
                                            portalled={false}
                                            className="z-[100] w-[var(--radix-popover-trigger-width)] p-0"
                                            align="start"
                                        >
                                            <Command>
                                                <CommandInput placeholder="Search branches..." />
                                                <CommandList className="max-h-60">
                                                    <CommandEmpty>No branches found.</CommandEmpty>
                                                    <CommandGroup>
                                                        {branches.map((branch) => (
                                                            <CommandItem
                                                                key={branch.id}
                                                                value={branch.name}
                                                                className="cursor-pointer"
                                                                onSelect={() => handleEditBranchSelect(branch)}
                                                                onClick={() => handleEditBranchSelect(branch)}
                                                            >
                                                                <Check
                                                                    className={cn(
                                                                        'mr-2 size-4',
                                                                        editForm.branch_id === String(branch.id)
                                                                            ? 'opacity-100'
                                                                            : 'opacity-0',
                                                                    )}
                                                                />
                                                                {branch.name}
                                                            </CommandItem>
                                                        ))}
                                                    </CommandGroup>
                                                </CommandList>
                                            </Command>
                                        </PopoverContent>
                                    </Popover>
                                </div>

                                <div className="space-y-2">
                                    <Label>
                                        Department {canEditDepartment && <span className="text-red-500">*</span>}
                                    </Label>
                                    <Popover modal={false} open={openEditDepartment} onOpenChange={setOpenEditDepartment}>
                                        <PopoverTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                role="combobox"
                                                className="w-full justify-between font-normal"
                                                disabled={!canEditDepartment}
                                            >
                                                {editForm.department_id
                                                    ? departments.find(
                                                        (department) =>
                                                            department.id.toString() === editForm.department_id,
                                                    )?.name
                                                    : 'Select Department'}
                                                <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                            </Button>
                                        </PopoverTrigger>
                                        <PopoverContent
                                            portalled={false}
                                            className="z-[100] w-[var(--radix-popover-trigger-width)] p-0"
                                            align="start"
                                        >
                                            <Command>
                                                <CommandInput placeholder="Search departments..." />
                                                <CommandList className="max-h-60">
                                                    <CommandEmpty>No departments found.</CommandEmpty>
                                                    <CommandGroup>
                                                        {departments.map((department) => (
                                                            <CommandItem
                                                                key={department.id}
                                                                value={department.name}
                                                                className="cursor-pointer"
                                                                onSelect={() => handleEditDepartmentSelect(department)}
                                                                onClick={() => handleEditDepartmentSelect(department)}
                                                            >
                                                                <Check
                                                                    className={cn(
                                                                        'mr-2 size-4',
                                                                        editForm.department_id === String(department.id)
                                                                            ? 'opacity-100'
                                                                            : 'opacity-0',
                                                                    )}
                                                                />
                                                                {department.name}
                                                            </CommandItem>
                                                        ))}
                                                    </CommandGroup>
                                                </CommandList>
                                            </Command>
                                        </PopoverContent>
                                    </Popover>
                                </div>

                                <div className="space-y-2">
                                    <Label>
                                        Expense Item <span className="text-red-500">*</span>
                                    </Label>
                                    <Popover modal={false} open={openEditExpenseItem} onOpenChange={setOpenEditExpenseItem}>
                                        <PopoverTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                role="combobox"
                                                className="w-full justify-between font-normal"
                                            >
                                                {selectedEditExpenseItem?.name ?? 'Select expense item...'}
                                                <ChevronsUpDown className="ml-2 size-4 shrink-0 opacity-50" />
                                            </Button>
                                        </PopoverTrigger>
                                        <PopoverContent
                                            portalled={false}
                                            className="z-[100] w-[var(--radix-popover-trigger-width)] p-0"
                                            align="start"
                                        >
                                            <Command>
                                                <CommandInput placeholder="Search expense items..." />
                                                <CommandList className="max-h-60">
                                                    <CommandEmpty>No expense items found.</CommandEmpty>
                                                    <CommandGroup>
                                                        {expenseItems.map((expenseItem) => (
                                                            <CommandItem
                                                                key={expenseItem.id}
                                                                value={expenseItem.name}
                                                                className="cursor-pointer"
                                                                onSelect={() => {
                                                                    setEditForm({
                                                                        ...editForm,
                                                                        expense_item_id: expenseItem.id,
                                                                    });
                                                                    setOpenEditExpenseItem(false);
                                                                }}
                                                                onClick={() => {
                                                                    setEditForm({
                                                                        ...editForm,
                                                                        expense_item_id: expenseItem.id,
                                                                    });
                                                                    setOpenEditExpenseItem(false);
                                                                }}
                                                            >
                                                                <Check
                                                                    className={cn(
                                                                        'mr-2 size-4',
                                                                        editForm.expense_item_id === expenseItem.id
                                                                            ? 'opacity-100'
                                                                            : 'opacity-0',
                                                                    )}
                                                                />
                                                                {expenseItem.name}
                                                            </CommandItem>
                                                        ))}
                                                    </CommandGroup>
                                                </CommandList>
                                            </Command>
                                        </PopoverContent>
                                    </Popover>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="edit-planned-budget">
                                        Planned Budget <span className="text-red-500">*</span>
                                    </Label>
                                    <Input
                                        id="edit-planned-budget"
                                        value={editForm.planned_budget}
                                        onChange={(event) =>
                                            setEditForm({
                                                ...editForm,
                                                planned_budget: formatBudgetInput(event.target.value),
                                            })
                                        }
                                        placeholder="Enter planned budget"
                                        inputMode="decimal"
                                    />
                                </div>
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="ghost">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={editProcessing}>
                                    {editProcessing ? 'Saving...' : 'Save Changes'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            <Dialog open={historyItem !== null} onOpenChange={(open) => !open && closeHistoryDialog()}>
                <DialogContent className="flex max-h-[85vh] flex-col overflow-hidden sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <History className="size-5 text-muted-foreground" />
                            Activity History
                        </DialogTitle>
                        <DialogDescription>
                            {historyData?.item
                                ? `${historyData.item.expense_item ?? 'Expense item'} · ${historyData.item.fiscal_month ?? 'N/A'} / ${historyData.item.fiscal_year ?? 'N/A'} · ${historyData.item.branch ?? 'N/A'}${historyData.item.department ? ` (${historyData.item.department})` : ''}`
                                : historyItem
                                    ? `${historyItem.expense_item ?? 'Expense item'} · ${historyItem.fiscal_month ?? 'N/A'} / ${historyItem.fiscal_year ?? 'N/A'}`
                                    : 'Expense budget item activity'}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="min-h-0 flex-1 overflow-y-auto pr-1">
                        {historyLoading ? (
                            <div className="py-10 text-center text-sm text-muted-foreground">Loading activity history...</div>
                        ) : historyData && historyData.logs.length > 0 ? (
                            <div className="relative space-y-4 before:absolute before:inset-y-0 before:left-[17px] before:w-0.5 before:bg-muted">
                                {historyData.logs.map((log) => {
                                    const ActionIcon = getActivityIcon(log.action);

                                    return (
                                        <div key={log.id} className="relative pl-10">
                                            <div className="absolute top-1 left-0 flex size-9 items-center justify-center rounded-full border bg-background shadow-sm">
                                                <ActionIcon className="size-4 text-muted-foreground" />
                                            </div>
                                            <div className="flex flex-col rounded-lg border bg-card p-3 shadow-sm">
                                                <div className="mb-1 flex items-center justify-between gap-2">
                                                    <span className="text-sm font-semibold">
                                                        {formatActivityAction(log.action)}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {formatActivityTimestamp(log.created_at)}
                                                    </span>
                                                </div>
                                                <p className="text-sm text-foreground">{log.summary}</p>
                                                <p className="mt-2 text-xs text-muted-foreground">
                                                    By{' '}
                                                    <span className="font-medium text-foreground">
                                                        {log.user?.name ?? 'System'}
                                                    </span>
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="py-10 text-center text-sm italic text-muted-foreground">
                                No activity recorded for this item yet.
                            </div>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={closeHistoryDialog}>
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <PopupComponent />
        </AppLayout>
    );
}
