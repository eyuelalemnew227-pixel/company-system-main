import EmployeeEvaluationPivotPage from './pivot-page';

export default function ConsolidatedEmployeeEvaluations(props: any) {
    return (
        <EmployeeEvaluationPivotPage
            {...props}
            title="Regional, Production & Maintenance Managers Evaluation"
            activeTab="consolidated"
            basePath="/evaluation/employee-evaluations/consolidated"
            columnLabel="Staff"
            columnFilterLabel="Staff Columns"
            emptyText="No submitted Branch Manager evaluations of Regional, Production, or Maintenance staff found for this filter."
            columnNames={props.staffNames}
        />
    );
}
