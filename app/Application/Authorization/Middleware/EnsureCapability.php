<?php

namespace App\Application\Authorization\Middleware;

use App\Application\Authorization\Contracts\CapabilityPolicy;
use App\Application\Authorization\Enums\Capability;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureCapability
{
    public function __construct(
        private readonly CapabilityPolicy $policy,
    ) {}

    public function handle(
        Request $request,
        Closure $next,
        string $capability,
    ): Response {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        $capability = Capability::tryFrom($capability);

        if (! $capability) {
            abort(403);
        }

        $this->policy->authorize(
            $user,
            $capability,
        );

        return $next($request);
    }
}