<?php

namespace App\Support\Messaging;

/**
 * A single messaging provider: send one outbound message through one channel.
 *
 * Providers receive the same merged credential map the verifier does (config
 * merged with opened credentials, credentials winning), so a caller only ever
 * passes `RemoteSiteStore::credentialsFor()` output and never touches a secret
 * itself.
 */
interface ChannelProvider
{
    /**
     * @param array<string, string> $credentials Config merged with opened credentials.
     *
     * @return array{success: bool, message: string, provider_message_id: string|null}
     */
    public function send(OutboundMessage $message, array $credentials): array;
}
