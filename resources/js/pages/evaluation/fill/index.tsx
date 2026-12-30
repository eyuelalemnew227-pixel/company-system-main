import { evaluationStatusClass, evaluationStatusLabel } from '@/components/evaluation/response-detail';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Fill Evaluation', href: '/evaluation/fill' }];

type Task = {
    key: string;
    period_id: number;
    period_name: string;
    group_id: number;
    group_name: string;
    purpose_label: string;
    unit_name: string | null;
    evaluator_position: string | null;
    evaluatee_assignment_id: number | null;
    evaluatee_unit_id?: number | null;
    fill_url: string;
    evaluatee_name: string;
    evaluatee_code: string | null;
    evaluatee_position: string | null;
    branch_id: number | null;
    branch_name: string | null;
    question_count: number;
    status: string;
    acceptance_status?: string | null;
    response_id: number | null;
    total_score: string | number | null;
};

export default function EvaluationFillIndex({
    tasks,
    periods,
    hasEmployee,
    request,
}: {
    tasks: Task[];
    periods: Array<{ id: number; name: string }>;
    hasEmployee: boolean;
    request?: { search?: string; eval_period_id?: string; status?: string; branch_id?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string } }>().props;
    const [search, setSearch] = useState(request?.search ?? '');
    const [periodId, setPeriodId] = useState(request?.eval_period_id ?? 'all');
    const [status, setStatus] = useState(request?.status === 'pending' || request?.status === 'submitted' ? request.status : 'all');
    const [branchId, setBranchId] = useState(request?.branch_id ?? 'all');
    const periodOptions = useMemo(
        () => sortedSelectOptions(periods.map((period) => ({ id: period.id, name: period.name }))),
        [periods],
    );
    const statusOptions = useMemo(
        () => sortedSelectOptions([
            { id: 'all', name: 'All' },
            { id: 'pending', name: 'Pending' },
            { id: 'submitted', name: 'Submitted' },
        ]),
        [],
    );
    const branchOptions = useMemo(
        () => sortedSelectOptions(
            Array.from(
                new Map(
                    tasks
                        .filter((task) => task.branch_id && task.branch_name)
                        .map((task) => [String(task.branch_id), { id: task.branch_id as number, name: task.branch_name as string }]),
                ).values(),
            ),
        ),
        [tasks],
    );
    const visibleTasks = useMemo(() => {
        const query = search.trim().toLowerCase();

        return tasks.filter((task) => {
            if (periodId && periodId !== 'all' && String(task.period_id) !== String(periodId)) {
                return false;
            }
            if (status && status !== 'all' && task.status !== status) {
                return false;
            }
            if (branchId && branchId !== 'all' && String(task.branch_id ?? '') !== String(branchId)) {
                return false;
            }
            if (!query) {
                return true;
            }

            return task.evaluatee_name.toLowerCase().includes(query)
                || (task.evaluatee_position ?? '').toLowerCase().includes(query)
                || task.group_name.toLowerCase().includes(query)
                || (task.unit_name ?? '').toLowerCase().includes(query)
                || (task.period_name ?? '').toLowerCase().includes(query)
                || (task.branch_name ?? '').toLowerCase().includes(query);
        });
    }, [tasks, periodId, status, branchId, search]);

    function fillStatus(task: Task) {
        return task.status === 'submitted' ? 'submitted' : 'pending';
    }

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
    }, [flash.message]);

    function applyFilters() {
        router.get('/evaluation/fill', {
            search,
            eval_period_id: periodId || 'all',
            status: status || 'all',
            branch_id: branchId || 'all',
        }, { preserveState: true, replace: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Fill Evaluation" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Fill Evaluation</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search evaluatee or group..."
                                onKeyDown={(e) => { if (e.key === 'Enter') applyFilters(); }}
                            />
                            <div className="w-44">
                                <SearchableSelect
                                    options={periodOptions}
                                    value={periodId}
                                    onValueChange={(value) => setPeriodId(value || 'all')}
                                    placeholder="Period"
                                    searchPlaceholder="Search periods..."
                                    emptyText="No period found."
                                    allowAll
                                    allLabel="All periods"
                                    maxDisplay={periodOptions.length || 1}
                                />
                            </div>
                            <div className="w-36">
                                <SearchableSelect
                                    options={statusOptions}
                                    value={status}
                                    onValueChange={(value) => setStatus(value || 'all')}
                                    placeholder="Status"
                                    searchPlaceholder="Search status..."
                                    emptyText="No status found."
                                    maxDisplay={statusOptions.length || 1}
                                />
                            </div>
                            {branchOptions.length > 0 && (
                                <div className="w-48">
                                    <SearchableSelect
                                        options={branchOptions}
                                        value={branchId}
                                        onValueChange={(value) => setBranchId(value || 'all')}
                                        placeholder="Branch"
                                        searchPlaceholder="Search branches..."
                                        emptyText="No branch found."
                                        allowAll
                                        allLabel="All branches"
                                        maxDisplay={branchOptions.length || 1}
                                    />
                                </div>
                            )}
                            <Button variant="secondary" onClick={applyFilters}>Search</Button>
                        </div>
                    </CardHeader>
                    <hr />
                    <CardContent>
                        {!hasEmployee ? (
                            <div className="p-8 text-center">Your account is not linked to an employee record.</div>
                        ) : (
                            <Table>
                                <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                    <TableRow>
                                        <TableHead className="font-bold text-white">ID</TableHead>
                                        <TableHead className="font-bold text-white">Evaluatee</TableHead>
                                        <TableHead className="font-bold text-white">Evaluatee Position</TableHead>
                                        <TableHead className="font-bold text-white">Your Position</TableHead>
                                        <TableHead className="font-bold text-white">Group</TableHead>
                                        <TableHead className="font-bold text-white">Period</TableHead>
                                        <TableHead className="font-bold text-white">Status</TableHead>
                                        <TableHead className="font-bold text-white">Actions</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {visibleTasks.map((task, index) => (
                                        <TableRow key={task.key} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                            <TableCell>{index + 1}</TableCell>
                                            <TableCell>
                                                <div className="font-medium">{task.evaluatee_name}</div>
                                                <div className="text-xs text-muted-foreground">{task.evaluatee_code}</div>
                                            </TableCell>
                                            <TableCell>
                                                {task.evaluatee_position}
                                                {task.branch_name ? ` · ${task.branch_name}` : ''}
                                            </TableCell>
                                            <TableCell>{task.evaluator_position}</TableCell>
                                            <TableCell>
                                                <div>{task.group_name}</div>
                                                <div className="text-xs text-muted-foreground">{task.purpose_label}{task.unit_name ? ` · ${task.unit_name}` : ''}</div>
                                            </TableCell>
                                            <TableCell>{task.period_name}</TableCell>
                                            <TableCell>
                                                <span className={`rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass(fillStatus(task))}`}>
                                                    {evaluationStatusLabel(fillStatus(task))}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                {task.status === 'submitted' && task.response_id ? (
                                                    <Link href={`/evaluation/fill/history/${task.response_id}`}>
                                                        <Button variant="outline" size="sm">View</Button>
                                                    </Link>
                                                ) : (
                                                    <Link href={task.fill_url}>
                                                        <Button variant="outline" size="sm">Fill</Button>
                                                    </Link>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                    {hasEmployee && visibleTasks.length === 0 && (
                        <div className="flex h-full items-center justify-center p-8">
                            {tasks.length === 0
                                ? 'No evaluations to fill. You need an active period, a position assignment, and a matching question group.'
                                : 'No evaluations match the selected filters.'}
                        </div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
