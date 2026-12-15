<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordTemperatureRequest;
use App\Models\Dryer;
use App\Models\DryerTemperatureLog;
use App\Models\Employee;
use App\Services\TemperatureService;
use Illuminate\Http\Request;

class TemperatureController extends Controller
{
    public function __construct(private TemperatureService $temperatures)
    {
        $this->middleware(['auth', 'role:Admin|Production Staff']);
    }

    public function index(Request $request)
    {
        $dryers = Dryer::where('is_active', true)->orderBy('dryer_code')
            ->with(['openRun.productionBatch.productionOrder.item'])->get();

        $cards = $dryers->filter(fn ($d) => $d->openRun)->map(fn ($d) => ['dryer' => $d, 'run' => $d->openRun, 'standing' => $this->temperatures->standing($d->openRun)])->values();
        $idleCount = $dryers->count() - $cards->count();

        $recent = DryerTemperatureLog::with(['dryer', 'employee', 'dryingRun.productionBatch'])->latest('recorded_at')->latest('id')->limit(25)->get();
        $employees = Employee::where('status', true)->orderBy('name')->get(['id', 'name', 'user_id']);
        $myEmployeeId = $employees->firstWhere('user_id', $request->user()->id)?->id;

        return view('production.temperature.index', compact('cards', 'idleCount', 'recent', 'employees', 'myEmployeeId'));
    }

    public function store(RecordTemperatureRequest $request)
    {
        $log = null;
        $response = $this->respondToAction(function () use ($request, &$log) {
            $log = $this->temperatures->record($request->validated(), $request->user());
        }, 'Reading recorded.');

        if ($log && $log->is_out_of_range) {
            $response->setData(['success' => true, 'out_of_range' => true, 'message' => 'Reading recorded, but it is OUTSIDE the allowed range.']);
        }

        return $response;
    }
}
