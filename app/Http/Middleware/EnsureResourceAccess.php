<?php

namespace App\Http\Middleware;

use App\Enums\AccessResource;
use App\Services\System\AccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureResourceAccess
{
    public function __construct(private AccessService $accessService) {}

    public function handle(Request $request, Closure $next, string $resource, ?string $ability = 'read'): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        $enum = AccessResource::fromName($resource);
        if ($enum === null) {
            abort(403, "Unknown access resource: {$resource}");
        }

        $allowed = $ability === 'write'
            ? $this->accessService->canWrite($user, $enum)
            : $this->accessService->canRead($user, $enum);

        if (! $allowed) {
            abort(403, "You do not have {$ability} access to {$enum->label()}.");
        }

        return $next($request);
    }
}
