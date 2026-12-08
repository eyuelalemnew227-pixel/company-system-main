<?php

namespace App\Http\Controllers\Training;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Form;
use App\Models\FormSection;
use App\Models\FormVersion;
use App\Models\Training\RecurringTrainingModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RecurringTrainingModuleController extends Controller
{
    public function index(Request $request): Response
    {
        $query = RecurringTrainingModule::query()
            ->with([
                'conductingDepartment:id,name',
                'trainerEmployee:id,first_name,last_name,employee_code',
                'targetedDepartment:id,name',
                'form:id,title',
                'formSection:id,title',
            ])
            ->latest();

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('training_name', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%')
                    ->orWhereHas('conductingDepartment', fn ($d) => $d->where('name', 'like', '%' . $search . '%'))
                    ->orWhereHas('trainerEmployee', function ($e) use ($search) {
                        $e->where('first_name', 'like', '%' . $search . '%')
                            ->orWhere('last_name', 'like', '%' . $search . '%')
                            ->orWhere('employee_code', 'like', '%' . $search . '%')
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$search}%"]);
                    })
                    ->orWhereHas('targetedDepartment', fn ($d) => $d->where('name', 'like', '%' . $search . '%'))
                    ->orWhereHas('form', fn ($f) => $f->where('title', 'like', '%' . $search . '%'))
                    ->orWhereHas('formSection', fn ($s) => $s->where('title', 'like', '%' . $search . '%'));
            });
        }

        return Inertia::render('training/TdKpi/RecurringModules/Index', [
            'modules' => $query->paginate(15)->withQueryString()->through(function (RecurringTrainingModule $module) {
                $trainer = $module->trainerEmployee;

                return [
                    'id' => $module->id,
                    'training_name' => $module->training_name,
                    'description' => $module->description,
                    'conducting_department' => $module->conductingDepartment?->name,
                    'trainer_employee' => $trainer
                        ? trim(($trainer->first_name ?? '') . ' ' . ($trainer->last_name ?? '')) . ' (' . $trainer->employee_code . ')'
                        : null,
                    'targeted_department' => $module->targetedDepartment?->name ?? 'All',
                    'checklist' => $module->form?->title,
                    'section' => $module->formSection?->title,
                    'score_threshold_percent' => $module->score_threshold_percent !== null
                        ? (float) $module->score_threshold_percent
                        : null,
                ];
            }),
            'request' => $request->only('search'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('training/TdKpi/RecurringModules/Create', $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateModule($request);

        RecurringTrainingModule::create($validated);

        return Redirect::route('training.td-kpi.recurring-modules.index')
            ->with('message', 'Recurring training module created successfully!');
    }

    public function edit(RecurringTrainingModule $recurringTrainingModule): Response
    {
        return Inertia::render('training/TdKpi/RecurringModules/Edit', [
            'module' => [
                'id' => $recurringTrainingModule->id,
                'training_name' => $recurringTrainingModule->training_name,
                'description' => $recurringTrainingModule->description ?? '',
                'conducting_department_id' => $recurringTrainingModule->conducting_department_id,
                'trainer_employee_id' => $recurringTrainingModule->trainer_employee_id,
                'targeted_department_id' => $recurringTrainingModule->targeted_department_id,
                'form_id' => $recurringTrainingModule->form_id,
                'form_section_id' => $recurringTrainingModule->form_section_id,
                'score_threshold_percent' => $recurringTrainingModule->score_threshold_percent !== null
                    ? (float) $recurringTrainingModule->score_threshold_percent
                    : '',
            ],
            ...$this->formOptions($recurringTrainingModule),
        ]);
    }

    public function update(Request $request, RecurringTrainingModule $recurringTrainingModule): RedirectResponse
    {
        $validated = $this->validateModule($request);

        $recurringTrainingModule->update($validated);

        return Redirect::route('training.td-kpi.recurring-modules.index')
            ->with('message', 'Recurring training module updated successfully!');
    }

    public function destroy(RecurringTrainingModule $recurringTrainingModule): RedirectResponse
    {
        $recurringTrainingModule->delete();

        return Redirect::route('training.td-kpi.recurring-modules.index')
            ->with('message', 'Recurring training module deleted successfully!');
    }

    private function validateModule(Request $request): array
    {
        if ($request->input('targeted_department_id') === '' || $request->input('targeted_department_id') === 'all') {
            $request->merge(['targeted_department_id' => null]);
        }
        foreach (['form_id', 'form_section_id', 'score_threshold_percent'] as $field) {
            if ($request->input($field) === '') {
                $request->merge([$field => null]);
            }
        }

        $validated = $request->validate([
            'training_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'conducting_department_id' => ['required', 'exists:departments,id'],
            'trainer_employee_id' => ['required', 'exists:employees,id'],
            'targeted_department_id' => ['nullable', 'exists:departments,id'],
            'form_id' => ['nullable', 'exists:forms,id'],
            'form_section_id' => ['nullable', 'exists:form_sections,id'],
            'score_threshold_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $linkValues = [
            $validated['form_id'] ?? null,
            $validated['form_section_id'] ?? null,
            $validated['score_threshold_percent'] ?? null,
        ];
        $filledLinks = array_filter($linkValues, fn ($value) => $value !== null && $value !== '');
        if ($filledLinks !== [] && count($filledLinks) < 3) {
            throw ValidationException::withMessages([
                'form_id' => 'Select a checklist, a section, and a score rule together.',
            ]);
        }

        if (! empty($validated['form_id']) && ! empty($validated['form_section_id'])) {
            $sectionBelongsToChecklist = FormSection::query()
                ->where('id', $validated['form_section_id'])
                ->whereHas('formVersion', fn ($query) => $query->where('form_id', $validated['form_id']))
                ->exists();

            if (! $sectionBelongsToChecklist) {
                throw ValidationException::withMessages([
                    'form_section_id' => 'The selected section does not belong to the selected checklist.',
                ]);
            }
        }

        return $validated;
    }

    private function formOptions(?RecurringTrainingModule $current = null): array
    {
        return [
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'employees' => Employee::query()
                ->select('id', 'first_name', 'last_name', 'employee_code')
                ->orderBy('first_name')
                ->get()
                ->map(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'name' => trim(($employee->first_name ?? '') . ' ' . ($employee->last_name ?? '')) . ' (' . $employee->employee_code . ')',
                ]),
            'checklists' => $this->checklistOptions($current),
        ];
    }

    /**
     * Checklists are every form with form type 2. Sections come from the latest version.
     *
     * @return list<array{id: int, title: string, sections: list<array{id: int, title: string}>}>
     */
    private function checklistOptions(?RecurringTrainingModule $current = null): array
    {
        $forms = Form::query()
            ->where('form_type', '2')
            ->orderBy('title')
            ->get(['id', 'title']);

        if ($current?->form_id && ! $forms->contains('id', $current->form_id)) {
            $currentForm = Form::query()->find($current->form_id, ['id', 'title']);
            if ($currentForm) {
                $forms->push($currentForm);
            }
        }

        $formIds = $forms->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($formIds === []) {
            return [];
        }

        $latestVersionIdByForm = [];
        $versions = FormVersion::query()
            ->whereIn('form_id', $formIds)
            ->orderByDesc('version_number')
            ->orderByDesc('id')
            ->get(['id', 'form_id', 'version_number']);

        foreach ($versions as $version) {
            $formId = (int) $version->form_id;
            if (! isset($latestVersionIdByForm[$formId])) {
                $latestVersionIdByForm[$formId] = (int) $version->id;
            }
        }

        $versionIds = array_values($latestVersionIdByForm);
        $sections = $versionIds === []
            ? collect()
            : FormSection::query()
                ->whereIn('form_version_id', $versionIds)
                ->orderBy('order_index')
                ->orderBy('id')
                ->get(['id', 'form_version_id', 'title', 'order_index']);

        $sectionsByVersion = $sections->groupBy('form_version_id');

        return $forms->map(function (Form $form) use ($latestVersionIdByForm, $sectionsByVersion, $current) {
            $versionId = $latestVersionIdByForm[(int) $form->id] ?? null;
            $versionSections = $versionId ? ($sectionsByVersion->get($versionId) ?? collect()) : collect();

            $sectionPayload = $versionSections->map(fn (FormSection $section) => [
                'id' => (int) $section->id,
                'title' => $section->title,
            ])->values();

            if (
                $current
                && (int) $current->form_id === (int) $form->id
                && $current->form_section_id
                && ! $sectionPayload->contains(fn (array $section) => $section['id'] === (int) $current->form_section_id)
            ) {
                $savedSection = FormSection::query()->find($current->form_section_id, ['id', 'title']);
                if ($savedSection) {
                    $sectionPayload->push([
                        'id' => (int) $savedSection->id,
                        'title' => $savedSection->title,
                    ]);
                }
            }

            return [
                'id' => (int) $form->id,
                'title' => $form->title,
                'sections' => $sectionPayload->all(),
            ];
        })->values()->all();
    }
}
