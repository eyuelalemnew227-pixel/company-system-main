import TablePagination from '@/components/table-pagination';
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
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rejected Evaluations', href: '/evaluation/rejected' }];

export default function EvaluationRejectedIndex({
    responses,
    periods,
    purposes,
    request,
}: {
    responses: any;
    periods: Array<{ id: number; name: string }>;
    purposes: Record<string, string>;
    request?: { search?: string; eval_period_id?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const [search, setSearch] = useState(request?.search ?? '');
    const [periodId, setPeriodId] = useState(request?.eval_period_id ?? 'all');
    const [showForceAcceptDialog, setShowForceAcceptDialog] = useState(false);
    const [showCancelDialog, setShowCancelDialog] = useState(false);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const periodOptions = useMemo(
        () => sortedSelectOptions(periods.map((period) => ({ id: period.id, name: period.name }))),
        [periods],
    );

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    function applyFilters(next: Partial<{ search: string; periodId: string }> = {}) {
        const selected = { search, periodId, ...next };
        router.get('/evaluation/rejected', {
            search: selected.search,
            eval_period_id: selected.periodId || 'all',
        }, { preserveState: true, replace: true });
    }

    function confirmForceAccept() {
        if (!selectedId) return;
        router.post(`/evaluation/rejected/${selectedId}/approve`, {}, {
            preserveScroll: true,
            onSuccess: () => {
                setShowForceAcceptDialog(false);
                setSelectedId(null);
            },
        });
    }

    function confirmCancel() {
        if (!selectedId) return;
        router.delete(`/evaluation/rejected/${selectedId}`, {
            preserveScroll: true,
            onSuccess: () => {
                setShowCancelDialog(false);
                setSelectedId(null);
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rejected Evaluations" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Rejected Evaluations</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search evaluator or evaluatee..."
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
                                    <TableHead className="font-bold text-white">Evaluatee</TableHead>
                                    <TableHead className="font-bold text-white">Evaluator</TableHead>
                                    <TableHead className="font-bold text-white">Group</TableHead>
                                    <TableHead className="font-bold text-white">Period</TableHead>
                                    <TableHead className="font-bold text-white">Score</TableHead>
                                    <TableHead className="font-bold text-white">Rejected At</TableHead>
                                    <TableHead className="font-bold text-white">Reason</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {responses.data.map((response: any, index: number) => (
                                    <TableRow key={response.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{(responses.from ?? 0) + index}</TableCell>
                                        <TableCell>{response.evaluatee_unit?.name ?? `${response.evaluatee?.first_name ?? ''} ${response.evaluatee?.last_name ?? ''}`.trim()}</TableCell>
                                        <TableCell>{`${response.evaluator?.first_name ?? ''} ${response.evaluator?.last_name ?? ''}`.trim()}</TableCell>
                                        <TableCell>
                                            <div>{response.group?.name ?? '—'}</div>
                                            <div className="text-xs text-muted-foreground">{purposes[response.group?.purpose] ?? response.group?.purpose}</div>
                                        </TableCell>
                                        <TableCell>{response.period?.evaluation_period_name ?? '—'}</TableCell>
                                        <TableCell>{response.total_score ?? '—'}</TableCell>
                                        <TableCell>{response.rejected_at ? new Date(response.rejected_at).toLocaleString() : '—'}</TableCell>
                                        <TableCell>
                                            {response.rejection_reason ? (
                                                <span className="block max-w-xs truncate" title={response.rejection_reason}>
                                                    {response.rejection_reason}
                                                </span>
                                            ) : (
                                                'No reason'
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                <Link href={`/evaluation/rejected/${response.id}`}>
                                                    <Button variant="outline" size="sm">View</Button>
                                                </Link>
                                                <Button
                                                    size="sm"
                                                    className="bg-green-600 hover:bg-green-700"
                                                    onClick={() => {
                                                        setSelectedId(response.id);
                                                        setShowForceAcceptDialog(true);
                                                    }}
                                                >
                                                    <CheckCircle className="mr-1 h-4 w-4" />
                                                    Force Accept
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="destructive"
                                                    onClick={() => {
                                                        setSelectedId(response.id);
                                                        setShowCancelDialog(true);
                                                    }}
                                                >
                                                    <Trash2 className="mr-1 h-4 w-4" />
                                                    Cancel
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {responses.data.length > 0 ? (
                        <TablePagination links={responses.links} total={responses.total} from={responses.from} to={responses.to} />
                    ) : (
                        <div className="flex h-full items-center justify-center p-8">No rejected evaluations found.</div>
                    )}
                </Card>
            </div>

            <Dialog open={showForceAcceptDialog} onOpenChange={setShowForceAcceptDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Force Accept Rejected Evaluation</DialogTitle>
                        <DialogDescription>
                            This keeps the scores and marks the evaluation as accepted.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setShowForceAcceptDialog(false)}>Cancel</Button>
                        <Button onClick={confirmForceAccept} className="bg-green-600 hover:bg-green-700">
                            <CheckCircle className="mr-2 h-4 w-4" />
                            Force Accept
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={showCancelDialog} onOpenChange={setShowCancelDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel Evaluation</DialogTitle>
                        <DialogDescription>
                            This permanently deletes the rejected evaluation so the evaluator can fill it again.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setShowCancelDialog(false)}>Keep</Button>
                        <Button variant="destructive" onClick={confirmCancel}>
                            <Trash2 className="mr-2 h-4 w-4" />
                            Delete Permanently
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
