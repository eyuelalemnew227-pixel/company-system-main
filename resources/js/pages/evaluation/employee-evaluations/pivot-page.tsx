import EmployeeEvaluationTabsLayout from './tabs-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { router } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useMemo, useState } from 'react';

type Period = { id: number; evaluation_period_name: string; fiscal_year_id?: number };
type Row = {
    evaluator_id: number;
    evaluator_branch: string;
    evaluator_name: string;
    evaluatee_ids?: Record<string, number>;
    [key: string]: string | number | Record<string, number> | null | undefined;
};

export default function EmployeeEvaluationPivotPage({
    title,
    activeTab,
    basePath,
    columnLabel,
    columnFilterLabel,
    emptyText,
    rows,
    columnNames,
    branches,
    fiscalYears,
    periods,
    request,
}: {
    title: string;
    activeTab: string;
    basePath: string;
    columnLabel: string;
    columnFilterLabel: string;
    emptyText: string;
    rows: Row[];
    columnNames: string[];
    branches: Array<{ id: number; name: string }>;
    fiscalYears: Array<{ id: number; name: string }>;
    periods: Period[];
    request?: { branch_id?: string; fiscal_year_id?: string; period_id?: string };
}) {
    const [branchId, setBranchId] = useState(request?.branch_id || 'all');
    const [fiscalYearId, setFiscalYearId] = useState(request?.fiscal_year_id || 'all');
    const [periodId, setPeriodId] = useState(request?.period_id || (periods[0] ? String(periods[0].id) : 'all'));
    const [columnFilter, setColumnFilter] = useState('all');
    const [modalOpen, setModalOpen] = useState(false);
    const [selectedDetails, setSelectedDetails] = useState<any>(null);
    const [loadingDetails, setLoadingDetails] = useState(false);

    const filteredPeriods = useMemo(() => {
        if (!fiscalYearId || fiscalYearId === 'all') return periods;
        return periods.filter((period) => String(period.fiscal_year_id) === fiscalYearId);
    }, [periods, fiscalYearId]);

    const visibleColumns = useMemo(() => {
        if (!columnFilter || columnFilter === 'all') return columnNames;
        return columnNames.filter((name) => name === columnFilter);
    }, [columnNames, columnFilter]);

    function applyFilters() {
        router.get(basePath, {
            branch_id: branchId || 'all',
            fiscal_year_id: fiscalYearId || 'all',
            period_id: periodId || 'all',
        }, { preserveState: true, replace: true });
    }

    function calcColumnAverage(columnName: string) {
        const values = rows
            .map((row) => row[columnName])
            .filter((value) => value !== null && value !== undefined)
            .map((value) => Number(value))
            .filter((value) => !Number.isNaN(value));
        if (values.length === 0) return '';
        const avg = values.reduce((sum, value) => sum + value, 0) / values.length;
        return <span className="font-bold text-blue-600">{((avg / 5) * 100).toFixed(2)}%</span>;
    }

    async function openDetails(row: Row, columnName: string) {
        const evaluateeId = row.evaluatee_ids?.[columnName];
        if (!evaluateeId || row[columnName] === null || row[columnName] === undefined) return;
        setLoadingDetails(true);
        setModalOpen(true);
        setSelectedDetails(null);
        try {
            const params = new URLSearchParams({
                evaluator_id: String(row.evaluator_id),
                evaluatee_id: String(evaluateeId),
                period_id: periodId || 'all',
                fiscal_year_id: fiscalYearId || 'all',
            });
            const res = await fetch(`${basePath}/details?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || `Server returned ${res.status}`);
            setSelectedDetails({
                evaluateeName: columnName,
                evaluatorName: row.evaluator_name,
                responses: data.responses,
            });
        } catch (err: any) {
            setSelectedDetails({ evaluateeName: columnName, evaluatorName: row.evaluator_name, error: err.message });
        } finally {
            setLoadingDetails(false);
        }
    }

    const spans = useMemo(() => {
        const branch: number[] = [];
        let i = 0;
        while (i < rows.length) {
            const name = rows[i].evaluator_branch ?? '';
            let j = i;
            while (j < rows.length && (rows[j].evaluator_branch ?? '') === name) j++;
            branch[i] = j - i;
            i = j;
        }
        return branch;
    }, [rows]);

    return (
        <EmployeeEvaluationTabsLayout activeTab={activeTab} title={title}>
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle>Search & Filter</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap items-end gap-4">
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">Evaluator Branch</label>
                                <SearchableSelect options={sortedSelectOptions(branches)} value={branchId} onValueChange={(value) => setBranchId(value || 'all')} placeholder="All" allowAll allLabel="All" />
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
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">{columnFilterLabel}</label>
                                <SearchableSelect
                                    options={columnNames.map((name) => ({ id: name, name }))}
                                    value={columnFilter}
                                    onValueChange={(value) => setColumnFilter(value || 'all')}
                                    placeholder={columnFilterLabel}
                                    allowAll
                                    allLabel={`All ${columnLabel}`}
                                />
                            </div>
                            <Button variant="outline" onClick={applyFilters}>Apply Filters</Button>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    const params = new URLSearchParams({
                                        branch_id: branchId || 'all',
                                        fiscal_year_id: fiscalYearId || 'all',
                                        period_id: periodId || 'all',
                                    });
                                    if (visibleColumns.length > 0 && visibleColumns.length < columnNames.length) {
                                        params.set('columns', visibleColumns.join(','));
                                    }
                                    window.location.href = `${basePath}/export?${params.toString()}`;
                                }}
                            >
                                Export CSV
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-0">
                        <Table>
                            <TableHeader className="sticky top-0 z-10 bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">Evaluator Branch</TableHead>
                                    <TableHead className="font-bold text-white">Evaluator Name</TableHead>
                                    {visibleColumns.map((name) => (
                                        <TableHead key={name} className="text-center font-bold text-white">{name}</TableHead>
                                    ))}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.length > 0 && (
                                    <TableRow className="border-b-2 bg-slate-200 dark:bg-slate-900">
                                        <TableCell colSpan={2} className="pl-4 text-left font-bold">Final Result (100%)</TableCell>
                                        {visibleColumns.map((name) => (
                                            <TableCell key={name} className="text-center">{calcColumnAverage(name)}</TableCell>
                                        ))}
                                    </TableRow>
                                )}
                                {rows.map((row, index) => (
                                    <TableRow key={row.evaluator_id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        {spans[index] ? <TableCell rowSpan={spans[index]}>{row.evaluator_branch}</TableCell> : null}
                                        <TableCell className="font-medium">{row.evaluator_name}</TableCell>
                                        {visibleColumns.map((name) => (
                                            <TableCell key={name} className="text-center">
                                                {row[name] !== null && row[name] !== undefined ? (
                                                    <button onClick={() => openDetails(row, name)} className="font-medium text-blue-600 hover:underline">
                                                        {String(row[name])}
                                                    </button>
                                                ) : '-'}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {rows.length === 0 && <div className="p-8 text-center text-muted-foreground">{emptyText}</div>}
                </Card>
            </div>

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="max-h-[80vh] max-w-3xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Evaluation Details</DialogTitle>
                    </DialogHeader>
                    {loadingDetails ? (
                        <div className="flex items-center justify-center py-8">
                            <Loader2 className="h-8 w-8 animate-spin text-slate-500" />
                        </div>
                    ) : selectedDetails?.error ? (
                        <div className="py-4 text-red-500">Error: {selectedDetails.error}</div>
                    ) : (
                        <div className="space-y-6">
                            <div className="flex flex-col gap-2 rounded-lg bg-slate-50 p-4 dark:bg-slate-800">
                                <div className="flex items-center gap-2">
                                    <span className="font-semibold text-slate-600 dark:text-slate-400">Evaluatee:</span>
                                    <Badge variant="outline">{selectedDetails?.evaluateeName}</Badge>
                                </div>
                                <div className="flex items-center gap-2">
                                    <span className="font-semibold text-slate-600 dark:text-slate-400">Evaluator:</span>
                                    <Badge variant="secondary">{selectedDetails?.evaluatorName}</Badge>
                                </div>
                            </div>
                            {selectedDetails?.responses?.length ? selectedDetails.responses.map((resp: any, index: number) => (
                                <div key={index} className="rounded-lg border p-4">
                                    <h4 className="mb-3 border-b pb-2 font-bold">Questions & Scores</h4>
                                    {resp.questions.map((question: any, qIndex: number) => (
                                        <div key={qIndex} className="flex justify-between gap-4 py-1">
                                            <div className="flex-1 text-sm">{question.text}</div>
                                            <Badge>{question.score}</Badge>
                                        </div>
                                    ))}
                                </div>
                            )) : (
                                <div className="py-8 text-center text-slate-500">No detailed responses found.</div>
                            )}
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </EmployeeEvaluationTabsLayout>
    );
}
