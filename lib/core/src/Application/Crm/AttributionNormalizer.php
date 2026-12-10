<?php

/**
 * Normalise raw request parameters into an attribution touch.
 *
 * The host passes the query parameters and the referrer; this service decides
 * whether there is enough evidence to store a touch. It never stores an empty
 * touch: a visit with no tracking parameter and no external referrer is not
 * attribution, it is noise.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use Nvoos\Core\Domain\Crm\AttributionTouch;

final class AttributionNormalizer
{
    /**
     * The query keys the normaliser understands.
     */
    public const QUERY_KEYS = array(
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'gclid',
        'fbclid',
        'msclkid',
        'dclid',
        'fbc',
        'fbp',
        'campaign_id',
        'source',
        'medium',
    );

    /**
     * Normalise a raw touch.
     *
     * @param array<string, mixed> $raw   Raw fields.
     * @param string               $touch first|last.
     */
    public function normalize(array $raw, string $touch = AttributionTouch::TOUCH_FIRST): ?AttributionTouch
    {
        $raw['touch'] = $touch;
        $candidate    = AttributionTouch::fromArray( $raw );

        return $candidate->hasEvidence() ? $candidate : null;
    }

    /**
     * Normalise a request's query parameters plus its referrer.
     *
     * @param array<string, mixed> $query    Query/post parameters.
     * @param string               $referrer The HTTP referrer, if any.
     * @param string               $touch    first|last.
     */
    public function normalizeQuery(
        array $query,
        string $referrer = '',
        string $touch = AttributionTouch::TOUCH_FIRST,
    ): ?AttributionTouch {
        $raw = array();

        foreach (self::QUERY_KEYS as $key) {
            if (isset( $query[$key] ) && is_scalar( $query[$key] )) {
                $raw[$key] = $query[$key];
            }
        }

        if ('' !== trim( $referrer )) {
            $raw['referrer'] = $referrer;
        }

        if (isset( $query['landing_url'] ) && is_scalar( $query['landing_url'] )) {
            $raw['landing_url'] = $query['landing_url'];
        }

        return $this->normalize( $raw, $touch );
    }
}
