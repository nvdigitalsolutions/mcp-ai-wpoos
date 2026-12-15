<?php

namespace App\Support\Acp;

use App\Support\Settings\SettingsService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Nvoos\Core\Domain\Entity\AcpPrincipal;
use Nvoos\Laravel\Support\AcpPrincipalFactory;

/**
 * Build the ACP principal for an authenticated bridge request — Proposal 208.
 *
 * The estate comes from `ResolveApiTenant` (pinned in `TenantContext`), the
 * identity from the Sanctum/Auth0 user and current access token, and the
 * assistant binding from the token name (`oos-assistant-<id>`) or the
 * `assistant:<id>` ability. The estate default assistant is carried as
 * metadata so `session/new` can fall back to it without the adapter naming one.
 */
final class AcpPrincipalResolver
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly AcpPrincipalFactory $factory = new AcpPrincipalFactory(),
    ) {
    }

    public function forRequest(Request $request): AcpPrincipal
    {
        $user = $request->user();

        $token = is_object($user) && method_exists($user, 'currentAccessToken')
            ? $user->currentAccessToken()
            : null;

        $capabilities = array();

        if (is_object($user) && isset($user->role) && is_string($user->role) && '' !== $user->role) {
            $capabilities[] = 'role:'.$user->role;
        }

        return $this->factory->fromRequestParts(
            is_object($user) ? $user : null,
            TenantContext::current(),
            is_object($token) ? $token : null,
            $this->defaultAssistantId(),
            $capabilities,
        );
    }

    /**
     * The estate's default assistant id, or null when none is configured.
     *
     * The catalogue stores this setting as a select whose default is the
     * string `"0"` ("None — explicit selection required").
     */
    private function defaultAssistantId(): ?int
    {
        $value = $this->settings->value('default_assistant');

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && ctype_digit($value)) {
            $id = (int) $value;

            return $id > 0 ? $id : null;
        }

        return null;
    }
}
