<?php

namespace App\Http\Middleware;

use App\Helpers\MessHelper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMealOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(MessHelper::canManageMealOperations($request->attributes->get('mess_user')), 403);

        return $next($request);
    }
}
