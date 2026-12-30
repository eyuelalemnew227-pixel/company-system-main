<?php

namespace App\Http\Controllers\Eval;

use App\Http\Controllers\Controller;
use App\Models\EvalResponse;
use Illuminate\Http\Request;

class EvalRejectedController extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route('evaluation.records.index');
    }

    public function show(EvalResponse $evalResponse)
    {
        return redirect()->route('evaluation.records.show', $evalResponse);
    }

    public function approve(EvalResponse $evalResponse)
    {
        return redirect()->route('evaluation.records.show', $evalResponse)
            ->with('message', 'Submitted evaluations are counted without approval.');
    }

    public function cancel(EvalResponse $evalResponse)
    {
        return redirect()->route('evaluation.records.show', $evalResponse)
            ->with('message', 'Delete submitted evaluations from Records.');
    }
}
