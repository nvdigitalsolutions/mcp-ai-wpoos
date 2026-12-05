<?php

/**
 * The OpenAI `/models` catalogue.
 *
 * @package Nvoos\Core\Tests
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\OpenAi\OpenAiModelCatalogue;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiModelCatalogueTest extends TestCase
{
    public function test_lists_raw_models_and_assistants_sorted_by_id(): void
    {
        $catalogue = new OpenAiModelCatalogue(
            $this->router(
                array(
                    'openai'  => array( 'gpt-4.1', 'gpt-4.1-mini' ),
                    'deepseek' => array( 'deepseek-chat' ),
                )
            ),
            array(
                array( 'id' => 42, 'name' => 'Support', 'created' => 100 ),
            )
        );

        $list = $catalogue->toArray();

        $this->assertSame('list', $list['object']);
        $this->assertSame(
            array(
                'nvoos/assistant/42',
                'nvoos/deepseek/deepseek-chat',
                'nvoos/openai/gpt-4.1',
                'nvoos/openai/gpt-4.1-mini',
            ),
            array_column($list['data'], 'id')
        );
        $this->assertSame('Support', $list['data'][0]['name']);
        $this->assertSame(100, $list['data'][0]['created']);
        $this->assertSame('deepseek', $list['data'][1]['owned_by']);
    }

    public function test_filters_entries(): void
    {
        $catalogue = new OpenAiModelCatalogue(
            $this->router(array( 'openai' => array( 'gpt-4.1' ), 'deepseek' => array( 'deepseek-chat' ) ))
        );

        $list = $catalogue->toArray(
            static function (array $entry): bool {
                return 'openai' === $entry['owned_by'];
            }
        );

        $this->assertSame(array( 'nvoos/openai/gpt-4.1' ), array_column($list['data'], 'id'));
    }

    public function test_skips_empty_model_ids(): void
    {
        $catalogue = new OpenAiModelCatalogue($this->router(array( 'openai' => array( '', 'gpt-4.1' ) )));

        $list = $catalogue->toArray();

        $this->assertSame(array( 'nvoos/openai/gpt-4.1' ), array_column($list['data'], 'id'));
    }

    /**
     * @param array<string, string[]> $models Provider → model ids.
     */
    private function router(array $models): ProviderRouter
    {
        $settings = $this->createMock(SettingsStoreInterface::class);

        return new class ($settings, new ArrayErrorFactory(), $models) extends ProviderRouter {
            /**
             * @param array<string, string[]> $models
             */
            public function __construct(
                SettingsStoreInterface $settings,
                ErrorFactoryInterface $errors,
                private array $models,
            ) {
                parent::__construct($settings, $errors);
            }

            public function listAllModels(): array
            {
                return $this->models;
            }
        };
    }
}
