import EmployeeEvaluationPivotPage from './pivot-page';

export default function ChampionsEmployeeEvaluations(props: any) {
    return (
        <EmployeeEvaluationPivotPage
            {...props}
            title="Champions Evaluation"
            activeTab="champions"
            basePath="/evaluation/employee-evaluations/champions"
            columnLabel="Champions"
            columnFilterLabel="Champion Columns"
            emptyText="No submitted Branch Manager evaluations of Department Champions found for this filter."
            columnNames={props.championNames}
        />
    );
}
