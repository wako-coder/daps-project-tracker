<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The first-visit tour: seen, or to be shown again. */
class TourController extends Controller
{
    public function done(Request $request): JsonResponse
    {
        $request->user()->forceFill(['tour_completed_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    public function restart(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['tour_completed_at' => null])->save();

        return redirect()->route('organizations.index');
    }
}
