import EmployeeEvaluationTabsLayout from './tabs-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

type Period = { id: number; evaluation_period_name: string; fiscal_year_id?: number };
type Row = {
    employee_id: number;
    branch: string;
    manager_name: string;
    [key: string]: string | number | null;
};

export default function BranchManagerEmployeeEvaluations({
    rows,
    departmentNames,
    branches,
    fiscalYears,
    periods,
    request,
}: {
    rows: Row[];
    departmentNames: string[];
    branches: Array<{ id: number; name: string }>;
    fiscalYears: Array<{ id: number; name: string }>;
    periods: Period[];
    request?: { branch_id?: string; fiscal_year_id?: string; period_id?: string };
}) {
    const [branchId, setBranchId] = useState(request?.branch_id || 'all');
    const [fiscalYearId, setFiscalYearId] = useState(request?.fiscal_year_id || 'all');
    const [periodId, setPeriodId] = useState(request?.period_id || (periods[0] ? String(periods[0].id) : 'all'));
    const [departmentFilter, setDepartmentFilter] = useState('all');
    const [selectedManager, setSelectedManager] = useState<Row | null>(null);
    const [modalOpen, setModalOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [evaluationDetails, setEvaluationDetails] = useState<any>(null);

    const filteredPeriods = useMemo(() => {
        if (!fiscalYearId || fiscalYearId === 'all') return periods;
        return periods.filter((period) => String(period.fiscal_year_id) === fiscalYearId);
    }, [periods, fiscalYearId]);

    const visibleDeptNames = useMemo(() => {
        if (!departmentFilter || departmentFilter === 'all') return departmentNames;
        return departmentNames.filter((name) => name === departmentFilter);
    }, [departmentNames, departmentFilter]);

    function applyFilters() {
        router.get('/evaluation/employee-evaluations/branch-managers', {
            branch_id: branchId || 'all',
            fiscal_year_id: fiscalYearId || 'all',
            period_id: periodId || 'all',
        }, { preserveState: true, replace: true });
    }

    function calcOverall(row: Row) {
        const values = visibleDeptNames
            .map((name) => row[name])
            .filter((value) => value !== null && value !== undefined)
            .map((value) => Number(value))
            .filter((value) => !Number.isNaN(value));
        if (values.length === 0) return '';
        const avg = values.reduce((sum, value) => sum + value, 0) / values.length;
        return <span className="font-bold text-blue-600">{((avg / 5) * 100).toFixed(2)}%</span>;
    }

    async function openDetails(manager: Row) {
        setSelectedManager(manager);
        setModalOpen(true);
        setLoading(true);
        setEvaluationDetails(null);
        try {
            const params = new URLSearchParams({
                employee_id: String(manager.employee_id),
                period_id: periodId || 'all',
                fiscal_year_id: fiscalYearId || 'all',
            });
            const response = await fetch(`/evaluation/employee-evaluations/branch-managers/details?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            setEvaluationDetails(await response.json());
        } finally {
            setLoading(false);
        }
    }

    const spans = useMemo(() => {
        const branch: number[] = [];
        let i = 0;
        while (i < rows.length) {
            const name = rows[i].branch ?? '';
            let j = i;
            while (j < rows.length && (rows[j].branch ?? '') === name) j++;
            branch[i] = j - i;
            i = j;
        }
        return branch;
    }, [rows]);

    return (
        <EmployeeEvaluationTabsLayout activeTab="branch-managers" title="Branch Managers Evaluation">
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <CardTitle>Search & Filter</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap items-end gap-4">
                            <div className="w-56">
                                <label className="mb-2 block text-sm font-medium">Branch</label>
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
                                <label className="mb-2 block text-sm font-medium">Filter Departments</label>
                                <SearchableSelect
                                    options={departmentNames.map((name) => ({ id: name, name }))}
                                    value={departmentFilter}
                                    onValueChange={(value) => setDepartmentFilter(value || 'all')}
                                    placeholder="All Departments"
                                    allowAll
                                    allLabel="All Departments"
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
                                    if (visibleDeptNames.length > 0 && visibleDeptNames.length < departmentNames.length) {
                                        params.set('columns', visibleDeptNames.join(','));
                                    }
                                    window.location.href = `/evaluation/employee-evaluations/branch-managers/export?${params.toString()}`;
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
                                    <TableHead className="font-bold text-white">Branch</TableHead>
                                    <TableHead className="font-bold text-white">Manager Name</TableHead>
                                    {visibleDeptNames.map((name) => (
                                        <TableHead key={name} className="text-center font-bold text-white">{name}</TableHead>
                                    ))}
                                    <TableHead className="text-center font-bold text-white">Final Result (100%)</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row, index) => (
                                    <TableRow key={row.employee_id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        {spans[index] ? <TableCell rowSpan={spans[index]}>{row.branch}</TableCell> : null}
                                        <TableCell>
                                            <button onClick={() => openDetails(row)} className="font-medium text-blue-600 hover:underline">
                                                {row.manager_name}
                                            </button>
                                        </TableCell>
                                        {visibleDeptNames.map((name) => (
                                            <TableCell key={name} className="text-center">{row[name] ?? '-'}</TableCell>
                                        ))}
                                        <TableCell className="text-center">{calcOverall(row)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {rows.length === 0 && <div className="p-8 text-center text-muted-foreground">No submitted branch manager evaluations found for this filter.</div>}
                </Card>
            </div>

            <Dialog open={modalOpen} onOpenChange={setModalOpen}>
                <DialogContent className="max-h-[80vh] max-w-4xl overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{selectedManager?.manager_name} - Evaluation Details</DialogTitle>
                    </DialogHeader>
                    {loading ? (
                        <div className="py-8 text-center text-sm text-muted-foreground">Loading evaluation details...</div>
                    ) : (
                        <div className="space-y-6">
                            <div className="grid grid-cols-2 gap-4 rounded-lg bg-slate-50 p-4 dark:bg-slate-900">
                                <div><span className="text-sm font-semibold">Branch:</span> {selectedManager?.branch}</div>
                                <div><span className="text-sm font-semibold">Overall Average:</span> {evaluationDetails?.overall_average}</div>
                            </div>
                            {evaluationDetails?.by_department?.map((dept: any) => (
                                <Card key={dept.department_name}>
                                    <CardHeader>
                                        <CardTitle className="flex items-center justify-between text-lg">
                                            <span>{dept.department_name}</span>
                                            <Badge variant="outline">Score: {dept.average_score}</Badge>
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        {dept.evaluations.map((evaluation: any, idx: number) => (
                                            <div key={idx} className="border-b pb-4 last:border-b-0">
                                                <div className="mb-2 text-sm font-semibold">Evaluator: {evaluation.evaluator_name}</div>
                                                {evaluation.questions.map((question: any) => (
                                                    <div key={question.question_id} className="flex justify-between gap-4 text-sm">
                                                        <span>{question.question_text}</span>
                                                        <Badge variant="secondary">{question.score}</Badge>
                                                    </div>
                                                ))}
                                                {evaluation.comment && <div className="mt-3 rounded bg-slate-50 p-3 text-sm dark:bg-slate-900"><span className="font-semibold">Comment: </span>{evaluation.comment}</div>}
                                            </div>
                                        ))}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </EmployeeEvaluationTabsLayout>
    );
}
