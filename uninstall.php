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
$post_ids = get_posts(
	array(
		'post_type'      => array( 'ajsb_cf_form', 'ajsb_cf_entry' ),
		'post_status'    => 'any',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'no_found_rows'  => true,
	)
);

foreach ( $post_ids as $post_id ) {
	wp_delete_post( absint( $post_id ), true );
}

// Clean up rate-limit transients via the options API.
$rate_transients = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup; caching is irrelevant.
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ajsb_cf_rate_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ajsb_cf_rate_' ) . '%'
	)
);

foreach ( $rate_transients as $option_name ) {
	delete_option( $option_name );
}

// Remove protected uploads only if empty; user files are left in place by design.
if ( ! function_exists( 'WP_Filesystem' ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
}

if ( WP_Filesystem() ) {
	global $wp_filesystem;
	$upload_dir = wp_upload_dir();
	$folder     = trailingslashit( $upload_dir['basedir'] ) . 'ajsb-contact-form';
	if ( $wp_filesystem->is_dir( $folder ) ) {
		$entries = $wp_filesystem->dirlist( $folder );
		$files   = array_diff( is_array( $entries ) ? array_keys( $entries ) : array(), array( '.htaccess', 'index.php', 'web.config' ) );
		if ( empty( $files ) ) {
			$wp_filesystem->rmdir( $folder );
		}
	}
}

wp_cache_flush();
