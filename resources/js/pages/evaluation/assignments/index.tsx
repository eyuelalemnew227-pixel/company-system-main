import TablePagination from '@/components/table-pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Position Assignments', href: '/evaluation/assignments' }];

export default function EvaluationAssignmentsIndex({
    assignments,
    units,
    request,
}: {
    assignments: any;
    units: Array<{ id: number; name: string }>;
    request?: { search?: string; eval_unit_id?: string; status?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const [search, setSearch] = useState(request?.search ?? '');
    const [unitId, setUnitId] = useState(request?.eval_unit_id ?? 'all');
    const [status, setStatus] = useState(request?.status ?? 'active');
    const unitOptions = useMemo(
        () => sortedSelectOptions(units.map((unit) => ({ id: unit.id, name: unit.name }))),
        [units],
    );
    const statusOptions = useMemo(
        () => sortedSelectOptions([
            { id: 'active', name: 'Active' },
            { id: 'ended', name: 'Ended' },
            { id: 'all', name: 'All' },
        ]),
        [],
    );

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    function applyFilters(next: Partial<{ search: string; unitId: string; status: string }> = {}) {
        const selected = { search, unitId, status, ...next };
        router.get('/evaluation/assignments', {
            search: selected.search,
            eval_unit_id: selected.unitId || 'all',
            status: selected.status || 'active',
        }, { preserveState: true, replace: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Position Assignments" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <div className="mb-4 flex items-start justify-between">
                            <CardTitle>Position Assignments</CardTitle>
                            {can('manage evaluation assignments') && (
                                <Link href="/evaluation/assignments/create">
                                    <Button variant="default">Assign Employee</Button>
                                </Link>
                            )}
                        </div>
                        <div className="flex flex-wrap items-end gap-3">
                            <form
                                className="flex gap-2"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    applyFilters();
                                }}
                            >
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search employee or position..."
                                    className="max-w-xs"
                                />
                                <Button type="submit" variant="outline">Search</Button>
                            </form>
                            <SearchableSelect
                                options={unitOptions}
                                value={unitId}
                                onValueChange={(value) => {
                                    const next = value || 'all';
                                    setUnitId(next);
                                    applyFilters({ unitId: next });
                                }}
                                placeholder="Filter by Department"
                                searchPlaceholder="Search departments..."
                                emptyText="No department found."
                                allowAll
                                allLabel="All Departments"
                                allValue="all"
                                className="w-[200px]"
                                maxDisplay={unitOptions.length || 1}
                            />
                            <SearchableSelect
                                options={statusOptions}
                                value={status}
                                onValueChange={(value) => {
                                    const next = value || 'active';
                                    setStatus(next);
                                    applyFilters({ status: next });
                                }}
                                placeholder="Filter by Status"
                                searchPlaceholder="Search status..."
                                emptyText="No status found."
                                className="w-[200px]"
                                maxDisplay={statusOptions.length}
                            />
                            <Button variant="outline" onClick={() => applyFilters()}>Filter</Button>
                        </div>
                    </CardHeader>
                    <hr />
                    <CardContent>
                        <Table>
                            <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">ID</TableHead>
                                    <TableHead className="font-bold text-white">Employee</TableHead>
                                    <TableHead className="font-bold text-white">Position</TableHead>
                                    <TableHead className="font-bold text-white">Department</TableHead>
                                    <TableHead className="font-bold text-white">Branch</TableHead>
                                    <TableHead className="font-bold text-white">Started</TableHead>
                                    <TableHead className="font-bold text-white">Status</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assignments.data.map((assignment: any, index: number) => (
                                    <TableRow key={assignment.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{(assignments.from ?? 0) + index}</TableCell>
                                        <TableCell>{assignment.employee?.first_name} {assignment.employee?.last_name}</TableCell>
                                        <TableCell>{assignment.position?.title}</TableCell>
                                        <TableCell>{assignment.position?.unit?.name}</TableCell>
                                        <TableCell>{assignment.branch?.name ?? '—'}</TableCell>
                                        <TableCell>{assignment.starts_on ? String(assignment.starts_on).slice(0, 10) : '—'}</TableCell>
                                        <TableCell>
                                            <span
                                                className={`rounded-full px-2 py-1 text-xs font-semibold ${
                                                    assignment.ends_on
                                                        ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                                        : 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
                                                }`}
                                            >
                                                {assignment.ends_on ? `Ended ${String(assignment.ends_on).slice(0, 10)}` : 'Active'}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            {can('manage evaluation assignments') && !assignment.ends_on && (
                                                <Button size="sm" variant="outline" onClick={() => router.post(`/evaluation/assignments/${assignment.id}/end`)}>
                                                    End
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {assignments.data.length > 0 ? (
                        <TablePagination links={assignments.links} total={assignments.total} from={assignments.from} to={assignments.to} />
                    ) : (
                        <div className="flex h-full items-center justify-center p-8">No Results Found!</div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
