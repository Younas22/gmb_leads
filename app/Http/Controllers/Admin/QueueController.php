<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\QueueMonitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Admin -> Settings -> Queues (JSON endpoints used by the tab). */
class QueueController extends Controller
{
    public function __construct(private readonly QueueMonitor $monitor)
    {
    }

    public function status()
    {
        return response()->json($this->monitor->status());
    }

    public function process(Request $request)
    {
        $data = $request->validate(['group' => ['required', Rule::in(array_keys(QueueMonitor::groups()))]]);
        Log::info('Admin processed queue', ['group' => $data['group'], 'admin_id' => $request->user()->id]);
        $r = $this->monitor->process($data['group']);

        return response()->json([
            'success' => true,
            'message' => "Processed {$r['processed']} job(s) in {$r['seconds']}s. {$r['remaining']} still waiting"
                . ($r['remaining'] > 0 ? ' (click again, or the scheduler continues every minute).' : '.'),
            'status' => $this->monitor->status(),
        ]);
    }

    public function retryFailed(Request $request)
    {
        $n = $this->monitor->retryFailed();
        Log::info('Admin retried failed jobs', ['count' => $n, 'admin_id' => $request->user()->id]);

        return response()->json([
            'success' => true,
            'message' => $n > 0 ? "{$n} failed job(s) were put back in their queue." : 'There are no failed jobs.',
            'status' => $this->monitor->status(),
        ]);
    }

    public function recoverStuck(Request $request)
    {
        $out = $this->monitor->recoverStuck();

        return response()->json(['success' => true, 'message' => $out, 'status' => $this->monitor->status()]);
    }
}
