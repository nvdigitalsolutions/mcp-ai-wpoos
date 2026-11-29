<?php
/**
 * Form submission CPT registration (Proposal 138 bridge mode).
 *
 * The storefront's public form can hand delivery to WordPress. Each accepted
 * submission becomes one private `nvoos_submission` entry: private so it
 * never appears in a public query, `show_ui` so the site owner reads it in
 * wp-admin under Astro CMS → Form Submissions, and `show_in_rest` false so
 * wp/v2 is never a second, unshaped door into submission data.
 *
 * Writes come from the public `/forms/submit` route, not from the editor; the
 * post screen exists to READ (and delete) submissions, so only `title` is
 * supported and the fields are rendered by a read-only meta box.
 *
 * @package NvoosAstroBridge\PostTypes
 */

namespace NvoosAstroBridge\PostTypes;

use NvoosAstroBridge\Schema;

/**
 * Registers the nvoos_submission custom post type.
 */
class FormSubmission {

	/**
	 * Register the CPT.
	 *
	 * @return void
	 */
	public function register(): void {
		register_post_type(
			Schema::CPT_FORM_SUBMISSION,
			array(
				'labels'              => array(
					'name'               => 'Form Submissions',
					'singular_name'      => 'Form Submission',
					'menu_name'          => 'Form Submissions',
					'all_items'          => 'Form Submissions',
					'edit_item'          => 'View Form Submission',
					'view_item'          => 'View Form Submission',
					'search_items'       => 'Search Form Submissions',
					'not_found'          => 'No form submissions found.',
					'not_found_in_trash' => 'No form submissions found in Trash.',
				),
				'public'              => false,
				'show_ui'             => true,
				// Sits under the Astro CMS menu, not as a second top-level CMS.
				'show_in_menu'        => Schema::ADMIN_PAGE_SLUG,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'has_archive'         => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'create_posts'           => 'do_not_allow',
					'edit_post'              => Schema::CAP_MANAGE,
					'read_post'              => Schema::CAP_MANAGE,
					'delete_post'            => Schema::CAP_MANAGE,
					'edit_posts'             => Schema::CAP_MANAGE,
					'edit_others_posts'      => Schema::CAP_MANAGE,
					'edit_private_posts'     => Schema::CAP_MANAGE,
					'edit_published_posts'   => Schema::CAP_MANAGE,
					'publish_posts'          => Schema::CAP_MANAGE,
					'read_private_posts'     => Schema::CAP_MANAGE,
					'delete_posts'           => Schema::CAP_MANAGE,
					'delete_others_posts'    => Schema::CAP_MANAGE,
					'delete_private_posts'   => Schema::CAP_MANAGE,
					'delete_published_posts' => Schema::CAP_MANAGE,
				),
				'rewrite'             => false,
				'query_var'           => false,
				'exclude_from_search' => true,
			)
		);
	}
}
