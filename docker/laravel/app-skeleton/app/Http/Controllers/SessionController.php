<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveApiTenant;
use App\Support\CapabilityMap;
use App\Support\Security\SecurityEventLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Nvoos\Core\Domain\Contract\ProEntitlementInterface;

class SessionController
{
    /**
     * Mint the session-bound token the console sends as `X-CSRF-TOKEN`.
     *
     * The compatibility middleware aliases that header onto `X-CSRF-TOKEN`;
     * Laravel's `PreventRequestForgery` then compares it with this token, so the
     * SPA's request modules need no changes in Phase 0 (Proposal 090-B, ADR-4).
     */
    public function nonce(Request $request): JsonResponse
    {
        // Reached without a session only when the caller is not a first-party
        // console origin (Sanctum opens the session for those). Answer with the
        // same shape as login rather than letting `session()` throw.
        if (! $request->hasSession()) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'session_required',
                    'message' => 'Session nonce requires a first-party console origin.',
                ],
            ], 419);
        }

        return response()->json([
            'success' => true,
            'nonce' => (string) $request->session()->token(),
        ]);
    }

    /**
     * Password sign-in for the Laravel runtime (C2).
     *
     * The console fetches the session nonce first and sends it as
     * `X-CSRF-TOKEN`; Laravel's CSRF middleware validates it on POST.
     */
    public function login(Request $request): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'session_required',
                    'message' => 'Session login requires a first-party console origin.',
                ],
            ], 419);
        }

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'authentication',
                    'message' => 'Invalid email or password.',
                ],
            ], 401);
        }

        $request->session()->regenerate();

        // 149 §186 — a successful sign-in, recorded only when the operator turned
        // `log_successful_auth` on. Failures are recorded by
        // GuardFailedAuthentication, which sees the 401s this path never returns.
        app(SecurityEventLogger::class)->recordSuccess(
            $request,
            (int) Auth::id()
        );

        return $this->me($request);
    }

    /**
     * End the Laravel session (C2).
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true]);
    }

    /**
     * Return the authenticated user in the SPA's user shape.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        $entitlement = app(ProEntitlementInterface::class);

        // The estates this caller may act in, and the one the next request will
        // resolve without a header (149 §21). Returning both here — rather than
        // in the 409 body — keeps errors as errors: a client should not have to
        // parse a failure to learn it needs to show a picker.
        $estates = $user->tenants()
            ->orderBy('tenants.name')
            ->get()
            ->map(static fn ($tenant): array => array(
                'id' => (string) $tenant->getKey(),
                'name' => (string) ($tenant->name ?? ''),
                'slug' => (string) ($tenant->slug ?? ''),
                'role' => (string) ($tenant->pivot->role ?? ''),
                'is_operator' => (bool) ($tenant->is_operator ?? false),
            ))
            ->values()
            ->all();

        $selected = $request->header(ResolveApiTenant::HEADER);
        $selected = is_string($selected) ? trim($selected) : '';

        return response()->json([
            'id' => (int) $user->getAuthIdentifier(),
            'login' => (string) ($user->email ?? $user->name ?? ''),
            'displayName' => (string) ($user->name ?? ''),
            'capabilities' => CapabilityMap::forUser($user),
            'plan' => $entitlement->plan(),
            'source' => $entitlement->source(),
            'tenant' => '' !== $selected
                ? $selected
                : (1 === count($estates) ? $estates[0]['id'] : null),
            'estates' => $estates,
        ]);
    }
}
