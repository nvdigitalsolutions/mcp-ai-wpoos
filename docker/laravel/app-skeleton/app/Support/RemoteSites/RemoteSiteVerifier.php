<?php

namespace App\Support\RemoteSites;

use App\Mcp\Client\McpAppClient;
use App\Mcp\Client\McpAppClientException;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Throwable;

/**
 * Verify a connection against the thing it points at (090-i, `remoteSites`).
 *
 * Only the types in {@see RemoteSiteTypes} are implemented, and each check is a
 * real round trip — there is no "assume it works":
 *
 *  - `wordpress` → `GET {url}/wp-json/wp/v2/users/me` with the application
 *    password. A 401/403 is reported as *reached, rejected* rather than as an
 *    unreachable site, because the distinction is the whole point of a Test
 *    button.
 *  - `mcp_server` → the shared `McpAppClient` handshake and `tools/list`, so
 *    the check exercises the same dialect negotiation a real call would.
 *  - `mailjet_mcp` → the MCP handshake when a bridge URL is saved, otherwise
 *    `GET /v3/REST/user` against the selected region. Mailjet is the one type
 *    that may legitimately have no MCP endpoint, so it runs before the
 *    empty-URL guard below.
 *
 * Every failure is a message, never an exception: a Test button that 500s tells
 * the operator nothing.
 */
