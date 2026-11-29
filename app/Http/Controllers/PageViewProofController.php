<?php

namespace App\Http\Controllers;

use App\Support\VisitorJourney;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /pv: the beacon a new browser's first page carries. The page ran in a real browser, so the page it was holding
 * counts (App\Support\VisitorJourney::confirm, 2026-11-29). Answers nothing.
 */
class PageViewProofController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return VisitorJourney::confirm($request);
    }
}
