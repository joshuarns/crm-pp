<?php

namespace App\Http\Middleware;

use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las pantallas de operación (clientes, proyectos, tareas) solo son para
 * usuarios de una empresa. El super-admin va a su panel de plataforma.
 */
class EnsureCompanyUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_super_admin) {
            return redirect()->route('superadmin.companies');
        }

        abort_unless(app(Tenancy::class)->check(), 403);

        return $next($request);
    }
}
