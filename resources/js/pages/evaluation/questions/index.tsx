import TablePagination from '@/components/table-pagination';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Evaluation Questions', href: '/evaluation/questions' }];

export default function EvaluationQuestionsIndex({
    questions,
    evaluationTypes,
    request,
}: {
    questions: any;
    evaluationTypes: Array<{ id: number; name: string }>;
    request?: { search?: string; evaluation_type_id?: string };
}) {
    const { flash } = usePage<{ flash: { message?: string } }>().props;
    const { can } = usePermission();
    const [search, setSearch] = useState(request?.search ?? '');
    const [evaluationType, setEvaluationType] = useState(request?.evaluation_type_id ?? 'all');
    const typeOptions = useMemo(
        () => sortedSelectOptions(evaluationTypes.map((type) => ({ id: type.id, name: type.name }))),
        [evaluationTypes],
    );

    useEffect(() => {
        if (flash.message) toast.success(flash.message);
    }, [flash.message]);

    function handleSearch(next: Partial<{ search: string; evaluationType: string }> = {}) {
        const selected = { search, evaluationType, ...next };
        router.get('/evaluation/questions', {
            search: selected.search,
            evaluation_type_id: selected.evaluationType || 'all',
        }, { preserveState: true, replace: true });
    }

    function deleteQuestion(id: number) {
        if (confirm('Are you sure you want to delete this question?')) {
            router.delete(`/evaluation/questions/${id}`);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Evaluation Questions" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex flex-wrap items-center justify-between gap-3">
                        <CardTitle>Questions Management</CardTitle>
                        <div className="flex flex-wrap gap-2">
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search questions..."
                                onKeyDown={(e) => { if (e.key === 'Enter') handleSearch(); }}
                            />
                            <div className="w-64">
                                <SearchableSelect
                                    options={typeOptions}
                                    value={evaluationType}
                                    onValueChange={(value) => {
                                        const next = value || 'all';
                                        setEvaluationType(next);
                                        handleSearch({ evaluationType: next });
                                    }}
                                    placeholder="Evaluation type"
                                    searchPlaceholder="Search types..."
                                    emptyText="No type found."
                                    allowAll
                                    allLabel="All types"
                                    maxDisplay={typeOptions.length || 1}
                                />
                            </div>
                            <Button variant="secondary" onClick={() => handleSearch()}>Search</Button>
                        </div>
                        <CardAction>
                            {can('manage evaluation questions') && (
                                <Link href="/evaluation/questions/create">
                                    <Button variant="default">Create Question</Button>
                                </Link>
                            )}
                        </CardAction>
                    </CardHeader>
                    <hr />
                    <CardContent>
                        <Table>
                            <TableHeader className="bg-slate-500 dark:bg-slate-700">
                                <TableRow>
                                    <TableHead className="font-bold text-white">ID</TableHead>
                                    <TableHead className="font-bold text-white">Question Text</TableHead>
                                    <TableHead className="font-bold text-white">Evaluation Type</TableHead>
                                    <TableHead className="font-bold text-white">Status</TableHead>
                                    <TableHead className="font-bold text-white">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {questions.data.map((question: any, index: number) => (
                                    <TableRow key={question.id} className="odd:bg-slate-100 dark:odd:bg-slate-800">
                                        <TableCell>{(questions.from ?? 0) + index}</TableCell>
                                        <TableCell className="max-w-md truncate">{question.question_text}</TableCell>
                                        <TableCell>
                                            {question.evaluation_type?.name ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <span
                                                className={`rounded-full px-2 py-1 text-xs font-semibold ${
                                                    question.status === 'active'
                                                        ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
                                                        : 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200'
                                                }`}
                                            >
                                                {question.status}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            {can('manage evaluation questions') && (
                                                <>
                                                    <Link href={`/evaluation/questions/${question.id}/edit`}>
                                                        <Button variant="outline" size="sm">Edit</Button>
                                                    </Link>
                                                    <Button
                                                        className="m-2"
                                                        variant="destructive"
                                                        size="sm"
                                                        onClick={() => deleteQuestion(question.id)}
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
                    {questions.data.length > 0 ? (
                        <TablePagination links={questions.links} total={questions.total} from={questions.from} to={questions.to} />
                    ) : (
                        <div className="flex h-full items-center justify-center p-8">No Questions Found!</div>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
