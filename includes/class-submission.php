<?php
/**
 * Form submission processing: nonce/spam checks, validation, uploads,
 * entry storage, notifications and webhooks.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Submission {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_ajsb_contact_form_submit', array( __CLASS__, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_ajsb_contact_form_submit', array( __CLASS__, 'ajax_submit' ) );
		add_action( 'admin_post_ajsb_contact_form_submit', array( __CLASS__, 'admin_post_submit' ) );
		add_action( 'admin_post_nopriv_ajsb_contact_form_submit', array( __CLASS__, 'admin_post_submit' ) );
	}

	/**
	 * AJAX entry point.
	 *
	 * @return void
	 */
	public static function ajax_submit() {
		$form_id   = isset( $_POST['ajsb_cf_form_id'] ) ? absint( wp_unslash( $_POST['ajsb_cf_form_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
		$instance  = isset( $_POST['ajsb_cf_instance'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsb_cf_instance'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- display only.
		$result    = self::process( $form_id );
		$result['instance'] = $instance;

		wp_send_json( $result );
	}

	/**
	 * No-JS fallback entry point.
	 *
	 * @return void
	 */
	public static function admin_post_submit() {
		$form_id = isset( $_POST['ajsb_cf_form_id'] ) ? absint( wp_unslash( $_POST['ajsb_cf_form_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
		$result  = self::process( $form_id );

		if ( ! empty( $result['success'] ) && ! empty( $result['redirect'] ) ) {
			wp_safe_redirect( $result['redirect'] );
			exit;
		}

		$back = wp_get_referer();
		$back = $back ? $back : home_url( '/' );
		wp_safe_redirect( add_query_arg( array( 'ajsb_cf_status' => $result['success'] ? 'sent' : 'error', 'ajsb_cf_form' => $form_id ), $back ) );
		exit;
	}

	/**
	 * Process a submission end to end.
	 *
	 * @param int $form_id Form id.
	 * @return array Response array.
	 */
	public static function process( $form_id ) {
		$form = Ajsb_Contact_Form_Forms::get( $form_id );
		if ( ! $form ) {
			return self::response( false, __( 'This form no longer exists.', 'ajsb-contact-form' ), array( 'form_missing' => true ) );
		}

		$nonce = isset( $_POST['ajsb_cf_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ajsb_cf_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified here.
		if ( ! wp_verify_nonce( $nonce, 'ajsb_cf_submit_' . $form_id ) ) {
			return self::response( false, __( 'Your session expired. Please reload the page and try again.', 'ajsb-contact-form' ), array( 'nonce_failed' => true ), 403 );
		}

		$spam = Ajsb_Contact_Form_Security::spam_check( $form_id );
		if ( true !== $spam ) {
			return self::response( false, $spam, array( 'spam' => true ), 403 );
		}

		$fields = Ajsb_Contact_Form_Fields::fields( $form );
		$data   = isset( $_POST['ajsb_cf'] ) && is_array( $_POST['ajsb_cf'] ) ? wp_unslash( $_POST['ajsb_cf'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified above; sanitized by clean_fields().
		$clean  = Ajsb_Contact_Form_Security::clean_fields( $fields, $data );

		$upload_result = self::handle_uploads( $fields, $form );

		// File values live in $_FILES, so expose their names to field validation.
		$validation_data = $clean;
		foreach ( $upload_result['files'] as $field_name => $files ) {
			$validation_data[ $field_name ] = wp_list_pluck( $files, 'name' );
		}

		$errors = Ajsb_Contact_Form_Fields::validate( $fields, $validation_data, ajsb_contact_form_get( $form, 'messages', array() ) );

		foreach ( $upload_result['errors'] as $field => $message ) {
			$errors[ $field ] = $message;
		}

		if ( ! empty( $errors ) ) {
			self::webhooks( $form, array( 'fields' => $clean ), 'validation_failed' );
			do_action( 'ajsb_contact_form_validation_failed', $form, $errors );

			return self::response( false, __( 'Please check the highlighted fields.', 'ajsb-contact-form' ), array( 'errors' => $errors ), 400 );
		}

		$submission = array(
			'id'      => 0,
			'form_id' => $form_id,
			'fields'  => $clean,
			'files'   => $upload_result['files'],
			'meta'    => array(
				'ip'         => Ajsb_Contact_Form_Security::client_ip(),
				'referrer'   => isset( $_POST['_wp_http_referer'] ) ? esc_url_raw( wp_unslash( $_POST['_wp_http_referer'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- display only.
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
				'date'       => current_time( 'mysql' ),
			),
		);

		/**
		 * Filter submission data before it is saved and emailed.
		 *
		 * @param array $submission Submission data.
		 * @param array $form       Form configuration.
		 */
		$submission = apply_filters( 'ajsb_contact_form_submission_data', $submission, $form );

		if ( ajsb_contact_form_bool( ajsb_contact_form_get( $form, array( 'settings', 'store_entries' ), 1 ) ) && ajsb_contact_form_bool( Ajsb_Contact_Form_Settings::get( 'store_entries', 1 ) ) ) {
			$submission['id'] = Ajsb_Contact_Form_Entries::save( $form, $submission );
		}

		Ajsb_Contact_Form_Mail::send( $form, $submission );
		self::webhooks( $form, $submission, 'success' );

		/**
		 * Fires after a valid submission is processed.
		 *
		 * @param array $submission Submission data.
		 * @param array $form       Form configuration.
		 */
		do_action( 'ajsb_contact_form_submitted', $submission, $form );

		$message  = ajsb_contact_form_get( $form, array( 'settings', 'success_message' ), '' );
		$message  = '' !== $message ? $message : Ajsb_Contact_Form_Settings::get( 'success_message', __( 'Thank you! Your message has been sent.', 'ajsb-contact-form' ) );
		$redirect = '';
		if ( ajsb_contact_form_bool( ajsb_contact_form_get( $form, array( 'settings', 'redirect_enabled' ), 0 ) ) ) {
			$redirect = esc_url_raw( ajsb_contact_form_get( $form, array( 'settings', 'redirect_url' ), '' ) );
		}

		return self::response( true, $message, array( 'redirect' => $redirect, 'entry_id' => $submission['id'] ) );
	}

	/**
	 * Handle uploaded files for file fields.
	 *
	 * @param array $fields Field definitions.
	 * @param array $form   Form configuration.
	 * @return array { files: array, errors: array }
	 */
	private static function handle_uploads( $fields, $form ) {
		$result = array(
			'files'  => array(),
			'errors' => array(),
		);

		// Nonce verified in process() before this method is called.
		if ( ! isset( $_FILES['ajsb_cf_files'] ) || ! is_array( $_FILES['ajsb_cf_files'] ) || ! isset( $_FILES['ajsb_cf_files']['name'] ) || ! is_array( $_FILES['ajsb_cf_files']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in process().
			return $result;
		}

		$uploads = $_FILES['ajsb_cf_files']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- PHP-supplied file metadata; names and types sanitized below, tmp_name validated by wp_handle_upload(); nonce verified in process().

		foreach ( $fields as $name => $field ) {
			if ( 'file' !== $field['type'] || ! isset( $uploads['name'][ $name ] ) ) {
				continue;
			}

			$limit   = max( 1, absint( ajsb_contact_form_get( $field['attrs'], 'limit', 1 ) ) );
			$maxsize = absint( ajsb_contact_form_get( $field['attrs'], 'size', Ajsb_Contact_Form_Settings::get( 'max_upload_size', 5 ) * MB_IN_BYTES ) );
			$types   = strtolower( (string) ajsb_contact_form_get( $field['attrs'], 'filetypes', Ajsb_Contact_Form_Settings::get( 'allowed_file_types', '' ) ) );
			$types   = array_filter( array_map( 'trim', preg_split( '/[|,]/', $types, -1, PREG_SPLIT_NO_EMPTY ) ) );
			$files   = array();

			for ( $i = 0; $i < count( $uploads['name'][ $name ] ); $i++ ) {
				$file_name = isset( $uploads['name'][ $name ][ $i ] ) ? $uploads['name'][ $name ][ $i ] : '';
				if ( '' === $file_name || UPLOAD_ERR_NO_FILE === absint( $uploads['error'][ $name ][ $i ] ) ) {
					continue;
				}

				if ( count( $files ) >= $limit ) {
					$result['errors'][ $name ] = sprintf( /* translators: %s: maximum number of files. */ __( 'You may upload at most %s file(s).', 'ajsb-contact-form' ), $limit );
					break;
				}

				if ( absint( $uploads['error'][ $name ][ $i ] ) !== UPLOAD_ERR_OK || absint( $uploads['size'][ $name ][ $i ] ) > $maxsize ) {
					$result['errors'][ $name ] = __( 'This file could not be uploaded. Please check its size.', 'ajsb-contact-form' );
					continue;
				}

				$extension = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );
				if ( ! empty( $types ) && ! in_array( $extension, $types, true ) ) {
					$result['errors'][ $name ] = ajsb_contact_form_get( $form, array( 'messages', 'file_type' ), __( 'This file type is not allowed.', 'ajsb-contact-form' ) );
					continue;
				}

				$allowed_mimes = get_allowed_mime_types();
				$mimes         = array();
				foreach ( $allowed_mimes as $extensions => $mime ) {
					foreach ( explode( '|', $extensions ) as $extension ) {
						if ( in_array( $extension, $types, true ) ) {
							$mimes[ $extension ] = $mime;
						}
					}
				}
				foreach ( $types as $type ) {
					if ( ! isset( $mimes[ $type ] ) ) {
						$mimes[ $type ] = 'application/octet-stream';
					}
				}

				$file = array(
					'name'     => sanitize_file_name( $file_name ),
					'type'     => isset( $uploads['type'][ $name ][ $i ] ) ? sanitize_mime_type( $uploads['type'][ $name ][ $i ] ) : '',
					'tmp_name' => $uploads['tmp_name'][ $name ][ $i ],
					'error'    => absint( $uploads['error'][ $name ][ $i ] ),
					'size'     => absint( $uploads['size'][ $name ][ $i ] ),
				);

				Ajsb_Contact_Form_Security::ensure_upload_dir();

				$custom_dir = static function ( $dirs ) {
					$dirs['subdir'] = '/' . AJSB_CF_UPLOAD_DIR;
					$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
					$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
					return $dirs;
				};

				add_filter( 'upload_dir', $custom_dir );
				$moved = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => $mimes, 'action' => 'ajsb_cf_upload' ) );
				remove_filter( 'upload_dir', $custom_dir );

				if ( isset( $moved['error'] ) ) {
					$result['errors'][ $name ] = $moved['error'];
					continue;
				}

				$files[] = array(
					'name' => $file['name'],
					'type' => $moved['type'] ?? $file['type'],
					'file' => $moved['file'],
					'url'  => $moved['url'],
					'size' => $file['size'],
				);
			}

			if ( ! empty( $files ) ) {
				$result['files'][ $name ] = $files;
			} elseif ( ! empty( $field['required'] ) && empty( $result['errors'][ $name ] ) ) {
				$result['errors'][ $name ] = __( 'Please upload a file.', 'ajsb-contact-form' );
			}
		}

		return $result;
	}

	/**
	 * Send submission data to configured webhooks.
	 *
	 * @param array  $form       Form configuration.
	 * @param array  $submission Submission data.
	 * @param string $event      Event name.
	 * @return void
	 */
	private static function webhooks( $form, $submission, $event ) {
		$hooks = ajsb_contact_form_get( $form, 'webhooks', array() );
		$global = Ajsb_Contact_Form_Settings::get( 'webhook_url', '' );

		if ( '' !== $global ) {
			$hooks[] = array(
				'url'    => $global,
				'secret' => Ajsb_Contact_Form_Settings::get( 'webhook_secret', '' ),
				'event'  => 'success',
			);
		}

		$payload = wp_json_encode(
			array(
				'event'      => $event,
				'form_id'    => absint( ajsb_contact_form_get( $form, 'id', 0 ) ),
				'form_title' => ajsb_contact_form_get( $form, 'title', '' ),
				'submission' => $submission,
				'time'       => time(),
			)
		);

		foreach ( $hooks as $hook ) {
			if ( ! is_array( $hook ) || empty( $hook['url'] ) || ajsb_contact_form_get( $hook, 'event', 'success' ) !== $event ) {
				continue;
			}

			$secret = ajsb_contact_form_get( $hook, 'secret', '' );
			$headers = array( 'Content-Type' => 'application/json' );
			if ( '' !== $secret ) {
				$headers['X-AJSB-CF-Signature'] = hash_hmac( 'sha256', $payload, $secret );
			}

			wp_safe_remote_post(
				esc_url_raw( $hook['url'] ),
				array(
					'timeout' => 5,
					'body'    => $payload,
					'headers' => $headers,
					'blocking'=> false,
				)
			);
		}
	}

	/**
	 * Build a normalized response array.
	 *
	 * @param bool   $success Success flag.
	 * @param string $message Message for the user.
	 * @param array  $extra   Extra data.
	 * @param int    $status  HTTP status code (AJAX only).
	 * @return array
	 */
	private static function response( $success, $message, $extra = array(), $status = 200 ) {
		$response = array_merge(
			array(
				'success' => $success,
				'message' => $message,
				'status'  => $status,
			),
			$extra
		);

		/**
		 * Filter the submission response.
		 *
		 * @param array $response Response data.
		 * @param bool  $success  Success flag.
		 */
		return apply_filters( 'ajsb_contact_form_submit_response', $response, $success );
	}
}
