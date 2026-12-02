<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Support\ScheduledJobs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The trigger for the recurring jobs on hosts without a scheduler process:
 * a scheduled GitHub Actions workflow calls it every hour with the secret
 * SCHEDULE_TRIGGER_TOKEN. Without that setting the address does not exist.
 */
class ScheduledJobsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('tracker.schedule_trigger_token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->bearerToken()), 404);

        set_time_limit(600);

        return response()->json(['ran' => ScheduledJobs::runDue()]);
    }
}
