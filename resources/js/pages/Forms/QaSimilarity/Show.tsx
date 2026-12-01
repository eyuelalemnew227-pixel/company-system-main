import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ArrowLeft, Eye } from 'lucide-react';
import { useMemo, useState } from 'react';

type MetadataRow = {
	inspection_date: string | null;
	inspector_name: string;
	inspection_type: string;
	score: number | null;
	shift: string;
};

type ComparisonRow = {
	question: string;
	inspector_response: string;
	qa_response: string;
	is_match: boolean;
};

export default function QaSimilarityShow({
	form_title,
	similarity_percent,
	similar_questions,
	match_count,
	mismatch_count,
	metadata,
	comparisons,
	qa_submission_id,
	inspector_submission_id,
}: {
	form_title: string;
	form_type: string;
	similarity_percent: number;
	similar_questions: number;
	match_count: number;
	mismatch_count: number;
	metadata: MetadataRow[];
	comparisons: ComparisonRow[];
	qa_submission_id: number;
	inspector_submission_id: number;
}) {
	const [mismatchesOnly, setMismatchesOnly] = useState(false);

	const breadcrumbs: BreadcrumbItem[] = [
		{ title: 'Form', href: '/forms' },
		{ title: 'QA Similarity', href: '/forms/qa-similarity' },
		{ title: 'Details', href: `/forms/qa-similarity/${qa_submission_id}/${inspector_submission_id}` },
	];

	const visibleComparisons = useMemo(() => {
		if (!mismatchesOnly) return comparisons;
		return comparisons.filter((row) => !row.is_match);
	}, [comparisons, mismatchesOnly]);

	return (
		<AppLayout breadcrumbs={breadcrumbs}>
			<Head title={`QA Similarity — ${form_title}`} />
			<div className="flex h-full flex-1 flex-col gap-3 rounded-xl px-2 pb-2 pt-0 sm:px-4 sm:pb-4">
				<div className="flex flex-wrap items-center justify-between gap-2">
					<div>
						<Button asChild variant="outline" size="sm">
							<Link href="/forms/qa-similarity">
								<ArrowLeft className="mr-1.5 h-3.5 w-3.5" />
								Back
							</Link>
						</Button>
						<h1 className="mt-2 text-lg font-semibold">{form_title}</h1>
						<p className="text-sm text-muted-foreground">
							Similarity {similarity_percent}% · {match_count}/{similar_questions} matching ·{' '}
							{mismatch_count} mismatch{mismatch_count === 1 ? '' : 'es'}
						</p>
					</div>
				</div>

				<Card className="gap-0 py-0">
					<CardHeader className="px-4 py-3">
						<CardTitle className="text-base">Submission metadata</CardTitle>
					</CardHeader>
					<CardContent className="px-4 pb-4 pt-0">
						<div className="overflow-x-auto">
							<div className="inline-block min-w-full align-middle">
								<Table>
									<TableHeader className="bg-slate-500 dark:bg-slate-700">
										<TableRow>
											<TableHead className="font-bold text-white whitespace-nowrap">
												Inspection Type
											</TableHead>
											<TableHead className="font-bold text-white whitespace-nowrap">
												Inspector Name
											</TableHead>
											<TableHead className="font-bold text-white whitespace-nowrap">
												Inspection Date
											</TableHead>
											<TableHead className="font-bold text-white whitespace-nowrap">Shift</TableHead>
											<TableHead className="font-bold text-white whitespace-nowrap text-right">
												Score
											</TableHead>
										</TableRow>
									</TableHeader>
									<TableBody>
										{metadata.map((row) => (
											<TableRow
												key={row.inspection_type}
												className="odd:bg-slate-100 dark:odd:bg-slate-800"
											>
												<TableCell className="font-medium">{row.inspection_type}</TableCell>
												<TableCell>{row.inspector_name}</TableCell>
												<TableCell className="whitespace-nowrap">
													{row.inspection_date ?? '—'}
												</TableCell>
												<TableCell>{row.shift}</TableCell>
												<TableCell className="text-right font-mono font-semibold">
													{row.score === null ? '—' : `${row.score}%`}
												</TableCell>
											</TableRow>
										))}
									</TableBody>
								</Table>
							</div>
						</div>
					</CardContent>
				</Card>

				<Card className="gap-0 py-0">
					<CardHeader className="flex flex-row items-center justify-between gap-3 space-y-0 px-4 py-3">
						<CardTitle className="text-base">Similarity comparison</CardTitle>
						<div className="flex items-center gap-2">
							<Switch
								id="mismatches-only"
								checked={mismatchesOnly}
								onCheckedChange={setMismatchesOnly}
							/>
							<Label htmlFor="mismatches-only" className="text-sm font-normal cursor-pointer">
								Show mismatches only
							</Label>
						</div>
					</CardHeader>
					<CardContent className="space-y-3 px-4 pb-4 pt-0">
						<div className="overflow-x-auto">
							<div className="inline-block min-w-full align-middle">
								<Table>
									<TableHeader className="bg-slate-500 dark:bg-slate-700">
										<TableRow>
											<TableHead className="font-bold text-white">Question</TableHead>
											<TableHead className="font-bold text-white whitespace-nowrap">
												Inspector Response
											</TableHead>
											<TableHead className="font-bold text-white whitespace-nowrap">
												QA Manager Response
											</TableHead>
										</TableRow>
									</TableHeader>
									<TableBody>
										{visibleComparisons.length === 0 ? (
											<TableRow>
												<TableCell colSpan={3} className="py-10 text-center text-muted-foreground">
													{mismatchesOnly
														? 'No mismatched answers for this pair.'
														: 'No shared Single Choice answers to compare.'}
												</TableCell>
											</TableRow>
										) : (
											visibleComparisons.map((row, index) => (
												<TableRow
													key={`${row.question}-${index}`}
													className={
														row.is_match
															? 'bg-green-50 dark:bg-green-950/30'
															: 'bg-red-50 dark:bg-red-950/30'
													}
												>
													<TableCell className="align-top">{row.question}</TableCell>
													<TableCell className="align-top font-medium whitespace-nowrap">
														{row.inspector_response}
													</TableCell>
													<TableCell className="align-top font-medium whitespace-nowrap">
														{row.qa_response}
													</TableCell>
												</TableRow>
											))
										)}
									</TableBody>
								</Table>
							</div>
						</div>

						<div className="flex flex-wrap justify-end gap-2 border-t pt-3">
							<Link href={`/submissions/${inspector_submission_id}`}>
								<Button variant="outline" size="sm">
									<Eye className="mr-1.5 h-3.5 w-3.5" />
									View Inspector
								</Button>
							</Link>
							<Link href={`/submissions/${qa_submission_id}`}>
								<Button variant="outline" size="sm">
									<Eye className="mr-1.5 h-3.5 w-3.5" />
									View QA
								</Button>
							</Link>
						</div>
					</CardContent>
				</Card>
			</div>
		</AppLayout>
	);
}
