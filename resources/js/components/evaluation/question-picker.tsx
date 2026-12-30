import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SearchableSelect } from '@/components/ui/searchable-select';
import { sortedSelectOptions } from '@/lib/sorted-select-options';
import { useMemo, useState } from 'react';

export type EvaluationQuestionOption = {
    id: number;
    question_text: string;
    evaluation_type_id?: number | null;
    evaluation_type?: { id: number; name: string } | null;
};

export default function QuestionPicker({
    questions,
    evaluationTypes,
    selectedIds,
    onChange,
}: {
    questions: EvaluationQuestionOption[];
    evaluationTypes: Array<{ id: number; name: string }>;
    selectedIds: number[];
    onChange: (ids: number[]) => void;
}) {
    const [search, setSearch] = useState('');
    const [typeFilter, setTypeFilter] = useState('all');
    const typeOptions = useMemo(
        () => sortedSelectOptions(evaluationTypes.map((type) => ({ id: type.id, name: type.name }))),
        [evaluationTypes],
    );

    const visibleQuestions = useMemo(() => {
        const needle = search.trim().toLowerCase();
        return questions.filter((question) => {
            const matchesType = typeFilter === 'all' || String(question.evaluation_type_id ?? '') === typeFilter;
            const matchesSearch = !needle || question.question_text.toLowerCase().includes(needle);
            const alreadySelected = selectedIds.includes(question.id);
            return (matchesType && matchesSearch) || alreadySelected;
        });
    }, [questions, search, typeFilter, selectedIds]);

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-end gap-2">
                <div className="min-w-48 flex-1">
                    <Label>Search questions</Label>
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search question text..."
                    />
                </div>
                <div className="w-64">
                    <Label>Evaluation type</Label>
                    <SearchableSelect
                        options={typeOptions}
                        value={typeFilter}
                        onValueChange={(value) => setTypeFilter(value || 'all')}
                        placeholder="Evaluation type"
                        searchPlaceholder="Search types..."
                        emptyText="No type found."
                        allowAll
                        allLabel="All types"
                        maxDisplay={typeOptions.length || 1}
                    />
                </div>
            </div>
            <p className="text-xs text-muted-foreground">
                Showing {visibleQuestions.length} of {questions.length} questions
            </p>
            <div className="max-h-80 space-y-2 overflow-y-auto rounded-md border p-3">
                {visibleQuestions.length === 0 ? (
                    <p className="text-sm text-muted-foreground">No questions match this filter.</p>
                ) : (
                    visibleQuestions.map((question) => (
                        <label key={question.id} className="flex items-start gap-2 text-sm">
                            <Checkbox
                                checked={selectedIds.includes(question.id)}
                                onCheckedChange={(checked) => {
                                    onChange(checked ? [...selectedIds, question.id] : selectedIds.filter((id) => id !== question.id));
                                }}
                            />
                            <span>
                                <span>{question.question_text}</span>
                                <span className="mt-0.5 block text-xs text-muted-foreground">
                                    {question.evaluation_type?.name ?? 'No evaluation type'}
                                </span>
                            </span>
                        </label>
                    ))
                )}
            </div>
        </div>
    );
}
