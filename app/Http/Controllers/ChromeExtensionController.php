<?php

namespace App\Http\Controllers;

use App\Support\ChromeExtension;
use Illuminate\View\View;

/** /chrome-extension: the landing page for the LAX Jewellers Live Rates Chrome extension. */
class ChromeExtensionController extends Controller
{
    public function index(): View
    {
        return view('pages.chrome-extension', [
            'storeUrl' => ChromeExtension::storeUrl(),
            'intro' => ChromeExtension::intro(),
            'cta' => ChromeExtension::ctaText(),
        ]);
    }
}