final class RemoteSiteVerifier
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * @param array<string, string> $credentials Opened credentials, runtime-only.
     *
     * @return array{success: bool, message: string}
     */
    public function verify(string $type, string $url, array $credentials): array
    {
        // A credential-only Mailjet connection has no endpoint of its own, so it
        // must not be short-circuited by the "no URL" guard below.
        if ('mailjet_mcp' === $type) {
            return $this->verifyMailjet($credentials);
        }

        // WhatsApp has no operator-supplied URL — the endpoint is derived from
        // the phone number ID, so it must not be short-circuited by the
        // "no URL" guard below.
        if ('whatsapp' === $type) {
            return $this->verifyWhatsapp($credentials);
        }

        // Brevo has no operator-supplied URL — the endpoint is fixed — so it
        // must not be short-circuited by the "no URL" guard below.
        if ('brevo' === $type) {
            return $this->verifyBrevo($credentials);
        }

        // notify.lk has no operator-supplied URL either: the status endpoint is
        // fixed, and credentials travel in the query string.
        if ('notify_lk' === $type) {
            return $this->verifyNotifyLk($credentials);
        }

        if ('' === trim($url)) {
            return ['success' => false, 'message' => 'This connection has no URL to test.'];
        }

        return match ($type) {
            'wordpress' => $this->verifyWordpress($url, $credentials),
            'mcp_server' => $this->verifyMcpServer($url, $credentials),
            default => [
                'success' => false,
                'message' => sprintf('Verification is not implemented for "%s" on this runtime.', $type),
            ],
        };
    }

    /**
     * Verify a WhatsApp connection against the Meta Graph API.
     *
     * WhatsApp has no operator-supplied URL: the endpoint is derived from the
     * phone number ID and the Graph API version. The access token must carry
     * the whatsapp_business_messaging scope — an App Access Token
     * ({app_id}|{hash}) cannot use the Cloud API, so it is rejected before the
     * round trip.
     *
     * @param array<string, string> $credentials Config merged with opened credentials.
     *
     * @return array{success: bool, message: string}
     */
    private function verifyWhatsapp(array $credentials): array
    {
        $token = trim((string) ($credentials['access_token'] ?? ''));
        $phoneNumberId = trim((string) ($credentials['phone_number_id'] ?? ''));

        if ('' === $token || '' === $phoneNumberId) {
            return [
                'success' => false,
                'message' => 'A WhatsApp access token and phone number ID are required to test this connection.',
            ];
        }

        if (1 === preg_match('/^\\d+\\|/', $token)) {
            return [
                'success' => false,
                'message' => 'This looks like a Meta App Access Token, which cannot use the WhatsApp Cloud API. Use a System User or User access token with the whatsapp_business_messaging scope.',
            ];
        }

        $version = trim((string) ($credentials['graph_api_version'] ?? ''));

        if ('' === $version || 1 !== preg_match('/^v\\d+\\.\\d+$/', $version)) {
            $version = 'v21.0';
        }

        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s?fields=display_phone_number,verified_name',
            $version,
            rawurlencode($phoneNumberId),
        );

        try {
            $response = $this->http->send('GET', $endpoint, [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ]);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Could not reach the WhatsApp API: '.$e->getMessage()];
        }

        return match (true) {
            200 === $response->statusCode => [
                'success' => true,
                'message' => sprintf('WhatsApp accepted the token for phone number ID %s.', $phoneNumberId),
            ],
            401 === $response->statusCode, 403 === $response->statusCode => [
                'success' => false,
                'message' => sprintf(
                    'WhatsApp rejected these credentials (HTTP %d). Confirm the access token has the whatsapp_business_messaging scope.',
                    $response->statusCode,
                ),
            ],
            default => [
                'success' => false,
                'message' => sprintf('Unexpected response from the WhatsApp API (HTTP %d).', $response->statusCode),
            ],
        };
    }

    /**
     * Verify a Brevo connection against its account endpoint.
     *
     * Brevo authenticates with an `api-key` header (not bearer/basic), and the
     * endpoint is fixed, so the type has no operator-supplied URL.
     *
     * @param array<string, string> $credentials Config merged with opened credentials.
     *
     * @return array{success: bool, message: string}
     */
    private function verifyBrevo(array $credentials): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));

        if ('' === $apiKey) {
            return [
                'success' => false,
                'message' => 'A Brevo API key is required to test this connection.',
            ];
        }

        try {
            $response = $this->http->send('GET', 'https://api.brevo.com/v3/account', [
                'Accept' => 'application/json',
                'api-key' => $apiKey,
            ]);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Could not reach the Brevo API: '.$e->getMessage()];
        }

        return match (true) {
            200 === $response->statusCode => [
                'success' => true,
                'message' => 'Brevo accepted the API key.',
            ],
            401 === $response->statusCode, 403 === $response->statusCode => [
                'success' => false,
                'message' => sprintf('Brevo rejected the API key (HTTP %d).', $response->statusCode),
            ],
            default => [
                'success' => false,
                'message' => sprintf('Unexpected response from the Brevo API (HTTP %d).', $response->statusCode),
            ],
        };
    }

    /**
     * Verify a notify.lk connection against its status endpoint.
     *
     * notify.lk reports account validity in the response body (`status:
     * "success"`) rather than the HTTP status code, so this check decodes the
     * body. The user ID and API key travel in the query string — that is
     * notify.lk's API design, not a choice made here.
     *
     * @param array<string, string> $credentials Config merged with opened credentials.
     *
     * @return array{success: bool, message: string}
     */
    private function verifyNotifyLk(array $credentials): array
    {
        $userId = trim((string) ($credentials['user_id'] ?? ''));
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));

        if ('' === $userId || '' === $apiKey) {
            return [
                'success' => false,
                'message' => 'A notify.lk user ID and API key are required to test this connection.',
            ];
        }

        $endpoint = 'https://app.notify.lk/api/v1/status?'.http_build_query([
            'user_id' => $userId,
            'api_key' => $apiKey,
        ]);

        try {
            $response = $this->http->send('GET', $endpoint, ['Accept' => 'application/json']);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Could not reach the notify.lk API: '.$e->getMessage()];
        }

        if (200 !== $response->statusCode) {
            return [
                'success' => false,
                'message' => sprintf('Unexpected response from the notify.lk API (HTTP %d).', $response->statusCode),
            ];
        }

        $decoded = json_decode($response->body, true);

        if (is_array($decoded) && 'success' === strtolower((string) ($decoded['status'] ?? ''))) {
            return [
                'success' => true,
                'message' => 'notify.lk accepted the credentials.',
            ];
        }

        return [
            'success' => false,
            'message' => 'notify.lk rejected these credentials.',
        ];
    }

    /**
     * Verify a Mailjet connection in whichever shape it was saved as.
     *
     * The bridge is preferred when present because it is the only shape that
     * proves the MCP tool surface works. Otherwise the API probe answers the
     * narrower question the credential-only mode actually needs: does Mailjet
     * accept this key pair in this region?
     *
     * @param array<string, string> $credentials Config merged with opened credentials.
     *
     * @return array{success: bool, message: string}
     */
    private function verifyMailjet(array $credentials): array
    {
        $bridge = trim((string) ($credentials['mailjet_mcp_url'] ?? ''));

        if ('' !== $bridge) {
            return $this->verifyMcpServer($bridge, $credentials);
        }

        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        $secret = trim((string) ($credentials['api_secret'] ?? ''));

        if ('' === $apiKey || '' === $secret) {
            return [
                'success' => false,
                'message' => 'A Mailjet API key and secret are required to test this connection.',
            ];
        }

        $region = 'eu' === strtolower(trim((string) ($credentials['region'] ?? 'us'))) ? 'eu' : 'us';
        $host = 'eu' === $region ? 'https://api.eu.mailjet.com' : 'https://api.mailjet.com';

        try {
            $response = $this->http->send('GET', $host.'/v3/REST/user', [
                'Accept' => 'application/json',
                'Authorization' => 'Basic '.base64_encode($apiKey.':'.$secret),
            ]);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Could not reach the Mailjet API: '.$e->getMessage()];
        }

        $label = 'eu' === $region ? 'EU' : 'US';

        return match (true) {
            200 === $response->statusCode => [
                'success' => true,
                'message' => sprintf('Mailjet accepted the API key pair (%s region).', $label),
            ],
            401 === $response->statusCode, 403 === $response->statusCode => [
                'success' => false,
                'message' => sprintf(
                    'Mailjet rejected these credentials (HTTP %d) in the %s region. Check the key pair, and confirm the key was created in the same region.',
                    $response->statusCode,
                    $label,
                ),
            ],
            default => [
                'success' => false,
                'message' => sprintf('Unexpected response from the Mailjet API (HTTP %d).', $response->statusCode),
            ],
        };
    }

    /**
     * @param array<string, string> $credentials
     *
     * @return array{success: bool, message: string}
     */
    private function verifyWordpress(string $url, array $credentials): array
    {
        $username = trim((string) ($credentials['username'] ?? ''));
        $password = (string) ($credentials['password'] ?? '');

        if ('' === $username || '' === $password) {
            return [
                'success' => false,
                'message' => 'A username and application password are required to test this site.',
            ];
        }

        $endpoint = rtrim($url, '/').'/wp-json/wp/v2/users/me';

        try {
            $response = $this->http->send('GET', $endpoint, [
                'Accept' => 'application/json',
                'Authorization' => 'Basic '.base64_encode($username.':'.$password),
            ]);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Could not reach the site: '.$e->getMessage()];
        }

        return match (true) {
            200 === $response->statusCode => [
                'success' => true,
                'message' => sprintf('Connected to %s as %s.', rtrim($url, '/'), $username),
            ],
            401 === $response->statusCode, 403 === $response->statusCode => [
                'success' => false,
                'message' => sprintf(
                    'The site answered, but rejected the credentials (HTTP %d).',
                    $response->statusCode,
                ),
            ],
            default => [
                'success' => false,
                'message' => sprintf('Unexpected response from the site (HTTP %d).', $response->statusCode),
            ],
        };
    }

    /**
     * @param array<string, string> $credentials
     *
     * @return array{success: bool, message: string}
     */
    private function verifyMcpServer(string $url, array $credentials): array
    {
        $headers = ['Accept' => 'application/json, text/event-stream'];
        $token = trim((string) ($credentials['token'] ?? ''));

        if ('' !== $token) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        $client = new McpAppClient($this->http, $url, $headers);

        try {
            $handshake = $client->handshake();
            $tools = $client->listTools();
        } catch (McpAppClientException $e) {
            return ['success' => false, 'message' => 'The MCP server rejected the check: '.$e->getMessage()];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Could not reach the MCP server: '.$e->getMessage()];
        }

        $count = count($tools);

        return [
            'success' => true,
            'message' => sprintf(
                'MCP server answered the %s handshake and lists %d tool%s.',
                (string) ($handshake['method'] ?? 'session'),
                $count,
                1 === $count ? '' : 's',
            ),
        ];
    }
}
