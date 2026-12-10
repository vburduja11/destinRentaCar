<?php

namespace App\Http\Controllers;

use App\Domain\Privacy\CustomerPrivacy;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Customer profile › Export data (Owner only, Notion I8). */
class CustomerExportController
{
    public function __invoke(Request $request, Customer $customer, CustomerPrivacy $privacy): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('customers.privacy'), 403);

        return response()->json($privacy->export($customer, $user), 200, [
            'Content-Disposition' => 'attachment; filename=customer-'.$customer->id.'.json',
            'Cache-Control' => 'no-store, private',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
