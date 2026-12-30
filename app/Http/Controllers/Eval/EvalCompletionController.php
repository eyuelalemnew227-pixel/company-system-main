<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvaluationPeriod;
use App\Services\Eval\EvalFillTaskService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EvalCompletionController extends Controller
{
    public function __construct(private EvalFillTaskService $tasks)
    {
    }

    public function index(Request $request)
    {
        $requestedPeriod = $request->query('eval_period_id');
        $periodId = $requestedPeriod === 'all'
            ? null
            : ($request->integer('eval_period_id') ?: EvaluationPeriod::where('status', 'active')->latest('id')->value('id'));
        $allTasks = $this->tasks->expectedTasks($periodId, $requestedPeriod === 'all');
        $tasks = $allTasks;

        $requestedStatus = $request->status === 'submitted' || in_array($request->status, ['accepted', 'rejected', 'awaiting_review'], true)
            ? 'submitted'
            : $request->status;
        $status = $requestedStatus === 'submitted' || $requestedStatus === 'pending' ? $requestedStatus : 'all';
        if ($status !== 'all') {
            $tasks = $allTasks->where('status', $status)->values();
        }

        return Inertia::render('evaluation/completion/index', [
            'tasks' => $tasks,
            'periods' => EvaluationPeriod::orderByDesc('id')->get(['id', 'evaluation_period_name', 'status'])->map(fn (EvaluationPeriod $period) => [
                'id' => $period->id,
                'name' => $period->evaluation_period_name,
                'status' => $period->status,
            ]),
            'summary' => [
                'total' => $allTasks->count(),
                'pending' => $allTasks->where('status', 'pending')->count(),
                'submitted' => $allTasks->where('status', 'submitted')->count(),
            ],
            'request' => [
                'eval_period_id' => $requestedPeriod === 'all' ? 'all' : $periodId,
                'status' => $status,
            ],
        ]);
    }
}
