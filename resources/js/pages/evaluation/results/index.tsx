import TablePagination from '@/components/table-pagination';
import { evaluationStatusClass, evaluationStatusLabel } from '@/components/evaluation/response-detail';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Award, Building2, TrendingUp } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Results', href: '/evaluation/results' }];

type Kpi = {
    personal_avg_score: number | null;
    department_avg_score: number | null;
    combined_avg_score: number | null;
    department_name: string;
};

export default function EvaluationResultsIndex({
    responses,
    purposes,
    hasEmployee,
    kpi,
}: {
    responses: any;
    purposes: Record<string, string>;
    hasEmployee: boolean;
    kpi: Kpi;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="My Evaluation Results" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {hasEmployee ? (
                    <div className="grid gap-4 md:grid-cols-3">
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle className="text-sm font-medium">Personal Average</CardTitle>
                                <Award className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-2xl font-bold">
                                    {kpi.personal_avg_score !== null ? kpi.personal_avg_score.toFixed(2) : ''}
                                </div>
                                <p className="text-xs text-muted-foreground">Your overall evaluation score</p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle className="text-sm font-medium">Department Average</CardTitle>
                                <Building2 className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-2xl font-bold">
                                    {kpi.department_avg_score !== null ? kpi.department_avg_score.toFixed(2) : ''}
                                </div>
                                <p className="text-xs text-muted-foreground">{kpi.department_name}</p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle className="text-sm font-medium">Combined Average</CardTitle>
                                <TrendingUp className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-2xl font-bold">
                                    {kpi.combined_avg_score !== null ? kpi.combined_avg_score.toFixed(2) : ''}
                                </div>
                                <p className="text-xs text-muted-foreground"></p>
                            </CardContent>
                        </Card>
                    </div>
                ) : null}
                <Card>
                    <CardHeader>
                        <CardTitle>My Results</CardTitle>
                    </CardHeader>
                    <hr />
                    <CardContent>
                        {!hasEmployee ? (
                            <div className="p-8 text-center">Your account is not linked to an employee record.</div>
                        ) : (
                            <Table>
                                <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                    <TableRow>
                                        <TableHead className="font-bold text-white">ID</TableHead>
                                        <TableHead className="font-bold text-white">Position</TableHead>
                                        <TableHead className="font-bold text-white">Purpose</TableHead>
                                        <TableHead className="font-bold text-white">Period</TableHead>
                                        <TableHead className="font-bold text-white">Score</TableHead>
                                        <TableHead className="font-bold text-white">Status</TableHead>
                                        <TableHead className="font-bold text-white">Actions</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {responses.data.map((response: any, index: number) => (
                                        <TableRow key={response.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                            <TableCell>{(responses.from ?? 0) + index}</TableCell>
                                            <TableCell>{response.evaluatee_unit?.name ?? response.evaluatee_position?.title ?? '—'}</TableCell>
                                            <TableCell>{purposes[response.group?.purpose] ?? response.group?.purpose ?? '—'}</TableCell>
                                            <TableCell>{response.period?.evaluation_period_name ?? '—'}</TableCell>
                                            <TableCell>{response.total_score ?? '—'}</TableCell>
                                            <TableCell>
                                                <span className={`rounded-full px-2 py-1 text-xs font-semibold ${evaluationStatusClass('submitted')}`}>
                                                    {evaluationStatusLabel('submitted')}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <Link href={`/evaluation/results/${response.id}`}>
                                                    <Button variant="outline" size="sm">View</Button>
                                                </Link>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                    {hasEmployee && responses.data.length > 0 ? (
                        <TablePagination links={responses.links} total={responses.total} from={responses.from} to={responses.to} />
                    ) : hasEmployee ? (
                        <div className="flex h-full items-center justify-center p-8">No results found.</div>
                    ) : null}
                </Card>
            </div>
        </AppLayout>
    );
}
