import TablePagination from '@/components/table-pagination';
import { evaluationStatusClass, evaluationStatusLabel } from '@/components/evaluation/response-detail';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePermission } from '@/hooks/user-permissions';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Evaluation Records', href: '/evaluation/records' },
    { title: 'Deleted Records', href: '/evaluation/deleted' },
];

export default function EvaluationDeletedRecords({
    records,
    periods,
    purposes,
    request,
}: {
    records: any;
    periods: Array<{ id: number; name: string }>;
    purposes: Record<string, string>;
    request?: { search?: string; eval_period_id?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const [search, setSearch] = useState(request?.search ?? '');
    const [periodId, setPeriodId] = useState(request?.eval_period_id ?? 'all');
    const [restoreId, setRestoreId] = useState<number | null>(null);
    const [restoring, setRestoring] = useState(false);

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    const periodOptions = useMemo(
        () => sortedSelectOptions(periods.map((period) => ({ id: period.id, name: period.name }))),
        [periods],
    );

    function applyFilters(next: Partial<{ search: string; periodId: string }> = {}) {
        const selected = { search, periodId, ...next };
        router.get('/evaluation/deleted', {
            search: selected.search,
            eval_period_id: selected.periodId || 'all',
        }, { preserveState: true, replace: true });
    }

    function confirmRestore() {
        if (restoreId === null || restoring) return;
        setRestoring(true);
        router.post(`/evaluation/deleted/${restoreId}/restore`, {}, {
            onFinish: () => {
                setRestoring(false);
                setRestoreId(null);
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Deleted Evaluation Records" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Deleted Evaluation Records</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            <Link href="/evaluation/records">
                                <Button variant="outline">Back to Records</Button>
                            </Link>
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search evaluator, evaluatee, or deleted by..."
                                onKeyDown={(e) => { if (e.key === 'Enter') applyFilters(); }}
                            />
                            <div className="w-44">
                                <SearchableSelect
                                    options={periodOptions}
                                    value={periodId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setPeriodId(next);
                                        applyFilters({ periodId: next });
                                    }}
                                    placeholder="Period"
                                    searchPlaceholder="Search periods..."
                                    emptyText="No period found."
                                    allowAll
                                    allLabel="All periods"
                                    maxDisplay={periodOptions.length || 1}
                                />
                            </div>
                            <Button variant="secondary" onClick={() => applyFilters()}>Search</Button>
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
                                    <TableHead className="font-bold text-white">Score</TableHead>
                                    <TableHead className="font-bold text-white">Status</TableHead>
                                    <TableHead className="font-bold text-white">Deleted by</TableHead>
                                    <TableHead className="font-bold text-white">Deleted at</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {records.data.map((record: any, index: number) => (
                                    <TableRow key={record.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{(records.from ?? 0) + index}</TableCell>
                                        <TableCell>{`${record.evaluator?.first_name ?? ''} ${record.evaluator?.last_name ?? ''}`.trim() || '—'}</TableCell>
                                        <TableCell>{record.evaluatee_label || `${record.evaluatee?.first_name ?? ''} ${record.evaluatee?.last_name ?? ''}`.trim() || '—'}</TableCell>
                                        <TableCell>
                                            <div>{record.group?.name ?? '—'}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {purposes[record.group?.purpose] ?? record.group?.purpose ?? '—'}
                                            </div>
                                        </TableCell>
                                        <TableCell>{record.period?.evaluation_period_name ?? '—'}</TableCell>
                                        <TableCell>{record.response_data?.total_score ?? '—'}</TableCell>
                                        <TableCell>
                                            <span className={`rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass('submitted')}`}>
                                                {evaluationStatusLabel('submitted')}
                                            </span>
                                        </TableCell>
                                        <TableCell>{record.deleted_by_name ?? '—'}</TableCell>
                                        <TableCell>{record.deleted_at ? new Date(record.deleted_at).toLocaleString() : '—'}</TableCell>
                                        <TableCell>
                                            {can('restore deleted evaluations') ? (
                                                <Button variant="outline" size="sm" onClick={() => setRestoreId(record.id)}>Restore</Button>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {records.data.length > 0 ? (
                        <TablePagination links={records.links} total={records.total} from={records.from} to={records.to} />
                    ) : (
                        <div className="flex h-full items-center justify-center p-8">No deleted records found.</div>
                    )}
                </Card>
            </div>

            <Dialog open={restoreId !== null} onOpenChange={(open) => { if (!restoring && !open) setRestoreId(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Restore Evaluation Record</DialogTitle>
                        <DialogDescription>
                            This restores the evaluation record and its scores.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" disabled={restoring} onClick={() => setRestoreId(null)}>Keep Deleted</Button>
                        <Button disabled={restoring} onClick={confirmRestore}>Restore Record</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
