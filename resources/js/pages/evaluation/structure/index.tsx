import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { usePermission } from '@/hooks/user-permissions';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';

type Unit = {
    id: number;
    name: string;
    parent_id: number | null;
    unit_type: string;
    is_active: boolean;
    positions: Position[];
};

type Position = {
    id: number;
    eval_unit_id: number;
    title: string;
    parent_position_id: number | null;
    scope: string;
    max_incumbents: number | null;
    active_assignments_count?: number;
    question_groups_count?: number;
    groups_as_evaluator_count?: number;
    groups_as_evaluatee_count?: number;
    head_to_head_groups_as_evaluator_count?: number;
    head_to_head_groups_as_evaluatee_count?: number;
    children_count?: number;
};

type TreeNode = Position & { children: TreeNode[] };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation Structure', href: '/evaluation/structure' }];

export default function EvaluationStructureIndex({
    units,
    positions,
    selectedUnitId: selectedUnitIdProp,
    expandedIds: expandedIdsProp,
}: {
    units: Unit[];
    positions: Position[];
    selectedUnitId?: number | null;
    expandedIds?: number[];
}) {
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const canManage = can('manage evaluation structure');
    const resolvedUnitId = units.some((unit) => unit.id === selectedUnitIdProp) ? selectedUnitIdProp! : (units[0]?.id ?? null);
    const [selectedUnitId, setSelectedUnitId] = useState<number | null>(resolvedUnitId);
    const [expandedIds, setExpandedIds] = useState<Set<number>>(new Set(expandedIdsProp ?? []));
    const [positionToDelete, setPositionToDelete] = useState<Position | null>(null);
    const [deleting, setDeleting] = useState(false);
    const expandedKey = (expandedIdsProp ?? []).join(',');

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    useEffect(() => {
        setSelectedUnitId(resolvedUnitId);
        setExpandedIds(new Set(expandedIdsProp ?? []));
    }, [resolvedUnitId, expandedKey]);

    const selectedUnit = units.find((unit) => unit.id === selectedUnitId) ?? units[0];

    const unitForm = useForm({
        name: '',
        parent_id: '',
        unit_type: 'department',
    });

    const positionForm = useForm({
        eval_unit_id: selectedUnit?.id?.toString() ?? '',
        title: '',
        parent_position_id: '',
        scope: 'department',
        max_incumbents: '',
    });

    const tree = useMemo(() => {
        if (!selectedUnit) return [];
        const byParent = new Map<number | null, Position[]>();
        selectedUnit.positions.forEach((position) => {
            const key = position.parent_position_id;
            const list = byParent.get(key) ?? [];
            list.push(position);
            byParent.set(key, list);
        });

        const roots = selectedUnit.positions.filter((position) => {
            if (!position.parent_position_id) return true;
            return !selectedUnit.positions.some((other) => other.id === position.parent_position_id);
        });

        const toNode = (position: Position): TreeNode => ({
            ...position,
            children: (byParent.get(position.id) ?? []).map(toNode),
        });

        return roots.map(toNode);
    }, [selectedUnit]);

    const unitTypeOptions = useMemo(
        () => sortedSelectOptions([
            { id: 'executive', name: 'Executive' },
            { id: 'department', name: 'Department' },
            { id: 'operations', name: 'Operations' },
        ]),
        [],
    );
    const parentOptions = useMemo(
        () => sortedSelectOptions(positions.map((position) => ({ id: position.id, name: position.title }))),
        [positions],
    );
    const scopeOptions = useMemo(
        () => sortedSelectOptions([
            { id: 'company', name: 'Company' },
            { id: 'department', name: 'Department' },
            { id: 'branch', name: 'Branch' },
        ]),
        [],
    );

    function syncStructureUrl(unitId: number | null, expanded: Set<number>) {
        router.get('/evaluation/structure', {
            ...(unitId ? { unit: unitId } : {}),
            ...(expanded.size ? { expanded: Array.from(expanded).join(',') } : {}),
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function toggleExpanded(positionId: number) {
        const next = new Set(expandedIds);
        if (next.has(positionId)) {
            next.delete(positionId);
        } else {
            next.add(positionId);
        }
        setExpandedIds(next);
        syncStructureUrl(selectedUnitId, next);
    }

    function expandAncestors(positionId: number) {
        if (!selectedUnit) return;
        const byId = new Map(selectedUnit.positions.map((position) => [position.id, position]));
        const next = new Set(expandedIds);
        let currentId: number | null = positionId;
        while (currentId && byId.has(currentId)) {
            next.add(currentId);
            currentId = byId.get(currentId)?.parent_position_id ?? null;
        }
        setExpandedIds(next);
        syncStructureUrl(selectedUnitId, next);
    }

    function renderTree(nodes: TreeNode[], depth: number) {
        const isRoot = depth === 0;

        return (
            <ul className={isRoot ? 'space-y-0.5' : 'relative mt-0.5 ml-[18px] border-l border-zinc-400 dark:border-zinc-500'}>
                {nodes.map((position, index) => {
                    const hasChildren = position.children.length > 0;
                    const expanded = expandedIds.has(position.id);
                    const isLast = index === nodes.length - 1;
                    const assignedCount = position.active_assignments_count ?? 0;
                    const groupCount = (position.groups_as_evaluator_count ?? 0)
                        + (position.groups_as_evaluatee_count ?? 0)
                        + (position.head_to_head_groups_as_evaluator_count ?? 0)
                        + (position.head_to_head_groups_as_evaluatee_count ?? 0);

                    return (
                        <li key={position.id} className={`relative ${isRoot ? '' : 'pl-5'}`}>
                            {!isRoot && (
                                <>
                                    <span aria-hidden className="absolute top-[18px] left-0 h-px w-5 bg-zinc-400 dark:bg-zinc-500" />
                                    {isLast && (
                                        <span aria-hidden className="absolute top-[19px] bottom-0 -left-px w-px bg-card" />
                                    )}
                                </>
                            )}
                            <div className={`group relative flex items-start justify-between gap-3 rounded-lg px-2 py-1.5 transition-colors hover:bg-zinc-100 dark:hover:bg-zinc-800 ${isRoot ? 'bg-muted/40' : ''}`}>
                                {hasChildren && expanded && (
                                    <span aria-hidden className="absolute top-[30px] left-[18px] h-3 w-px bg-zinc-400 dark:bg-zinc-500" />
                                )}
                                <div className="flex min-w-0 flex-1 items-start gap-2">
                                    {hasChildren ? (
                                        <button
                                            type="button"
                                            className="mt-0.5 cursor-pointer rounded p-0.5 text-muted-foreground transition-colors hover:bg-background hover:text-foreground"
                                            aria-expanded={expanded}
                                            aria-label={`${expanded ? 'Collapse' : 'Expand'} ${position.title}`}
                                            onClick={() => toggleExpanded(position.id)}
                                        >
                                            {expanded ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                                        </button>
                                    ) : (
                                        <span className="mt-1.5 ml-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-zinc-300 dark:bg-zinc-600" />
                                    )}
                                    <Link href={`/evaluation/structure/positions/${position.id}`} className="min-w-0 flex-1 cursor-pointer rounded-md">
                                        <span className="font-medium tracking-tight group-hover:underline">{position.title}</span>
                                        <div className="mt-1 flex flex-wrap gap-1.5">
                                            <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground group-hover:bg-white dark:group-hover:bg-zinc-900">{position.scope}</span>
                                            {position.max_incumbents ? (
                                                <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground group-hover:bg-white dark:group-hover:bg-zinc-900">max {position.max_incumbents}</span>
                                            ) : null}
                                            <span className={`rounded-full px-2 py-0.5 text-[11px] ${assignedCount > 0 ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-muted text-muted-foreground group-hover:bg-white dark:group-hover:bg-zinc-900'}`}>
                                                {assignedCount} assigned
                                            </span>
                                            <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground group-hover:bg-white dark:group-hover:bg-zinc-900">
                                                {groupCount} {groupCount === 1 ? 'group' : 'groups'}
                                            </span>
                                            {hasChildren ? (
                                                <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] text-muted-foreground group-hover:bg-white dark:group-hover:bg-zinc-900">
                                                    {position.children.length} {position.children.length === 1 ? 'child' : 'children'}
                                                </span>
                                            ) : null}
                                        </div>
                                    </Link>
                                </div>
                                {canManage && (
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        className="h-7 px-2 text-xs"
                                        onClick={() => setPositionToDelete(position)}
                                    >
                                        Delete
                                    </Button>
                                )}
                            </div>
                            {hasChildren && expanded && renderTree(position.children, depth + 1)}
                        </li>
                    );
                })}
            </ul>
        );
    }

    function createUnit(e: React.FormEvent) {
        e.preventDefault();
        unitForm.post('/evaluation/structure/units', {
            onSuccess: () => unitForm.reset(),
        });
    }

    function createPosition(e: React.FormEvent) {
        e.preventDefault();
        positionForm.transform((data) => ({
            ...data,
            eval_unit_id: selectedUnit?.id,
            parent_position_id: data.parent_position_id || null,
            max_incumbents: data.max_incumbents || null,
        }));
        const parentId = positionForm.data.parent_position_id;
        positionForm.post('/evaluation/structure/positions', {
            onSuccess: () => {
                if (parentId) expandAncestors(Number(parentId));
                positionForm.reset('title', 'parent_position_id', 'max_incumbents');
            },
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Structure" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="grid gap-4 lg:grid-cols-[280px_1fr]">
                    <Card>
                        <CardHeader>
                            <CardTitle>Units</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1">
                            {units.map((unit) => (
                                <button
                                    key={unit.id}
                                    type="button"
                                    onClick={() => {
                                        setSelectedUnitId(unit.id);
                                        setExpandedIds(new Set());
                                        positionForm.setData('eval_unit_id', unit.id.toString());
                                        syncStructureUrl(unit.id, new Set());
                                    }}
                                    className={`w-full cursor-pointer rounded-lg border-l-2 px-3 py-2 text-left text-sm transition-colors ${selectedUnit?.id === unit.id ? 'border-l-foreground bg-muted' : 'border-l-transparent hover:border-l-zinc-400 hover:bg-zinc-100 dark:hover:border-l-zinc-500 dark:hover:bg-zinc-800'}`}
                                >
                                    <div className="font-medium">{unit.name}</div>
                                    <div className="text-xs text-muted-foreground">{unit.positions.length} positions</div>
                                </button>
                            ))}
                            {canManage && (
                                <form onSubmit={createUnit} className="space-y-2 border-t pt-3">
                                    <Label>New unit</Label>
                                    <Input value={unitForm.data.name} onChange={(e) => unitForm.setData('name', e.target.value)} placeholder="Department name" />
                                    <SearchableSelect
                                        options={unitTypeOptions}
                                        value={unitForm.data.unit_type}
                                        onValueChange={(value) => unitForm.setData('unit_type', value || 'department')}
                                        placeholder="Unit type"
                                        searchPlaceholder="Search unit types..."
                                        emptyText="No unit type found."
                                        maxDisplay={unitTypeOptions.length}
                                    />
                                    <Button type="submit" size="sm" disabled={unitForm.processing}>Add unit</Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>{selectedUnit?.name ?? 'Structure'}</CardTitle>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {selectedUnit ? `${selectedUnit.positions.length} positions` : 'Select a unit'}
                                </p>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div>
                                {renderTree(tree, 0)}
                                {tree.length === 0 && <p className="text-sm text-muted-foreground">No positions in this unit yet.</p>}
                            </div>

                            {canManage && selectedUnit && (
                                <form onSubmit={createPosition} className="grid gap-3 rounded-lg border border-dashed p-3 md:grid-cols-2">
                                    <div className="md:col-span-2">
                                        <Label>Add position</Label>
                                    </div>
                                    <Input value={positionForm.data.title} onChange={(e) => positionForm.setData('title', e.target.value)} placeholder="Position title" />
                                    <SearchableSelect
                                        options={[{ id: 'none', name: 'No parent' }, ...parentOptions]}
                                        value={positionForm.data.parent_position_id || 'none'}
                                        onValueChange={(value) => positionForm.setData('parent_position_id', !value || value === 'none' ? '' : value)}
                                        placeholder="Reports to"
                                        searchPlaceholder="Search positions..."
                                        emptyText="No position found."
                                        maxDisplay={parentOptions.length + 1}
                                    />
                                    <SearchableSelect
                                        options={scopeOptions}
                                        value={positionForm.data.scope}
                                        onValueChange={(value) => positionForm.setData('scope', value || 'department')}
                                        placeholder="Scope"
                                        searchPlaceholder="Search scopes..."
                                        emptyText="No scope found."
                                        maxDisplay={scopeOptions.length}
                                    />
                                    <Input value={positionForm.data.max_incumbents} onChange={(e) => positionForm.setData('max_incumbents', e.target.value)} placeholder="Max incumbents (optional)" />
                                    <Button type="submit" disabled={positionForm.processing}>Add position</Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            <AlertDialog open={positionToDelete !== null} onOpenChange={(open) => { if (!open && !deleting) setPositionToDelete(null); }}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete {positionToDelete?.title}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            This permanently removes the position from the database. Child positions are not deleted with it.
                            {(positionToDelete?.children_count ?? 0) > 0
                                ? ` This position has ${positionToDelete?.children_count} child ${positionToDelete?.children_count === 1 ? 'position' : 'positions'}, so delete will be blocked until those are removed or reassigned.`
                                : ''}
                            {(positionToDelete?.active_assignments_count ?? 0) > 0
                                ? ` It also has ${positionToDelete?.active_assignments_count} active ${positionToDelete?.active_assignments_count === 1 ? 'assignment' : 'assignments'}, which must be ended first.`
                                : ''}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deleting}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                            disabled={deleting}
                            onClick={(event) => {
                                event.preventDefault();
                                if (!positionToDelete) return;
                                setDeleting(true);
                                router.delete(`/evaluation/structure/positions/${positionToDelete.id}`, {
                                    preserveScroll: true,
                                    onFinish: () => {
                                        setDeleting(false);
                                        setPositionToDelete(null);
                                    },
                                });
                            }}
                        >
                            {deleting ? 'Deleting…' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AppLayout>
    );
}
