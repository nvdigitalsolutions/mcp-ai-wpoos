<?php
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Read-only Crocoblock / Jet plugin inventory for a WordPress site.
 *
 * Prints a JSON report of the site shape an integration plan needs: active
 * plugins and versions, non-builtin post types/taxonomies with counts, Jet*
 * database tables and row counts, REST namespaces, relevant classes, JetEngine
 * CCTs, JetFormBuilder forms, and a few option presence checks.
 *
 * READ-ONLY: no option/post/user writes, no plugin calls that mutate state.
 *
 * Usage (WP-CLI must run from the app root — wp-config may use relative includes):
 *   cd /path/to/public_html
 *   wp eval-file crocoblock-audit.php > crocoblock-audit.json
 *
 * Exit codes: 0 report printed, 1 not bootstrapped, 2 unexpected failure.
 *
 * @package NV oOS
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run with: wp eval-file crocoblock-audit.php\n" );
	exit( 1 );
}

if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

$report = array(
	'generatedAt' => gmdate( 'c' ),
	'site'        => array(
		'home'      => home_url( '/' ),
		'siteurl'   => site_url( '/' ),
		'wp'        => get_bloginfo( 'version' ),
		'php'       => PHP_VERSION,
		'multisite' => is_multisite(),
		'theme'     => wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ),
	),
);

// Plugins: every installed plugin with its active state (site + network).
$active_plugins  = (array) get_option( 'active_plugins', array() );
$network_plugins = is_multisite()
	? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
	: array();
$report['plugins'] = array();
foreach ( get_plugins() as $file => $data ) {
	$is_active = in_array( $file, $active_plugins, true ) || in_array( $file, $network_plugins, true );
	$report['plugins'][] = array(
		'file'     => $file,
		'name'     => $data['Name'],
		'version'  => $data['Version'],
		'active'   => $is_active,
		'requires' => isset( $data['RequiresPHP'] ) ? $data['RequiresPHP'] : null,
	);
}

// Non-builtin post types + counts (JetAppointment services/providers, JFB forms,
// JetBooking instances, ECA CPTs, etc. all surface here).
$report['postTypes'] = array();
foreach ( get_post_types( array(), 'objects' ) as $name => $object ) {
	if ( $object->_builtin ) {
		continue;
	}
	$counts = wp_count_posts( $name );
	$report['postTypes'][ $name ] = array(
		'label'  => $object->label,
		'public' => (bool) $object->public,
		'rest'   => ! empty( $object->show_in_rest ),
		'counts' => array_map( 'intval', (array) $counts ),
	);
}

$report['taxonomies'] = array();
foreach ( get_taxonomies( array(), 'objects' ) as $name => $object ) {
	if ( $object->_builtin ) {
		continue;
	}
	$term_count = wp_count_terms(
		array(
			'taxonomy'   => $name,
			'hide_empty' => false,
		)
	);
	$report['taxonomies'][ $name ] = array(
		'label' => $object->label,
		'rest'  => ! empty( $object->show_in_rest ),
		'terms' => is_wp_error( $term_count ) ? null : (int) $term_count,
	);
}

// Jet* tables and row counts. Table names come from SHOW TABLES, never user input.
global $wpdb;
$report['jetTables'] = array();
foreach ( (array) $wpdb->get_col( 'SHOW TABLES' ) as $table ) {
	if ( ! preg_match( '/jet_(apartment|appointment|booking|cct|engine|form)/i', $table ) ) {
		continue;
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier from SHOW TABLES.
	$count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
	$report['jetTables'][ $table ] = null === $count ? null : (int) $count;
}

// REST namespaces prove which versioned API the installed plugins expose.
$report['restNamespaces'] = array();
if ( function_exists( 'rest_get_server' ) ) {
	foreach ( rest_get_server()->get_namespaces() as $namespace ) {
		if ( preg_match( '/jet|appointment|booking|form-builder|engine/i', $namespace ) ) {
			$report['restNamespaces'][] = $namespace;
		}
	}
}

// Exact Jet routes (the adapter must not guess endpoint names).
$report['restRoutes'] = array();
if ( function_exists( 'rest_get_server' ) ) {
	foreach ( array_keys( rest_get_server()->get_routes() ) as $route ) {
		if ( preg_match( '#jet-(engine|booking)/v2|jet-form-builder/v1|jet-cct#', $route ) ) {
			$report['restRoutes'][] = $route;
		}
	}
}

$report['functions'] = array(
	'jet_engine' => function_exists( 'jet_engine' ),
);

// JetAppointment settings, restricted to the keys an integration consumes.
$apb = get_option( 'jet-apb-settings' );
if ( is_array( $apb ) ) {
	$report['jetApbSettings'] = array();
	foreach ( array( 'booking_type', 'default_slot', 'max_duration', 'step_duration', 'min_slot_count', 'max_slot_count', 'services_cpt', 'providers_cpt', 'providers_slot_duplicating', 'wc_integration', 'wc_product_id', 'manage_capacity', 'check_by', 'working_hours', 'buffer_before', 'buffer_after', 'multi_booking' ) as $key ) {
		if ( array_key_exists( $key, $apb ) ) {
			$report['jetApbSettings'][ $key ] = $apb[ $key ];
		}
	}
}

$report['classes'] = array();
foreach ( array( 'Jet_Appointment', 'Jet_APB', 'Jet_Booking', 'Jet_Engine', 'Jet_Form_Builder', 'WooCommerce' ) as $class ) {
	$report['classes'][ $class ] = class_exists( $class );
}

// The plugins use namespaced / alternate class names; record what is actually
// declared so the integration can feature-detect correctly.
$report['declaredClasses'] = array();
foreach ( get_declared_classes() as $declared ) {
	if ( preg_match( '/Jet|Appointment|Booking|Form_Builder/i', $declared ) ) {
		$report['declaredClasses'][] = $declared;
	}
}
$report['declaredClasses'] = array_slice( $report['declaredClasses'], 0, 120 );

// Option NAMES only (values may carry credentials).
$report['jetOptionNames'] = array();
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed LIKE, no user input.
foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'jet%' ORDER BY option_name LIMIT 100" ) as $option_name ) {
	$report['jetOptionNames'][] = $option_name;
}

