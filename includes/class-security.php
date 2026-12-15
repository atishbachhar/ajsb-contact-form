<?php
/**
 * Security, sanitization, spam protection and CSV helpers.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Security {

	const CAPABILITY = 'manage_options';
	const MAX_FIELDS  = 200;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'upload_mimes', array( __CLASS__, 'allowed_upload_mimes' ) );
	}

	/**
	 * Capability used by all admin screens (filterable).
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'ajsb_contact_form_capability', self::CAPABILITY );
	}

	/**
	 * Check the current user can manage forms.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::capability() );
	}

	/**
	 * Verify capability + admin nonce, or die with 403.
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Nonce field name.
	 * @return void
	 */
	public static function verify_admin_request( $action, $field = '_wpnonce' ) {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage contact forms.', 'ajsb-contact-form' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action, $field );
	}

	/**
	 * Validate a form or entry id.
	 *
	 * @param mixed $id Id to check.
	 * @return int Positive id or zero.
	 */
	public static function is_valid_id( $id ) {
		$id = absint( $id );
		return $id > 0 ? $id : 0;
	}

	/**
	 * Sanitize a field name into a safe key.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	public static function sanitize_key_name( $name ) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^a-z0-9_\-]/', '', $name );
		return trim( $name, '-_' );
	}

	/**
	 * Sanitize a submitted value according to its field type.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public static function sanitize_field_value( $type, $value ) {
		if ( is_array( $value ) ) {
			return map_deep( wp_unslash( $value ), 'sanitize_text_field' );
		}

		$value = is_scalar( $value ) ? wp_unslash( $value ) : '';

		switch ( $type ) {
			case 'email':
				return sanitize_email( $value );
			case 'url':
				return esc_url_raw( $value );
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'number':
			case 'range':
				return is_numeric( $value ) ? $value + 0 : '';
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
			case 'color':
				return preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ? $value : '';
			case 'html':
				return wp_kses_post( $value );
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Sanitize all submitted fields.
	 *
	 * @param array $fields Field definitions.
	 * @param array $data   Raw submitted data.
	 * @return array
	 */
	public static function clean_fields( $fields, $data ) {
		$clean = array();

		foreach ( $fields as $field ) {
			$name = isset( $field['name'] ) ? self::sanitize_key_name( $field['name'] ) : '';
			if ( '' === $name || isset( $clean[ $name ] ) ) {
				continue;
			}

			$type      = isset( $field['type'] ) ? $field['type'] : 'text';
			$raw       = isset( $data[ $name ] ) ? $data[ $name ] : ( isset( $data[ $name . '[]' ] ) ? $data[ $name . '[]' ] : '' );
			$clean[ $name ] = self::sanitize_field_value( $type, $raw );
		}

		return apply_filters( 'ajsb_contact_form_clean_fields', $clean, $fields, $data );
	}

	/**
	 * Neutralize CSV injection and quote a cell per RFC 4180.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', $value ) );
		}
		$value = (string) $value;

		if ( preg_match( '/^[=+\-@\t\r]/', $value ) ) {
			$value = "'" . $value;
		}

		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * Build a complete CSV row.
	 *
	 * @param array $values Cell values.
	 * @return string
	 */
	public static function csv_row( $values ) {
		$cells = array();
		foreach ( (array) $values as $value ) {
			$cells[] = self::csv_cell( $value );
		}
		return implode( ',', $cells ) . "\r\n";
	}

	/**
	 * Upload base directory (protected with guard files).
	 *
	 * @return array
	 */
	public static function upload_dir() {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . AJSB_CF_UPLOAD_DIR;

		return array(
			'basedir' => $dir,
			'baseurl' => trailingslashit( $upload['baseurl'] ) . AJSB_CF_UPLOAD_DIR,
		);
	}

	/**
	 * Ensure the upload directory exists and is not directly browsable.
	 *
	 * @return string|false Path on success, false on failure.
	 */
	public static function ensure_upload_dir() {
		$paths = self::upload_dir();
		$dir   = $paths['basedir'];

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$guards = array(
			'.htaccess' => "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|pl|py|jsp|asp|sh|cgi)$\">\nRequire all denied\n</FilesMatch>\n",
			'index.php' => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><directoryBrowse enabled=\"false\" /></system.webServer></configuration>\n",
		);

		foreach ( $guards as $file => $contents ) {
			$path = trailingslashit( $dir ) . $file;
			if ( ! file_exists( $path ) ) {
				$fs = self::filesystem();
				if ( is_object( $fs ) ) {
					$fs->put_contents( $path, $contents );
				} else {
					file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- fallback when WP_Filesystem is unavailable.
				}
			}
		}

		return $dir;
	}

	/**
	 * Get WP_Filesystem instance, initializing it if needed.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! is_object( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	/**
	 * Restrict additional upload MIME types as configured globally.
	 *
	 * @param array $mimes MIME map.
	 * @return array
	 */
	public static function allowed_upload_mimes( $mimes ) {
		$extra = Ajsb_Contact_Form_Settings::get( 'extra_mimes', '' );
		if ( ! is_string( $extra ) || '' === trim( $extra ) ) {
			return $mimes;
		}

		$map = array(
			'json' => 'application/json',
			'csv'  => 'text/csv',
			'zip'  => 'application/zip',
			'pdf'  => 'application/pdf',
			'doc'  => 'application/msword',
			'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		);

		foreach ( explode( ',', $extra ) as $ext ) {
			$ext = trim( strtolower( ltrim( $ext, '.' ) ) );
			if ( isset( $map[ $ext ] ) ) {
				$new_mimes[ $ext ] = $map[ $ext ];
			}
		}

		return isset( $new_mimes ) ? array_merge( $mimes, $new_mimes ) : $mimes;
	}

	/**
	 * Best-effort visitor IP address.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$candidates = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip         = trim( reset( $candidates ) );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Honeypot check.
	 *
	 * @return bool True when clean.
	 */
	public static function honeypot_ok() {
		$value = isset( $_POST['ajsb_cf_hp'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ajsb_cf_hp'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- called after nonce verification in submission process().
		return '' === $value;
	}

	/**
	 * Time-trap check: humans need a moment to fill in a form.
	 *
	 * @return bool True when clean.
	 */
	public static function elapsed_time_ok() {
		$minimum = absint( Ajsb_Contact_Form_Settings::get( 'spam_min_seconds', 3 ) );
		if ( 0 === $minimum ) {
			return true;
		}

		$start = isset( $_POST['ajsb_cf_time'] ) ? absint( wp_unslash( $_POST['ajsb_cf_time'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- called after nonce verification in submission process().
		if ( 0 === $start ) {
			return false;
		}

		return ( time() - $start ) >= $minimum;
	}

	/**
	 * Per-IP, per-form rate limit.
	 *
	 * @param int $form_id Form id.
	 * @return bool True when the submission is allowed.
	 */
	public static function rate_limit_ok( $form_id ) {
		if ( ! ajsb_contact_form_bool( Ajsb_Contact_Form_Settings::get( 'rate_limit_enabled', 1 ) ) ) {
			return true;
		}

		$limit  = max( 1, absint( Ajsb_Contact_Form_Settings::get( 'rate_limit_count', 10 ) ) );
		$window = max( 60, absint( Ajsb_Contact_Form_Settings::get( 'rate_limit_window', HOUR_IN_SECONDS ) ) );
		$ip     = self::client_ip();
		$key    = 'ajsb_cf_rate_' . md5( $form_id . '|' . $ip . '|' . get_current_blog_id() );
		$count  = absint( get_transient( $key ) );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Optional Google reCAPTCHA (v2 checkbox or v3 score based).
	 *
	 * @return bool True when enabled and valid, or when disabled.
	 */
	public static function recaptcha_ok() {
		if ( ! ajsb_contact_form_bool( Ajsb_Contact_Form_Settings::get( 'recaptcha_enabled', 0 ) ) ) {
			return true;
		}

		$secret = Ajsb_Contact_Form_Settings::get( 'recaptcha_secret', '' );
		$token  = isset( $_POST['g-recaptcha-response'] ) ? sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- called after nonce verification in submission process().
		if ( '' === $secret || '' === $token ) {
			return false;
		}

		$response = wp_safe_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'timeout' => 8,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
					'remoteip' => self::client_ip(),
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['success'] ) ) {
			return false;
		}

		$type    = Ajsb_Contact_Form_Settings::get( 'recaptcha_type', 'v2' );
		$minimum = (float) Ajsb_Contact_Form_Settings::get( 'recaptcha_threshold', 0.5 );
		if ( 'v3' === $type && ( ! isset( $body['score'] ) || (float) $body['score'] < $minimum || ( isset( $body['action'] ) && 'ajsb_cf_submit' !== $body['action'] ) ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Combined spam gate with an extension filter.
	 *
	 * @param int $form_id Form id.
	 * @return true|string True when clean, error message otherwise.
	 */
	public static function spam_check( $form_id ) {
		if ( ! self::honeypot_ok() || ! self::elapsed_time_ok() || ! self::rate_limit_ok( $form_id ) || ! self::recaptcha_ok() ) {
			return __( 'Your submission could not be accepted. Please try again later.', 'ajsb-contact-form' );
		}

		/**
		 * Filter the spam check result. Return an error string to reject.
		 *
		 * @param true|string $result  True when clean, error message otherwise.
		 * @param int         $form_id Form id.
		 */
		return apply_filters( 'ajsb_contact_form_spam_check', true, $form_id );
	}
}
