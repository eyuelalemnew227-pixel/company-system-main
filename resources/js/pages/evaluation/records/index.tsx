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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation Records', href: '/evaluation/records' }];

export default function EvaluationRecordsIndex({
    responses,
    periods,
    fiscalYears,
    units,
    branches,
    departments,
    purposes,
    request,
}: {
    responses: any;
    periods: Array<{ id: number; name: string; fiscal_year_id: number }>;
    fiscalYears: Array<{ id: number; name: string }>;
    units: Array<{ id: number; name: string }>;
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
    purposes: Record<string, string>;
    request?: {
        search?: string;
        fiscal_year_id?: string;
        eval_period_id?: string;
        eval_unit_id?: string;
        branch_id?: string;
        department_id?: string;
        purpose?: string;
    };
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const [search, setSearch] = useState(request?.search ?? '');
    const [fiscalYearId, setFiscalYearId] = useState(request?.fiscal_year_id ?? 'all');
    const [periodId, setPeriodId] = useState(request?.eval_period_id ?? 'all');
    const [unitId, setUnitId] = useState(request?.eval_unit_id ?? 'all');
    const [branchId, setBranchId] = useState(request?.branch_id ?? 'all');
    const [departmentId, setDepartmentId] = useState(request?.department_id ?? 'all');
    const [purpose, setPurpose] = useState(request?.purpose ?? 'all');
    const [deleteId, setDeleteId] = useState<number | null>(null);
    const [deleting, setDeleting] = useState(false);

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    const filteredPeriods = useMemo(() => {
        if (!fiscalYearId || fiscalYearId === 'all') return periods;
        return periods.filter((period) => String(period.fiscal_year_id) === String(fiscalYearId));
    }, [periods, fiscalYearId]);

    const fiscalYearOptions = useMemo(
        () => sortedSelectOptions(fiscalYears.map((year) => ({ id: year.id, name: year.name }))),
        [fiscalYears],
    );
    const periodOptions = useMemo(
        () => sortedSelectOptions(filteredPeriods.map((period) => ({ id: period.id, name: period.name }))),
        [filteredPeriods],
    );
    const unitOptions = useMemo(
        () => [
            { id: 'head_to_head', name: 'Department Head-to-head' },
            ...sortedSelectOptions(units.map((unit) => ({ id: unit.id, name: unit.name }))),
        ],
        [units],
    );
    const branchOptions = useMemo(
        () => sortedSelectOptions(branches.map((branch) => ({ id: branch.id, name: branch.name }))),
        [branches],
    );
    const departmentOptions = useMemo(
        () => sortedSelectOptions(departments.map((department) => ({ id: department.id, name: department.name }))),
        [departments],
    );
    const purposeOptions = useMemo(
        () => sortedSelectOptions(Object.entries(purposes).map(([value, label]) => ({ id: value, name: label }))),
        [purposes],
    );
    function handleFiscalYearChange(yearId: string) {
        const nextYear = yearId || 'all';
        setFiscalYearId(nextYear);
        let nextPeriod = periodId;
        if (nextYear !== 'all') {
            const inYear = periods.some((period) => String(period.fiscal_year_id) === nextYear && String(period.id) === periodId);
            if (!inYear) {
                nextPeriod = 'all';
                setPeriodId('all');
            }
        }
        applyFilters({ fiscalYearId: nextYear, periodId: nextPeriod });
    }

    function applyFilters(next: Partial<{
        search: string;
        fiscalYearId: string;
        periodId: string;
        unitId: string;
        branchId: string;
        departmentId: string;
        purpose: string;
    }> = {}) {
        const selected = {
            search,
            fiscalYearId,
            periodId,
            unitId,
            branchId,
            departmentId,
            purpose,
            ...next,
        };

        router.get('/evaluation/records', {
            search: selected.search,
            fiscal_year_id: selected.fiscalYearId || 'all',
            eval_period_id: selected.periodId || 'all',
            eval_unit_id: selected.unitId || 'all',
            branch_id: selected.branchId || 'all',
            department_id: selected.departmentId || 'all',
            purpose: selected.purpose || 'all',
        }, { preserveState: true, replace: true });
    }

    function confirmDelete() {
        if (deleteId === null || deleting) return;
        setDeleting(true);
        router.delete(`/evaluation/records/${deleteId}`, {
            onFinish: () => {
                setDeleting(false);
                setDeleteId(null);
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Records" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Evaluation Records</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            {can('view deleted evaluations') ? (
                                <Link href="/evaluation/deleted">
                                    <Button variant="outline">Deleted Records</Button>
                                </Link>
                            ) : null}
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search evaluator or evaluatee..."
                                onKeyDown={(e) => { if (e.key === 'Enter') applyFilters(); }}
                            />
                            <div className="w-40">
                                <SearchableSelect
                                    options={fiscalYearOptions}
                                    value={fiscalYearId}
                                    onValueChange={handleFiscalYearChange}
                                    placeholder="Fiscal year"
                                    searchPlaceholder="Search fiscal years..."
                                    emptyText="No fiscal year found."
                                    allowAll
                                    allLabel="All years"
                                    maxDisplay={fiscalYearOptions.length || 1}
                                />
                            </div>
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
                            <div className="w-44">
                                <SearchableSelect
                                    options={unitOptions}
                                    value={unitId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setUnitId(next);
                                        applyFilters({ unitId: next });
                                    }}
                                    placeholder="Unit"
                                    searchPlaceholder="Search units..."
                                    emptyText="No unit found."
                                    allowAll
                                    allLabel="All units"
                                    maxDisplay={unitOptions.length || 1}
                                />
                            </div>
                            <div className="w-40">
                                <SearchableSelect
                                    options={branchOptions}
                                    value={branchId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setBranchId(next);
                                        applyFilters({ branchId: next });
                                    }}
                                    placeholder="Branch"
                                    searchPlaceholder="Search branches..."
                                    emptyText="No branch found."
                                    allowAll
                                    allLabel="All branches"
                                    maxDisplay={branchOptions.length || 1}
                                />
                            </div>
                            <div className="w-44">
                                <SearchableSelect
                                    options={departmentOptions}
                                    value={departmentId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setDepartmentId(next);
                                        applyFilters({ departmentId: next });
                                    }}
                                    placeholder="Department"
                                    searchPlaceholder="Search departments..."
                                    emptyText="No department found."
                                    allowAll
                                    allLabel="All departments"
                                    maxDisplay={departmentOptions.length || 1}
                                />
                            </div>
                            <div className="w-44">
                                <SearchableSelect
                                    options={purposeOptions}
                                    value={purpose}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setPurpose(next);
                                        applyFilters({ purpose: next });
                                    }}
                                    placeholder="Purpose"
                                    searchPlaceholder="Search purposes..."
                                    emptyText="No purpose found."
                                    allowAll
                                    allLabel="All purposes"
                                    maxDisplay={purposeOptions.length || 1}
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
                                        <TableCell>{`${response.evaluator?.first_name ?? ''} ${response.evaluator?.last_name ?? ''}`.trim()}</TableCell>
                                        <TableCell>{response.evaluatee_unit?.name ?? `${response.evaluatee?.first_name ?? ''} ${response.evaluatee?.last_name ?? ''}`.trim()}</TableCell>
                                        <TableCell>{response.evaluatee_unit_id ? 'Department' : (response.evaluatee_position?.title ?? '—')}</TableCell>
                                        <TableCell>
                                            <div>{response.group?.name ?? '—'}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {purposes[response.group?.purpose] ?? response.group?.purpose}
                                                {response.group?.is_head_to_head ? ' · Department Head-to-head' : (response.group?.unit?.name ? ` · ${response.group.unit.name}` : '')}
                                            </div>
                                        </TableCell>
                                        <TableCell>{response.period?.evaluation_period_name ?? '—'}</TableCell>
                                        <TableCell>{response.total_score ?? '—'}</TableCell>
                                        <TableCell>
                                            <span className={`rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass('submitted')}`}>
                                                {evaluationStatusLabel('submitted')}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                <Link href={`/evaluation/records/${response.id}`}>
                                                    <Button variant="outline" size="sm">View</Button>
                                                </Link>
                                                {can('update evaluation records') ? (
                                                    <Link href={`/evaluation/records/${response.id}/edit`}>
                                                        <Button variant="outline" size="sm">Edit</Button>
                                                    </Link>
                                                ) : null}
                                                {can('delete evaluation records') ? (
                                                    <Button variant="destructive" size="sm" onClick={() => setDeleteId(response.id)}>Delete</Button>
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
                        <div className="flex h-full items-center justify-center p-8">No records found.</div>
                    )}
                </Card>
            </div>

            <Dialog open={deleteId !== null} onOpenChange={(open) => { if (!deleting && !open) setDeleteId(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Evaluation Record</DialogTitle>
                        <DialogDescription>
                            This deletes the evaluation record. You can restore it later from Deleted Records.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" disabled={deleting} onClick={() => setDeleteId(null)}>Keep</Button>
                        <Button variant="destructive" disabled={deleting} onClick={confirmDelete}>Delete Record</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
