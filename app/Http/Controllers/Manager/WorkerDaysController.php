<?php

namespace App\Http\Controllers\Manager;

use App\Support\WorkerContext;
use App\Support\WorkerDays;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The switch on every day of the board: may the workers see this day yet?
 * (App\Support\WorkerDays has the rule and the why.)
 *
 * The owner's act only. A worker, even one who may edit the plan, does not see
 * the hidden days at all, so handing them the switch would be handing them a
 * control over days they cannot look at.
 */
class WorkerDaysController extends BaseScheduleController
{
    public function save(Request $request)
    {
        $schedule = $this->scheduleFromRequest($request);
        if (WorkerContext::inWorkerContext()) {
            return response()->json(['success' => false, 'message' => 'Only the farm owner decides which days the workers see.'], 403);
        }
        $sid = (int) $schedule->id;
        $action = (string) $request->input('action', 'day');
        $date = WorkerDays::key($request->input('date'));
        $by = Auth::id();

        switch ($action) {
            case 'day':
                if (! $date) {
                    return response()->json(['success' => false, 'message' => 'Pick a day first.'], 422);
                }
                $hidden = filter_var($request->input('hidden'), FILTER_VALIDATE_BOOLEAN);
                WorkerDays::set($sid, $date, $hidden, $by);
                $message = $hidden ? 'Hidden from workers.' : 'Workers can see this day.';
                break;
            case 'from':
                if (! $date) {
                    return response()->json(['success' => false, 'message' => 'Pick a day first.'], 422);
                }
                WorkerDays::hideFrom($sid, $date, $by);
                $message = 'This day and every day after it are hidden from workers.';
                break;
            case 'upto':
                if (! $date) {
                    return response()->json(['success' => false, 'message' => 'Pick a day first.'], 422);
                }
                WorkerDays::showUpTo($sid, $date, $by);
                $message = 'Workers can see the plan up to this day.';
                break;
            case 'all':
                WorkerDays::showAll($sid);
                $message = 'Workers can see every day again.';
                break;
            default:
                return response()->json(['success' => false, 'message' => 'Unknown action.'], 422);
        }

        // Workers with the board open reload it, so what they see follows at once.
        $this->broadcastBoard($schedule, 'worker-days', WorkerDays::payload($sid));

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => WorkerDays::payload($sid),
        ]);
    }
}