// Option PRESENCE only — values are not reproduced (some carry credentials).
$report['options'] = array();
foreach ( array( 'jet_apb_settings', 'jet_appointment_settings', 'jet_booking_settings', 'jet_form_builder_settings', 'jet_engine_settings', 'woocommerce_custom_orders_table_enabled' ) as $option ) {
	$value = get_option( $option, null );
	if ( null !== $value ) {
		$report['options'][ $option ] = is_scalar( $value ) ? $value : '[array]';
	}
}

// JetEngine CCT registry (version-sensitive; failure is reported, not fatal).
$report['ccts'] = array();
if ( class_exists( '\Jet_Engine\Modules\Custom_Content_Types\Module' ) ) {
	try {
		$module = \Jet_Engine\Modules\Custom_Content_Types\Module::instance();
		if ( isset( $module->manager ) && method_exists( $module->manager, 'get_content_types' ) ) {
			$report['ccts'] = array_keys( (array) $module->manager->get_content_types() );
		}
	} catch ( \Throwable $error ) {
		$report['cctsError'] = $error->getMessage();
	}
}

// JetFormBuilder forms (IDs + titles) — read-only.
$report['jfbForms'] = array();
if ( post_type_exists( 'jet-form-builder' ) ) {
	$forms = get_posts(
		array(
			'post_type'   => 'jet-form-builder',
			'post_status' => 'any',
			'numberposts' => 50,
			'fields'      => 'ids',
		)
	);
	foreach ( $forms as $form_id ) {
		$meta_keys = array_keys( (array) get_post_meta( $form_id ) );
		$actions   = array();
		$raw       = get_post_meta( $form_id, '_jf_actions', true );
		$decoded   = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $action ) {
				if ( is_array( $action ) && isset( $action['type'] ) ) {
					$actions[] = (string) $action['type'];
				}
			}
		}
		$report['jfbForms'][] = array(
			'id'        => (int) $form_id,
			'title'     => get_the_title( $form_id ),
			'state'     => get_post_status( $form_id ),
			'actions'   => array_values( array_unique( $actions ) ),
			'metaKeys'  => $meta_keys,
		);
	}
}

// JetBooking instances and the business post types the booking form points at.
$report['jetEngineBooking'] = array();
if ( post_type_exists( 'jet-engine-booking' ) ) {
	foreach ( get_posts( array( 'post_type' => 'jet-engine-booking', 'post_status' => 'any', 'numberposts' => 20 ) ) as $post ) {
		$report['jetEngineBooking'][] = array( 'id' => (int) $post->ID, 'title' => $post->post_title );
	}
}
$report['contentSamples'] = array();
foreach ( array( 'services', 'workshops', 'team' ) as $type ) {
	if ( ! post_type_exists( $type ) ) {
		continue;
	}
	$posts = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 5 ) );
	$sample = array( 'count' => count( $posts ), 'titles' => array(), 'metaKeys' => array() );
	foreach ( $posts as $post ) {
		$sample['titles'][] = $post->post_title;
	}
	if ( $posts ) {
		$sample['metaKeys'] = array_keys( (array) get_post_meta( $posts[0]->ID ) );
		$sample['timingMeta'] = array();
		foreach ( (array) get_post_meta( $posts[0]->ID ) as $meta_key => $meta_values ) {
			if ( preg_match( '/duration|price|slot|capacity|cost/i', $meta_key ) ) {
				$sample['timingMeta'][ $meta_key ] = is_scalar( $meta_values[0] ?? null ) ? $meta_values[0] : '[array]';
			}
		}
	}
	$report['contentSamples'][ $type ] = $sample;
}

echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
