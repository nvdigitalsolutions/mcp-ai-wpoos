<?php

namespace App\Support\Messaging;

use Nvoos\Core\Domain\Contract\HttpClientInterface;

/**
 * Route an outbound message to the provider that owns the connection type.
 *
 * This is the generic, channel-agnostic entry point the CourtMatch domain (and
 * any other estate caller) uses: pass a connection's type, the opened
 * credentials, and a message, and get back a uniform result. The providers are
 * the only place that knows an endpoint or an auth scheme.
 */
final class ChannelSender
{
    /** @var array<string, ChannelProvider> */
    private array $providers;

    public function __construct(HttpClientInterface $http)
    {
        $this->providers = [
            'whatsapp' => new WhatsAppProvider($http),
            'brevo' => new BrevoProvider($http),
            'notify_lk' => new NotifyLkProvider($http),
        ];
    }

    /**
     * @param array<string, string> $credentials Config merged with opened credentials.
     *
     * @return array{success: bool, message: string, provider_message_id: string|null}
     */
    public function send(string $connectionType, OutboundMessage $message, array $credentials): array
    {
        $provider = $this->providers[$connectionType] ?? null;

        if (null === $provider) {
            return [
                'success' => false,
                'message' => sprintf('No messaging provider is registered for connection type "%s".', $connectionType),
                'provider_message_id' => null,
            ];
        }

        return $provider->send($message, $credentials);
    }

    public function supports(string $connectionType): bool
    {
        return isset($this->providers[$connectionType]);
    }
}
