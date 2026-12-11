<?php

namespace App\Http\Controllers;

use App\Domain\Agency\WeeklyReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only SEO feed for the agency's own dashboard: GET /agency-feed/seo.json with
 * "Authorization: Bearer {AGENCY_FEED_TOKEN}". Off (404) until the token is set. No personal data.
 */
class AgencyFeedController
{
    public function __invoke(Request $request, WeeklyReport $report): JsonResponse
    {
        $token = (string) config('admin.agency_feed_token');
        abort_if(strlen($token) < 24, 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        return response()->json($report->feed(), 200, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
