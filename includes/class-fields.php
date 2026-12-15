<?php
/**
 * Form tag parsing, field rendering and validation.
 *
 * Tag syntax (Contact Form 7 inspired):
 *   [text* your-name label "Your name" placeholder "John Doe"]
 *   [email* your-email]
 *   [select your-country "India" "United States"]
 *   [checkbox* terms "I agree to the terms"]
 *   [file* attachments limit:3 filetypes:jpg|png size:5242880]
 *   [submit "Send message"]
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Fields {

	/**
	 * Supported field types and their HTML input type.
	 *
	 * @var array
	 */
	private static $types = array(
		'text'      => 'text',
		'email'     => 'email',
		'url'       => 'url',
		'tel'       => 'tel',
		'password'  => 'password',
		'number'    => 'number',
		'date'      => 'date',
		'color'     => 'color',
		'range'     => 'range',
		'textarea'  => 'textarea',
		'select'    => 'select',
		'radio'     => 'radio',
		'checkbox'  => 'checkbox',
		'acceptance'=> 'checkbox',
		'file'      => 'file',
		'hidden'    => 'hidden',
		'submit'    => 'submit',
		'html'      => 'html',
	);

	/**
	 * Parse a form template into blocks (fields + raw HTML).
	 *
	 * @param string $template Form template.
	 * @return array
	 */
	public static function parse( $template ) {
		$template = (string) $template;
		$blocks   = array();
		$offset   = 0;

		if ( preg_match_all( '/\[([^\[\]]+)\]/', $template, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $index => $match ) {
				$full  = $match[0];
				$start = $match[1];

				if ( $start > $offset ) {
					$raw = substr( $template, $offset, $start - $offset );
					if ( '' !== trim( $raw ) ) {
						$blocks[] = array(
							'type' => 'html',
							'raw'  => $raw,
						);
					}
				}

				$field = self::parse_tag( $matches[1][ $index ][0] );
				if ( $field ) {
					$field['index'] = count( $blocks );
					$blocks[]       = $field;
				}

				$offset = $start + strlen( $full );
			}
		}

		if ( $offset < strlen( $template ) ) {
			$raw = substr( $template, $offset );
			if ( '' !== trim( $raw ) ) {
				$blocks[] = array(
					'type' => 'html',
					'raw'  => $raw,
				);
			}
		}

		return apply_filters( 'ajsb_contact_form_parsed_fields', $blocks, $template );
	}

	/**
	 * Parse a single tag body.
	 *
	 * @param string $body Tag body without brackets.
	 * @return array|false
	 */
	private static function parse_tag( $body ) {
		$body  = trim( $body );
		$tokens = array();

		if ( preg_match_all( '/"((?:\\\\.|[^"\\\\])*)"|\'((?:\\\\.|[^\'\\\\])*)\'|(\S+)/s', $body, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( '' !== $match[1] || ( isset( $match[2] ) && '' !== $match[2] ) ) {
					$tokens[] = array(
						'quoted' => true,
						'value'  => stripslashes( '' !== $match[1] ? $match[1] : $match[2] ),
					);
				} else {
					$tokens[] = array(
						'quoted' => false,
						'value'  => $match[3],
					);
				}
			}
		}

		if ( empty( $tokens ) ) {
			return false;
		}

		$first = array_shift( $tokens );
		$type  = strtolower( $first['value'] );
		$required = false;

		if ( '*' === substr( $type, -1 ) ) {
			$required = true;
			$type     = rtrim( $type, '*' );
		}

		if ( ! isset( self::$types[ $type ] ) ) {
			return false;
		}

		$name = '';
		if ( ! empty( $tokens ) && ! $tokens[0]['quoted'] ) {
			$name = Ajsb_Contact_Form_Security::sanitize_key_name( array_shift( $tokens )['value'] );
		}
		if ( '' === $name ) {
			$name = $type . '_' . substr( md5( $body ), 0, 6 );
		}

		$field = array(
			'type'     => $type,
			'name'     => $name,
			'required' => $required,
			'label'    => ajsb_contact_form_humanize( $name ),
			'options'  => array(),
			'attrs'    => array(),
			'flags'    => array(),
			'default'  => '',
		);

		foreach ( $tokens as $token ) {
			$value = $token['value'];

			if ( $token['quoted'] ) {
				$field['options'][] = $value;
				continue;
			}

			if ( preg_match( '/^([\w\-]+):(.*)$/s', $value, $parts ) ) {
				$key = strtolower( $parts[1] );
				$val = $parts[2];
				if ( 'label' === $key ) {
					$field['label'] = $val;
				} else {
					$field['attrs'][ $key ] = $val;
				}
			} else {
				$field['flags'][ strtolower( $value ) ] = true;
			}
		}

		// For text-like fields the first quoted value is the label/placeholder hint.
		if ( in_array( $type, array( 'text', 'email', 'url', 'tel', 'password', 'number', 'date', 'color', 'range', 'textarea', 'hidden' ), true ) && ! empty( $field['options'] ) ) {
			$first_option = array_shift( $field['options'] );
			if ( ! isset( $field['attrs']['placeholder'] ) ) {
				$field['attrs']['placeholder'] = $first_option;
			}
			if ( '' === $field['label'] || ajsb_contact_form_humanize( $name ) === $field['label'] ) {
				$field['label'] = $first_option;
			}
		}

		if ( isset( $field['attrs']['default'] ) ) {
			$field['default'] = $field['attrs']['default'];
			unset( $field['attrs']['default'] );
		} else {
			$field['default'] = isset( $field['attrs']['value'] ) ? $field['attrs']['value'] : '';
			unset( $field['attrs']['value'] );
		}

		return $field;
	}

	/**
	 * Return only input fields (skip raw HTML and submit buttons).
	 *
	 * @param array|string $form Form config or tag template.
	 * @return array
	 */
	public static function fields( $form ) {
		$template = is_array( $form ) ? ajsb_contact_form_get( $form, 'form', '' ) : $form;
		$blocks   = self::parse( $template );
		$fields   = array();

		foreach ( $blocks as $block ) {
			if ( empty( $block['type'] ) || in_array( $block['type'], array( 'html', 'submit' ), true ) ) {
				continue;
			}
			$fields[ $block['name'] ] = $block;
		}

		return apply_filters( 'ajsb_contact_form_fields', $fields, $form );
	}

	/**
	 * Render the full form body from a tag template.
	 *
	 * @param array  $form     Form configuration.
	 * @param string $instance Unique instance id.
	 * @return string HTML.
	 */
	public static function render( $form, $instance ) {
		$blocks = self::parse( ajsb_contact_form_get( $form, 'form', '' ) );
		$html   = '';

		foreach ( $blocks as $block ) {
			if ( 'html' === $block['type'] ) {
				$html .= wp_kses_post( $block['raw'] );
				continue;
			}

			$html .= self::render_field( $block, $instance, $form );
		}

		return $html;
	}

	/**
	 * Render a single parsed block (public helper used for multi-step forms).
	 *
	 * @param array  $block    Parsed block.
	 * @param string $instance Form instance id.
	 * @param array  $form     Form configuration.
	 * @return string HTML.
	 */
	public static function render_block( $block, $instance, $form ) {
		if ( 'html' === $block['type'] ) {
			return wp_kses_post( $block['raw'] );
		}
		return self::render_field( $block, $instance, $form );
	}

	/**
	 * Render one field.
	 *
	 * @param array  $field    Field definition.
	 * @param string $instance Form instance id.
	 * @param array  $form     Form configuration.
	 * @return string HTML.
	 */
	private static function render_field( $field, $instance, $form ) {
		$type     = $field['type'];
		$name     = $field['name'];
		$required = ! empty( $field['required'] );
		$id       = 'ajsb-cf-' . $instance . '-' . $name;
		$classes  = array( 'ajsb-cf-control', 'ajsb-cf-control--' . $type );

		if ( ! empty( $field['attrs']['class'] ) ) {
			$classes[] = $field['attrs']['class'];
		}

		$common = array(
			'name'  => 'submit' === $type ? '' : 'ajsb_cf[' . $name . ']',
			'id'    => $id,
			'class' => implode( ' ', array_unique( $classes ) ),
		);

		if ( $required && 'submit' !== $type ) {
			$common['required'] = 'required';
			$common['aria-required'] = 'true';
		}

		if ( ! empty( $field['attrs']['placeholder'] ) ) {
			$common['placeholder'] = $field['attrs']['placeholder'];
		}
		foreach ( array( 'min', 'max', 'step', 'size', 'maxlength', 'minlength', 'pattern' ) as $attr ) {
			if ( isset( $field['attrs'][ $attr ] ) ) {
				$common[ $attr ] = $field['attrs'][ $attr ];
			}
		}

		if ( 'submit' === $type ) {
			$label = ! empty( $field['options'] ) ? implode( ' ', $field['options'] ) : ajsb_contact_form_get( $form, array( 'settings', 'submit_label' ), __( 'Send', 'ajsb-contact-form' ) );
			$label = ajsb_contact_form_get( $form, array( 'settings', 'submit_label' ), $label );
			return '<div class="ajsb-cf-row ajsb-cf-row--submit"><button type="submit" class="ajsb-cf-submit ' . esc_attr( $field['attrs']['class'] ?? '' ) . '">' . esc_html( $label ) . '</button></div>';
		}

		if ( 'hidden' === $type ) {
			return '<input type="hidden" name="' . esc_attr( 'ajsb_cf[' . $name . ']' ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( $field['default'] ) . '" />';
		}

		if ( 'html' === $type ) {
			return wp_kses_post( $field['raw'] ?? '' );
		}

		$control = '';
		$for_id  = $id;

		switch ( $type ) {
			case 'textarea':
				$control = '<textarea ' . self::attributes( $common ) . '>' . esc_textarea( $field['default'] ) . '</textarea>';
				break;

			case 'select':
				$multiple = ! empty( $field['flags']['multiple'] );
				$select_attrs = $common;
				unset( $select_attrs['placeholder'] );
				if ( $multiple ) {
					$select_attrs['name'] = 'ajsb_cf[' . $name . '][]';
					$select_attrs['multiple'] = 'multiple';
				}
				$control = '<select ' . self::attributes( $select_attrs ) . '>';
				if ( ! $multiple ) {
					$control .= '<option value="">' . esc_html__( '— Select —', 'ajsb-contact-form' ) . '</option>';
				}
				foreach ( $field['options'] as $option ) {
					list( $value, $label ) = self::split_option( $option );
					$control .= '<option value="' . esc_attr( $value ) . '" ' . selected( $field['default'] === $value, true, false ) . '>' . esc_html( $label ) . '</option>';
				}
				$control .= '</select>';
				break;

			case 'radio':
			case 'checkbox':
			case 'acceptance':
				$input_type = 'acceptance' === $type ? 'checkbox' : $type;
				$for_id     = '';
				$control    = '<div class="ajsb-cf-options">';
				$options    = $field['options'];
				if ( 'acceptance' === $type && empty( $options ) ) {
					$options = array( ajsb_contact_form_get( $form, array( 'messages', 'accepted' ), __( 'I accept the terms and conditions', 'ajsb-contact-form' ) ) . '|1' );
				}
				foreach ( $options as $index => $option ) {
					list( $value, $label ) = self::split_option( $option, $input_type );
					$option_id = $id . '-' . $index;
					$input_name = 'checkbox' === $input_type || 'acceptance' === $type ? 'ajsb_cf[' . $name . '][]' : 'ajsb_cf[' . $name . ']';
					$control .= '<label class="ajsb-cf-option" for="' . esc_attr( $option_id ) . '">';
					$control .= '<input type="' . esc_attr( $input_type ) . '" id="' . esc_attr( $option_id ) . '" name="' . esc_attr( $input_name ) . '" value="' . esc_attr( $value ) . '" class="ajsb-cf-control ajsb-cf-control--' . esc_attr( $type ) . '"';
					if ( $required && 'radio' === $input_type ) {
						$control .= ' required aria-required="true"';
					}
					if ( 'acceptance' === $type && $required ) {
						$control .= ' required aria-required="true"';
					}
					$control .= ' /> <span>' . esc_html( $label ) . '</span></label>';
				}
				$control .= '</div>';
				break;

			case 'file':
				$limit = max( 1, absint( ajsb_contact_form_get( $field['attrs'], 'limit', 1 ) ) );
				$types = (string) ajsb_contact_form_get( $field['attrs'], 'filetypes', Ajsb_Contact_Form_Settings::get( 'allowed_file_types', '' ) );
				$types = implode( '|', array_filter( array_map( 'trim', preg_split( '/[|,]/', $types, -1, PREG_SPLIT_NO_EMPTY ) ) ) );
				$size  = absint( ajsb_contact_form_get( $field['attrs'], 'size', Ajsb_Contact_Form_Settings::get( 'max_upload_size', 5 ) * MB_IN_BYTES ) );
				$file_attrs = $common;
				$file_attrs['name']       = 'ajsb_cf_files[' . $name . '][]';
				$file_attrs['type']       = 'file';
				$file_attrs['accept']     = $types ? '.' . str_replace( '|', ',.', $types ) : '';
				$file_attrs['data-limit'] = $limit;
				$file_attrs['data-size']  = $size;
				unset( $file_attrs['value'], $file_attrs['placeholder'], $file_attrs['required'], $file_attrs['aria-required'] );
				$control = '<input ' . self::attributes( $file_attrs ) . ' />';
				break;

			default:
				$control = '<input type="' . esc_attr( self::$types[ $type ] ) . '" ' . self::attributes( $common ) . ' value="' . esc_attr( $field['default'] ) . '" />';
				break;
		}

		$row_classes = array( 'ajsb-cf-row', 'ajsb-cf-row--' . $type );
		if ( $required ) {
			$row_classes[] = 'ajsb-cf-required';
		}
		if ( ! empty( $field['attrs']['class'] ) ) {
			$row_classes[] = 'ajsb-cf-row--custom';
		}

		$html  = '<div class="' . esc_attr( implode( ' ', $row_classes ) ) . '" data-field="' . esc_attr( $name ) . '" data-type="' . esc_attr( $type ) . '" data-required="' . ( $required ? '1' : '0' ) . '">';
		if ( ! in_array( $type, array( 'acceptance' ), true ) ) {
			$html .= '<label class="ajsb-cf-label" ' . ( $for_id ? 'for="' . esc_attr( $for_id ) . '"' : '' ) . '>' . esc_html( $field['label'] );
			if ( $required ) {
				$html .= ' <span class="ajsb-cf-asterisk" aria-hidden="true">*</span>';
			}
			$html .= '</label>';
		}
		$html .= $control;
		$html .= '<span class="ajsb-cf-error" id="' . esc_attr( $id ) . '-error" role="alert" aria-live="polite"></span>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Build an HTML attribute string from an associative array.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	private static function attributes( $attributes ) {
		$html = '';
		foreach ( $attributes as $key => $value ) {
			if ( null === $value || false === $value || '' === $value ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$value = implode( ' ', $value );
			}
			$html .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}
		return trim( $html );
	}

	/**
	 * Split an option into value and visible label.
	 *
	 * @param string $option Option string.
	 * @param string $type   Field type.
	 * @return array
	 */
	private static function split_option( $option, $type = 'select' ) {
		$option = (string) $option;
		if ( false !== strpos( $option, '|' ) ) {
			$parts = explode( '|', $option, 2 );
			return array( trim( $parts[0] ), trim( $parts[1] ) );
		}
		if ( 'acceptance' === $type ) {
			return array( '1', $option );
		}
		return array( $option, $option );
	}

	/**
	 * Validate submitted data against field definitions.
	 *
	 * @param array $fields   Field definitions.
	 * @param array $data     Sanitized values.
	 * @param array $messages Custom messages.
	 * @return array Errors keyed by field name.
	 */
	public static function validate( $fields, $data, $messages = array() ) {
		$errors = array();

		$messages = wp_parse_args(
			$messages,
			array(
				'required'       => __( 'Please fill out this field.', 'ajsb-contact-form' ),
				'invalid_email'  => __( 'Please enter a valid email address.', 'ajsb-contact-form' ),
				'invalid_url'    => __( 'Please enter a valid URL.', 'ajsb-contact-form' ),
				'invalid_number' => __( 'Please enter a valid number.', 'ajsb-contact-form' ),
				'too_short'      => __( 'This value is too short.', 'ajsb-contact-form' ),
				'accepted'       => __( 'Please accept this term.', 'ajsb-contact-form' ),
			)
		);

		foreach ( $fields as $name => $field ) {
			$type     = isset( $field['type'] ) ? $field['type'] : 'text';
			$required = ! empty( $field['required'] );
			$value    = array_key_exists( $name, $data ) ? $data[ $name ] : '';
			$empty    = is_array( $value ) ? empty( $value ) : ( '' === trim( (string) $value ) );

			if ( $required && $empty ) {
				$errors[ $name ] = 'acceptance' === $type ? $messages['accepted'] : $messages['required'];
				continue;
			}

			if ( $empty ) {
				continue;
			}

			if ( 'email' === $type && ! is_email( $value ) ) {
				$errors[ $name ] = $messages['invalid_email'];
			} elseif ( 'url' === $type && ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
				$errors[ $name ] = $messages['invalid_url'];
			} elseif ( in_array( $type, array( 'number', 'range' ), true ) && ! is_numeric( $value ) ) {
				$errors[ $name ] = $messages['invalid_number'];
			} elseif ( in_array( $type, array( 'number', 'range' ), true ) && isset( $field['attrs']['min'] ) && (float) $value < (float) $field['attrs']['min'] ) {
				$errors[ $name ] = sprintf( /* translators: %s: minimum value. */ __( 'Please enter a value of at least %s.', 'ajsb-contact-form' ), $field['attrs']['min'] );
			} elseif ( in_array( $type, array( 'number', 'range' ), true ) && isset( $field['attrs']['max'] ) && (float) $value > (float) $field['attrs']['max'] ) {
				$errors[ $name ] = sprintf( /* translators: %s: maximum value. */ __( 'Please enter a value no greater than %s.', 'ajsb-contact-form' ), $field['attrs']['max'] );
			} elseif ( isset( $field['attrs']['minlength'] ) && is_string( $value ) && strlen( $value ) < absint( $field['attrs']['minlength'] ) ) {
				$errors[ $name ] = $messages['too_short'];
			} elseif ( isset( $field['attrs']['pattern'] ) && is_string( $value ) && ! self::pattern_matches( $field['attrs']['pattern'], $value ) ) {
				$errors[ $name ] = __( 'This value has an invalid format.', 'ajsb-contact-form' );
			}
		}

		return apply_filters( 'ajsb_contact_form_validation_errors', $errors, $fields, $data );
	}

	/**
	 * Safely apply a user-supplied regex pattern.
	 *
	 * @param string $pattern Pattern (with or without delimiters).
	 * @param string $value   Value to test.
	 * @return bool
	 */
	private static function pattern_matches( $pattern, $value ) {
		$pattern = (string) $pattern;
		if ( ! preg_match( '/^\/.*\/[a-zA-Z]*$/s', $pattern ) ) {
			$pattern = '/' . str_replace( '/', '\\/', $pattern ) . '/';
		}
		return 1 === @preg_match( $pattern, $value );
	}

	/**
	 * Field definitions used by the admin tag generator.
	 *
	 * @return array
	 */
	public static function definitions() {
		return apply_filters(
			'ajsb_contact_form_field_definitions',
			array(
				'text'       => array( 'label' => __( 'Text', 'ajsb-contact-form' ), 'tag' => '[text* your-name label "Your name"]', 'icon' => 'dashicons-edit' ),
				'email'      => array( 'label' => __( 'Email', 'ajsb-contact-form' ), 'tag' => '[email* your-email label "Email"]', 'icon' => 'dashicons-email' ),
				'url'        => array( 'label' => __( 'URL', 'ajsb-contact-form' ), 'tag' => '[url your-website label "Website"]', 'icon' => 'dashicons-admin-links' ),
				'tel'        => array( 'label' => __( 'Telephone', 'ajsb-contact-form' ), 'tag' => '[tel your-phone label "Phone"]', 'icon' => 'dashicons-phone' ),
				'textarea'   => array( 'label' => __( 'Text area', 'ajsb-contact-form' ), 'tag' => '[textarea* your-message label "Message"]', 'icon' => 'dashicons-text' ),
				'number'     => array( 'label' => __( 'Number', 'ajsb-contact-form' ), 'tag' => '[number your-number label "Number" min:0 max:100]', 'icon' => 'dashicons-sort' ),
				'date'       => array( 'label' => __( 'Date', 'ajsb-contact-form' ), 'tag' => '[date your-date label "Date"]', 'icon' => 'dashicons-calendar-alt' ),
				'select'     => array( 'label' => __( 'Drop-down', 'ajsb-contact-form' ), 'tag' => '[select your-choice label "Choose" "Option 1" "Option 2"]', 'icon' => 'dashicons-list-view' ),
				'radio'      => array( 'label' => __( 'Radio buttons', 'ajsb-contact-form' ), 'tag' => '[radio your-choice label "Choose" "Option 1" "Option 2"]', 'icon' => 'dashicons-yes' ),
				'checkbox'   => array( 'label' => __( 'Checkboxes', 'ajsb-contact-form' ), 'tag' => '[checkbox your-options label "Options" "Option 1" "Option 2"]', 'icon' => 'dashicons-forms' ),
				'acceptance' => array( 'label' => __( 'Acceptance', 'ajsb-contact-form' ), 'tag' => '[acceptance acceptance-1 "I accept the terms"]', 'icon' => 'dashicons-minus' ),
				'file'       => array( 'label' => __( 'File upload', 'ajsb-contact-form' ), 'tag' => '[file attachments label "Attachments" limit:3 filetypes:jpg|png|pdf]', 'icon' => 'dashicons-upload' ),
				'hidden'     => array( 'label' => __( 'Hidden', 'ajsb-contact-form' ), 'tag' => '[hidden source "web"]', 'icon' => 'dashicons-hidden' ),
				'submit'     => array( 'label' => __( 'Submit button', 'ajsb-contact-form' ), 'tag' => '[submit "Send message"]', 'icon' => 'dashicons-share-alt2' ),
			)
		);
	}
}
