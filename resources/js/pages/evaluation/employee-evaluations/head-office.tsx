import EmployeeEvaluationTabsLayout from './tabs-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { router } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useMemo, useState } from 'react';

type Period = { id: number; evaluation_period_name: string; fiscal_year_id?: number };
type Row = {
    employee_id: number;
    eval_unit_id: number | null;
    department: string;
    employee_name: string;
    has_sufficient_data: boolean;
    overall_avg: number | null;
    [key: string]: string | number | boolean | null;
};

export default function HeadOfficeEmployeeEvaluations({
    rows,
    evaluationNames,
    branches,
    units,
    fiscalYears,
    periods,
    request,
}: {
    rows: Row[];
    evaluationNames: string[];
    branches: Array<{ id: number; name: string }>;
    units: Array<{ id: number; name: string }>;
    fiscalYears: Array<{ id: number; name: string }>;
    periods: Period[];
    request?: { branch_id?: string; eval_unit_id?: string; fiscal_year_id?: string; period_id?: string };
}) {
    const [branchId, setBranchId] = useState(request?.branch_id || 'all');
    const [unitId, setUnitId] = useState(request?.eval_unit_id || 'all');
    const [fiscalYearId, setFiscalYearId] = useState(request?.fiscal_year_id || 'all');
    const [periodId, setPeriodId] = useState(request?.period_id || (periods[0] ? String(periods[0].id) : 'all'));
    const [visible, setVisible] = useState<Record<string, boolean>>(
        () => evaluationNames.reduce((acc, name) => ({ ...acc, [name]: true }), {} as Record<string, boolean>),
    );
    const [modalOpen, setModalOpen] = useState(false);
    const [selectedDetails, setSelectedDetails] = useState<any>(null);
    const [loadingDetails, setLoadingDetails] = useState(false);

    const filteredPeriods = useMemo(() => {
        if (!fiscalYearId || fiscalYearId === 'all') return periods;
        return periods.filter((period) => String(period.fiscal_year_id) === fiscalYearId);
    }, [periods, fiscalYearId]);

    const visibleEvalNames = useMemo(() => evaluationNames.filter((name) => visible[name]), [evaluationNames, visible]);

    function queryParams(includeColumns = false) {
        const params: Record<string, string> = {
            branch_id: branchId || 'all',
            eval_unit_id: unitId || 'all',
            fiscal_year_id: fiscalYearId || 'all',
            period_id: periodId || 'all',
        };
        if (includeColumns) {
            const selected = evaluationNames.filter((name) => visible[name]);
            if (selected.length > 0 && selected.length < evaluationNames.length) {
                params.columns = selected.join(',');
            }
        }
        return params;
    }

    function applyFilters() {
        router.get('/evaluation/employee-evaluations/head-office', queryParams(), { preserveState: true, replace: true });
    }

    async function openDetails(evalName: string, row: Row) {
        if (row[evalName] === null || row[evalName] === undefined) return;
        setLoadingDetails(true);
        setModalOpen(true);
        setSelectedDetails(null);

        try {
            const params = new URLSearchParams({
                evaluation_name: evalName,
                employee_id: String(row.employee_id),
                period_id: periodId || 'all',
                fiscal_year_id: fiscalYearId || 'all',
            });
            const res = await fetch(`/evaluation/employee-evaluations/head-office/details?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || `Server returned ${res.status}`);
            setSelectedDetails({
                evaluationName: evalName,
                employeeName: row.employee_name,
                department: row.department,
                responses: data.responses,
            });
        } catch (err: any) {
            setSelectedDetails({
                evaluationName: evalName,
                employeeName: row.employee_name,
                department: row.department,
                error: err.message,
            });
        } finally {
            setLoadingDetails(false);
        }
    }

    const spans = useMemo(() => {
        const department: number[] = [];
        let i = 0;
        while (i < rows.length) {
            const dept = rows[i].department ?? '';
            let j = i;
            while (j < rows.length && (rows[j].department ?? '') === dept) j++;
            department[i] = j - i;
            i = j;
        }
        return department;
    }, [rows]);

    return (
        <EmployeeEvaluationTabsLayout activeTab="head-office" title="Head Office Evaluation">
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle>Search & Filter</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap items-end gap-4">
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">Branch</label>
                                <SearchableSelect
                                    options={sortedSelectOptions(branches)}
                                    value={branchId}
                                    onValueChange={(value) => setBranchId(value || 'all')}
                                    placeholder="All"
                                    allowAll
                                    allLabel="All"
                                />
                            </div>
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">Department</label>
                                <SearchableSelect
                                    options={sortedSelectOptions(units)}
                                    value={unitId}
                                    onValueChange={(value) => setUnitId(value || 'all')}
                                    placeholder="All"
                                    allowAll
                                    allLabel="All"
                                />
                            </div>
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">Fiscal Year</label>
                                <SearchableSelect
                                    options={sortedSelectOptions(fiscalYears)}
                                    value={fiscalYearId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setFiscalYearId(next);
                                        if (next !== 'all') {
                                            const yearPeriods = periods.filter((period) => String(period.fiscal_year_id) === next);
                                            setPeriodId(yearPeriods[0] ? String(yearPeriods[0].id) : 'all');
                                        }
                                    }}
                                    placeholder="All Years"
                                    allowAll
                                    allLabel="All Years"
                                />
                            </div>
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">Period</label>
                                <SearchableSelect
                                    options={sortedSelectOptions(filteredPeriods.map((period) => ({ id: period.id, name: period.evaluation_period_name })))}
                                    value={periodId}
                                    onValueChange={(value) => setPeriodId(value || 'all')}
                                    placeholder="All"
                                    allowAll
                                    allLabel="All"
                                />
                            </div>
                            <Button variant="outline" onClick={applyFilters}>Apply Filters</Button>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    const params = new URLSearchParams(queryParams(true));
                                    window.location.href = `/evaluation/employee-evaluations/head-office/export?${params.toString()}`;
                                }}
                            >
                                Export CSV
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Columns</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap items-center gap-4">
                            {evaluationNames.map((name) => (
                                <label key={name} className="inline-flex items-center gap-2 text-sm">
                                    <Checkbox checked={!!visible[name]} onCheckedChange={() => setVisible((prev) => ({ ...prev, [name]: !prev[name] }))} />
                                    <span>{name}</span>
                                </label>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader className="sticky top-0 z-10 bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">Department</TableHead>
                                    <TableHead className="font-bold text-white">Employee Name</TableHead>
                                    {visibleEvalNames.map((name) => (
                                        <TableHead key={name} className="text-center font-bold text-white">{name}</TableHead>
                                    ))}
                                    <TableHead className="text-center font-bold text-white">Final Result (100%)</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row, index) => (
                                    <TableRow key={row.employee_id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        {spans[index] ? <TableCell rowSpan={spans[index]}>{row.department}</TableCell> : null}
                                        <TableCell>{row.employee_name}</TableCell>
                                        {visibleEvalNames.map((name) => (
                                            <TableCell key={name} className="text-center">
                                                {row[name] !== null && row[name] !== undefined ? (
                                                    <button onClick={() => openDetails(name, row)} className="font-medium text-blue-600 hover:underline">
                                                        {row[name]}
                                                    </button>
                                                ) : '-'}
                                            </TableCell>
                                        ))}
                                        <TableCell className="text-center">
                                            {row.has_sufficient_data ? <span className="font-bold text-blue-600">{row.overall_avg}%</span> : ''}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {rows.length === 0 && <div className="p-8 text-center text-muted-foreground">No submitted evaluations found for this filter.</div>}
                </Card>
            </div>

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="max-h-[90vh] max-w-4xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Evaluation Details: {selectedDetails?.evaluationName}</DialogTitle>
                        <div className="text-sm text-muted-foreground">
                            Target: {selectedDetails?.employeeName} ({selectedDetails?.department})
                        </div>
                    </DialogHeader>
                    {loadingDetails ? (
                        <div className="flex flex-col items-center justify-center gap-4 py-12">
                            <Loader2 className="h-8 w-8 animate-spin text-primary" />
                            <p className="text-sm text-muted-foreground">Loading evaluation details...</p>
                        </div>
                    ) : selectedDetails?.error ? (
                        <div className="rounded-lg border border-destructive/20 bg-destructive/5 py-12 text-center text-destructive">
                            {selectedDetails.error}
                        </div>
                    ) : (
                        <div className="space-y-6">
                            {selectedDetails?.responses?.length ? selectedDetails.responses.map((resp: any, idx: number) => (
                                <div key={idx} className="space-y-3 rounded-lg border bg-slate-50 p-4 dark:bg-slate-900/50">
                                    <div className="font-bold">Evaluator: {resp.evaluator}</div>
                                    {resp.questions.map((question: any, qIdx: number) => (
                                        <div key={qIdx} className="flex justify-between gap-4 rounded bg-white p-2 text-sm dark:bg-slate-800">
                                            <span>{question.text}</span>
                                            <span className="font-bold text-blue-600">Score: {question.score}</span>
                                        </div>
                                    ))}
                                </div>
                            )) : (
                                <div className="py-8 text-center text-muted-foreground">No individual responses found for this evaluation.</div>
                            )}
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </EmployeeEvaluationTabsLayout>
    );
}
