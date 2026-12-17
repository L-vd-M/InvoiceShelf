<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * List endpoints cast `limit` and `page` straight into the paginator; a non-numeric value (limit=abc) used to
 * end in a 500. Refuse it up front with a 422 instead.
 */
class RejectBadPagination
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            foreach (['limit', 'page'] as $key) {
                $value = $request->query($key);

                if ($value === null) {
                    continue;
                }

                $valid = is_string($value) && (ctype_digit($value) || ($key === 'limit' && $value === 'all'));

                if (! $valid) {
                    return response()->json([
                        'message' => "The {$key} parameter must be a positive whole number.",
                        'errors' => [$key => ["The {$key} parameter must be a positive whole number."]],
                    ], 422);
                }
            }
        }

        return $next($request);
    }
}
