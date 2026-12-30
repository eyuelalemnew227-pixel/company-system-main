import InputError from '@/components/input-error';
import HeadMultiSelect, { type HeadOption } from '@/components/evaluation/head-multi-select';
import QuestionPicker, { type EvaluationQuestionOption } from '@/components/evaluation/question-picker';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Evaluation Question Groups', href: '/evaluation/question-groups' },
    { title: 'Create Group', href: '/evaluation/question-groups/create' },
];

const HEAD_TO_HEAD_UNIT = 'head_to_head';

type PositionOption = {
    id: number;
    eval_unit_id: number;
    title: string;
    parent_position_id: number | null;
    is_unit_head?: boolean;
    unit?: { name: string };
};

function positionsForUnit(positions: PositionOption[], unitId: string) {
    if (!unitId) return [];
    const unitPositions = positions.filter((position) => position.eval_unit_id.toString() === unitId);
    const parentIds = new Set(unitPositions.map((position) => position.parent_position_id).filter(Boolean));
    return positions.filter((position) => position.eval_unit_id.toString() === unitId || parentIds.has(position.id));
}

export default function CreateEvaluationQuestionGroup({
    units,
    positions,
    heads,
    questions,
    evaluationTypes,
    purposes,
    selectedUnitId,
}: {
    units: Array<{ id: number; name: string }>;
    positions: PositionOption[];
    heads: HeadOption[];
    questions: EvaluationQuestionOption[];
    evaluationTypes: Array<{ id: number; name: string }>;
    purposes: Record<string, string>;
    selectedUnitId?: string | null;
}) {
    const { data, setData, post, errors, processing } = useForm({
        eval_unit_id: selectedUnitId ? String(selectedUnitId) : '',
        name: '',
        purpose: selectedUnitId === HEAD_TO_HEAD_UNIT ? 'peer' : 'top_down',
        is_head_to_head: selectedUnitId === HEAD_TO_HEAD_UNIT,
        evaluator_position_id: '',
        evaluatee_position_id: '',
        evaluatee_unit_id: '',
        evaluator_head_ids: [] as number[],
        evaluatee_head_ids: [] as number[],
        is_active: true,
        question_ids: [] as number[],
        question_weights: {} as Record<number, number>,
    });

    const isHeadToHead = data.eval_unit_id === HEAD_TO_HEAD_UNIT;
    const isDepartment = !isHeadToHead && data.purpose === 'department_to_department';
    const isCrossDepartment = !isHeadToHead && data.purpose === 'cross_department';
    const unitPositions = positionsForUnit(positions, isHeadToHead ? '' : data.eval_unit_id);
    const evaluatorPositions = isDepartment
        ? positions.filter((position) => position.eval_unit_id.toString() === data.eval_unit_id && position.is_unit_head)
        : isCrossDepartment
            ? positions.filter((position) => position.eval_unit_id.toString() === data.eval_unit_id)
            : unitPositions;
    const evaluateePositions = isCrossDepartment
        ? positions.filter((position) => position.eval_unit_id.toString() !== data.eval_unit_id)
        : unitPositions;
    const unitOptions = useMemo(
        () => [
            { id: HEAD_TO_HEAD_UNIT, name: 'Department Head-to-head' },
            ...sortedSelectOptions(units.map((unit) => ({ id: unit.id, name: unit.name }))),
        ],
        [units],
    );
    const purposeOptions = useMemo(
        () => sortedSelectOptions(Object.entries(purposes).map(([value, label]) => ({ id: value, name: label }))),
        [purposes],
    );
    const positionOptions = useMemo(
        () => sortedSelectOptions(evaluatorPositions.map((position) => ({
            id: position.id,
            name: position.eval_unit_id.toString() === data.eval_unit_id || !position.unit
                ? position.title
                : `${position.title} · ${position.unit.name}`,
        }))),
        [evaluatorPositions, data.eval_unit_id],
    );
    const evaluateePositionOptions = useMemo(
        () => sortedSelectOptions(evaluateePositions.map((position) => ({
            id: position.id,
            name: position.unit ? `${position.title} · ${position.unit.name}` : position.title,
        }))),
        [evaluateePositions],
    );
    const evaluateeUnitOptions = useMemo(
        () => sortedSelectOptions(units.filter((unit) => unit.id.toString() !== data.eval_unit_id).map((unit) => ({ id: unit.id, name: unit.name }))),
        [units, data.eval_unit_id],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create Evaluation Question Group" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex items-center justify-between">
                        <CardTitle>Create Question Group</CardTitle>
                        <CardAction><Link href="/evaluation/question-groups"><Button>Go Back</Button></Link></CardAction>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={(e) => { e.preventDefault(); post('/evaluation/question-groups'); }} className="space-y-4">
                            <div>
                                <Label>Department / unit</Label>
                                <SearchableSelect
                                    options={unitOptions}
                                    value={data.eval_unit_id}
                                    onValueChange={(value) => {
                                        const nextHeadToHead = value === HEAD_TO_HEAD_UNIT;
                                        setData({
                                            ...data,
                                            eval_unit_id: value,
                                            is_head_to_head: nextHeadToHead,
                                            purpose: nextHeadToHead ? 'peer' : data.purpose,
                                            evaluator_position_id: '',
                                            evaluatee_position_id: '',
                                            evaluatee_unit_id: '',
                                            evaluator_head_ids: [],
                                            evaluatee_head_ids: [],
                                        });
                                    }}
                                    placeholder="Select department"
                                    searchPlaceholder="Search departments..."
                                    emptyText="No department found."
                                    maxDisplay={unitOptions.length || 1}
                                />
                                <InputError message={errors.eval_unit_id} />
                            </div>
                            <div>
                                <Label>Name</Label>
                                <Input value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="e.g. Finance Director evaluates Controller" />
                                <InputError message={errors.name} />
                            </div>
                            <div>
                                <Label>Purpose</Label>
                                <SearchableSelect
                                    options={purposeOptions}
                                    value={data.purpose}
                                    onValueChange={(value) => setData({
                                        ...data,
                                        purpose: value || 'top_down',
                                        evaluator_position_id: '',
                                        evaluatee_position_id: '',
                                        evaluatee_unit_id: '',
                                    })}
                                    placeholder="Select purpose"
                                    searchPlaceholder="Search purposes..."
                                    emptyText="No purpose found."
                                    disabled={isHeadToHead}
                                    maxDisplay={purposeOptions.length || 1}
                                />
                                <InputError message={errors.purpose} />
                            </div>
                            {isHeadToHead ? (
                                <>
                                    <div>
                                        <Label>Evaluator heads</Label>
                                        <HeadMultiSelect
                                            heads={heads}
                                            selectedIds={data.evaluator_head_ids}
                                            onChange={(ids) => setData('evaluator_head_ids', ids)}
                                            searchPlaceholder="Search heads who fill this evaluation..."
                                        />
                                        <InputError message={errors.evaluator_head_ids} />
                                    </div>
                                    <div>
                                        <Label>Evaluatee heads</Label>
                                        <HeadMultiSelect
                                            heads={heads}
                                            selectedIds={data.evaluatee_head_ids}
                                            onChange={(ids) => setData('evaluatee_head_ids', ids)}
                                            searchPlaceholder="Search heads being evaluated..."
                                        />
                                        <InputError message={errors.evaluatee_head_ids} />
                                    </div>
                                </>
                            ) : (
                                <>
                                    <div>
                                        <Label>Evaluator position</Label>
                                        <SearchableSelect
                                            options={positionOptions}
                                            value={data.evaluator_position_id}
                                            onValueChange={(value) => setData('evaluator_position_id', value)}
                                            placeholder={data.eval_unit_id ? (isDepartment ? 'Unit head who fills this evaluation' : 'Who fills this evaluation') : 'Select a department first'}
                                            searchPlaceholder="Search positions..."
                                            emptyText="No position found."
                                            disabled={!data.eval_unit_id}
                                            maxDisplay={positionOptions.length || 1}
                                        />
                                        <InputError message={errors.evaluator_position_id} />
                                        {isCrossDepartment && (
                                            <p className="mt-1 text-xs text-muted-foreground">Anyone currently assigned to this position can fill the evaluation, including every branch manager on a branch.</p>
                                        )}
                                    </div>
                                    {isDepartment ? (
                                        <div>
                                            <Label>Evaluatee department</Label>
                                            <SearchableSelect
                                                options={evaluateeUnitOptions}
                                                value={data.evaluatee_unit_id}
                                                onValueChange={(value) => setData('evaluatee_unit_id', value)}
                                                placeholder={data.eval_unit_id ? 'Department being evaluated' : 'Select a department first'}
                                                searchPlaceholder="Search departments..."
                                                emptyText="No department found."
                                                disabled={!data.eval_unit_id}
                                                maxDisplay={evaluateeUnitOptions.length || 1}
                                            />
                                            <InputError message={errors.evaluatee_unit_id} />
                                        </div>
                                    ) : (
                                        <div>
                                            <Label>Evaluatee position</Label>
                                            <SearchableSelect
                                                options={evaluateePositionOptions}
                                                value={data.evaluatee_position_id}
                                                onValueChange={(value) => setData('evaluatee_position_id', value)}
                                                placeholder={data.eval_unit_id ? (isCrossDepartment ? 'Position in another department' : 'Who is being evaluated') : 'Select a department first'}
                                                searchPlaceholder="Search positions..."
                                                emptyText="No position found."
                                                disabled={!data.eval_unit_id}
                                                maxDisplay={evaluateePositionOptions.length || 1}
                                            />
                                            <InputError message={errors.evaluatee_position_id} />
                                        </div>
                                    )}
                                </>
                            )}
                            <div className="space-y-2">
                                <Label>Questions</Label>
                                <QuestionPicker
                                    questions={questions}
                                    evaluationTypes={evaluationTypes}
                                    selectedIds={data.question_ids}
                                    onChange={(ids) => setData('question_ids', ids)}
                                />
                                <InputError message={errors.question_ids} />
                            </div>
                            <Button type="submit" disabled={processing}>Save</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
