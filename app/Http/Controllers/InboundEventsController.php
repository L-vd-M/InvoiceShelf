<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Services\Events\InboundEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /events: signed events from other TARCZA applications. The signature is the only authentication (spec 00 section 3.5). */
class InboundEventsController extends Controller
{
    public function __invoke(Request $request, InboundEventService $events): JsonResponse
    {
        return $events->receive($request);
    }
}
