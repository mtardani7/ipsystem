<?php

namespace App\Http\Middleware;

use Closure;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

class TrustProxies
{
    public function handle($request, Closure $next)
    {
        SymfonyRequest::setTrustedProxies(
            ["172.20.0.1"],
            SymfonyRequest::HEADER_X_FORWARDED_ALL
        );

        return $next($request);
    }
}
