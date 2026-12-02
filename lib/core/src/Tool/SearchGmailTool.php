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

    private const MAX_INCLUDED_DOMAINS = 10;

    private const SCOPES = array('all', 'inbox', 'unread', 'important', 'sent', 'inbox_and_sent');

    private const DEFAULT_SCOPE = 'inbox';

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
                'query' => array('type' => 'string','description' => 'Gmail search query. May be empty when scope, date bounds or the domain filters already describe the search.'),
                'limit' => array('type' => 'integer','description' => 'Max results.','minimum' => 1,'maximum' => 50,'default' => 10),
                'noise_filter' => array(
                    'type' => 'string',
                    'enum' => self::NOISE_MODES,
                    'description' => 'Promotional-noise suppression applied to the query. "standard" (default) excludes the Promotions, Social and Forums categories; "strict" also excludes Updates, spam/trash, bulk senders and messages with an unsubscribe footer; "off" sends the query unchanged.',
                    'default' => 'standard',
                ),
                'scope' => array(
                    'type' => 'string',
                    'enum' => self::SCOPES,
                    'description' => 'Mailbox scope. "inbox" (default) restricts to in:inbox so archived mail and settled threads do not pad the result page; "unread" adds is:unread; "important" adds is:important; "sent" searches in:sent; "inbox_and_sent" searches (in:inbox OR in:sent) for reply/chase-up questions; "all" searches the whole mailbox (Gmail default). An explicit in: operator in query is never overridden.',
                    'default' => self::DEFAULT_SCOPE,
                ),
                'date_from' => array(
                    'type' => 'string',
                    'description' => 'Inclusive lower bound for the received date. Accepts YYYY-MM-DD or a relative token: today, yesterday, today-7d, -7d. Translated to after:; do not also write after:/before: in query.',
                ),
                'date_to' => array(
                    'type' => 'string',
                    'description' => 'Inclusive upper bound for the received date. Accepts YYYY-MM-DD or a relative token: today, yesterday, today-7d, -7d. Translated to before:<date_to + 1 day>; for "past 7 days, not including today" pass date_to=yesterday.',
                ),
                'exclude_domains' => array(
                    'type' => 'array',
                    'description' => 'Sender domains to exclude (max 20), appended as -from:<domain>. Accepts a bare domain, @domain, or full email address.',
                    'items' => array('type' => 'string'),
                ),
                'include_domains' => array(
                    'type' => 'array',
                    'description' => 'Sender domains to restrict to (max 10), appended as from:(a OR b). Accepts a bare domain, @domain, or full email address.',
                    'items' => array('type' => 'string'),
                ),
                'has_attachment' => array(
                    'type' => 'boolean',
                    'description' => 'When true, only messages with attachments (has:attachment).',
                    'default' => false,
                ),
            ),
            'required' => array(),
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

        // An empty query is valid: scope (default inbox), the date bounds and
        // the noise filter are enough to define a search.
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

        // Scope is intent too: Gmail searches All Mail by default, which pulls
        // archived newsletters and settled threads into every page.
        $scoped = $this->applyScope($q, $this->stringParam($arguments, 'scope'));
        $q      = $scoped['query'];

        		$q = $this->appendDomainExclusions($q, $arguments['exclude_domains'] ?? array());
        $q = $this->appendDomainInclusions($q, $arguments['include_domains'] ?? array());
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
            $result['data']['scope'] = $scoped['scope'];
            $result['data']['scope_clause'] = $scoped['clause'];
            $result['data']['noise_filter'] = $mode;
            $result['data']['noise_suppressed'] = $noise['suppressed'];

            if (array() === ($d['messages'] ?? array()) && $scoped['applied'] && 'sent' !== $scoped['scope']) {
                $result['data']['hint'] = 'No matches in the selected scope. Re-run with scope="all" to include archived and Sent mail before concluding the mailbox is empty.';
            }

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
            $result['query']      = \trim($query . ' ' . \implode(' ', $applied));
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
        $fromDate     = '' !== $from ? $this->parseDateValue($from) : null;
        $toDate       = '' !== $to ? $this->parseDateValue($to) : null;

        if ('' !== $from && null === $fromDate) {
            $result['error'] = \sprintf('Invalid date_from "%s". Use YYYY-MM-DD, today, yesterday, today-7d, or -7d.', $from);

            return $result;
        }

        if ('' !== $to && null === $toDate) {
            $result['error'] = \sprintf('Invalid date_to "%s". Use YYYY-MM-DD, today, yesterday, today-7d, or -7d.', $to);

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

    /**
     * @param mixed $domains Domain or list of domains.
     */
    private function appendDomainInclusions(string $query, mixed $domains): string
    {
        if (!\is_array($domains)) {
            $domains = array($domains);
        }

        $clean = array();

        foreach ($domains as $domain) {
            if (\count($clean) >= self::MAX_INCLUDED_DOMAINS) {
                break;
            }

            $domain = $this->sanitizeDomain($domain);

            if ('' !== $domain && !\in_array($domain, $clean, true)) {
                $clean[] = $domain;
            }
        }

        if (array() === $clean) {
            return $query;
        }

        $clause = 1 === \count($clean) ? 'from:' . $clean[0] : 'from:(' . \implode(' OR ', $clean) . ')';

        return $this->appendClause($query, $clause);
    }

    private function normalizeScope(string $scope): string
    {
        $scope = \strtolower(\trim($scope));

        return \in_array($scope, self::SCOPES, true) ? $scope : self::DEFAULT_SCOPE;
    }

    /**
     * Restrict a query to a mailbox scope. A positive `in:` operator in the
     * caller's query is explicit intent and is never overridden.
     *
     * @return array{query: string, scope: string, applied: bool, clause: string}
     */
    private function applyScope(string $query, string $scope): array
    {
        $query  = \trim($query);
        $scope  = $this->normalizeScope($scope);
        $result = array('query' => $query, 'scope' => $scope, 'applied' => false, 'clause' => '');

        if ('all' === $scope || \preg_match('/(^|\s)in:\S+/i', $query)) {
            return $result;
        }

        $clauses = match ($scope) {
            'inbox' => array('in:inbox'),
            'unread' => array('in:inbox', 'is:unread'),
            'important' => array('in:inbox', 'is:important'),
            'sent' => array('in:sent'),
            'inbox_and_sent' => array('(in:inbox OR in:sent)'),
            default => array(),
        };

        if (array() === $clauses) {
            return $result;
        }

        foreach ($clauses as $clause) {
            $query = $this->appendClause($query, $clause);
        }

        $result['query']   = $query;
        $result['applied'] = true;
        $result['clause']  = \implode(' ', $clauses);

        return $result;
    }

    /**
     * Resolve an ISO date or a relative token (today, yesterday, tomorrow,
     * today-7d, +1d, -7d).
     */
    private function parseDateValue(string $value): ?\DateTimeImmutable
    {
        $value = \strtolower(\trim($value));

        if ('' === $value) {
            return null;
        }

        $today = $this->todayDate();

        if ('today' === $value) {
            return $today;
        }

        if ('yesterday' === $value) {
            return $today->modify('-1 day');
        }

        if ('tomorrow' === $value) {
            return $today->modify('+1 day');
        }

        if (\preg_match('/^today([+-]\d{1,3})d$/', $value, $match)) {
            return $today->modify($match[1] . ' day');
        }

        if (\preg_match('/^([+-]\d{1,3})d$/', $value, $match)) {
            return $today->modify($match[1] . ' day');
        }

        return $this->parseIsoDate($value);
    }

    private function todayDate(): \DateTimeImmutable
    {
        $today = \function_exists('current_time') ? (string)\current_time('Y-m-d') : \gmdate('Y-m-d');
        $date  = \DateTimeImmutable::createFromFormat('!Y-m-d', $today, new \DateTimeZone('UTC'));

        return false === $date ? new \DateTimeImmutable('today', new \DateTimeZone('UTC')) : $date;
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
