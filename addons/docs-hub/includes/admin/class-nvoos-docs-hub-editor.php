<?php
/**
 * NV oOS Docs Hub — Admin Docs Editor screen.
 *
 * Adds a "Docs Editor" submenu under Settings with a searchable page list
 * and a Markdown + frontmatter form (lint, sanitized preview, revisions,
 * rename, media insert, rebuild status). Scripts and styles are enqueued
 * only on this screen and all behaviour lives in the static admin asset —
 * the page markup ships no inline <script> blocks.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Docs Editor admin screen.
 *
 * @since 0.12.0
 */
class NV_oOS_Docs_Hub_Editor {

	/**
	 * Register hooks.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	/**
	 * Add the Docs Editor submenu under Settings.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'options-general.php',
			__( 'Docs Editor', 'nvoos-docs-hub' ),
			__( 'Docs Editor', 'nvoos-docs-hub' ),
			NV_oOS_Docs_Hub_Writer::CAPABILITY,
			NV_oOS_Docs_Hub_Writer::EDITOR_PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue editor assets only on the Docs Editor screen.
	 *
	 * @since 0.12.0
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		$own_screen = 'settings_page_' . NV_oOS_Docs_Hub_Writer::EDITOR_PAGE_SLUG;
		if ( $hook_suffix !== $own_screen ) {
			return;
		}
		if ( ! NV_oOS_Docs_Hub_Writer::is_enabled() || ! NV_oOS_Docs_Hub_Writer::can_edit() ) {
			return;
		}

		// Core media library modal for the "Insert media" button.
		if ( current_user_can( 'upload_files' ) && function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}

		wp_enqueue_style(
			'nvoos-dh-editor',
			NVOOS_DOCS_HUB_URL . 'assets/admin/docs-hub-editor.css',
			array(),
			NVOOS_DOCS_HUB_VERSION
		);

		wp_enqueue_script(
			'nvoos-dh-editor',
			NVOOS_DOCS_HUB_URL . 'assets/admin/docs-hub-editor.js',
			array(),
			NVOOS_DOCS_HUB_VERSION,
			true
		);

		wp_localize_script( 'nvoos-dh-editor', 'NVOOS_DH_EDITOR', self::script_config() );
	}

	/**
	 * Localized configuration for the editor script.
	 *
	 * @since 0.12.0
	 *
	 * @return array<string,mixed>
	 */
	public static function script_config() {
		return array(
			'restBase'    => esc_url_raw( rest_url( NV_oOS_Docs_Hub_Editor_REST::NAMESPACE ) ),
			'restNonce'   => wp_create_nonce( 'wp_rest' ),
			'canUpload'   => current_user_can( 'upload_files' ),
			'editorUrl'   => esc_url_raw( NV_oOS_Docs_Hub_Writer::editor_url() ),
			'settingsUrl' => esc_url_raw( admin_url( 'options-general.php?page=nvoos-docs-hub' ) ),
			'strings'     => array(
				/* translators: Loading indicator text. */
				'loading'          => __( 'Loading…', 'nvoos-docs-hub' ),
				'noPages'          => __( 'No editable pages found. Create one to get started.', 'nvoos-docs-hub' ),
				'selectPage'       => __( 'Select a page or create a new one.', 'nvoos-docs-hub' ),
				'newPage'          => __( 'New page', 'nvoos-docs-hub' ),
				/* translators: Default title shown for a page without a title. */
				'untitled'         => __( 'Untitled', 'nvoos-docs-hub' ),
				'saving'           => __( 'Saving…', 'nvoos-docs-hub' ),
				'saved'            => __( 'Saved.', 'nvoos-docs-hub' ),
				'saveFailed'       => __( 'Save failed.', 'nvoos-docs-hub' ),
				'unchanged'        => __( 'No changes to save.', 'nvoos-docs-hub' ),
				'previewing'       => __( 'Rendering preview…', 'nvoos-docs-hub' ),
				'previewFailed'    => __( 'Preview failed.', 'nvoos-docs-hub' ),
				'rebuildQueued'    => __( 'Rebuild queued', 'nvoos-docs-hub' ),
				'rebuildRunning'   => __( 'Building documentation…', 'nvoos-docs-hub' ),
				'rebuildDone'      => __( 'Published. Rebuild complete.', 'nvoos-docs-hub' ),
				'rebuildFailed'    => __( 'Rebuild failed.', 'nvoos-docs-hub' ),
				'restoring'        => __( 'Restoring…', 'nvoos-docs-hub' ),
				'restored'         => __( 'Revision restored.', 'nvoos-docs-hub' ),
				'restoreConfirm'   => __( 'Restore this revision? The current content will be saved as a new revision first.', 'nvoos-docs-hub' ),
				'restoreAction'    => __( 'Restore', 'nvoos-docs-hub' ),
				'renaming'         => __( 'Renaming…', 'nvoos-docs-hub' ),
				'renamed'          => __( 'Page renamed.', 'nvoos-docs-hub' ),
				'renameConfirm'    => __( 'Rename this page? The old slug is kept as a redirect alias.', 'nvoos-docs-hub' ),
				'viewDiff'         => __( 'View changes', 'nvoos-docs-hub' ),
				'noRevisions'      => __( 'No revisions yet.', 'nvoos-docs-hub' ),
				'noLint'           => __( 'No content issues found.', 'nvoos-docs-hub' ),
				/* translators: Lint severity label. */
				'errors'           => __( 'Errors', 'nvoos-docs-hub' ),
				/* translators: Lint severity label. */
				'warnings'         => __( 'Warnings', 'nvoos-docs-hub' ),
				'insertImage'      => __( 'Insert image', 'nvoos-docs-hub' ),
				'mediaTitle'       => __( 'Insert docs image', 'nvoos-docs-hub' ),
				'mediaUnavailable' => __( 'The media library is not available.', 'nvoos-docs-hub' ),
				'insertMedia'      => __( 'Insert media', 'nvoos-docs-hub' ),
				'unsavedChanges'   => __( 'You have unsaved changes. Continue?', 'nvoos-docs-hub' ),
				'requestFailed'    => __( 'Request failed.', 'nvoos-docs-hub' ),
				/* translators: Diff panel title (from → to). */
				'diffTitle'        => __( 'Changes: %1$s → %2$s', 'nvoos-docs-hub' ),
				'revisionLabel'    => __( 'Revision', 'nvoos-docs-hub' ),
				'currentLabel'     => __( 'Current content', 'nvoos-docs-hub' ),
				/* translators: 1: author display name, 2: change summary. */
				'revisionMeta'     => __( '%1$s — %2$s', 'nvoos-docs-hub' ),
				'slugRequired'     => __( 'Enter a slug (file path) for the new page.', 'nvoos-docs-hub' ),
				'newSlugRequired'  => __( 'Enter a new slug first.', 'nvoos-docs-hub' ),
				'noMatches'        => __( 'No matching pages.', 'nvoos-docs-hub' ),
				'unsynced'         => __( 'not indexed yet', 'nvoos-docs-hub' ),
				'noChanges'        => __( 'No differences.', 'nvoos-docs-hub' ),
				'diffTruncated'    => __( 'Diff truncated.', 'nvoos-docs-hub' ),
				'proposeChange'    => __( 'Propose change', 'nvoos-docs-hub' ),
				'proposing'        => __( 'Opening pull request…', 'nvoos-docs-hub' ),
				'proposed'         => __( 'Pull request opened.', 'nvoos-docs-hub' ),
				'proposeFailed'    => __( 'Could not open the pull request.', 'nvoos-docs-hub' ),
				/* translators: 1: repository owner, 2: repository name. */
				'proposeConfirm'   => __( 'Open a pull request on %1$s/%2$s with your changes? A maintainer must review and merge it — it will not be merged automatically.', 'nvoos-docs-hub' ),
				/* translators: 1: repository owner, 2: repository name. */
				'remoteNotice'     => __( 'Remote page from %1$s/%2$s. Changes are submitted as a pull request and are published only after a maintainer merges it.', 'nvoos-docs-hub' ),
				'remoteBadge'      => __( 'GitHub PR', 'nvoos-docs-hub' ),
				/* translators: 1: pull request number, 2: branch name. */
				'prOpenedDetail'   => __( 'Pull request #%1$s opened from branch %2$s.', 'nvoos-docs-hub' ),
				'prView'           => __( 'View pull request', 'nvoos-docs-hub' ),
			),
		);
	}

