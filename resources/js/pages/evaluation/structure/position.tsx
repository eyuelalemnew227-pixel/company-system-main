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
import { useEffect, useMemo, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';

type Named = { id: number; title?: string; name?: string; unit?: { name: string } };
type Group = {
    id: number;
    name: string;
    purpose: string;
    evaluatee_position?: { title: string } | null;
    evaluatee_unit?: { name: string } | null;
    evaluator_position?: { title: string } | null;
    is_head_to_head?: boolean;
    evaluator_heads?: Array<{ title: string }>;
    evaluatee_heads?: Array<{ title: string }>;
};

function headTitles(heads?: Array<{ title: string }>) {
    return (heads || []).map((head) => head.title).join(', ') || 'not set';
}
type Assignment = {
    id: number;
    employee?: { first_name: string; last_name: string; employee_code: string };
    branch?: { name: string } | null;
};

function Chip({ children, tone = 'muted' }: { children: ReactNode; tone?: 'muted' | 'active' }) {
    return (
        <span className={`rounded-full px-2 py-0.5 text-[11px] ${tone === 'active' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-muted text-muted-foreground'}`}>
            {children}
        </span>
    );
}

function PositionLink({ position }: { position: Named }) {
    return (
        <Link
            href={`/evaluation/structure/positions/${position.id}`}
            className="group flex cursor-pointer items-center rounded-lg px-2 py-1.5 text-sm transition-colors hover:bg-zinc-100 dark:hover:bg-zinc-800"
        >
            <span className="font-medium tracking-tight group-hover:underline">{position.title}</span>
            {position.unit?.name ? <span className="text-muted-foreground"> · {position.unit.name}</span> : null}
        </Link>
    );
}

export default function EvaluationPositionShow({
    position,
    peers,
    parentOptions,
    purposes,
    structureReturn,
}: {
    position: any;
    peers: Named[];
    parentOptions: Array<{ id: number; title: string; unit?: { name: string } }>;
    purposes: Record<string, string>;
    structureReturn?: { unit: number; expanded: number[] };
}) {
    const structureHref = structureReturn
        ? `/evaluation/structure?unit=${structureReturn.unit}${structureReturn.expanded.length ? `&expanded=${structureReturn.expanded.join(',')}` : ''}`
        : '/evaluation/structure';
    const { flash } = usePage<{ flash: { message?: string; error?: string } }>().props;
    const { can } = usePermission();
    const canManageStructure = can('manage evaluation structure');
    const canManageAssignments = can('manage evaluation assignments');

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
        if (flash.error) toast.error(flash.error);
    }, [flash.message, flash.error]);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Evaluation Structure', href: structureHref },
        { title: position.title, href: `/evaluation/structure/positions/${position.id}` },
    ];

    const form = useForm({
        eval_unit_id: position.eval_unit_id,
        title: position.title,
        parent_position_id: position.parent_position_id ? String(position.parent_position_id) : '',
        scope: position.scope,
        max_incumbents: position.max_incumbents ? String(position.max_incumbents) : '',
        is_active: Boolean(position.is_active),
    });

    const insertForm = useForm({
        title: '',
        scope: position.scope,
        max_incumbents: '',
    });

    function savePosition(e: FormEvent) {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            parent_position_id: data.parent_position_id || null,
            max_incumbents: data.max_incumbents || null,
        }));
        form.put(`/evaluation/structure/positions/${position.id}`);
    }

    function insertAbove(e: FormEvent) {
        e.preventDefault();
        insertForm.transform((data) => ({
            ...data,
            max_incumbents: data.max_incumbents || null,
        }));
        insertForm.post(`/evaluation/structure/positions/${position.id}/insert-above`);
    }

    const parentSelectOptions = useMemo(
        () => [
            { id: 'none', name: 'No parent' },
            ...sortedSelectOptions(parentOptions.map((option) => ({
                id: option.id,
                name: `${option.title}${option.unit ? ` · ${option.unit.name}` : ''}`,
            }))),
        ],
        [parentOptions],
    );
    const scopeOptions = useMemo(
        () => sortedSelectOptions([
            { id: 'company', name: 'Company' },
            { id: 'department', name: 'Department' },
            { id: 'branch', name: 'Branch' },
        ]),
        [],
    );

    const fills = (position.groups_as_evaluator || []) as Group[];
    const evaluatedBy = (position.groups_as_evaluatee || []) as Group[];
    const attachedPurposes = Array.from(new Set([...fills, ...evaluatedBy].map((group) => group.is_head_to_head ? 'Department Head-to-head' : (purposes[group.purpose] || group.purpose))));
    const children = (position.children || []) as Named[];
    const assignments = (position.active_assignments || []) as Assignment[];
    const groupCount = fills.length + evaluatedBy.length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={position.title} />
            <div className="flex h-full flex-1 flex-col gap-3 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">{position.title}</h1>
                        <div className="mt-1.5 flex flex-wrap gap-1.5">
                            <Chip>{position.unit?.name}</Chip>
                            <Chip>{position.scope}</Chip>
                            {position.max_incumbents ? <Chip>max {position.max_incumbents}</Chip> : null}
                            <Chip tone={assignments.length > 0 ? 'active' : 'muted'}>{assignments.length} assigned</Chip>
                            <Chip>{groupCount} {groupCount === 1 ? 'group' : 'groups'}</Chip>
                            {attachedPurposes.map((purpose) => <Chip key={purpose}>{purpose}</Chip>)}
                        </div>
                    </div>
                    <Link href={structureHref}>
                        <Button variant="ghost" size="sm" className="text-muted-foreground">Back to structure</Button>
                    </Link>
                </div>

                <div className="grid items-start gap-3 lg:grid-cols-[minmax(280px,0.9fr)_1.1fr]">
                    <div className="space-y-3">
                        <Card className="gap-2 py-3 shadow-none">
                            <CardHeader className="px-4 pb-0">
                                <CardTitle className="text-sm font-medium">Hierarchy</CardTitle>
                            </CardHeader>
                            <CardContent className="px-4">
                                <div>
                                    <p className="text-[11px] tracking-wide text-muted-foreground uppercase">Top</p>
                                    <div className="mt-0.5">
                                        {position.parent ? <PositionLink position={position.parent} /> : <p className="px-2 py-1.5 text-sm text-muted-foreground">None</p>}
                                    </div>
                                </div>

                                <div className="ml-[7px] h-3 border-l border-zinc-400 dark:border-zinc-500" />

                                <div className="inline-flex rounded-md bg-muted/50 px-2.5 py-1.5">
                                    <p className="text-sm font-medium">{position.title}</p>
                                </div>

                                <div className="ml-[7px] h-3 border-l border-zinc-400 dark:border-zinc-500" />

                                <div>
                                    <p className="text-[11px] tracking-wide text-muted-foreground uppercase">Bottom</p>
                                    {children.length ? (
                                        <ul className="relative mt-1 ml-[7px] border-l border-zinc-400 dark:border-zinc-500">
                                            {children.map((child, index) => (
                                                <li key={child.id} className="relative py-0.5 pl-4">
                                                    <span aria-hidden className="absolute top-[18px] left-0 h-px w-4 bg-zinc-400 dark:bg-zinc-500" />
                                                    {index === children.length - 1 && (
                                                        <span aria-hidden className="absolute top-[19px] bottom-0 -left-px w-px bg-card" />
                                                    )}
                                                    <PositionLink position={child} />
                                                </li>
                                            ))}
                                        </ul>
                                    ) : (
                                        <p className="mt-0.5 text-sm text-muted-foreground">None</p>
                                    )}
                                </div>

                                <div className="mt-3 border-t pt-2.5">
                                    <p className="text-[11px] tracking-wide text-muted-foreground uppercase">Peers</p>
                                    {peers.length ? (
                                        <div className="mt-1 space-y-0.5">
                                            {peers.map((peer) => <PositionLink key={peer.id} position={peer} />)}
                                        </div>
                                    ) : (
                                        <p className="mt-0.5 px-2 py-1.5 text-sm text-muted-foreground">None</p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="gap-2 py-3 shadow-none">
                            <CardHeader className="flex flex-row items-center justify-between px-4 pb-0">
                                <CardTitle className="text-sm font-medium">Assigned employees</CardTitle>
                                {canManageAssignments && (
                                    <Link href={`/evaluation/assignments/create?eval_position_id=${position.id}`}>
                                        <Button size="sm" variant="outline">Assign employee</Button>
                                    </Link>
                                )}
                            </CardHeader>
                            <CardContent className="space-y-0.5 px-4">
                                {assignments.map((assignment) => (
                                    <div key={assignment.id} className="flex items-center justify-between rounded-md px-2 py-1.5 text-sm hover:bg-muted/60">
                                        <span>
                                            {assignment.employee?.first_name} {assignment.employee?.last_name}
                                            <span className="text-muted-foreground"> ({assignment.employee?.employee_code})</span>
                                            {assignment.branch ? <span className="text-muted-foreground"> · {assignment.branch.name}</span> : null}
                                        </span>
                                        {canManageAssignments && (
                                            <Button size="sm" variant="ghost" className="h-7 px-2 text-xs text-muted-foreground" onClick={() => router.post(`/evaluation/assignments/${assignment.id}/end`)}>
                                                End
                                            </Button>
                                        )}
                                    </div>
                                ))}
                                {assignments.length === 0 && <p className="text-sm text-muted-foreground">No employees assigned.</p>}
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-3">
                        {canManageStructure && (
                            <Card className="gap-2 py-3 shadow-none">
                                <CardHeader className="px-4 pb-0">
                                    <CardTitle className="text-sm font-medium">Edit position</CardTitle>
                                </CardHeader>
                                <CardContent className="px-4">
                                    <form onSubmit={savePosition} className="grid gap-2 sm:grid-cols-2">
                                        <div>
                                            <Label>Title</Label>
                                            <Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                                        </div>
                                        <div>
                                            <Label>Reports to</Label>
                                            <SearchableSelect
                                                options={parentSelectOptions}
                                                value={form.data.parent_position_id || 'none'}
                                                onValueChange={(value) => form.setData('parent_position_id', !value || value === 'none' ? '' : value)}
                                                placeholder="Reports to"
                                                searchPlaceholder="Search positions..."
                                                emptyText="No position found."
                                                maxDisplay={parentSelectOptions.length}
                                            />
                                        </div>
                                        <div>
                                            <Label>Scope</Label>
                                            <SearchableSelect
                                                options={scopeOptions}
                                                value={form.data.scope}
                                                onValueChange={(value) => form.setData('scope', value || form.data.scope)}
                                                placeholder="Scope"
                                                searchPlaceholder="Search scopes..."
                                                emptyText="No scope found."
                                                maxDisplay={scopeOptions.length}
                                            />
                                        </div>
                                        <div>
                                            <Label>Max incumbents</Label>
                                            <Input value={form.data.max_incumbents} onChange={(e) => form.setData('max_incumbents', e.target.value)} />
                                        </div>
                                        <Button type="submit" size="sm" className="w-fit" disabled={form.processing}>Save position</Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}

                        <Card className="gap-2 py-3 shadow-none">
                            <CardHeader className="flex flex-row items-center justify-between px-4 pb-0">
                                <CardTitle className="text-sm font-medium">Question groups</CardTitle>
                                {canManageStructure && (
                                    <Link href={`/evaluation/question-groups/create?eval_unit_id=${position.eval_unit_id}`}>
                                        <Button size="sm" variant="outline">Create group</Button>
                                    </Link>
                                )}
                            </CardHeader>
                            <CardContent className="grid gap-3 px-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <p className="text-sm font-medium">This position fills</p>
                                    {fills.map((group) => (
                                        <div key={group.id} className="rounded-md px-2 py-1.5 hover:bg-muted/60">
                                            <p className="text-sm font-medium">{group.name}</p>
                                            <div className="mt-1 flex flex-wrap gap-1.5">
                                                <Chip>{group.is_head_to_head ? 'Department Head-to-head' : (purposes[group.purpose] || group.purpose)}</Chip>
                                                <Chip>evaluates {group.is_head_to_head ? headTitles(group.evaluatee_heads) : (group.evaluatee_unit?.name ?? group.evaluatee_position?.title ?? 'not set')}</Chip>
                                            </div>
                                        </div>
                                    ))}
                                    {fills.length === 0 && <p className="text-sm text-muted-foreground">No evaluations to fill.</p>}
                                </div>
                                <div className="space-y-1">
                                    <p className="text-sm font-medium">This position is evaluated</p>
                                    {evaluatedBy.map((group) => (
                                        <div key={group.id} className="rounded-md px-2 py-1.5 hover:bg-muted/60">
                                            <p className="text-sm font-medium">{group.name}</p>
                                            <div className="mt-1 flex flex-wrap gap-1.5">
                                                <Chip>{group.is_head_to_head ? 'Department Head-to-head' : (purposes[group.purpose] || group.purpose)}</Chip>
                                                <Chip>by {group.is_head_to_head ? headTitles(group.evaluator_heads) : (group.evaluator_position?.title ?? 'not set')}</Chip>
                                            </div>
                                        </div>
                                    ))}
                                    {evaluatedBy.length === 0 && <p className="text-sm text-muted-foreground">No evaluations about this position.</p>}
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                {canManageStructure && (
                    <form onSubmit={insertAbove} className="grid gap-2 rounded-lg border border-dashed p-3 md:grid-cols-[1fr_180px_auto]">
                        <div className="md:col-span-3">
                            <Label>Insert a position above this one</Label>
                        </div>
                        <Input value={insertForm.data.title} onChange={(e) => insertForm.setData('title', e.target.value)} placeholder="New position title" />
                        <SearchableSelect
                            options={scopeOptions}
                            value={insertForm.data.scope}
                            onValueChange={(value) => insertForm.setData('scope', value || insertForm.data.scope)}
                            placeholder="Scope"
                            searchPlaceholder="Search scopes..."
                            emptyText="No scope found."
                            maxDisplay={scopeOptions.length}
                        />
                        <Button type="submit" size="sm" variant="outline" disabled={insertForm.processing}>Insert above</Button>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
