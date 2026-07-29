<?php

namespace App\Application\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureApiTokenIsValid
{
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }
}
