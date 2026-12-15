<?php
declare(strict_types=1);

namespace NvoosContentGraph\Frontend;

use NvoosContentGraph\Graph\Db;
use NvoosContentGraph\Settings;
use function absint;
use function apply_filters;
use function count;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_option;
use function get_post_status;
use function get_queried_object_id;
use function get_the_ID;
use function home_url;
use function in_array;
use function in_the_loop;
use function is_front_page;
use function is_main_query;
use function is_singular;
use function max;
use function min;
use function untrailingslashit;

/**
 * Related content widget.
 *
 * Appends top-N graph-neighbor posts to singular content
 * based on knowledge graph proximity.
 *
 * @since 1.0.0
 */
class RelatedContent {

	/**
	 * Register the `the_content` filter.
	 *
	 * @return void
	 */
	public function register(): void {
		$allSettings = Settings::all();
		if ( ! empty( $allSettings['related_content'] ) ) {
			add_filter( 'the_content', array( $this, 'append' ) );
		}
	}

	/**
	 * Append top-N graph-neighbor posts to singular content.
	 *
	 * @param string $content Post content.
	 * @return string Modified content.
	 */
	public function append( string $content ): string {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		// The front page is a navigation hub rather than an article: its
		// graph neighbours are usually menu/CTA links, so the widget there
		// only echoes the site navigation ("Related Content → Services").
		if ( is_front_page() ) {
			return $content;
		}

		$postId = get_the_ID();
		if ( ! $postId ) {
			return $content;
		}

		// Only append to the main queried post — not to synthetic
		// `apply_filters( 'the_content', … )` calls made inside the
		// main loop by shortcodes, blocks, or other plugins.
		$queriedId = get_queried_object_id();
		if ( $postId !== $queriedId ) {
			return $content;
		}

		$node = Db::getNodeByPostId( $postId );
		if ( ! $node ) {
			return $content;
		}

		$allSettings = Settings::all();
		$maxRelated  = max( 1, min( 10, absint( $allSettings['max_related'] ?? 5 ) ) );

		$neighborIds = Db::getNeighborIds( $node->node_id );
		if ( empty( $neighborIds ) ) {
			return $content;
		}

		$postNodes = $this->collectRelated( $neighborIds, (int) $postId, $maxRelated );
		if ( empty( $postNodes ) ) {
			return $content;
		}

		/**
		 * Filter the nodes displayed in the Related Content widget.
		 *
		 * @since 1.0.13
		 *
		 * @param object[] $postNodes Node rows to render.
		 * @param int      $postId    Current post ID.
		 * @param object   $node      Current post's graph node.
		 */
		$postNodes = apply_filters( 'nvoos_content_graph_related_nodes', $postNodes, (int) $postId, $node );
		if ( ! is_array( $postNodes ) || empty( $postNodes ) ) {
			return $content;
		}

		$widget  = '<div class="nvoos-content-graph-related">';
		$widget .= '<h3>' . esc_html__( 'Related Content', 'nvoos-content-graph' ) . '</h3><ul>';
		foreach ( $postNodes as $n ) {
			$widget .= '<li><a href="' . esc_url( $n->url ) . '">' . esc_html( $n->label ) . '</a></li>';
		}
		$widget .= '</ul></div>';

		// Remove the filter so that nested `apply_filters( 'the_content', … )`
		// calls (e.g. from shortcodes rendered inside this same content)
		// cannot leak the widget into other page sections.
		remove_filter( 'the_content', array( $this, 'append' ) );

		return $content . $widget;
	}

	/**
	 * Resolve neighbour node IDs into renderable related entries.
	 *
	 * Excludes the current post, the front page and the posts page (their
	 * graph neighbours are navigation links, not related reading), the site
	 * home URL, and any entry that is not published.
	 *
	 * @since 1.0.13
	 *
	 * @param string[] $neighborIds Neighbour node IDs, highest confidence first.
	 * @param int      $postId      Current post ID.
	 * @param int      $maxRelated  Maximum number of entries to keep.
	 * @return object[]
	 */
	private function collectRelated( array $neighborIds, int $postId, int $maxRelated ): array {
		$excludedIds = array( $postId );

		$frontPageId = absint( get_option( 'page_on_front', 0 ) );
		if ( $frontPageId ) {
			$excludedIds[] = $frontPageId;
		}

		$postsPageId = absint( get_option( 'page_for_posts', 0 ) );
		if ( $postsPageId ) {
			$excludedIds[] = $postsPageId;
		}

		$homeUrl   = untrailingslashit( home_url( '/' ) );
		$postNodes = array();

		foreach ( $neighborIds as $nid ) {
			if ( count( $postNodes ) >= $maxRelated ) {
				break;
			}

			$n = Db::getNode( $nid );
			if ( ! $n || empty( $n->post_id ) || empty( $n->url ) ) {
				continue;
			}

			$relatedId = absint( $n->post_id );
			if ( in_array( $relatedId, $excludedIds, true ) ) {
				continue;
			}

			if ( untrailingslashit( (string) $n->url ) === $homeUrl ) {
				continue;
			}

			if ( 'publish' !== get_post_status( $relatedId ) ) {
				continue;
			}

			$postNodes[] = $n;
		}

		return $postNodes;
	}
}
