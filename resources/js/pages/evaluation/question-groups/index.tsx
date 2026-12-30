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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation Question Groups', href: '/evaluation/question-groups' }];

export default function EvaluationQuestionGroupsIndex({
    groups,
    units,
    purposes,
    request,
}: {
    groups: any;
    units: Array<{ id: number; name: string }>;
    purposes: Record<string, string>;
    request?: { search?: string; eval_unit_id?: string; purpose?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const [search, setSearch] = useState(request?.search ?? '');
    const [unitId, setUnitId] = useState(request?.eval_unit_id ?? 'all');
    const [purpose, setPurpose] = useState(request?.purpose ?? 'all');
    const unitOptions = useMemo(
        () => [
            { id: 'head_to_head', name: 'Department Head-to-head' },
            ...sortedSelectOptions(units.map((unit) => ({ id: unit.id, name: unit.name }))),
        ],
        [units],
    );
    const purposeOptions = useMemo(
        () => sortedSelectOptions(Object.entries(purposes).map(([value, label]) => ({ id: value, name: label }))),
        [purposes],
    );

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    function applyFilters(next: Partial<{ search: string; unitId: string; purpose: string }> = {}) {
        const selected = { search, unitId, purpose, ...next };
        router.get('/evaluation/question-groups', {
            search: selected.search,
            eval_unit_id: selected.unitId || 'all',
            purpose: selected.purpose || 'all',
        }, { preserveState: true, replace: true });
    }

    function deleteGroup(id: number) {
        if (confirm('Delete this question group? Groups with submitted evaluations cannot be deleted.')) {
            router.delete(`/evaluation/question-groups/${id}`);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Question Groups" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader>
                        <div className="mb-4 flex items-start justify-between">
                            <CardTitle>Question Groups</CardTitle>
                            {can('manage evaluation question groups') && (
                                <Link href="/evaluation/question-groups/create">
                                    <Button variant="default">Create Group</Button>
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
                                    placeholder="Search groups..."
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
                                options={purposeOptions}
                                value={purpose}
                                onValueChange={(value) => {
                                    const next = value || 'all';
                                    setPurpose(next);
                                    applyFilters({ purpose: next });
                                }}
                                placeholder="Filter by Purpose"
                                searchPlaceholder="Search purposes..."
                                emptyText="No purpose found."
                                allowAll
                                allLabel="All Purposes"
                                allValue="all"
                                className="w-[200px]"
                                maxDisplay={purposeOptions.length || 1}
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
                                    <TableHead className="font-bold text-white">Name</TableHead>
                                    <TableHead className="font-bold text-white">Department</TableHead>
                                    <TableHead className="font-bold text-white">Purpose</TableHead>
                                    <TableHead className="font-bold text-white">Evaluator</TableHead>
                                    <TableHead className="font-bold text-white">Evaluatee</TableHead>
                                    <TableHead className="font-bold text-white">Questions</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {groups.data.map((group: any, index: number) => (
                                    <TableRow key={group.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{(groups.from ?? 0) + index}</TableCell>
                                        <TableCell className="font-medium">{group.name}</TableCell>
                                        <TableCell>{group.is_head_to_head ? 'Department Head-to-head' : group.unit?.name}</TableCell>
                                        <TableCell>{purposes[group.purpose] || group.purpose}</TableCell>
                                        <TableCell>
                                            {group.is_head_to_head
                                                ? ((group.evaluator_heads || []).map((head: { title: string }) => head.title).join(', ') || 'Not set')
                                                : (group.evaluator_position?.title ?? 'Not set')}
                                        </TableCell>
                                        <TableCell>
                                            {group.is_head_to_head
                                                ? ((group.evaluatee_heads || []).map((head: { title: string }) => head.title).join(', ') || 'Not set')
                                                : (group.evaluatee_unit?.name ?? group.evaluatee_position?.title ?? 'Not set')}
                                        </TableCell>
                                        <TableCell>{group.questions_count}</TableCell>
                                        <TableCell>
                                            {can('manage evaluation question groups') && (
                                                <>
                                                    <Link href={`/evaluation/question-groups/${group.id}/edit`}>
                                                        <Button size="sm" variant="outline">Edit</Button>
                                                    </Link>
                                                    <Button
                                                        className="m-2"
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() => deleteGroup(group.id)}
                                                    >
                                                        Delete
                                                    </Button>
                                                </>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                    {groups.data.length > 0 ? (
                        <TablePagination total={groups.total} from={groups.from} to={groups.to} links={groups.links} />
                    ) : (
                        <div className="flex h-full items-center justify-center p-8">No Results Found!</div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
