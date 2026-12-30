import { evaluationStatusClass, evaluationStatusLabel } from '@/components/evaluation/response-detail';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation Completion', href: '/evaluation/completion' }];

type Task = {
    period_name: string;
    group_name: string;
    purpose_label: string;
    unit_name: string | null;
    evaluator_name: string;
    evaluator_position: string | null;
    evaluatee_name: string;
    evaluatee_position: string | null;
    branch_name: string | null;
    status: string;
};

export default function EvaluationCompletionIndex({
    tasks,
    periods,
    summary,
    request,
}: {
    tasks: Task[];
    periods: Array<{ id: number; name: string; status: string }>;
    summary: { total: number; pending: number; submitted: number };
    request?: { eval_period_id?: number | string | null; status?: string };
}) {
    const [periodId, setPeriodId] = useState(request?.eval_period_id ? String(request.eval_period_id) : 'all');
    const [status, setStatus] = useState(request?.status === 'pending' || request?.status === 'submitted' ? request.status : 'all');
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

    function applyFilters() {
        router.get('/evaluation/completion', {
            eval_period_id: !periodId || periodId === 'all' ? 'all' : periodId,
            status: !status || status === 'all' ? 'all' : status,
        }, { preserveState: true, replace: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Completion" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <Card className="py-3 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-sm text-muted-foreground">Expected</p>
                            <p className="text-2xl font-semibold">{summary.total}</p>
                        </CardContent>
                    </Card>
                    <Card className="py-3 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-sm text-muted-foreground">Pending</p>
                            <p className="text-2xl font-semibold">{summary.pending}</p>
                        </CardContent>
                    </Card>
                    <Card className="py-3 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-sm text-muted-foreground">Submitted</p>
                            <p className="text-2xl font-semibold">{summary.submitted}</p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Completion</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            <div className="w-44">
                                <SearchableSelect
                                    options={periodOptions}
                                    value={periodId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setPeriodId(next);
                                        router.get('/evaluation/completion', {
                                            eval_period_id: next,
                                            status: !status || status === 'all' ? 'all' : status,
                                        }, { preserveState: true, replace: true });
                                    }}
                                    placeholder="Period"
                                    searchPlaceholder="Search periods..."
                                    emptyText="No period found."
                                    allowAll
                                    allLabel="All periods"
                                    maxDisplay={periodOptions.length || 1}
                                />
                            </div>
                            <div className="w-44">
                                <SearchableSelect
                                    options={statusOptions}
                                    value={status}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setStatus(next);
                                        router.get('/evaluation/completion', {
                                            eval_period_id: !periodId || periodId === 'all' ? 'all' : periodId,
                                            status: next,
                                        }, { preserveState: true, replace: true });
                                    }}
                                    placeholder="Status"
                                    searchPlaceholder="Search status..."
                                    emptyText="No status found."
                                    maxDisplay={statusOptions.length || 1}
                                />
                            </div>
                            <Button variant="secondary" onClick={applyFilters}>Filter</Button>
                        </div>
                    </CardHeader>
                    <hr />
                    <CardContent>
                        <Table>
                            <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">ID</TableHead>
                                    <TableHead className="font-bold text-white">Evaluator</TableHead>
                                    <TableHead className="font-bold text-white">Evaluatee</TableHead>
                                    <TableHead className="font-bold text-white">Group</TableHead>
                                    <TableHead className="font-bold text-white">Period</TableHead>
                                    <TableHead className="font-bold text-white">Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {tasks.map((task, index) => (
                                    <TableRow key={`${task.evaluator_name}-${task.evaluatee_name}-${task.group_name}-${index}`} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{index + 1}</TableCell>
                                        <TableCell>
                                            <div className="font-medium">{task.evaluator_name}</div>
                                            <div className="text-xs text-muted-foreground">{task.evaluator_position}</div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-medium">{task.evaluatee_name}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {task.evaluatee_position}{task.branch_name ? ` · ${task.branch_name}` : ''}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div>{task.group_name}</div>
                                            <div className="text-xs text-muted-foreground">{task.purpose_label}{task.unit_name ? ` · ${task.unit_name}` : ''}</div>
                                        </TableCell>
                                        <TableCell>{task.period_name}</TableCell>
                                        <TableCell>
                                            <span className={`rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass(task.status)}`}>
                                                {evaluationStatusLabel(task.status)}
                                            </span>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {tasks.length === 0 && (
                        <div className="flex h-full items-center justify-center p-8">No expected evaluations for this period.</div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
