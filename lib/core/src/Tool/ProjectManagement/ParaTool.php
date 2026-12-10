<?php

/**
 * Shared ground for the PARA tools.
 *
 * Seven tools read or write the same taxonomy, the same area content type and
 * the same four roots. Keeping the capability gate, the lookup and the bucket
 * assignment here means `classify_item` and `move_to_archives` cannot disagree
 * about what "assigning a bucket" does.
 *
 * **Reason strings.** WordPress passes a reason to `do_action()` so an audit
 * listener can record it; nothing is persisted. This runtime has no hook for
 * it, so a reason is accepted, echoed in the reply and not stored. Recorded in
 * Proposal 164 §164.190.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\ProjectManagement;

use Nvoos\Core\Domain\Contract\ContentStoreInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Entity\ContentItem;
use Nvoos\Core\Domain\Entity\UpdateContentCommand;
use Nvoos\Core\Tool\AbstractTool;

abstract class ParaTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        protected readonly ContentStoreInterface $content,
    ) {
        parent::__construct($errors);
    }

    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }

    /**
     * The item with this id, or null when it does not exist.
     */
    protected function item(int $id): ?ContentItem
    {
        return $id > 0 ? $this->content->find($id) : null;
    }

    /**
     * Replace the item's PARA term with the named root bucket.
     *
     * `taxonomyInput` is a complete set, so this both adds the new bucket and
     * clears the old one in one write.
     *
     * @throws \Nvoos\Core\Domain\Error\AccessDeniedException
     * @throws \Nvoos\Core\Domain\Error\NotFoundException
     */
    protected function assignBucket(ContentItem $item, string $bucket, int $userId): ContentItem
    {
        $term = ParaDefinition::termFor($bucket);

        if ('' === $term) {
            throw new \InvalidArgumentException(sprintf('Unknown PARA bucket "%s".', $bucket));
        }

        return $this->content->update(
            $item->id,
            new UpdateContentCommand(
                userId: $userId,
                taxonomyInput: array(ParaDefinition::TAXONOMY => array($term)),
            )
        );
    }

    /**
     * @param ToolContext $context Execution context.
     */
    protected function userId(array $context): int
    {
        return isset($context['user_id']) ? (int) $context['user_id'] : 0;
    }

    /**
     * Read the bucket slug from a tool argument, without trusting its casing.
     *
     * @param ToolArgs $arguments Tool arguments.
     */
    protected function bucketArgument(array $arguments): string
    {
        $bucket = strtolower(trim($this->stringParam($arguments, 'bucket')));

        return '' === ParaDefinition::termFor($bucket) ? '' : $bucket;
    }

    protected function isDate(string $value): bool
    {
        if (1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}
