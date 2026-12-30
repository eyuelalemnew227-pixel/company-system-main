import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation Reports', href: '/evaluation/reports' }];

type ReportRow = {
    evaluatee: string;
    employee_code: string | null;
    position: string | null;
    unit: string | null;
    evaluations: number;
    average_score: number;
};

export default function EvaluationReportsIndex({
    rows,
    periods,
    units,
    request,
}: {
    rows: ReportRow[];
    periods: Array<{ id: number; name: string }>;
    units: Array<{ id: number; name: string }>;
    request?: { eval_period_id?: number | string | null; eval_unit_id?: string };
}) {
    const [periodId, setPeriodId] = useState(request?.eval_period_id ? String(request.eval_period_id) : 'all');
    const [unitId, setUnitId] = useState(request?.eval_unit_id ?? 'all');
    const periodOptions = useMemo(
        () => sortedSelectOptions(periods.map((period) => ({ id: period.id, name: period.name }))),
        [periods],
    );
    const unitOptions = useMemo(
        () => sortedSelectOptions(units.map((unit) => ({ id: unit.id, name: unit.name }))),
        [units],
    );

    function applyFilters() {
        router.get('/evaluation/reports', {
            eval_period_id: !periodId || periodId === 'all' ? 'all' : periodId,
            eval_unit_id: !unitId || unitId === 'all' ? 'all' : unitId,
        }, { preserveState: true, replace: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Reports" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Evaluation Reports</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            <div className="w-44">
                                <SearchableSelect
                                    options={periodOptions}
                                    value={periodId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setPeriodId(next);
                                        router.get('/evaluation/reports', {
                                            eval_period_id: next,
                                            eval_unit_id: !unitId || unitId === 'all' ? 'all' : unitId,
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
                                    options={unitOptions}
                                    value={unitId}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setUnitId(next);
                                        router.get('/evaluation/reports', {
                                            eval_period_id: !periodId || periodId === 'all' ? 'all' : periodId,
                                            eval_unit_id: next,
                                        }, { preserveState: true, replace: true });
                                    }}
                                    placeholder="Unit"
                                    searchPlaceholder="Search units..."
                                    emptyText="No unit found."
                                    allowAll
                                    allLabel="All units"
                                    maxDisplay={unitOptions.length || 1}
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
                                    <TableHead className="font-bold text-white">Evaluatee</TableHead>
                                    <TableHead className="font-bold text-white">Position</TableHead>
                                    <TableHead className="font-bold text-white">Unit</TableHead>
                                    <TableHead className="font-bold text-white">Evaluations</TableHead>
                                    <TableHead className="font-bold text-white">Average Score</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row, index) => (
                                    <TableRow key={`${row.employee_code}-${row.position}-${index}`} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{index + 1}</TableCell>
                                        <TableCell>
                                            <div className="font-medium">{row.evaluatee}</div>
                                            <div className="text-xs text-muted-foreground">{row.employee_code}</div>
                                        </TableCell>
                                        <TableCell>{row.position ?? '—'}</TableCell>
                                        <TableCell>{row.unit ?? '—'}</TableCell>
                                        <TableCell>{row.evaluations}</TableCell>
                                        <TableCell>{row.average_score}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {rows.length === 0 && (
                        <div className="flex h-full items-center justify-center p-8">No submitted evaluations for this filter.</div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
