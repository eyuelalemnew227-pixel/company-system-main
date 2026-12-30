import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Fill Evaluation', href: '/evaluation/fill' },
    { title: 'Evaluate', href: '#' },
];

const scoreOptions = [
    { value: 1, label: '1 · Poor' },
    { value: 2, label: '2 · Fair' },
    { value: 3, label: '3 · Good' },
    { value: 4, label: '4 · Very Good' },
    { value: 5, label: '5 · Excellent' },
];

export default function EvaluationFillShow({
    task,
    period,
    group,
}: {
    task: {
        evaluatee_name: string;
        evaluatee_position: string | null;
        evaluator_position: string | null;
        branch_name: string | null;
        evaluatee_assignment_id: number | null;
        evaluatee_unit_id?: number | null;
        fill_url: string;
    };
    period: { id: number; name: string };
    group: {
        id: number;
        name: string;
        purpose_label: string;
        questions: Array<{ id: number; question_text: string; weight: string | number }>;
    };
}) {
    const { data, setData, post, errors, processing } = useForm({
        comment: '',
        scores: group.questions.map((question) => ({ question_id: question.id, score: 0 })),
    });

    const allScored = data.scores.every((item) => item.score >= 1 && item.score <= 5);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Evaluate ${task.evaluatee_name}`} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex items-center justify-between">
                        <CardTitle>Fill Evaluation</CardTitle>
                        <CardAction>
                            <Link href="/evaluation/fill"><Button>Go Back</Button></Link>
                        </CardAction>
                    </CardHeader>
                    <hr />
                    <CardContent className="space-y-6 pt-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <p className="text-sm text-muted-foreground">You are evaluating</p>
                                <p className="font-medium">{task.evaluatee_name}</p>
                                <p className="text-sm text-muted-foreground">
                                    {task.evaluatee_position}{task.branch_name ? ` · ${task.branch_name}` : ''}
                                </p>
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">Your position</p>
                                <p className="font-medium">{task.evaluator_position ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">Group / period</p>
                                <p className="font-medium">{group.name}</p>
                                <p className="text-sm text-muted-foreground">{group.purpose_label} · {period.name}</p>
                            </div>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                post(task.fill_url);
                            }}
                            className="space-y-4"
                        >
                            {group.questions.map((question, index) => (
                                <div key={question.id} className="space-y-2 rounded-md border p-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <p className="font-medium">{question.question_text}</p>
                                        <p className="text-xs text-muted-foreground">Weight {question.weight}</p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {scoreOptions.map((option) => (
                                            <Button
                                                key={option.value}
                                                type="button"
                                                size="sm"
                                                variant={data.scores[index]?.score === option.value ? 'default' : 'outline'}
                                                onClick={() => {
                                                    const next = [...data.scores];
                                                    next[index] = { question_id: question.id, score: option.value };
                                                    setData('scores', next);
                                                }}
                                            >
                                                {option.label}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                            ))}
                            <InputError message={errors.scores} />

                            <div>
                                <Label>Comment</Label>
                                <Textarea value={data.comment} onChange={(e) => setData('comment', e.target.value)} placeholder="Optional comment" />
                                <InputError message={errors.comment} />
                            </div>

                            <Button type="submit" disabled={processing || !allScored}>Submit Evaluation</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
