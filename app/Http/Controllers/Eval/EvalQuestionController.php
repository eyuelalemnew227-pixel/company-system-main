<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvaluationType;
use App\Models\EvalQuestion;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalQuestionController extends Controller
{
    public function index(Request $request)
    {
        $questions = EvalQuestion::query()
            ->with('evaluationType:id,name')
            ->when($request->search, fn ($query, $search) => $query->where('question_text', 'like', "%{$search}%"))
            ->when($request->evaluation_type_id && $request->evaluation_type_id !== 'all', fn ($query) => $query->where('evaluation_type_id', $request->evaluation_type_id))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('evaluation/questions/index', [
            'questions' => $questions,
            'evaluationTypes' => EvaluationType::orderBy('name')->get(['id', 'name']),
            'request' => $request->only('search', 'evaluation_type_id'),
        ]);
    }

    public function create()
    {
        return Inertia::render('evaluation/questions/create', [
            'evaluationTypes' => EvaluationType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        EvalQuestion::create($this->validateQuestion($request));

        return redirect()->route('evaluation.questions.index')->with('message', 'Question created.');
    }

    public function edit(EvalQuestion $evalQuestion)
    {
        return Inertia::render('evaluation/questions/edit', [
            'question' => $evalQuestion,
            'evaluationTypes' => EvaluationType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, EvalQuestion $evalQuestion)
    {
        $evalQuestion->update($this->validateQuestion($request));

        return redirect()->route('evaluation.questions.index')->with('message', 'Question updated.');
    }

    public function destroy(EvalQuestion $evalQuestion)
    {
        $evalQuestion->groups()->detach();
        $evalQuestion->delete();

        return back()->with('message', 'Question deleted.');
    }

    private function validateQuestion(Request $request): array
    {
        return $request->validate([
            'question_text' => 'required|string',
            'evaluation_type_id' => 'required|exists:evaluation_types,id',
            'status' => 'required|in:active,inactive',
        ]);
    }
}
