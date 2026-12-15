<?php
/**
 * Uninstall cleanup for AJSB Contact Form.
 *
 * @package AJSB_Contact_Form
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'ajsb_contact_form_settings' );
delete_transient( 'ajsb_cf_prune_check' );

// Remove forms, entries and their meta via WP APIs.
$ajsb_cf_post_ids = get_posts(
	array(
		'post_type'      => array( 'ajsb_cf_form', 'ajsb_cf_entry' ),
		'post_status'    => 'any',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'no_found_rows'  => true,
	)
);

foreach ( $ajsb_cf_post_ids as $ajsb_cf_post_id ) {
	wp_delete_post( absint( $ajsb_cf_post_id ), true );
}

// Clean up rate-limit transients via the options API.
$ajsb_cf_rate_transients = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup; caching is irrelevant.
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ajsb_cf_rate_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ajsb_cf_rate_' ) . '%'
	)
);

foreach ( $ajsb_cf_rate_transients as $ajsb_cf_option_name ) {
	delete_option( $ajsb_cf_option_name );
}

// Remove protected uploads only if empty; user files are left in place by design.
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}

if ( WP_Filesystem() ) {
	global $wp_filesystem;
	$ajsb_cf_upload_dir = wp_upload_dir();
	$ajsb_cf_folder     = trailingslashit( $ajsb_cf_upload_dir['basedir'] ) . 'ajsb-contact-form';
	if ( $wp_filesystem->is_dir( $ajsb_cf_folder ) ) {
		$ajsb_cf_entries = $wp_filesystem->dirlist( $ajsb_cf_folder );
		$ajsb_cf_files   = array_diff( is_array( $ajsb_cf_entries ) ? array_keys( $ajsb_cf_entries ) : array(), array( '.htaccess', 'index.php', 'web.config' ) );
		if ( empty( $ajsb_cf_files ) ) {
			$wp_filesystem->rmdir( $ajsb_cf_folder );
		}
	}
}

wp_cache_flush();
