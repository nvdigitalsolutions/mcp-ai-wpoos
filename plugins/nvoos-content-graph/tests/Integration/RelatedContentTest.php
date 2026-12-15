<?php
declare(strict_types=1);

namespace NvoosContentGraph\Tests\Integration;

use NvoosContentGraph\Frontend\RelatedContent;
use NvoosContentGraph\Graph\Db;
use WP_UnitTestCase;

/**
 * Integration tests for the Related Content widget.
 *
 * Regression coverage for the bug where pages whose only graph neighbour was
 * a navigation link (e.g. the front page "Home") rendered a "Related Content"
 * widget containing just a "Home" link.
 *
 * @since 1.0.13
 */
class RelatedContentTest extends WP_UnitTestCase {

	/**
	 * Set up — ensure the plugin boot ran and the schema exists.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if ( ! did_action( 'plugins_loaded' ) ) {
			do_action( 'plugins_loaded' );
		}

		Db::install();

		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- Test fixture reset on plugin-owned tables.
		$wpdb->query( 'TRUNCATE TABLE ' . Db::nodesTable() );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- Test fixture reset on plugin-owned tables.
		$wpdb->query( 'TRUNCATE TABLE ' . Db::edgesTable() );

		delete_option( 'nvoos_content_graph_settings' );
		update_option( 'show_on_front', 'posts' );
		delete_option( 'page_on_front' );
		delete_option( 'page_for_posts' );
	}

	/**
	 * Seed a post/page node in the graph and return its node ID.
	 *
	 * @param int    $postId Post ID.
	 * @param string $label  Node label.
	 * @param string $url    Node URL.
	 * @param string $type   Node type.
	 * @return string Node ID.
	 */
	private function seedNode( int $postId, string $label, string $url, string $type = 'page' ): string {
		$nodeId = 'post_' . $postId;
		Db::upsertNode(
			array(
				'node_id' => $nodeId,
				'label'   => $label,
				'type'    => $type,
				'post_id' => $postId,
				'url'     => $url,
			)
		);
		return $nodeId;
	}

	/**
	 * Link two nodes with an edge.
	 *
	 * @param string $source Node ID.
	 * @param string $target Node ID.
	 * @param string $relation Relation name.
	 * @return void
	 */
	private function linkNodes( string $source, string $target, string $relation = 'LINKS_TO' ): void {
		Db::upsertEdge(
			array(
				'source_node_id' => $source,
				'target_node_id' => $target,
				'relation'       => $relation,
				'confidence'     => 1.0,
			)
		);
	}

	/**
	 * Prepare the main loop for a given URL and run the widget.
	 *
	 * @param string $url URL to visit.
	 * @return string Widget output for the page body.
	 */
	private function renderAt( string $url ): string {
		$this->go_to( $url );
		$GLOBALS['wp_query']->in_the_loop = true;
		return ( new RelatedContent() )->append( '<p>Body</p>' );
	}

	/**
	 * The front page is never listed as a related entry.
	 *
	 * @return void
	 */
	public function testFrontPageIsExcludedAsRelatedEntry(): void {
		$homeId = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Home',
				'post_status' => 'publish',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $homeId );

		$servicesId = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Services',
				'post_status' => 'publish',
			)
		);

		$homeNode     = $this->seedNode( $homeId, 'Home', home_url( '/' ) );
		$servicesNode = $this->seedNode( $servicesId, 'Services', (string) get_permalink( $servicesId ) );
		$this->linkNodes( $homeNode, $servicesNode );
		$this->linkNodes( $servicesNode, $homeNode );

		$out = $this->renderAt( (string) get_permalink( $servicesId ) );

		$this->assertStringNotContainsString( 'nvoos-content-graph-related', $out );
		$this->assertStringNotContainsString( 'Home', $out );
	}

	/**
	 * The widget is not appended to the front page itself.
	 *
	 * @return void
	 */
	public function testFrontPageDoesNotRenderWidget(): void {
		$homeId     = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Home',
				'post_status' => 'publish',
			)
		);
		$servicesId = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Services',
				'post_status' => 'publish',
			)
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $homeId );

		$homeNode     = $this->seedNode( $homeId, 'Home', home_url( '/' ) );
		$servicesNode = $this->seedNode( $servicesId, 'Services', (string) get_permalink( $servicesId ) );
		$this->linkNodes( $homeNode, $servicesNode );

		$out = $this->renderAt( home_url( '/' ) );

		$this->assertSame( '<p>Body</p>', $out );
	}

	/**
	 * Published graph neighbours still render as related entries.
	 *
	 * @return void
	 */
	public function testPublishedRelatedPostIsRendered(): void {
		$postA = self::factory()->post->create(
			array(
				'post_title'  => 'Post A',
				'post_status' => 'publish',
			)
		);
		$postB = self::factory()->post->create(
			array(
				'post_title'  => 'Post B',
				'post_status' => 'publish',
			)
		);

		$nodeA = $this->seedNode( $postA, 'Post A', (string) get_permalink( $postA ), 'post' );
		$nodeB = $this->seedNode( $postB, 'Post B', (string) get_permalink( $postB ), 'post' );
		$this->linkNodes( $nodeA, $nodeB, 'TAGGED_WITH' );

		$out = $this->renderAt( (string) get_permalink( $postA ) );

		$this->assertStringContainsString( 'nvoos-content-graph-related', $out );
		$this->assertStringContainsString( 'Post B', $out );
		$this->assertStringContainsString( esc_url( (string) get_permalink( $postB ) ), $out );
	}

	/**
	 * Unpublished neighbours are never listed.
	 *
	 * @return void
	 */
	public function testUnpublishedRelatedPostIsExcluded(): void {
		$postA   = self::factory()->post->create(
			array(
				'post_title'  => 'Post A',
				'post_status' => 'publish',
			)
		);
		$draftId = self::factory()->post->create(
			array(
				'post_title'  => 'Draft Post',
				'post_status' => 'draft',
			)
		);

		$nodeA = $this->seedNode( $postA, 'Post A', (string) get_permalink( $postA ), 'post' );
		$nodeB = $this->seedNode( $draftId, 'Draft Post', 'https://example.org/?p=' . $draftId, 'post' );
		$this->linkNodes( $nodeA, $nodeB, 'TAGGED_WITH' );

		$out = $this->renderAt( (string) get_permalink( $postA ) );

		$this->assertStringNotContainsString( 'nvoos-content-graph-related', $out );
		$this->assertStringNotContainsString( 'Draft Post', $out );
	}

	/**
	 * The related-nodes filter can suppress the widget.
	 *
	 * @return void
	 */
	public function testRelatedNodesFilterCanSuppressWidget(): void {
		$postA = self::factory()->post->create(
			array(
				'post_title'  => 'Post A',
				'post_status' => 'publish',
			)
		);
		$postB = self::factory()->post->create(
			array(
				'post_title'  => 'Post B',
				'post_status' => 'publish',
			)
		);

		$nodeA = $this->seedNode( $postA, 'Post A', (string) get_permalink( $postA ), 'post' );
		$nodeB = $this->seedNode( $postB, 'Post B', (string) get_permalink( $postB ), 'post' );
		$this->linkNodes( $nodeA, $nodeB, 'TAGGED_WITH' );

		add_filter( 'nvoos_content_graph_related_nodes', '__return_empty_array' );
		try {
			$out = $this->renderAt( (string) get_permalink( $postA ) );
		} finally {
			remove_filter( 'nvoos_content_graph_related_nodes', '__return_empty_array' );
		}

		$this->assertStringNotContainsString( 'nvoos-content-graph-related', $out );
	}
}
