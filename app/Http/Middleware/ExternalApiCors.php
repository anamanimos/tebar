<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExternalApiCors
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->applyCorsHeaders(response('', 204));
        }

        $response = $next($request);

        return $this->applyCorsHeaders($response);
    }

    private function applyCorsHeaders(Response $response): Response
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS');
        $response->headers->set(
            'Access-Control-Allow-Headers',
            'Authorization, Content-Type, X-Extension-Token, X-Canvas-Token, X-API-Key, Accept, Origin, X-Requested-With'
        );
        $response->headers->set('Access-Control-Max-Age', '86400');

        return $response;
    }
}
