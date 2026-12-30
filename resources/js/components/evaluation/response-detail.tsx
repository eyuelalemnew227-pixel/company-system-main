import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Link } from '@inertiajs/react';

export type EvaluationResponseDetail = {
    id: number;
    period: string | null;
    group?: string | null;
    purpose: string | null;
    evaluator?: string;
    evaluatee: string;
    evaluator_position?: string | null;
    evaluatee_position: string | null;
    comment: string | null;
    total_score: string | number | null;
    status?: string | null;
    accepted_at?: string | null;
    rejected_at?: string | null;
    rejection_reason?: string | null;
    period_is_active?: boolean;
    is_editable?: boolean;
    can_review?: boolean;
    submitted_at: string | null;
    scores: Array<{ id: number; question_text: string; weight: string | number; score: number }>;
};

const scoreLabel = (score: number) => {
    const labels: Record<number, string> = {
        1: 'Poor',
        2: 'Fair',
        3: 'Good',
        4: 'Very Good',
        5: 'Excellent',
    };
    return labels[score] ?? String(score);
};

export const evaluationStatusLabel = (status?: string | null) => {
    if (status === 'pending') return 'Pending';
    if (status === 'submitted' || status === 'accepted' || status === 'rejected' || status === 'awaiting_review') return 'Submitted';
    return status ?? 'Submitted';
};

export const evaluationStatusClass = (status?: string | null) => {
    if (status === 'pending') return 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200';
    return 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200';
};

export default function ResponseDetail({
    response,
    backHref,
    backLabel,
    anonymous = false,
}: {
    response: EvaluationResponseDetail;
    backHref: string;
    backLabel: string;
    anonymous?: boolean;
}) {
    const status = response.status ?? 'submitted';

    return (
        <Card>
            <CardHeader className="flex items-center justify-between">
                <CardTitle>Evaluation #{response.id}</CardTitle>
                <Link href={backHref}>
                    <Button variant="outline" size="sm">{backLabel}</Button>
                </Link>
            </CardHeader>
            <hr />
            <CardContent className="space-y-6 pt-4">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <p className="text-sm text-muted-foreground">Period</p>
                        <p className="font-medium">{response.period ?? '—'}</p>
                    </div>
                    {anonymous ? null : (
                        <div>
                            <p className="text-sm text-muted-foreground">Question group</p>
                            <p className="font-medium">{response.group ?? '—'}</p>
                        </div>
                    )}
                    <div>
                        <p className="text-sm text-muted-foreground">Purpose</p>
                        <p className="font-medium">{response.purpose ?? '—'}</p>
                    </div>
                    {anonymous ? null : (
                        <div>
                            <p className="text-sm text-muted-foreground">Evaluator</p>
                            <p className="font-medium">{response.evaluator || '—'}</p>
                            <p className="text-sm text-muted-foreground">{response.evaluator_position ?? ''}</p>
                        </div>
                    )}
                    <div>
                        <p className="text-sm text-muted-foreground">Evaluatee</p>
                        <p className="font-medium">{response.evaluatee || '—'}</p>
                        <p className="text-sm text-muted-foreground">{response.evaluatee_position ?? ''}</p>
                    </div>
                    <div>
                        <p className="text-sm text-muted-foreground">Total score</p>
                        <p className="font-medium">{response.total_score ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-sm text-muted-foreground">Submitted at</p>
                        <p className="font-medium">{response.submitted_at ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-sm text-muted-foreground">Status</p>
                        <span className={`mt-1 inline-flex rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass(status)}`}>
                            {evaluationStatusLabel(status)}
                        </span>
                    </div>
                </div>

                <Table>
                    <TableHeader className="bg-slate-500 dark:bg-slate-700">
                        <TableRow>
                            <TableHead className="font-bold text-white">Question</TableHead>
                            <TableHead className="font-bold text-white">Weight</TableHead>
                            <TableHead className="font-bold text-white">Score</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {response.scores.map((score) => (
                            <TableRow key={score.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                <TableCell>{score.question_text}</TableCell>
                                <TableCell>{score.weight}</TableCell>
                                <TableCell>{score.score} · {scoreLabel(score.score)}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>

                <div>
                    <p className="text-sm text-muted-foreground">Comment</p>
                    <p className="font-medium">{response.comment || '—'}</p>
                </div>
            </CardContent>
        </Card>
    );
}
