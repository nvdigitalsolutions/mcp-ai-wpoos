<?php

/**
 * Shared ground for the statistics tools.
 *
 * Both are read-only, both gate on `manage_options` for the same reason as the
 * send and contact tools, and both must turn a provider refusal into the
 * canonical envelope. A statistics endpoint that answers with an empty body is
 * an error rather than an empty report: returning `{}` as if the account had no
 * data would be a silent lie.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\EmailMarketing;

use Nvoos\Core\Domain\Error\EmailMarketingApiException;
use Nvoos\Core\Tool\AbstractTool;

abstract class EmailMarketingStatisticsTool extends AbstractTool
{
    public function getRequiredCapability(): string
    {
        return 'manage_options';
    }

    /**
     * A provider refusal as the canonical error envelope.
     */
    protected function providerFailure(EmailMarketingApiException $e): mixed
    {
        $data = $e->statusCode > 0 ? array('status' => $e->statusCode) : array();

        return $this->errors->create($e->errorCode, $e->getMessage(), $data);
    }

    /**
     * The refusal for an answer that carries no payload at all.
     */
    protected function emptyPayload(string $provider): mixed
    {
        return $this->errors->create(
            $provider . '_invalid_response',
            sprintf('%s returned an empty statistics payload.', ucfirst($provider)),
            array('status' => 502)
        );
    }
}
