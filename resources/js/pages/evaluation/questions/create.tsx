import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Evaluation Questions', href: '/evaluation/questions' },
    { title: 'Create Question', href: '/evaluation/questions/create' },
];

const statusOptions = sortedSelectOptions([
    { id: 'active', name: 'Active' },
    { id: 'inactive', name: 'Inactive' },
]);

export default function CreateEvaluationQuestion({
    evaluationTypes,
}: {
    evaluationTypes: Array<{ id: number; name: string }>;
}) {
    const { data, setData, post, errors, processing } = useForm({
        question_text: '',
        evaluation_type_id: '',
        status: 'active',
    });
    const typeOptions = useMemo(
        () => sortedSelectOptions(evaluationTypes.map((type) => ({ id: type.id, name: type.name }))),
        [evaluationTypes],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Create Evaluation Question" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex items-center justify-between">
                        <CardTitle>Create Question</CardTitle>
                        <CardAction>
                            <Link href="/evaluation/questions"><Button>Go Back</Button></Link>
                        </CardAction>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={(e) => { e.preventDefault(); post('/evaluation/questions'); }} className="space-y-4">
                            <div>
                                <Label>Question text</Label>
                                <Textarea value={data.question_text} onChange={(e) => setData('question_text', e.target.value)} />
                                <InputError message={errors.question_text} />
                            </div>
                            <div>
                                <Label>Evaluation type</Label>
                                <SearchableSelect
                                    options={typeOptions}
                                    value={data.evaluation_type_id}
                                    onValueChange={(value) => setData('evaluation_type_id', value)}
                                    placeholder="Select evaluation type"
                                    searchPlaceholder="Search evaluation types..."
                                    emptyText="No evaluation type found."
                                    maxDisplay={typeOptions.length || 1}
                                />
                                <InputError message={errors.evaluation_type_id} />
                            </div>
                            <div>
                                <Label>Status</Label>
                                <SearchableSelect
                                    options={statusOptions}
                                    value={data.status}
                                    onValueChange={(value) => setData('status', value || 'active')}
                                    placeholder="Status"
                                    searchPlaceholder="Search status..."
                                    emptyText="No status found."
                                    maxDisplay={statusOptions.length}
                                />
                            </div>
                            <Button type="submit" disabled={processing}>Save</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
