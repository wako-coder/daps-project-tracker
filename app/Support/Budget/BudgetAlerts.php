<?php

namespace App\Support\Budget;

use App\Models\Project;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Tells the people in charge when a project has used 80% and 100% of its
 * budget: once each per budget revision, however often it is checked.
 */
final class BudgetAlerts
{
    public const THRESHOLDS = [80, 100];

    /** @return list<int> the thresholds newly crossed by this check */
    public static function check(Project $project): array
    {
        if ((int) $project->budget_santim <= 0) {
            return [];
        }

        $percent = BudgetFigures::forProject($project)->percentUsed();
        $crossed = [];

        foreach (self::THRESHOLDS as $threshold) {
            if ($percent < $threshold) {
                continue;
            }

            // The unique index makes this safe when two approvals arrive together.
            $inserted = DB::table('budget_alerts')->insertOrIgnore([
                'organization_id' => $project->organization_id,
                'project_id' => $project->getKey(),
                'threshold' => $threshold,
                'budget_version' => $project->budget_version,
                'triggered_at' => now(),
            ]);

            if ($inserted === 1) {
                $crossed[] = $threshold;
            }
        }

        // One notification, for the highest level reached.
        if ($crossed !== []) {
            Notifier::budgetThreshold($project, max($crossed), $percent);
        }

        return $crossed;
    }
}