	/**
	 * Resolve the `?slug=` deep link into a sanitized slug.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	private static function initial_slug() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only deep link into the editor screen.
		$raw = isset( $_GET['slug'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['slug'] ) ) : '';
		if ( '' === $raw ) {
			return '';
		}
		$slug = NV_oOS_Docs_Hub_Writer::sanitize_slug( $raw );
		return is_wp_error( $slug ) ? '' : $slug;
	}

	/**
	 * Render the Docs Editor screen.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( NV_oOS_Docs_Hub_Writer::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'You do not have permission to access the Docs Editor.', 'nvoos-docs-hub' ),
				esc_html__( 'Forbidden', 'nvoos-docs-hub' ),
				array( 'response' => 403 )
			);
		}

		$settings_url = admin_url( 'options-general.php?page=nvoos-docs-hub' );
		$rebuild_url  = $settings_url . '#nvoos-docs-hub-rebuild-panel';
		$enabled      = NV_oOS_Docs_Hub_Writer::is_enabled();
		$initial_slug = self::initial_slug();
		$can_upload   = current_user_can( 'upload_files' );

		echo '<div class="wrap nvoos-dh-editor-wrap">';
		echo '<h1>' . esc_html__( 'Docs Editor', 'nvoos-docs-hub' ) . '</h1>';

		if ( ! $enabled ) {
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'The Docs Editor is disabled. Enable it in Settings → NV oOS Docs Hub to create and edit documentation pages.', 'nvoos-docs-hub' );
			echo ' <a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Open settings', 'nvoos-docs-hub' ) . '</a>';
			echo '</p></div>';
			echo '</div>';
			return;
		}

		echo '<p class="description">' . esc_html__( 'Create and edit pages from the uploaded documentation source. Changes are saved as Markdown files and published by a background rebuild; drafts stay hidden from visitors.', 'nvoos-docs-hub' ) . '</p>';

		echo '<p class="nvoos-dh-editor-rebuild">';
		echo '<span id="nvoos-dh-rebuild-status" class="nvoos-dh-rebuild-status" role="status" aria-live="polite"></span> ';
		echo '<a href="' . esc_url( $rebuild_url ) . '" class="nvoos-dh-rebuild-link">' . esc_html__( 'View rebuild status', 'nvoos-docs-hub' ) . '</a>';
		echo '</p>';

		echo '<div id="nvoos-docs-editor" class="nvoos-dh-editor" data-initial-slug="' . esc_attr( $initial_slug ) . '" data-can-upload="' . ( $can_upload ? '1' : '0' ) . '">';

		echo '<div class="nvoos-dh-editor-layout">';

		// Sidebar: page list.
		echo '<aside class="nvoos-dh-editor-sidebar" aria-label="' . esc_attr__( 'Documentation pages', 'nvoos-docs-hub' ) . '">';
		echo '<div class="nvoos-dh-sidebar-toolbar">';
		echo '<label class="screen-reader-text" for="nvoos-dh-page-search">' . esc_html__( 'Filter pages', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="search" id="nvoos-dh-page-search" class="nvoos-dh-page-search" placeholder="' . esc_attr__( 'Filter pages…', 'nvoos-docs-hub' ) . '" />';
		echo '<button type="button" class="button button-secondary" id="nvoos-dh-new-page">' . esc_html__( 'New page', 'nvoos-docs-hub' ) . '</button>';
		echo '</div>';
		echo '<p id="nvoos-dh-page-count" class="description" aria-live="polite"></p>';
		echo '<ul id="nvoos-dh-page-list" class="nvoos-dh-page-list"></ul>';
		echo '</aside>';

		// Main editor column.
		echo '<div class="nvoos-dh-editor-main">';

		echo '<div class="nvoos-dh-editor-toolbar">';
		echo '<button type="button" class="button button-primary" id="nvoos-dh-save-publish">' . esc_html__( 'Publish', 'nvoos-docs-hub' ) . '</button>';
		echo '<button type="button" class="button" id="nvoos-dh-save-draft">' . esc_html__( 'Save draft', 'nvoos-docs-hub' ) . '</button>';
		echo '<button type="button" class="button" id="nvoos-dh-preview-toggle" aria-expanded="false" aria-controls="nvoos-dh-preview">' . esc_html__( 'Preview', 'nvoos-docs-hub' ) . '</button>';
		echo '<button type="button" class="button" id="nvoos-dh-insert-media"' . ( $can_upload ? '' : ' disabled' ) . '>' . esc_html__( 'Insert media', 'nvoos-docs-hub' ) . '</button>';
		echo '<button type="button" class="button button-primary" id="nvoos-dh-propose-submit" hidden>' . esc_html__( 'Propose change', 'nvoos-docs-hub' ) . '</button>';
		echo '<span id="nvoos-dh-save-state" class="nvoos-dh-save-state" role="status" aria-live="polite"></span>';
		echo '</div>';

		echo '<div id="nvoos-dh-editor-status" class="notice nvoos-dh-editor-status" hidden role="alert"><p></p></div>';
		echo '<div id="nvoos-dh-remote-notice" class="notice notice-info nvoos-dh-remote-notice" hidden><p></p></div>';
		echo '<div id="nvoos-dh-pr-result" class="notice notice-success nvoos-dh-pr-result" hidden role="status"><p></p></div>';

		echo '<form id="nvoos-dh-editor-form" class="nvoos-dh-editor-form" novalidate>';
		self::render_details_fields();
		self::render_content_fields();
		self::render_rename_fields();
		echo '</form>';

		self::render_lint_panel();
		self::render_preview_panel();
		self::render_revisions_panel();

		echo '</div>'; // main.
		echo '</div>'; // layout.
		echo '</div>'; // editor.

		self::render_recent_edits();

		echo '</div>'; // wrap.
	}

	/**
	 * Render the frontmatter details fields.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_details_fields() {
		$statuses     = array(
			'published'  => __( 'Published', 'nvoos-docs-hub' ),
			'draft'      => __( 'Draft', 'nvoos-docs-hub' ),
			'deprecated' => __( 'Deprecated', 'nvoos-docs-hub' ),
		);
		$types        = array(
			''            => __( 'None', 'nvoos-docs-hub' ),
			'tutorial'    => __( 'Tutorial', 'nvoos-docs-hub' ),
			'how-to'      => __( 'How-to', 'nvoos-docs-hub' ),
			'reference'   => __( 'Reference', 'nvoos-docs-hub' ),
			'explanation' => __( 'Explanation', 'nvoos-docs-hub' ),
		);
		$verification = array(
			'not_verified' => __( 'Not verified', 'nvoos-docs-hub' ),
			'verified'     => __( 'Verified', 'nvoos-docs-hub' ),
			'outdated'     => __( 'Outdated', 'nvoos-docs-hub' ),
			'expired'      => __( 'Expired', 'nvoos-docs-hub' ),
		);

		echo '<div class="nvoos-dh-panel nvoos-dh-panel-details">';
		echo '<h2>' . esc_html__( 'Page details', 'nvoos-docs-hub' ) . '</h2>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-title">' . esc_html__( 'Title', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-title" name="title" class="regular-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-description">' . esc_html__( 'Description', 'nvoos-docs-hub' ) . '</label>';
		echo '<textarea id="nvoos-dh-description" name="description" rows="2" class="large-text"></textarea>';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-slug">' . esc_html__( 'Slug (file path)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-slug" name="slug" class="regular-text" />';
		echo '<p class="description">' . esc_html__( 'Lowercase letters, digits, hyphens and slashes. For a new page this becomes the file path, e.g. guides/getting-started.', 'nvoos-docs-hub' ) . '</p>';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-order">' . esc_html__( 'Order', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="number" id="nvoos-dh-order" name="order" min="0" step="1" class="small-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-status">' . esc_html__( 'Status', 'nvoos-docs-hub' ) . '</label>';
		echo '<select id="nvoos-dh-status" name="status">';
		foreach ( $statuses as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-type">' . esc_html__( 'Type', 'nvoos-docs-hub' ) . '</label>';
		echo '<select id="nvoos-dh-type" name="type">';
		foreach ( $types as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-tags">' . esc_html__( 'Tags (comma-separated)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-tags" name="tags" class="regular-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-keywords">' . esc_html__( 'Keywords (comma-separated)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-keywords" name="keywords" class="regular-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-audience">' . esc_html__( 'Audience (comma-separated)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-audience" name="audience" class="regular-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-owner">' . esc_html__( 'Owner', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-owner" name="owner" class="regular-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-verification-status">' . esc_html__( 'Verification status', 'nvoos-docs-hub' ) . '</label>';
		echo '<select id="nvoos-dh-verification-status" name="verification_status">';
		foreach ( $verification as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-verification-expires">' . esc_html__( 'Verification expiry (YYYY-MM-DD)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="date" id="nvoos-dh-verification-expires" name="verification_expires" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field nvoos-dh-field-checkboxes">';
		echo '<span class="nvoos-dh-field-label">' . esc_html__( 'Visibility', 'nvoos-docs-hub' ) . '</span>';
		echo '<label for="nvoos-dh-hidden"><input type="checkbox" id="nvoos-dh-hidden" name="hidden" /> ' . esc_html__( 'Hidden from navigation', 'nvoos-docs-hub' ) . '</label><br />';
		echo '<label for="nvoos-dh-noindex"><input type="checkbox" id="nvoos-dh-noindex" name="noindex" /> ' . esc_html__( 'Noindex (search engines)', 'nvoos-docs-hub' ) . '</label><br />';
		echo '<label for="nvoos-dh-searchable"><input type="checkbox" id="nvoos-dh-searchable" name="searchable" checked="checked" /> ' . esc_html__( 'Searchable in the docs site', 'nvoos-docs-hub' ) . '</label>';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-boost">' . esc_html__( 'Search boost (0.1–10)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="number" id="nvoos-dh-boost" name="boost" min="0.1" max="10" step="0.1" class="small-text" />';
		echo '</div>';

		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-aliases">' . esc_html__( 'Aliases (one per line)', 'nvoos-docs-hub' ) . '</label>';
		echo '<textarea id="nvoos-dh-aliases" name="aliases" rows="2" class="regular-text"></textarea>';
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Render the Markdown body + change-summary fields.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_content_fields() {
		echo '<div class="nvoos-dh-panel nvoos-dh-panel-content">';
		echo '<h2>' . esc_html__( 'Content', 'nvoos-docs-hub' ) . '</h2>';
		echo '<label for="nvoos-dh-content" class="nvoos-dh-content-label">' . esc_html__( 'Markdown', 'nvoos-docs-hub' ) . '</label>';
		echo '<textarea id="nvoos-dh-content" name="content" rows="24" class="large-text code nvoos-dh-content" spellcheck="false"></textarea>';
		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-message">' . esc_html__( 'Change summary (optional)', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-message" name="message" class="regular-text" />';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render the rename fields.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_rename_fields() {
		echo '<div class="nvoos-dh-panel nvoos-dh-panel-rename">';
		echo '<h2>' . esc_html__( 'Rename', 'nvoos-docs-hub' ) . '</h2>';
		echo '<div class="nvoos-dh-field">';
		echo '<label for="nvoos-dh-new-slug">' . esc_html__( 'New slug', 'nvoos-docs-hub' ) . '</label>';
		echo '<input type="text" id="nvoos-dh-new-slug" name="new_slug" class="regular-text" />';
		echo '<button type="button" class="button" id="nvoos-dh-rename">' . esc_html__( 'Rename page', 'nvoos-docs-hub' ) . '</button>';
		echo '<p class="description">' . esc_html__( 'The old slug is kept as an alias and redirects visitors to the new URL.', 'nvoos-docs-hub' ) . '</p>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render the lint panel container.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_lint_panel() {
		echo '<div class="nvoos-dh-panel nvoos-dh-lint-panel">';
		echo '<h2>' . esc_html__( 'Content checks', 'nvoos-docs-hub' ) . '</h2>';
		echo '<div id="nvoos-dh-lint" class="nvoos-dh-lint" aria-live="polite"></div>';
		echo '</div>';
	}

	/**
	 * Render the preview panel container.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_preview_panel() {
		echo '<div class="nvoos-dh-panel nvoos-dh-preview-panel">';
		echo '<h2>' . esc_html__( 'Preview', 'nvoos-docs-hub' ) . '</h2>';
		echo '<div id="nvoos-dh-preview" class="nvoos-dh-preview" hidden>';
		echo '<div id="nvoos-dh-preview-body" class="nvoos-dh-preview-body"></div>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render the revisions + diff panel containers.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_revisions_panel() {
		echo '<div class="nvoos-dh-panel nvoos-dh-revisions-panel">';
		echo '<h2>' . esc_html__( 'Revisions', 'nvoos-docs-hub' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Each save stores the previous version (up to the configured limit). Restoring snapshots the current content first.', 'nvoos-docs-hub' ) . '</p>';
		echo '<p id="nvoos-dh-revisions-empty" class="description">' . esc_html__( 'No revisions yet.', 'nvoos-docs-hub' ) . '</p>';
		echo '<ul id="nvoos-dh-revision-list" class="nvoos-dh-revision-list"></ul>';
		echo '<div id="nvoos-dh-diff" class="nvoos-dh-diff" hidden>';
		echo '<h3 id="nvoos-dh-diff-title">' . esc_html__( 'Changes', 'nvoos-docs-hub' ) . '</h3>';
		echo '<pre id="nvoos-dh-diff-body" class="nvoos-dh-diff-body"></pre>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Human labels for edit-log actions.
	 *
	 * @since 0.12.0
	 *
	 * @return array<string,string>
	 */
	private static function action_labels() {
		return array(
			'create'  => __( 'Created', 'nvoos-docs-hub' ),
			'update'  => __( 'Updated', 'nvoos-docs-hub' ),
			'rename'  => __( 'Renamed', 'nvoos-docs-hub' ),
			'restore' => __( 'Restored', 'nvoos-docs-hub' ),
		);
	}

