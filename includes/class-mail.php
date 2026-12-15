<?php
/**
 * Notification email building and sending.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Mail {

	/**
	 * Send the notification email for a submission.
	 *
	 * @param array $form       Form configuration.
	 * @param array $submission Submission data.
	 * @return bool
	 */
	public static function send( $form, $submission ) {
		$mail       = ajsb_contact_form_get( $form, 'mail', array() );
		$templates  = Ajsb_Contact_Form_Settings::templates();
		$template   = ajsb_contact_form_get( $mail, 'template', 'default' );
		$template   = isset( $templates[ $template ] ) ? $templates[ $template ] : array();
		$tags       = self::tags( $form, $submission );
		$is_html    = ajsb_contact_form_bool( ajsb_contact_form_get( $mail, 'html', Ajsb_Contact_Form_Settings::get( 'mail_html', 1 ) ) );

		$subject = ajsb_contact_form_get( $mail, 'subject', '' );
		if ( '' === $subject ) {
			$subject = ajsb_contact_form_get( $template, 'subject', sprintf( /* translators: %s: form title. */ __( 'New submission: %s', 'ajsb-contact-form' ), ajsb_contact_form_get( $form, 'title', '' ) ) );
		}

		$body = ajsb_contact_form_get( $mail, 'body', '' );
		if ( '' === $body ) {
			$body = ajsb_contact_form_get( $template, 'body', '[all-fields]' );
		}

		$subject = self::replace_tags( $subject, $tags );
		$body    = self::replace_tags( $body, $tags );

		if ( $is_html ) {
			$body = '<div class="ajsb-cf-email">' . wpautop( make_clickable( esc_html( $body ) ) ) . '</div>';
		}

		$to = self::clean_addresses( ajsb_contact_form_get( $mail, 'to', '' ) );
		if ( empty( $to ) ) {
			$to = self::clean_addresses( Ajsb_Contact_Form_Settings::get( 'sender_email', get_option( 'admin_email' ) ) );
		}

		$from_email = self::first_address( ajsb_contact_form_get( $mail, 'from', '' ) );
		if ( '' === $from_email ) {
			$from_email = self::first_address( Ajsb_Contact_Form_Settings::get( 'sender_email', get_option( 'admin_email' ) ) );
		}
		$from_name = ajsb_contact_form_get( $mail, 'from_name', Ajsb_Contact_Form_Settings::get( 'sender_name', get_bloginfo( 'name' ) ) );

		$headers = array(
			'Content-Type: ' . ( $is_html ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8' ),
			'From: ' . self::format_address( $from_name, $from_email ),
		);

		$reply_to = self::first_address( ajsb_contact_form_get( $mail, 'reply_to', '' ) );
		if ( '' === $reply_to && ! empty( $submission['fields']['your-email'] ) && is_email( $submission['fields']['your-email'] ) ) {
			$reply_to = sanitize_email( $submission['fields']['your-email'] );
		}
		if ( '' !== $reply_to ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		foreach ( array( 'cc' => 'Cc', 'bcc' => 'Bcc' ) as $key => $header ) {
			$addresses = self::clean_addresses( ajsb_contact_form_get( $mail, $key, '' ) );
			if ( ! empty( $addresses ) ) {
				$headers[] = $header . ': ' . implode( ', ', $addresses );
			}
		}

		$attachments = array();
		if ( ajsb_contact_form_bool( ajsb_contact_form_get( $mail, 'attachments', 1 ) ) && ! empty( $submission['files'] ) ) {
			foreach ( $submission['files'] as $files ) {
				foreach ( (array) $files as $file ) {
					if ( ! empty( $file['file'] ) && is_readable( $file['file'] ) ) {
						$attachments[] = $file['file'];
					}
				}
			}
		}

		/**
		 * Filter wp_mail arguments for a submission.
		 *
		 * @param array $args Mail arguments: to, subject, message, headers, attachments.
		 * @param array $form Form configuration.
		 * @param array $submission Submission data.
		 */
		$args = apply_filters(
			'ajsb_contact_form_mail_args',
			array(
				'to'          => $to,
				'subject'     => $subject,
				'message'     => $body,
				'headers'     => $headers,
				'attachments' => $attachments,
			),
			$form,
			$submission
		);

		$sent = wp_mail( $args['to'], $args['subject'], $args['message'], $args['headers'], $args['attachments'] );

		/**
		 * Fires after the notification email is attempted.
		 *
		 * @param bool  $sent       Whether the mail was accepted.
		 * @param array $form       Form configuration.
		 * @param array $submission Submission data.
		 */
		do_action( 'ajsb_contact_form_mail_sent', $sent, $form, $submission );

		return (bool) $sent;
	}

	/**
	 * Build available mail tags.
	 *
	 * @param array $form       Form configuration.
	 * @param array $submission Submission data.
	 * @return array
	 */
	public static function tags( $form, $submission ) {
		$fields = ajsb_contact_form_get( $submission, 'fields', array() );
		$meta   = ajsb_contact_form_get( $submission, 'meta', array() );
		$tags   = array(
			'site-name'      => get_bloginfo( 'name' ),
			'site-url'       => home_url( '/' ),
			'form-title'     => ajsb_contact_form_get( $form, 'title', '' ),
			'submission-id'  => ajsb_contact_form_get( $submission, 'id', '' ),
			'submission-date'=> ajsb_contact_form_get( $meta, 'date', current_time( 'mysql' ) ),
			'ip-address'     => ajsb_contact_form_get( $meta, 'ip', '' ),
			'user-agent'     => ajsb_contact_form_get( $meta, 'user_agent', '' ),
			'referrer'       => ajsb_contact_form_get( $meta, 'referrer', '' ),
		);

		foreach ( $fields as $name => $value ) {
			$tags[ $name ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		$all = '';
		$definitions = Ajsb_Contact_Form_Fields::fields( $form );
		foreach ( $fields as $name => $value ) {
			$label = isset( $definitions[ $name ] ) ? $definitions[ $name ]['label'] : ajsb_contact_form_humanize( $name );
			$all  .= $label . ': ' . ( is_array( $value ) ? implode( ', ', $value ) : (string) $value ) . "\n";
		}
		$tags['all-fields'] = trim( $all );

		return apply_filters( 'ajsb_contact_form_mail_tags', $tags, $form, $submission );
	}

	/**
	 * Replace [tag] placeholders in a string.
	 *
	 * @param string $text Text with placeholders.
	 * @param array  $tags Tag map.
	 * @return string
	 */
	public static function replace_tags( $text, $tags ) {
		return preg_replace_callback(
			'/\[([a-z0-9_\-]+)\]/i',
			static function ( $matches ) use ( $tags ) {
				$key = $matches[1];
				return array_key_exists( $key, $tags ) ? $tags[ $key ] : $matches[0];
			},
			(string) $text
		);
	}

	/**
	 * Clean a comma-separated list of email addresses.
	 *
	 * @param string $value Raw addresses.
	 * @return array
	 */
	private static function clean_addresses( $value ) {
		$addresses = array();
		foreach ( explode( ',', (string) $value ) as $address ) {
			$address = trim( $address );
			if ( is_email( $address ) ) {
				$addresses[] = sanitize_email( $address );
			}
		}
		return array_values( array_unique( $addresses ) );
	}

	/**
	 * Return the first valid address from a string.
	 *
	 * @param string $value Raw addresses.
	 * @return string
	 */
	private static function first_address( $value ) {
		$addresses = self::clean_addresses( $value );
		return isset( $addresses[0] ) ? $addresses[0] : '';
	}

	/**
	 * Format a From header safely.
	 *
	 * @param string $name  Display name.
	 * @param string $email Email address.
	 * @return string
	 */
	private static function format_address( $name, $email ) {
		$name = trim( preg_replace( '/[\r\n<>]/', '', (string) $name ) );
		return '' !== $name ? '"' . addslashes( $name ) . '" <' . $email . '>' : $email;
	}
}
