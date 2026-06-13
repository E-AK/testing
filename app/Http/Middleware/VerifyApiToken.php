<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifyApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = config('notifications.api_token');

        if (! is_string($configuredToken) || $configuredToken === '') {
            if (! app()->environment(['local', 'testing'])) {
                abort(Response::HTTP_SERVICE_UNAVAILABLE, 'API token is not configured.');
            }

            /** @var Response $response */
            $response = $next($request);

            return $response;
        }

        if ($request->bearerToken() !== $configuredToken) {
            abort(Response::HTTP_UNAUTHORIZED, 'Invalid or missing API token.');
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
