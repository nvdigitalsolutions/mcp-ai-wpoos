<?php

/** Search Gmail — Gmail search. @package Nvoos\Core @since 2.0.0 @license MIT
 *
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

class SearchGmailTool extends AbstractTool
{
    private const NOISE_MODES = array('off', 'standard', 'strict');

    private const MAX_EXCLUDED_DOMAINS = 20;

    public function __construct(ErrorFactoryInterface $e, private readonly SettingsStoreInterface $s, private readonly HttpClientInterface $h)
    {
        parent::__construct($e);
    }
    public function getSlug(): string
    {
        return 'search_gmail';
    }
    public function getName(): string
    {
        return 'Search Gmail';
    }
    public function getDescription(): string
    {
        return 'Searches Gmail messages matching a query. Promotional noise (the Promotions, Social and Forums categories) is excluded by default; pass noise_filter "off" to search promotions and newsletters.';
    }
    public function getParametersSchema(): array
    {
        return array(
            'type' => 'object',
            'properties' => array(
                'query' => array('type' => 'string','description' => 'Gmail search query.'),
                'limit' => array('type' => 'integer','description' => 'Max results.','minimum' => 1,'maximum' => 50,'default' => 10),
                'noise_filter' => array(
                    'type' => 'string',
                    'enum' => self::NOISE_MODES,
                    'description' => 'Promotional-noise suppression applied to the query. "standard" (default) excludes the Promotions, Social and Forums categories; "strict" also excludes Updates, spam/trash, bulk senders and messages with an unsubscribe footer; "off" sends the query unchanged.',
                    'default' => 'standard',
                ),
                'date_from' => array(
                    'type' => 'string',
                    'description' => "Inclusive lower bound for the received date as YYYY-MM-DD, evaluated in the mailbox timezone. Translated to Gmail's after: operator; do not also write after:/before: in query.",
                ),
                'date_to' => array(
                    'type' => 'string',
                    'description' => "Inclusive upper bound for the received date as YYYY-MM-DD, evaluated in the mailbox timezone. Translated to before:<date_to + 1 day> because Gmail's before: excludes the named day.",
                ),
                'exclude_domains' => array(
                    'type' => 'array',
                    'description' => 'Sender domains to exclude (max 20), appended as -from:<domain>. Accepts a bare domain, @domain, or full email address.',
                    'items' => array('type' => 'string'),
                ),
                'has_attachment' => array(
                    'type' => 'boolean',
                    'description' => 'When true, only messages with attachments (has:attachment).',
                    'default' => false,
                ),
            ),
            'required' => array('query'),
            'additionalProperties' => false,
        );
    }
    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }
    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $q = $this->stringParam($arguments, 'query');
        if ('' === $q) {
            return $this->errors->validationFailed('Query required.', array('query' => array('Required.')));
        }
        $token = $this->s->get('gmail_token', '');
        if ('' === (string)$token) {
            return $this->errors->create('missing_token', 'Gmail token not configured.');
        }
        $limit = \max(1, \min(50, $this->intParam($arguments, 'limit', 10)));

        // Structured filters are caller intent, not noise suppression, so they
        // apply even when noise_filter is "off".
        $dateBounds = $this->translateDateBounds(
            $this->stringParam($arguments, 'date_from'),
            $this->stringParam($arguments, 'date_to')
        );
        if ('' !== $dateBounds['error']) {
            return $this->errors->validationFailed($dateBounds['error'], array());
        }

        		$q = \trim($q . ' ' . \implode(' ', $dateBounds['clauses']));
        		$q = $this->appendDomainExclusions($q, $arguments['exclude_domains'] ?? array());
        if ($this->boolParam($arguments, 'has_attachment')) {
            $q = $this->appendClause($q, 'has:attachment');
        }

        $mode  = $this->normalizeNoiseFilter($this->stringParam($arguments, 'noise_filter'));
        $noise = $this->applyNoiseFilter($q, $mode);

        $effectiveQuery = $noise['query'];
        try {
            $r = $this->h->send('GET', 'https://gmail.googleapis.com/gmail/v1/users/me/messages?q=' . \urlencode($effectiveQuery) . "&maxResults={$limit}", array('Authorization' => "Bearer {$token}"));
            $d = \json_decode($r->body, true);
            if ($r->statusCode >= 400) {
                $err = $d['error']['message'] ?? 'Gmail API error.';
                return $this->errors->create('gmail_error', $err);
            }
            $result = $this->collection('Found ' . \count($d['messages'] ?? array()) . ' message(s).', $d['messages'] ?? array(), (int)($d['resultSizeEstimate'] ?? 0));
            $result['data']['effective_query'] = $effectiveQuery;
            $result['data']['noise_filter'] = $mode;
            $result['data']['noise_suppressed'] = $noise['suppressed'];

            return $result;
        } catch (\Throwable $e) {
            return $this->errors->create('request_failed', $e->getMessage());
        }
    }

    private function normalizeNoiseFilter(string $mode): string
    {
        $mode = \strtolower(\trim($mode));

        return \in_array($mode, self::NOISE_MODES, true) ? $mode : 'standard';
    }

    /**
     * Append server-side category exclusions so noisy mail never consumes the
     * caller's result budget. Mirrors WP_MCP_AI_Gmail_Search_Query in the
     * WordPress runtime; the two must stay in sync.
     *
     * @return array{query: string, suppressed: list<string>}
     */
    private function applyNoiseFilter(string $query, string $mode): array
    {
        $result = array('query' => $query, 'suppressed' => array());
        if ('off' === $mode) {
            return $result;
        }

        $explicit = $this->explicitCategories($query);
        $clauses  = 'strict' === $mode
            ? array('-category:promotions', '-category:social', '-category:forums', '-category:updates', '-in:spam', '-in:trash', '-unsubscribe', '-from:(noreply OR no-reply OR donotreply)')
            : array('-category:promotions', '-category:social', '-category:forums');

        $applied = array();
        foreach ($clauses as $clause) {
            if (\preg_match('/^-category:([a-z_]+)$/i', $clause, $match) && \in_array(\strtolower($match[1]), $explicit, true)) {
                continue;
            }
            if (('-in:spam' === $clause || '-in:trash' === $clause) && !\preg_match('/(^|\s)in:anywhere(\s|$)/i', $query)) {
                continue;
            }
            if (\preg_match('/(^|\s)' . \preg_quote($clause, '/') . '(\s|$)/i', $query)) {
                continue;
            }
            $applied[] = $clause;
        }

        if (array() !== $applied) {
            $result['query']      = $query . ' ' . \implode(' ', $applied);
            $result['suppressed'] = $applied;
        }

        return $result;
    }

    /**
     * A positive `category:` operator is explicit intent, so the matching
     * exclusion is not appended.
     *
     * @return list<string>
     */
    private function explicitCategories(string $query): array
    {
        $categories = array();
        if (\preg_match_all('/(^|\s)(-?)\s*category\s*:\s*([a-z_]+)/i', $query, $matches, \PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                if ('-' !== $match[2]) {
                    $categories[] = \strtolower($match[3]);
                }
            }
        }

        return \array_values(\array_unique($categories));
    }

    /**
     * Gmail's `after:` includes the named day and `before:` excludes it, so an
     * inclusive `date_to` becomes `before:<date_to + 1 day>`.
     *
     * @return array{clauses: list<string>, error: string}
     */
    private function translateDateBounds(string $from, string $to): array
    {
        $result       = array('clauses' => array(), 'error' => '');
        $from         = \trim($from);
        $to           = \trim($to);
        $fromDate     = '' !== $from ? $this->parseIsoDate($from) : null;
        $toDate       = '' !== $to ? $this->parseIsoDate($to) : null;

        if ('' !== $from && null === $fromDate) {
            $result['error'] = \sprintf('Invalid date_from "%s". Use YYYY-MM-DD.', $from);

            return $result;
        }

        if ('' !== $to && null === $toDate) {
            $result['error'] = \sprintf('Invalid date_to "%s". Use YYYY-MM-DD.', $to);

            return $result;
        }

        if (null !== $fromDate && null !== $toDate && $fromDate > $toDate) {
            $result['error'] = 'date_from must not be later than date_to.';

            return $result;
        }

        if (null !== $fromDate) {
            $result['clauses'][] = 'after:' . $fromDate->format('Y/m/d');
        }

        if (null !== $toDate) {
            $result['clauses'][] = 'before:' . $toDate->modify('+1 day')->format('Y/m/d');
        }

        return $result;
    }

    /**
     * @param mixed $domains Domain or list of domains.
     */
    private function appendDomainExclusions(string $query, mixed $domains): string
    {
        if (!\is_array($domains)) {
            $domains = array($domains);
        }

        $applied = 0;

        foreach ($domains as $domain) {
            if ($applied >= self::MAX_EXCLUDED_DOMAINS) {
                break;
            }

            $domain = $this->sanitizeDomain($domain);

            if ('' === $domain) {
                continue;
            }

            $query = $this->appendClause($query, '-from:' . $domain);
            ++$applied;
        }

        return $query;
    }

    private function appendClause(string $query, string $clause): string
    {
        $query  = \trim($query);
        $clause = \trim($clause);

        if ('' === $clause || \preg_match('/(^|\s)' . \preg_quote($clause, '/') . '(\s|$)/i', $query)) {
            return $query;
        }

        return '' === $query ? $clause : $query . ' ' . $clause;
    }

    private function sanitizeDomain(mixed $domain): string
    {
        $domain = \is_string($domain) ? \strtolower(\trim($domain)) : '';

        if ('' === $domain) {
            return '';
        }

        $domain = \preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $domain);
        $parts  = \preg_split('/[\/?#]/', (string)$domain);
        $domain = $parts[0] ?? '';

        if (\str_contains($domain, '@')) {
            $domain = \substr($domain, \strrpos($domain, '@') + 1);
        }

        $domain = \preg_replace('/[^a-z0-9.-]/', '', $domain);
        $domain = \trim((string)$domain, '.');

        if ('' === $domain || \strlen($domain) > 253 || !\str_contains($domain, '.')) {
            return '';
        }

        return $domain;
    }

    private function parseIsoDate(string $value): ?\DateTimeImmutable
    {
        if (!\preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date   = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();

        if (false === $date || (\is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return $date;
    }
}
