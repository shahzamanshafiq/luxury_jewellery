<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExtensionRates;
use Illuminate\Http\JsonResponse;

/** GET /api/v1/rates: the public, read-only rates feed for the Chrome extension. See App\Services\ExtensionRates. */
class RatesController extends Controller
{
    public function __invoke(ExtensionRates $rates): JsonResponse
    {
        $payload = $rates->payload();

        if ($payload === null) {
            return response()->json(['ok' => false, 'error' => 'Rates are not available right now.'], 503)
                ->header('Cache-Control', 'no-store')
                ->header('X-Robots-Tag', 'noindex');
        }

        // A short browser cache keeps repeat opens cheap; the figures themselves are the website's own stored rates.
        return response()->json($payload)
            ->header('Cache-Control', 'public, max-age=30')
            ->header('X-Robots-Tag', 'noindex');
    }
}
