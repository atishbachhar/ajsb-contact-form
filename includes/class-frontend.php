<?php
/**
 * Front-end shortcode and form rendering.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Frontend {

	private static $enqueued = false;
	private static $instance_count = 0;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'ajsb_contact_form', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'ajsb-contact-form', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'ajsb_cf', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register front-end assets (enqueued only when a form is rendered).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'ajsb-cf-frontend', AJSB_CF_URL . 'assets/css/ajsb-contact-form-frontend.css', array(), AJSB_CF_VERSION );
		wp_register_script( 'ajsb-cf-frontend', AJSB_CF_URL . 'assets/js/ajsb-contact-form-frontend.js', array(), AJSB_CF_VERSION, true );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'title' => '',
				'class' => '',
			),
			$atts,
			'ajsb_contact_form'
		);

		if ( is_feed() ) {
			return '[ajsb_contact_form]';
		}

		$form = false;
		if ( absint( $atts['id'] ) > 0 ) {
			$form = Ajsb_Contact_Form_Forms::get( absint( $atts['id'] ) );
		}
		if ( ! $form && '' !== trim( $atts['title'] ) ) {
			foreach ( Ajsb_Contact_Form_Forms::all() as $item ) {
				if ( strtolower( $item['title'] ) === strtolower( trim( $atts['title'] ) ) ) {
					$form = Ajsb_Contact_Form_Forms::get( $item['id'] );
					break;
				}
			}
		}

		if ( ! $form ) {
			return '';
		}

		return self::render( $form, sanitize_text_field( $atts['class'] ) );
	}

	/**
	 * Render a form.
	 *
	 * @param array  $form        Form configuration.
	 * @param string $extra_class Extra wrapper classes.
	 * @return string HTML.
	 */
	public static function render( $form, $extra_class = '' ) {
		self::$instance_count++;
		$instance = 'f' . absint( $form['id'] ) . '-o' . self::$instance_count;
		self::enqueue( $form );

		$blocks     = Ajsb_Contact_Form_Fields::parse( ajsb_contact_form_get( $form, 'form', '' ) );
		$steps      = ajsb_contact_form_get( $form, 'steps', array() );
		$conditions = ajsb_contact_form_get( $form, 'conditions', array() );
		$has_file   = false;
		foreach ( $blocks as $block ) {
			if ( isset( $block['type'] ) && 'file' === $block['type'] ) {
				$has_file = true;
				break;
			}
		}

		$config = array(
			'formId'       => absint( $form['id'] ),
			'instance'     => $instance,
			'ajax'         => ajsb_contact_form_bool( ajsb_contact_form_get( $form, array( 'settings', 'ajax' ), 1 ) ) ? 1 : 0,
			'conditions'   => is_array( $conditions ) ? $conditions : array(),
			'steps'        => is_array( $steps ) ? array_values( $steps ) : array(),
			'errorClass'   => 'ajsb-cf-has-error',
		);

		$wrapper_classes = array( 'ajsb-cf', 'no-js' );
		if ( '' !== $extra_class ) {
			$wrapper_classes[] = $extra_class;
		}
		$settings_class = ajsb_contact_form_get( $form, array( 'settings', 'extra_class' ), '' );
		if ( '' !== $settings_class ) {
			$wrapper_classes[] = $settings_class;
		}

		$html  = '<div class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '" id="ajsb-cf-' . esc_attr( $instance ) . '" data-form-id="' . absint( $form['id'] ) . '" data-config="' . esc_attr( wp_json_encode( $config ) ) . '">';
		$html .= '<form class="ajsb-cf-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $has_file ? ' enctype="multipart/form-data"' : '' ) . ' novalidate>';
		$html .= '<input type="hidden" name="action" value="ajsb_contact_form_submit" />';
		$html .= '<input type="hidden" name="ajsb_cf_form_id" value="' . absint( $form['id'] ) . '" />';
		$html .= '<input type="hidden" name="ajsb_cf_instance" value="' . esc_attr( $instance ) . '" />';
		$html .= wp_nonce_field( 'ajsb_cf_submit_' . absint( $form['id'] ), 'ajsb_cf_nonce', false, false );
		$html .= '<input type="hidden" name="ajsb_cf_time" value="' . absint( time() ) . '" />';
		$html .= '<p class="ajsb-cf-honeypot" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'ajsb-contact-form' ) . '<input type="text" name="ajsb_cf_hp" value="" tabindex="-1" autocomplete="off" /></label></p>';
		$html .= '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( esc_url_raw( add_query_arg( array() ) ) ) . '" />';

		$layout         = ajsb_contact_form_get( $form, 'layout', array() );
		$layout_enabled = ! empty( $layout['enabled'] ) && ! empty( $layout['rows'] ) && is_array( $layout['rows'] );

		if ( ! empty( $steps ) ) {
			$html .= self::render_steps( $form, $blocks, $instance, $layout_enabled ? $layout : array() );
		} elseif ( $layout_enabled ) {
			$grid   = self::render_layout( $layout, $blocks, $instance, $form );
			$html  .= $grid['html'];
			foreach ( $blocks as $block ) {
				if ( isset( $block['name'] ) && in_array( $block['name'], $grid['used'], true ) ) {
					continue;
				}
				$html .= Ajsb_Contact_Form_Fields::render_block( $block, $instance, $form );
			}
		} else {
			foreach ( $blocks as $block ) {
				$html .= Ajsb_Contact_Form_Fields::render_block( $block, $instance, $form );
			}
		}

		$html .= '<div class="ajsb-cf-response" role="status" aria-live="polite"></div>';
		$html .= '</form></div>';

		/**
		 * Filter the rendered form HTML.
		 *
		 * @param string $html     Form HTML.
		 * @param array  $form     Form configuration.
		 * @param string $instance Instance id.
		 */
		return apply_filters( 'ajsb_contact_form_form_html', $html, $form, $instance );
	}

	/**
	 * Render a multi-step form body.
	 *
	 * @param array  $form     Form configuration.
	 * @param array  $blocks   Parsed blocks.
	 * @param string $instance Instance id.
	 * @param array  $layout   Optional layout configuration.
	 * @return string
	 */
	private static function render_steps( $form, $blocks, $instance, $layout = array() ) {
		$steps = array_values( ajsb_contact_form_get( $form, 'steps', array() ) );
		$html  = '<div class="ajsb-cf-progress" aria-hidden="true"><div class="ajsb-cf-progress-bar"></div></div>';

		$assigned = array();
		foreach ( $steps as $index => $step ) {
			$fields = isset( $step['fields'] ) ? (array) $step['fields'] : array();
			$html  .= '<fieldset class="ajsb-cf-step' . ( 0 === $index ? ' is-active' : '' ) . '" data-step="' . absint( $index ) . '">';
			if ( ! empty( $step['title'] ) ) {
				$html .= '<legend class="ajsb-cf-step-title">' . esc_html( $step['title'] ) . '</legend>';
			}
			if ( ! empty( $step['description'] ) ) {
				$html .= '<p class="ajsb-cf-step-description">' . esc_html( $step['description'] ) . '</p>';
			}
			$step_blocks = array();
			foreach ( $blocks as $block ) {
				$is_html = 'html' === $block['type'];
				if ( ( $is_html && 0 === $index ) || ( ! $is_html && in_array( $block['name'], $fields, true ) ) ) {
					$step_blocks[] = $block;
					if ( isset( $block['name'] ) ) {
						$assigned[] = $block['name'];
					}
				}
			}

			if ( ! empty( $layout['rows'] ) ) {
				$grid  = self::render_layout( $layout, $step_blocks, $instance, $form );
				$html .= $grid['html'];
				foreach ( $step_blocks as $block ) {
					if ( isset( $block['name'] ) && in_array( $block['name'], $grid['used'], true ) ) {
						continue;
					}
					$html .= Ajsb_Contact_Form_Fields::render_block( $block, $instance, $form );
				}
			} else {
				foreach ( $step_blocks as $block ) {
					$html .= Ajsb_Contact_Form_Fields::render_block( $block, $instance, $form );
				}
			}
			if ( $index < count( $steps ) - 1 ) {
				$html .= '<div class="ajsb-cf-step-nav"><button type="button" class="ajsb-cf-next">' . esc_html__( 'Next', 'ajsb-contact-form' ) . '</button></div>';
			} else {
				$html .= '<div class="ajsb-cf-step-nav"><button type="button" class="ajsb-cf-prev">' . esc_html__( 'Previous', 'ajsb-contact-form' ) . '</button></div>';
			}
			$html .= '</fieldset>';
		}

		// Any field not assigned to a step is placed in the final step.
		$leftovers = '';
		foreach ( $blocks as $block ) {
			if ( 'html' !== $block['type'] && ! in_array( $block['name'], $assigned, true ) ) {
				$leftovers .= Ajsb_Contact_Form_Fields::render_block( $block, $instance, $form );
			}
		}
		if ( '' !== $leftovers ) {
			$html = preg_replace_callback(
				'/(<\/fieldset>)$/',
				static function ( $matches ) use ( $leftovers ) {
					return $leftovers . $matches[1];
				},
				$html
			);
		}

		return $html;
	}

	/**
	 * Render fields using the saved grid layout.
	 *
	 * @param array  $layout   Layout configuration.
	 * @param array  $blocks   Parsed blocks to place in the grid.
	 * @param string $instance Form instance id.
	 * @param array  $form     Form configuration.
	 * @return array { html: string, used: array }
	 */
	private static function render_layout( $layout, $blocks, $instance, $form ) {
		$by_name = array();
		foreach ( $blocks as $block ) {
			if ( isset( $block['name'] ) ) {
				$by_name[ $block['name'] ] = $block;
			}
		}

		$used = array();
		$html = '<div class="ajsb-cf-grid">';

		foreach ( $layout['rows'] as $row ) {
			$columns = isset( $row['columns'] ) ? max( 1, min( 4, absint( $row['columns'] ) ) ) : 1;
			$fields  = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();

			$has_field = false;
			foreach ( $fields as $names ) {
				foreach ( (array) $names as $name ) {
					if ( isset( $by_name[ $name ] ) ) {
						$has_field = true;
						break 2;
					}
				}
			}
			if ( ! $has_field ) {
				continue;
			}

			$html .= '<div class="ajsb-cf-grid-row ajsb-cf-grid-cols-' . absint( $columns ) . '">';
			for ( $index = 0; $index < $columns; $index++ ) {
				$names = isset( $fields[ $index ] ) ? (array) $fields[ $index ] : array();
				$html .= '<div class="ajsb-cf-grid-col">';
				foreach ( $names as $name ) {
					if ( ! isset( $by_name[ $name ] ) || in_array( $name, $used, true ) ) {
						continue;
					}
					$html .= Ajsb_Contact_Form_Fields::render_block( $by_name[ $name ], $instance, $form );
					$used[] = $name;
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		$html .= '</div>';

		return array(
			'html' => $html,
			'used' => $used,
		);
	}

	/**
	 * Enqueue assets once and pass configuration to JavaScript.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function enqueue( $form ) {
		if ( ! ajsb_contact_form_bool( Ajsb_Contact_Form_Settings::get( 'disable_css', 0 ) ) ) {
			wp_enqueue_style( 'ajsb-cf-frontend' );
		}
		if ( ajsb_contact_form_bool( Ajsb_Contact_Form_Settings::get( 'disable_js', 0 ) ) ) {
			return;
		}

		wp_enqueue_script( 'ajsb-cf-frontend' );
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;

		$recaptcha_enabled = ajsb_contact_form_bool( Ajsb_Contact_Form_Settings::get( 'recaptcha_enabled', 0 ) ) || ajsb_contact_form_bool( ajsb_contact_form_get( $form, array( 'spam', 'recaptcha' ), 0 ) );
		$site_key = Ajsb_Contact_Form_Settings::get( 'recaptcha_site_key', '' );
		if ( $recaptcha_enabled && '' !== $site_key ) {
			$type = Ajsb_Contact_Form_Settings::get( 'recaptcha_type', 'v2' );
			$src  = 'v3' === $type ? 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $site_key ) : 'https://www.google.com/recaptcha/api.js';
			wp_enqueue_script( 'ajsb-cf-recaptcha', $src, array(), AJSB_CF_VERSION, true );
		}

		wp_localize_script(
			'ajsb-cf-frontend',
			'ajsbContactForm',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'restUrl'    => esc_url_raw( rest_url( 'ajsb-contact-form/v1/' ) ),
				'recaptcha'  => array(
					'enabled' => $recaptcha_enabled ? 1 : 0,
					'type'    => Ajsb_Contact_Form_Settings::get( 'recaptcha_type', 'v2' ),
					'siteKey' => $site_key,
				),
				'i18n'       => array(
					'required'  => __( 'Please fill out this field.', 'ajsb-contact-form' ),
					'email'     => __( 'Please enter a valid email address.', 'ajsb-contact-form' ),
					'fileType'  => __( 'This file type is not allowed.', 'ajsb-contact-form' ),
					'fileSize'  => __( 'This file is too large.', 'ajsb-contact-form' ),
					'submitting'=> __( 'Sending…', 'ajsb-contact-form' ),
					'error'     => __( 'Something went wrong. Please try again.', 'ajsb-contact-form' ),
				),
			)
		);
	}
}
