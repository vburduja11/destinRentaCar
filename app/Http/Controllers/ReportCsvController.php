<?php

namespace App\Http\Controllers;

use App\Domain\Reports\ReportPeriod;
use App\Domain\Reports\Reports;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports › Export CSV: one row per booking made in the period. Owner and Manager only. */
class ReportCsvController
{
    public function __invoke(Request $request, Reports $reports): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('reports.view'), 403);
        $range = (string) $request->query('range', 'year');
        $p = ReportPeriod::make(array_key_exists($range, ReportPeriod::PRESETS) ? $range : 'year', $request->string('from')->toString(), $request->string('to')->toString());
        activity()->causedBy($user)->log('Exported bookings CSV ('.$p->label.')');

        return response()->streamDownload(function () use ($reports, $p) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            foreach ($reports->csv($p) as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'bookings-'.$p->localFrom->format('Y-m-d').'-to-'.$p->localTo->copy()->subDay()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
