<?php

/**
 * One outbound partner link, ready to render.
 *
 * The descriptor carries everything a template must not forget: the `rel`
 * (affiliate links are `sponsored nofollow noopener`), a commission
 * disclosure, and the Tripadvisor attribution marker when licensed content is
 * displayed at runtime. A renderer that only has a URL will eventually ship an
 * undisclosed affiliate link, which is both a partner-terms breach and a
 * consumer-protection problem.
 *
 * Only http(s) URLs are accepted. A `javascript:` or `data:` value in a link
 * descriptor is an XSS vector, and the domain refuses it before any renderer
 * can.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceLink implements \JsonSerializable
{
    /**
     * @param string        $provider    Provider id (`tripadvisor`, `booking`, `ubereats`).
     * @param string        $label       Link text.
     * @param string        $url         Absolute http(s) URL.
     * @param PlaceLinkKind $kind        What the link is for.
     * @param string        $rel         The `rel` attribute to render.
     * @param string|null   $disclosure  Commission disclosure, when commercial.
     * @param string|null   $attribution Attribution marker, when required.
     *
     * @throws \InvalidArgumentException When the provider, label or URL is unusable.
     */
    public function __construct(
        public string $provider,
        public string $label,
        public string $url,
        public PlaceLinkKind $kind,
        public string $rel = 'noopener',
        public ?string $disclosure = null,
        public ?string $attribution = null,
    ) {
        if ('' === trim($provider)) {
            throw new \InvalidArgumentException('A place link must name its provider.');
        }

        if ('' === trim($label)) {
            throw new \InvalidArgumentException('A place link must have a label.');
        }

        if (1 !== preg_match('#^https?://#i', $url)) {
            throw new \InvalidArgumentException('A place link must be an absolute http(s) URL.');
        }
    }

    /**
     * The descriptors as an array, for adapters and JSON.
     *
     * @return array{provider: string, label: string, url: string, kind: string, rel: string, disclosure: string|null, attribution: string|null}
     */
    public function toArray(): array
    {
        return array(
            'provider'    => $this->provider,
            'label'       => $this->label,
            'url'         => $this->url,
            'kind'        => $this->kind->value,
            'rel'         => $this->rel,
            'disclosure'  => $this->disclosure,
            'attribution' => $this->attribution,
        );
    }

    /**
     * @return array{provider: string, label: string, url: string, kind: string, rel: string, disclosure: string|null, attribution: string|null}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
