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
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation History', href: '/evaluation/fill/history' }];

export default function EvaluationFillHistory({
    responses,
    purposes,
    request,
}: {
    responses: any;
    purposes: Record<string, string>;
    request?: { search?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const [search, setSearch] = useState(request?.search ?? '');
    const [cancelId, setCancelId] = useState<number | null>(null);
    const [cancelling, setCancelling] = useState(false);

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    function handleSearch() {
        router.get('/evaluation/fill/history', { search }, { preserveState: true, replace: true });
    }

    function isEditable(response: any) {
        return response.period?.status === 'active';
    }

    function confirmCancel() {
        if (!cancelId || cancelling) return;
        setCancelling(true);
        router.delete(`/evaluation/fill/history/${cancelId}`, {
            onFinish: () => {
                setCancelling(false);
                setCancelId(null);
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation History" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Evaluation History</CardTitle>
                        <div className="flex gap-2">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search evaluatee..."
                                onKeyDown={(e) => { if (e.key === 'Enter') handleSearch(); }}
                            />
                            <Button variant="secondary" onClick={handleSearch}>Search</Button>
                        </div>
                    </CardHeader>
                    <hr />
                    <CardContent>
                        <Table>
                            <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">ID</TableHead>
                                    <TableHead className="font-bold text-white">Evaluatee</TableHead>
                                    <TableHead className="font-bold text-white">Position</TableHead>
                                    <TableHead className="font-bold text-white">Group</TableHead>
                                    <TableHead className="font-bold text-white">Period</TableHead>
                                    <TableHead className="font-bold text-white">Score</TableHead>
                                    <TableHead className="font-bold text-white">Status</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {responses.data.map((response: any, index: number) => (
                                    <TableRow key={response.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{(responses.from ?? 0) + index}</TableCell>
                                        <TableCell>{response.evaluatee_unit?.name ?? `${response.evaluatee?.first_name ?? ''} ${response.evaluatee?.last_name ?? ''}`.trim()}</TableCell>
                                        <TableCell>{response.evaluatee_unit_id ? 'Department' : (response.evaluatee_position?.title ?? '—')}</TableCell>
                                        <TableCell>
                                            <div>{response.group?.name ?? '—'}</div>
                                            <div className="text-xs text-muted-foreground">{purposes[response.group?.purpose] ?? response.group?.purpose}</div>
                                        </TableCell>
                                        <TableCell>{response.period?.evaluation_period_name ?? '—'}</TableCell>
                                        <TableCell>{response.total_score ?? '—'}</TableCell>
                                        <TableCell>
                                            <span className={`rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass('submitted')}`}>
                                                {evaluationStatusLabel('submitted')}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap items-center gap-1">
                                                <Link href={`/evaluation/fill/history/${response.id}`}>
                                                    <Button variant="outline" size="sm">View</Button>
                                                </Link>
                                                {isEditable(response) ? (
                                                    <>
                                                        <Link href={`/evaluation/fill/history/${response.id}/edit`}>
                                                            <Button variant="outline" size="sm">Edit</Button>
                                                        </Link>
                                                        <Button variant="destructive" size="sm" onClick={() => setCancelId(response.id)}>Cancel</Button>
                                                    </>
                                                ) : null}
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
                        <div className="flex h-full items-center justify-center p-8">No submitted evaluations found.</div>
                    )}
                </Card>
            </div>

            <Dialog open={cancelId !== null} onOpenChange={(open) => { if (!open && !cancelling) setCancelId(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel Evaluation</DialogTitle>
                        <DialogDescription>
                            This moves the submitted evaluation to Deleted Records so you can fill it again. An administrator can restore it from there.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" disabled={cancelling} onClick={() => setCancelId(null)}>Keep</Button>
                        <Button variant="destructive" disabled={cancelling} onClick={confirmCancel}>Cancel Evaluation</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
