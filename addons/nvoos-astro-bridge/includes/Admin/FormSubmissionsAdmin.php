<?php
/**
 * Form submissions admin surface (Proposal 138 bridge mode).
 *
 * The CPT is registered with `show_ui`, so WordPress owns the list screen and
 * the capability gate. This class only improves the READ experience: the list
 * columns show the form, reply-to email and source page, and the edit screen
 * gains a read-only meta box with every submitted field. Nothing here writes.
 *
 * @package NvoosAstroBridge\Admin
 */

namespace NvoosAstroBridge\Admin;

use NvoosAstroBridge\Schema;

/**
 * List columns + submission details meta box.
 */
class FormSubmissionsAdmin {

	/**
	 * Bootstrap.
	 *
	 * @return void
	 */
	public static function init(): void {
		$instance = new self();

		add_filter( 'manage_' . Schema::CPT_FORM_SUBMISSION . '_posts_columns', array( $instance, 'columns' ) );
		add_action( 'manage_' . Schema::CPT_FORM_SUBMISSION . '_posts_custom_column', array( $instance, 'render_column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Schema::CPT_FORM_SUBMISSION, array( $instance, 'add_meta_box' ) );
	}

	/**
	 * Insert the submission columns after the title.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		unset( $columns['comments'] );

		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$out[ $key ]        = __( 'Submission', 'nvoos-astro-bridge' );
				$out['nvoos_form']  = __( 'Form', 'nvoos-astro-bridge' );
				$out['nvoos_email'] = __( 'Email', 'nvoos-astro-bridge' );
				$out['nvoos_page']  = __( 'Page', 'nvoos-astro-bridge' );
				continue;
			}
			$out[ $key ] = $label;
		}

		return $out;
	}

	/**
	 * Render a custom column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'nvoos_form':
				$form = get_post_meta( $post_id, Schema::META_FORM_NAME, true );
				echo esc_html( is_string( $form ) && '' !== $form ? $form : '—' );
				break;

			case 'nvoos_email':
				$email = get_post_meta( $post_id, Schema::META_FORM_EMAIL, true );
				if ( is_string( $email ) && is_email( $email ) ) {
					printf(
						'<a href="%s">%s</a>',
						esc_url( 'mailto:' . $email ),
						esc_html( $email )
					);
				} else {
					echo '—';
				}
				break;

			case 'nvoos_page':
				$page = get_post_meta( $post_id, Schema::META_FORM_PAGE, true );
				if ( is_string( $page ) && '' !== $page ) {
					$host = wp_parse_url( $page, PHP_URL_HOST );
					printf(
						'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
						esc_url( $page ),
						esc_html( is_string( $host ) && '' !== $host ? $host : $page )
					);
				} else {
					echo '—';
				}
				break;
		}
	}

	/**
	 * Register the read-only details meta box.
	 *
	 * @return void
	 */
	public function add_meta_box(): void {
		add_meta_box(
			'nvoos_form_submission_details',
			__( 'Submission details', 'nvoos-astro-bridge' ),
			array( $this, 'render_meta_box' ),
			Schema::CPT_FORM_SUBMISSION,
			'normal',
			'high'
		);
	}

	/**
	 * Render every submitted field plus the submission metadata.
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	public function render_meta_box( \WP_Post $post ): void {
		$fields = get_post_meta( $post->ID, Schema::META_FORM_FIELDS, true );

		echo '<table class="widefat striped">';
		echo '<tbody>';

		if ( is_array( $fields ) && array() !== $fields ) {
			foreach ( $fields as $name => $value ) {
				if ( is_array( $value ) ) {
					$value = wp_json_encode( $value );
				}
				printf(
					'<tr><th scope="row" style="width: 18%%;">%s</th><td>%s</td></tr>',
					esc_html( (string) $name ),
					nl2br( esc_html( (string) $value ) )
				);
			}
		} else {
			echo '<tr><td>' . esc_html__( 'No fields were stored with this submission.', 'nvoos-astro-bridge' ) . '</td></tr>';
		}

		$meta = array(
			__( 'Form', 'nvoos-astro-bridge' )        => (string) get_post_meta( $post->ID, Schema::META_FORM_NAME, true ),
			__( 'Origin', 'nvoos-astro-bridge' )      => (string) get_post_meta( $post->ID, Schema::META_FORM_ORIGIN, true ),
			__( 'Page', 'nvoos-astro-bridge' )        => (string) get_post_meta( $post->ID, Schema::META_FORM_PAGE, true ),
			__( 'IP hash', 'nvoos-astro-bridge' )     => (string) get_post_meta( $post->ID, Schema::META_FORM_IP_HASH, true ),
			__( 'User agent', 'nvoos-astro-bridge' )  => (string) get_post_meta( $post->ID, Schema::META_FORM_USER_AGENT, true ),
			__( 'Idempotency', 'nvoos-astro-bridge' ) => (string) get_post_meta( $post->ID, Schema::META_FORM_IDEMPOTENCY, true ),
			__( 'Received', 'nvoos-astro-bridge' )    => (string) get_the_date( 'Y-m-d H:i:s', $post ),
		);

		foreach ( $meta as $label => $value ) {
			if ( '' === $value ) {
				continue;
			}
			printf(
				'<tr><th scope="row">%s</th><td>%s</td></tr>',
				esc_html( $label ),
				esc_html( $value )
			);
		}

		echo '</tbody>';
		echo '</table>';
	}
}
