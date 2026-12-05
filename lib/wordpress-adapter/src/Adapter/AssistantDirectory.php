<?php
/**
 * WordPress Adapter — Assistant Directory.
 *
 * @package  Nvoos\WordPress
 * @since    3.4.0
 * @license  GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Nvoos\WordPress\Adapter;

use Nvoos\Core\Domain\Contract\AssistantDirectoryInterface;

/**
 * Resolves assistants for the OpenAI-compatible facade.
 *
 * The facade needs two things from the host: one assistant's configuration for
 * dispatch, and the published assistants it may advertise on `GET /models`.
 * Both reads go through `WP_MCP_AI_Assistant_CPT`, so the facade sees exactly
 * the configuration the chat surface sees.
 *
 * Drafts are dispatchable but not advertised: an assistant under construction
 * can be exercised by its owner through a bound credential, while `/models`
 * lists only what is ready to publish. Trashed and auto-draft posts are never
 * dispatchable.
 *
 * @since 3.4.0
 */
final class AssistantDirectory implements AssistantDirectoryInterface
{
    /**
     * Assistant custom post type.
     */
    private const POST_TYPE = 'mcp_ai_assistant';

    /**
     * Upper bound on the `/models` assistant list.
     *
     * A model list is read on every provider connect; an estate with hundreds
     * of assistants should filter with `wp_mcp_ai_openai_model_filter` rather
     * than make the facade enumerate without limit.
     */
    private const MAX_ASSISTANTS = 200;

    public function assistantConfig(int $assistantId): ?array
    {
        if ($assistantId <= 0 || ! \class_exists('WP_MCP_AI_Assistant_CPT')) {
            return null;
        }

        $post = \get_post($assistantId);

        if (! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type) {
            return null;
        }

        if (\in_array($post->post_status, array('trash', 'auto-draft'), true)) {
            return null;
        }

        /** @var array<string, mixed>|mixed $config */
        $config = \WP_MCP_AI_Assistant_CPT::get_assistant_configuration($assistantId);

        return \is_array($config) ? $config : null;
    }

    public function assistantModels(): array
    {
        if (! \class_exists('WP_MCP_AI_Assistant_CPT')) {
            return array();
        }

        $posts = \get_posts(
            array(
                'post_type'   => self::POST_TYPE,
                'post_status' => 'publish',
                'numberposts' => self::MAX_ASSISTANTS,
                'orderby'     => 'ID',
                'order'       => 'ASC',
            )
        );

        $models = array();

        foreach ($posts as $post) {
            if (! $post instanceof \WP_Post) {
                continue;
            }

            $created = \function_exists('get_post_timestamp')
                ? \get_post_timestamp($post, 'date')
                : \strtotime($post->post_date_gmt . ' UTC');

            $models[] = array(
                'id'      => (int) $post->ID,
                'name'    => (string) \get_the_title($post),
                'created' => \is_int($created) ? $created : 0,
            );
        }

        return $models;
    }
}
