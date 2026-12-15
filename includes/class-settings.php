<?php
/**
 * Global plugin settings.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Settings {

	const PAGE = 'ajsb-contact-form-settings';
	const GROUP = 'ajsb_contact_form_group';

	/**
	 * Register Settings API hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Default global settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'sender_name'        => get_bloginfo( 'name' ),
			'sender_email'       => get_option( 'admin_email' ),
			'mail_html'          => 1,
			'mail_templates'     => self::default_templates(),
			'store_entries'      => 1,
			'retention_days'     => 180,
			'max_upload_size'    => 5,
			'allowed_file_types' => 'jpg,jpeg,png,gif,webp,pdf,doc,docx,txt,csv,zip',
			'extra_mimes'        => '',
			'spam_min_seconds'   => 3,
			'rate_limit_enabled' => 1,
			'rate_limit_count'   => 10,
			'rate_limit_window'  => HOUR_IN_SECONDS,
			'recaptcha_enabled'  => 0,
			'recaptcha_type'     => 'v2',
			'recaptcha_site_key' => '',
			'recaptcha_secret'   => '',
			'recaptcha_threshold'=> 0.5,
			'webhook_url'        => '',
			'webhook_secret'     => '',
			'disable_css'        => 0,
			'disable_js'         => 0,
			'success_message'    => __( 'Thank you! Your message has been sent successfully.', 'ajsb-contact-form' ),
			'error_message'      => __( 'Sorry, your message could not be sent. Please try again.', 'ajsb-contact-form' ),
		);
	}

	/**
	 * Built-in email templates.
	 *
	 * @return array
	 */
	public static function default_templates() {
		return array(
			'default' => array(
				'name'    => __( 'Default notification', 'ajsb-contact-form' ),
				'subject' => __( 'New message from [your-name]', 'ajsb-contact-form' ),
				'body'    => __( "New submission from [your-name] ([your-email]) on [site-name].\n\n[all-fields]\n\nSubmitted: [submission-date]\nIP: [ip-address]", 'ajsb-contact-form' ),
			),
			'simple'  => array(
				'name'    => __( 'Simple notification', 'ajsb-contact-form' ),
				'subject' => __( '[site-name]: new form submission', 'ajsb-contact-form' ),
				'body'    => __( "[all-fields]", 'ajsb-contact-form' ),
			),
		);
	}

	/**
	 * Read settings, merged with defaults.
	 *
	 * @param string|null $key     Optional setting key.
	 * @param mixed       $default Optional fallback when the key is missing.
	 * @return mixed
	 */
	public static function get( $key = null, $default = null ) {
		$defaults = self::defaults();
		$stored   = get_option( AJSB_CF_OPTION, array() );
		$settings = wp_parse_args( is_array( $stored ) ? $stored : array(), $defaults );

		// Keep mail templates available even if an old saved value lacks them.
		if ( empty( $settings['mail_templates'] ) || ! is_array( $settings['mail_templates'] ) ) {
			$settings['mail_templates'] = $defaults['mail_templates'];
		}

		if ( null === $key ) {
			return apply_filters( 'ajsb_contact_form_settings', $settings );
		}

		if ( array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return null === $default ? '' : $default;
	}

	/**
	 * Register settings, section and fields.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			AJSB_CF_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'ajsb_cf_section_mail',
			__( 'Mail & templates', 'ajsb-contact-form' ),
			static function () {
				echo '<p class="description">' . esc_html__( 'Default sender details and reusable email templates for your forms.', 'ajsb-contact-form' ) . '</p>';
			},
			self::PAGE
		);

		$mail_fields = array(
			'sender_name'  => __( 'Default sender name', 'ajsb-contact-form' ),
			'sender_email' => __( 'Default sender email', 'ajsb-contact-form' ),
			'mail_html'    => __( 'Send HTML email by default', 'ajsb-contact-form' ),
			'mail_templates' => __( 'Email templates', 'ajsb-contact-form' ),
		);
		foreach ( $mail_fields as $key => $label ) {
			add_settings_field( $key, $label, array( __CLASS__, 'render_field' ), self::PAGE, 'ajsb_cf_section_mail', array( 'key' => $key ) );
		}

		add_settings_section(
			'ajsb_cf_section_entries',
			__( 'Submissions & uploads', 'ajsb-contact-form' ),
			static function () {
				echo '<p class="description">' . esc_html__( 'Control how submissions and uploaded files are stored.', 'ajsb-contact-form' ) . '</p>';
			},
			self::PAGE
		);

		$entry_fields = array(
			'store_entries'      => __( 'Store submissions in the database', 'ajsb-contact-form' ),
			'retention_days'     => __( 'Keep submissions for (days)', 'ajsb-contact-form' ),
			'max_upload_size'    => __( 'Maximum upload size (MB)', 'ajsb-contact-form' ),
			'allowed_file_types' => __( 'Allowed file extensions', 'ajsb-contact-form' ),
			'extra_mimes'        => __( 'Extra MIME types', 'ajsb-contact-form' ),
		);
		foreach ( $entry_fields as $key => $label ) {
			add_settings_field( $key, $label, array( __CLASS__, 'render_field' ), self::PAGE, 'ajsb_cf_section_entries', array( 'key' => $key ) );
		}

		add_settings_section(
			'ajsb_cf_section_spam',
			__( 'Spam protection', 'ajsb-contact-form' ),
			static function () {
				echo '<p class="description">' . esc_html__( 'Honeypot, time trap and rate limiting are always active as a baseline.', 'ajsb-contact-form' ) . '</p>';
			},
			self::PAGE
		);

		$spam_fields = array(
			'spam_min_seconds'   => __( 'Minimum seconds before submit', 'ajsb-contact-form' ),
			'rate_limit_enabled' => __( 'Enable rate limiting', 'ajsb-contact-form' ),
			'rate_limit_count'   => __( 'Max submissions per window', 'ajsb-contact-form' ),
			'rate_limit_window'  => __( 'Rate limit window (seconds)', 'ajsb-contact-form' ),
			'recaptcha_enabled'  => __( 'Enable Google reCAPTCHA', 'ajsb-contact-form' ),
			'recaptcha_type'     => __( 'reCAPTCHA version', 'ajsb-contact-form' ),
			'recaptcha_site_key' => __( 'reCAPTCHA site key', 'ajsb-contact-form' ),
			'recaptcha_secret'   => __( 'reCAPTCHA secret key', 'ajsb-contact-form' ),
			'recaptcha_threshold'=> __( 'reCAPTCHA v3 minimum score', 'ajsb-contact-form' ),
		);
		foreach ( $spam_fields as $key => $label ) {
			add_settings_field( $key, $label, array( __CLASS__, 'render_field' ), self::PAGE, 'ajsb_cf_section_spam', array( 'key' => $key ) );
		}

		add_settings_section(
			'ajsb_cf_section_advanced',
			__( 'Advanced', 'ajsb-contact-form' ),
			static function () {
				echo '<p class="description">' . esc_html__( 'Integrations, assets and front-end messages.', 'ajsb-contact-form' ) . '</p>';
			},
			self::PAGE
		);

		$advanced_fields = array(
			'webhook_url'     => __( 'Default webhook URL', 'ajsb-contact-form' ),
			'webhook_secret'  => __( 'Webhook signing secret', 'ajsb-contact-form' ),
			'success_message' => __( 'Success message', 'ajsb-contact-form' ),
			'error_message'   => __( 'Generic error message', 'ajsb-contact-form' ),
			'disable_css'     => __( 'Disable plugin front-end CSS', 'ajsb-contact-form' ),
			'disable_js'      => __( 'Disable plugin front-end JS', 'ajsb-contact-form' ),
		);
		foreach ( $advanced_fields as $key => $label ) {
			add_settings_field( $key, $label, array( __CLASS__, 'render_field' ), self::PAGE, 'ajsb_cf_section_advanced', array( 'key' => $key ) );
		}
	}

	/**
	 * Render one settings field.
	 *
	 * @param array $args Field args with a 'key'.
	 * @return void
	 */
	public static function render_field( $args ) {
		$key      = isset( $args['key'] ) ? $args['key'] : '';
		$settings = self::get();
		$value    = isset( $settings[ $key ] ) ? $settings[ $key ] : '';
		$name     = AJSB_CF_OPTION . '[' . $key . ']';

		if ( 'mail_templates' === $key ) {
			echo '<textarea class="large-text code" rows="8" name="' . esc_attr( $name ) . '">' . esc_textarea( wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</textarea>';
			echo '<p class="description">' . esc_html__( 'JSON object: template key => { name, subject, body }. Use [field-name] and [all-fields] placeholders.', 'ajsb-contact-form' ) . '</p>';
			return;
		}

		if ( in_array( $key, array( 'mail_html', 'store_entries', 'rate_limit_enabled', 'recaptcha_enabled', 'disable_css', 'disable_js' ), true ) ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( ajsb_contact_form_bool( $value ), true, false ) . ' /> ' . esc_html__( 'Enabled', 'ajsb-contact-form' ) . '</label>';
			return;
		}

		if ( in_array( $key, array( 'retention_days', 'max_upload_size', 'spam_min_seconds', 'rate_limit_count', 'rate_limit_window' ), true ) ) {
			echo '<input type="number" class="small-text" min="0" name="' . esc_attr( $name ) . '" value="' . esc_attr( absint( $value ) ) . '" />';
			return;
		}

		if ( 'recaptcha_type' === $key ) {
			echo '<select name="' . esc_attr( $name ) . '">';
			echo '<option value="v2" ' . selected( 'v2' === $value, true, false ) . '>reCAPTCHA v2 (checkbox)</option>';
			echo '<option value="v3" ' . selected( 'v3' === $value, true, false ) . '>reCAPTCHA v3 (score)</option>';
			echo '</select>';
			return;
		}

		if ( 'recaptcha_threshold' === $key ) {
			echo '<input type="number" step="0.1" min="0" max="1" class="small-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (float) $value ) . '" />';
			return;
		}

		if ( 'success_message' === $key || 'error_message' === $key ) {
			echo '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
			return;
		}

		echo '<input type="text" class="regular-text' . ( in_array( $key, array( 'recaptcha_secret', 'webhook_secret' ), true ) ? ' password-field' : '' ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
	}

	/**
	 * Sanitize and whitelist settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$clean    = array();

		$boolean_keys = array( 'mail_html', 'store_entries', 'rate_limit_enabled', 'recaptcha_enabled', 'disable_css', 'disable_js' );

		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$clean[ $key ] = in_array( $key, $boolean_keys, true ) ? 0 : $default;
				continue;
			}

			$value = $input[ $key ];

			if ( in_array( $key, $boolean_keys, true ) ) {
				$clean[ $key ] = ajsb_contact_form_bool( $value ) ? 1 : 0;
			} elseif ( is_int( $default ) ) {
				$clean[ $key ] = absint( $value );
			} elseif ( is_float( $default ) ) {
				$clean[ $key ] = max( 0, min( 1, (float) $value ) );
			} elseif ( 'mail_templates' === $key ) {
				$clean[ $key ] = self::sanitize_templates( $value );
			} elseif ( 'recaptcha_type' === $key ) {
				$clean[ $key ] = 'v3' === $value ? 'v3' : 'v2';
			} elseif ( 'sender_email' === $key ) {
				$clean[ $key ] = sanitize_email( $value );
			} elseif ( 'webhook_url' === $key ) {
				$clean[ $key ] = esc_url_raw( $value );
			} elseif ( in_array( $key, array( 'success_message', 'error_message' ), true ) ) {
				$clean[ $key ] = sanitize_text_field( $value );
			} else {
				$clean[ $key ] = sanitize_text_field( $value );
			}
		}

		$clean['max_upload_size']  = max( 1, min( 100, absint( $clean['max_upload_size'] ) ) );
		$clean['rate_limit_count'] = max( 1, min( 1000, absint( $clean['rate_limit_count'] ) ) );
		$clean['rate_limit_window'] = max( 60, min( DAY_IN_SECONDS, absint( $clean['rate_limit_window'] ) ) );

		return $clean;
	}

	/**
	 * Sanitize the JSON email templates field.
	 *
	 * @param mixed $value Raw JSON or array.
	 * @return array
	 */
	private static function sanitize_templates( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $value ) || empty( $value ) ) {
			return self::default_templates();
		}

		$clean = array();
		foreach ( $value as $key => $template ) {
			$key = sanitize_key( $key );
			if ( '' === $key || ! is_array( $template ) ) {
				continue;
			}
			$clean[ $key ] = array(
				'name'    => isset( $template['name'] ) ? sanitize_text_field( $template['name'] ) : $key,
				'subject' => isset( $template['subject'] ) ? sanitize_text_field( $template['subject'] ) : '',
				'body'    => isset( $template['body'] ) ? wp_kses_post( $template['body'] ) : '',
			);
		}

		return empty( $clean ) ? self::default_templates() : $clean;
	}

	/**
	 * Retrieve all available email templates.
	 *
	 * @return array
	 */
	public static function templates() {
		$templates = self::get( 'mail_templates', array() );
		return is_array( $templates ) && $templates ? $templates : self::default_templates();
	}
}
