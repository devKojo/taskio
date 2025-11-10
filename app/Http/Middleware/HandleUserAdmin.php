<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleUserAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Not logged in -> send to login
        if (!$user) {
            return redirect()->route('login');
        }

        if ($user->role !== 'administrator') {
            // Redirect non-admins (students) to portal.index with message
            return redirect()->route('portal.index')
                ->with('error', 'You do not have permission to access that area.');
        }

        return $next($request);
    }
}
