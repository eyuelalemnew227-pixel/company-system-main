import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import AppLayout from '@/layouts/app-layout';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Position Assignments', href: '/evaluation/assignments' },
    { title: 'Assign Employee', href: '/evaluation/assignments/create' },
];

type EmployeeOption = {
    id: number;
    first_name: string;
    last_name: string;
    employee_code: string;
    branch_id: number | null;
    department_id: number | null;
    department?: { id: number; name: string } | null;
};

export default function CreateEvaluationAssignment({
    positions,
    employees,
    departments,
    branches,
    selectedPositionId,
}: {
    positions: Array<{ id: number; title: string; scope: string; unit?: { name: string } }>;
    employees: EmployeeOption[];
    departments: Array<{ id: number; name: string }>;
    branches: Array<{ id: number; name: string }>;
    selectedPositionId?: string | null;
}) {
    const { data, setData, post, errors, processing } = useForm({
        eval_position_id: selectedPositionId ? String(selectedPositionId) : '',
        employee_ids: [] as number[],
        branch_id: '',
        starts_on: '',
        is_primary: true,
    });
    const [employeeSearch, setEmployeeSearch] = useState('');
    const [departmentId, setDepartmentId] = useState('all');

    const selectedPosition = useMemo(
        () => positions.find((position) => position.id.toString() === data.eval_position_id),
        [positions, data.eval_position_id],
    );

    const positionOptions = useMemo(
        () => sortedSelectOptions(positions.map((position) => ({
            id: position.id,
            name: `${position.title}${position.unit ? ` · ${position.unit.name}` : ''}`,
        }))),
        [positions],
    );

    const departmentOptions = useMemo(
        () => sortedSelectOptions(departments.map((department) => ({ id: department.id, name: department.name }))),
        [departments],
    );

    const branchOptions = useMemo(
        () => sortedSelectOptions(branches.map((branch) => ({ id: branch.id, name: branch.name }))),
        [branches],
    );

    const filteredEmployees = useMemo(() => {
        const query = employeeSearch.toLowerCase().trim();

        return employees
            .filter((employee) => departmentId === 'all' || String(employee.department_id) === departmentId)
            .filter((employee) => {
                if (!query) return true;
                return `${employee.first_name} ${employee.last_name} ${employee.employee_code}`.toLowerCase().includes(query);
            })
            .sort((a, b) => `${a.first_name} ${a.last_name}`.localeCompare(`${b.first_name} ${b.last_name}`, undefined, { sensitivity: 'base' }));
    }, [employees, employeeSearch, departmentId]);

    function toggleEmployee(employeeId: number, checked: boolean) {
        setData(
            'employee_ids',
            checked
                ? [...data.employee_ids, employeeId]
                : data.employee_ids.filter((id) => id !== employeeId),
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Assign Employee" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <Card>
                    <CardHeader className="flex items-center justify-between">
                        <CardTitle>Assign Employee to Position</CardTitle>
                        <CardAction><Link href="/evaluation/assignments"><Button>Go Back</Button></Link></CardAction>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={(e) => { e.preventDefault(); post('/evaluation/assignments'); }} className="space-y-4">
                            <div>
                                <Label>Position</Label>
                                <SearchableSelect
                                    options={positionOptions}
                                    value={data.eval_position_id}
                                    onValueChange={(value) => setData('eval_position_id', value)}
                                    placeholder="Select position"
                                    searchPlaceholder="Search positions..."
                                    emptyText="No position found."
                                    maxDisplay={positionOptions.length || 1}
                                />
                                <InputError message={errors.eval_position_id} />
                            </div>
                            <div>
                                <Label>Employees</Label>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <Input
                                        value={employeeSearch}
                                        onChange={(e) => setEmployeeSearch(e.target.value)}
                                        placeholder="Search active employees..."
                                        className="sm:flex-1"
                                    />
                                    <SearchableSelect
                                        options={departmentOptions}
                                        value={departmentId}
                                        onValueChange={(value) => setDepartmentId(value || 'all')}
                                        placeholder="Filter by department"
                                        searchPlaceholder="Search departments..."
                                        emptyText="No department found."
                                        allowAll
                                        allLabel="All departments"
                                        allValue="all"
                                        className="sm:w-64"
                                        maxDisplay={departmentOptions.length || 1}
                                    />
                                </div>
                                <div className="mt-2 max-h-72 overflow-y-auto rounded-md border">
                                    {filteredEmployees.map((employee) => {
                                        const checked = data.employee_ids.includes(employee.id);
                                        return (
                                            <label
                                                key={employee.id}
                                                className={`flex cursor-pointer items-start gap-2 px-3 py-2 text-sm hover:bg-muted ${checked ? 'bg-muted font-medium' : ''}`}
                                            >
                                                <Checkbox
                                                    checked={checked}
                                                    onCheckedChange={(value) => toggleEmployee(employee.id, value === true)}
                                                    className="mt-0.5"
                                                />
                                                <span>
                                                    {employee.first_name} {employee.last_name} ({employee.employee_code})
                                                    {employee.department?.name ? ` · ${employee.department.name}` : ''}
                                                </span>
                                            </label>
                                        );
                                    })}
                                    {filteredEmployees.length === 0 && (
                                        <p className="px-3 py-2 text-sm text-muted-foreground">No employees match this search.</p>
                                    )}
                                </div>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {data.employee_ids.length} selected
                                </p>
                                <InputError message={errors.employee_ids} />
                            </div>
                            {selectedPosition?.scope === 'branch' && (
                                <div>
                                    <Label>Branch</Label>
                                    <SearchableSelect
                                        options={branchOptions}
                                        value={data.branch_id}
                                        onValueChange={(value) => setData('branch_id', value)}
                                        placeholder="Select branch"
                                        searchPlaceholder="Search branches..."
                                        emptyText="No branch found."
                                        maxDisplay={branchOptions.length || 1}
                                    />
                                    <InputError message={errors.branch_id} />
                                </div>
                            )}
                            <Button type="submit" disabled={processing || data.employee_ids.length === 0}>Assign</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
