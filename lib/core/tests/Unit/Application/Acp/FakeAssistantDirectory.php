<?php

/**
 * Fake AssistantDirectoryInterface for ACP tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Acp;

use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;

final class FakeAssistantDirectory implements AssistantDirectoryInterface
{
    /**
     * @param array<int, array<string, mixed>> $assistants Assistant id => config.
     */
    public function __construct(private readonly array $assistants = array())
    {
    }

    public function assistantConfig(int $assistantId): ?array
    {
        return $this->assistants[ $assistantId ] ?? null;
    }

    public function assistantModels(): array
    {
        $models = array();

        foreach ($this->assistants as $id => $config) {
            $models[] = array(
                'id'   => (int) $id,
                'name' => isset($config['name']) && is_string($config['name']) ? $config['name'] : 'Assistant #' . $id,
            );
        }

        return $models;
    }
}
