import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';

type Option = { id: number; name: string };
type ChecklistSection = { id: number; title: string };
type ChecklistOption = {
	id: number;
	title: string;
	sections: ChecklistSection[];
};

type ModuleForm = {
	id: number;
	training_name: string;
	description: string;
	conducting_department_id: number;
	trainer_employee_id: number;
	targeted_department_id: number | null;
	form_id: number | null;
	form_section_id: number | null;
	score_threshold_percent: number | '';
};

function sortByName(options: Option[]) {
	return [...options].sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
}

export default function RecurringModuleEdit({
	module,
	departments = [],
	employees = [],
	checklists = [],
}: {
	module: ModuleForm;
	departments: Option[];
	employees: Option[];
	checklists: ChecklistOption[];
}) {
	const breadcrumbs: BreadcrumbItem[] = [
		{ title: 'TD KPI', href: '/training/td-kpi/recurring-modules' },
		{ title: 'Recurring Modules', href: '/training/td-kpi/recurring-modules' },
		{ title: 'Edit', href: `/training/td-kpi/recurring-modules/${module.id}/edit` },
	];

	const sortedDepartments = useMemo(() => sortByName(departments), [departments]);
	const sortedEmployees = useMemo(() => sortByName(employees), [employees]);

	const { data, setData, put, processing, errors } = useForm({
		training_name: module.training_name,
		description: module.description ?? '',
		conducting_department_id: String(module.conducting_department_id),
		trainer_employee_id: String(module.trainer_employee_id),
		targeted_department_id: module.targeted_department_id ? String(module.targeted_department_id) : 'all',
		form_id: module.form_id ? String(module.form_id) : '',
		form_section_id: module.form_section_id ? String(module.form_section_id) : '',
		score_threshold_percent: module.score_threshold_percent === '' || module.score_threshold_percent === null
			? ''
			: String(module.score_threshold_percent),
	});

	const checklistOptions = useMemo(
		() => checklists.map((checklist) => ({ id: checklist.id, name: checklist.title })),
		[checklists],
	);
	const sectionOptions = useMemo(() => {
		const checklist = checklists.find((item) => String(item.id) === String(data.form_id));
		return (checklist?.sections ?? []).map((section) => ({ id: section.id, name: section.title }));
	}, [checklists, data.form_id]);

	function submit(e: React.FormEvent) {
		e.preventDefault();
		put(`/training/td-kpi/recurring-modules/${module.id}`);
	}

	return (
		<AppLayout breadcrumbs={breadcrumbs}>
			<Head title="Edit Recurring Training Module" />
			<div className="flex h-full flex-1 flex-col overflow-x-auto rounded-xl p-4">
				<Card className="gap-2 py-3">
					<CardHeader className="flex items-center justify-between gap-1">
						<CardTitle>Edit Recurring Training Module</CardTitle>
						<CardAction>
							<Link href="/training/td-kpi/recurring-modules">
								<Button variant="outline">Go Back</Button>
							</Link>
						</CardAction>
					</CardHeader>
					<hr />
					<CardContent>
						<form onSubmit={submit} className="mx-auto max-w-xl space-y-4">
							<div>
								<Label htmlFor="training_name">Training Name</Label>
								<Input
									id="training_name"
									value={data.training_name}
									onChange={(e) => setData('training_name', e.target.value)}
								/>
								<InputError message={errors.training_name} />
							</div>
							<div>
								<Label htmlFor="description">Description</Label>
								<Textarea
									id="description"
									value={data.description}
									onChange={(e) => setData('description', e.target.value)}
									rows={4}
								/>
								<InputError message={errors.description} />
							</div>
							<div>
								<Label>Conducting Department</Label>
								<SearchableSelect
									options={sortedDepartments}
									value={data.conducting_department_id}
									onValueChange={(value) => setData('conducting_department_id', value)}
									placeholder="Select department"
									searchPlaceholder="Search departments..."
									emptyText="No departments found."
								/>
								<InputError message={errors.conducting_department_id} />
							</div>
							<div>
								<Label>Trainer Employee</Label>
								<SearchableSelect
									options={sortedEmployees}
									value={data.trainer_employee_id}
									onValueChange={(value) => setData('trainer_employee_id', value)}
									placeholder="Select trainer"
									searchPlaceholder="Search employees..."
									emptyText="No employees found."
								/>
								<InputError message={errors.trainer_employee_id} />
							</div>
							<div>
								<Label>Targeted Department</Label>
								<SearchableSelect
									options={sortedDepartments}
									value={data.targeted_department_id}
									onValueChange={(value) => setData('targeted_department_id', value)}
									placeholder="All departments"
									searchPlaceholder="Search departments..."
									emptyText="No departments found."
									allowAll
									allLabel="All"
									allValue="all"
								/>
								<p className="mt-1 text-xs text-muted-foreground">Defaults to all departments.</p>
								<InputError message={errors.targeted_department_id} />
							</div>
							<div>
								<Label>Checklist</Label>
								<SearchableSelect
									options={checklistOptions}
									value={data.form_id}
									onValueChange={(value) => {
										setData({
											...data,
											form_id: value,
											form_section_id: value === data.form_id ? data.form_section_id : '',
										});
									}}
									placeholder="Select checklist"
									searchPlaceholder="Search checklists..."
									emptyText="No checklists found."
								/>
								<p className="mt-1 text-xs text-muted-foreground">
									Every checklist with form type 2. The selected checklist filters the sections below.
								</p>
								<InputError message={errors.form_id} />
							</div>
							<div>
								<Label>Section</Label>
								<SearchableSelect
									options={sectionOptions}
									value={data.form_section_id}
									onValueChange={(value) => setData('form_section_id', value)}
									placeholder="Select section"
									searchPlaceholder="Search sections..."
									emptyText="No sections for this checklist."
									disabled={!data.form_id}
								/>
								<InputError message={errors.form_section_id} />
							</div>
							<div>
								<Label htmlFor="score_threshold_percent">Score rule (%)</Label>
								<Input
									id="score_threshold_percent"
									type="number"
									min={0}
									max={100}
									step="0.1"
									value={data.score_threshold_percent}
									onChange={(e) => setData('score_threshold_percent', e.target.value)}
									placeholder="e.g. 75"
								/>
								<p className="mt-1 text-xs text-muted-foreground">
									An employee who scores below this percentage on the selected section qualifies for this module. Automatic assignment will use this rule later.
								</p>
								<InputError message={errors.score_threshold_percent} />
							</div>
							<div className="flex justify-end gap-2">
								<Link href="/training/td-kpi/recurring-modules">
									<Button type="button" variant="outline">
										Cancel
									</Button>
								</Link>
								<Button type="submit" disabled={processing}>
									Update
								</Button>
							</div>
						</form>
					</CardContent>
				</Card>
			</div>
		</AppLayout>
	);
}
