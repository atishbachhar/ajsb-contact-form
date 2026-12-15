<?php
/**
 * WordPress privacy exporter/eraser integration.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Privacy {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['ajsb-contact-form'] = array(
			'exporter_friendly_name' => __( 'AJSB Contact Form submissions', 'ajsb-contact-form' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['ajsb-contact-form'] = array(
			'eraser_friendly_name' => __( 'AJSB Contact Form submissions', 'ajsb-contact-form' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export entries matching an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page index.
	 * @return array
	 */
	public static function export( $email_address, $page = 1 ) {
		$items   = array();
		$entries = Ajsb_Contact_Form_Entries::all( array( 'posts_per_page' => -1 ) );

		foreach ( $entries['items'] as $entry ) {
			foreach ( $entry['fields'] as $value ) {
				$values = is_array( $value ) ? $value : array( $value );
				foreach ( $values as $single ) {
					if ( is_string( $single ) && is_email( $single ) && strtolower( $single ) === strtolower( $email_address ) ) {
						$items[] = array(
							'group_id'    => 'ajsb-contact-form',
							'group_label' => __( 'Contact form submissions', 'ajsb-contact-form' ),
							'item_id'     => 'entry-' . $entry['id'],
							'data'        => array(
								array(
									'name'  => __( 'Submission', 'ajsb-contact-form' ),
									'value' => wp_json_encode( $entry['fields'] ),
								),
								array(
									'name'  => __( 'Date', 'ajsb-contact-form' ),
									'value' => $entry['date'],
								),
							),
						);
						break 2;
					}
				}
			}
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase entries matching an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page index.
	 * @return array
	 */
	public static function erase( $email_address, $page = 1 ) {
		$removed = 0;
		$entries = Ajsb_Contact_Form_Entries::all( array( 'posts_per_page' => -1 ) );

		foreach ( $entries['items'] as $entry ) {
			foreach ( $entry['fields'] as $value ) {
				$values = is_array( $value ) ? $value : array( $value );
				foreach ( $values as $single ) {
					if ( is_string( $single ) && is_email( $single ) && strtolower( $single ) === strtolower( $email_address ) ) {
						Ajsb_Contact_Form_Entries::delete( $entry['id'] );
						$removed++;
						break 2;
					}
				}
			}
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Add suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'AJSB Contact Form', 'ajsb-contact-form' ),
			__( 'When you submit one of our contact forms, we store the information you provide (such as your name, email address and message) so that we can respond to your enquiry. Submissions are kept for a limited period and may be exported or removed on request.', 'ajsb-contact-form' )
		);
	}
}
