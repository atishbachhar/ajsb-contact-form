<?php
/**
 * REST API endpoints.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_REST {

	const ROUTE_NAMESPACE = 'ajsb-contact-form/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/forms/(?P<id>\d+)/submit',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'submit' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_form' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/forms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_forms' ),
					'permission_callback' => array( 'Ajsb_Contact_Form_Security', 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Public, read-only form details.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_form( $request ) {
		$form = Ajsb_Contact_Form_Forms::get( $request->get_param( 'id' ) );
		if ( ! $form ) {
			return new WP_Error( 'ajsb_cf_not_found', __( 'Form not found.', 'ajsb-contact-form' ), array( 'status' => 404 ) );
		}

		$fields = Ajsb_Contact_Form_Fields::fields( $form );
		$public = array();
		foreach ( $fields as $name => $field ) {
			$public[ $name ] = array(
				'name'     => $name,
				'type'     => $field['type'],
				'required' => ! empty( $field['required'] ),
				'label'    => $field['label'],
			);
		}

		return rest_ensure_response(
			array(
				'id'     => $form['id'],
				'title'  => $form['title'],
				'fields' => $public,
				'steps'  => ajsb_contact_form_get( $form, 'steps', array() ),
			)
		);
	}

	/**
	 * List forms (administrators only).
	 *
	 * @return WP_REST_Response
	 */
	public static function list_forms() {
		return rest_ensure_response( Ajsb_Contact_Form_Forms::all() );
	}

	/**
	 * Submit a form through REST.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function submit( $request ) {
		$params = $request->get_params();
		$_POST  = array_merge( is_array( $_POST ) ? wp_unslash( $_POST ) : array(), $params ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by the submission handler.

		$result = Ajsb_Contact_Form_Submission::process( absint( $request->get_param( 'id' ) ) );

		return rest_ensure_response( $result );
	}
}