	/**
	 * Render the recent-edits audit table.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	private static function render_recent_edits() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			return;
		}

		$entries = NV_oOS_Docs_Hub_Edit_Log::recent( 20 );
		$labels  = self::action_labels();

		echo '<div class="nvoos-dh-recent-edits">';
		echo '<h2>' . esc_html__( 'Recent edits', 'nvoos-docs-hub' ) . '</h2>';

		if ( empty( $entries ) ) {
			echo '<p class="description">' . esc_html__( 'No edits have been recorded yet.', 'nvoos-docs-hub' ) . '</p>';
			echo '</div>';
			return;
		}

		echo '<table class="widefat striped nvoos-dh-recent-edits-table"><thead><tr>';
		foreach ( array( __( 'When', 'nvoos-docs-hub' ), __( 'User', 'nvoos-docs-hub' ), __( 'Action', 'nvoos-docs-hub' ), __( 'Page', 'nvoos-docs-hub' ), __( 'Note', 'nvoos-docs-hub' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $entries as $entry ) {
			$user      = $entry['user_id'] > 0 ? get_userdata( $entry['user_id'] ) : false;
			$user_name = $user ? $user->display_name : __( 'Unknown user', 'nvoos-docs-hub' );
			$when      = $entry['time'] > 0 ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) : '';
			$action    = isset( $labels[ $entry['action'] ] ) ? $labels[ $entry['action'] ] : $entry['action'];
			$note      = isset( $entry['meta']['message'] ) ? (string) $entry['meta']['message'] : '';
			if ( '' === $note && isset( $entry['meta']['new_slug'] ) ) {
				/* translators: %s: new page slug. */
				$note = sprintf( __( 'Renamed to %s', 'nvoos-docs-hub' ), (string) $entry['meta']['new_slug'] );
			}

			echo '<tr>';
			echo '<td>' . esc_html( $when ) . '</td>';
			echo '<td>' . esc_html( $user_name ) . '</td>';
			echo '<td>' . esc_html( $action ) . '</td>';
			echo '<td>' . esc_html( $entry['slug'] ) . '</td>';
			echo '<td>' . esc_html( $note ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</div>';
	}
}

NV_oOS_Docs_Hub_Editor::init();
