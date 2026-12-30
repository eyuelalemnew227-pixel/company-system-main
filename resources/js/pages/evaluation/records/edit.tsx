import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Evaluation Records', href: '/evaluation/records' },
    { title: 'Edit Record', href: '#' },
];

const scoreOptions = [
    { value: 1, label: '1 · Poor' },
    { value: 2, label: '2 · Fair' },
    { value: 3, label: '3 · Good' },
    { value: 4, label: '4 · Very Good' },
    { value: 5, label: '5 · Excellent' },
];

type EditScore = {
    id: number;
    question_text: string;
    weight: string | number;
    score: number;
};

export default function EvaluationRecordEdit({
    response,
}: {
    response: {
        id: number;
        comment: string | null;
        status: string;
        period: string | null;
        group: string | null;
        purpose: string | null;
        evaluator: string;
        evaluatee: string;
        evaluatee_position: string | null;
        evaluator_position: string | null;
        scores: EditScore[];
    };
}) {
    const { data, setData, put, errors, processing } = useForm({
        comment: response.comment ?? '',
        scores: response.scores.map((score) => ({ id: score.id, score: score.score })),
    });

    const allScored = data.scores.every((item) => item.score >= 1 && item.score <= 5);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit evaluation for ${response.evaluatee}`} />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex items-center justify-between">
                        <CardTitle>Edit Evaluation Record</CardTitle>
                        <CardAction>
                            <Link href={`/evaluation/records/${response.id}`}><Button>Go Back</Button></Link>
                        </CardAction>
                    </CardHeader>
                    <hr />
                    <CardContent className="space-y-6 pt-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <p className="text-sm text-muted-foreground">Evaluator</p>
                                <p className="font-medium">{response.evaluator}</p>
                                <p className="text-sm text-muted-foreground">{response.evaluator_position ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">Evaluatee</p>
                                <p className="font-medium">{response.evaluatee}</p>
                                <p className="text-sm text-muted-foreground">{response.evaluatee_position ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">Group / period</p>
                                <p className="font-medium">{response.group ?? '—'}</p>
                                <p className="text-sm text-muted-foreground">{response.purpose ?? '—'} · {response.period ?? '—'}</p>
                            </div>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                put(`/evaluation/records/${response.id}`);
                            }}
                            className="space-y-4"
                        >
                            {response.scores.map((question, index) => (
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
                                                    next[index] = { id: question.id, score: option.value };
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

                            <Button type="submit" disabled={processing || !allScored}>Save Changes</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
