<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\WebVital;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** POST /_vitals: one real-visitor LCP, CLS or INP value (resources/js/vitals.js). Nothing personal is stored. */
class WebVitalsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255', 'starts_with:/'],
            'metric' => ['required', 'in:LCP,CLS,INP'],
            'value' => ['required', 'numeric', 'min:0', 'max:120000'],
            'device' => ['required', 'in:mobile,desktop'],
        ]);
        WebVital::query()->create(['day' => today(), 'path' => mb_strtolower($data['path'])] + $data);

        return response()->noContent();
    }
}
