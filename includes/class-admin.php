<?php
/**
 * Administration screens: form editor, forms list, entries, settings.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Admin {

	const SLUG = 'ajsb-contact-form';

	/**
	 * Pending admin notice.
	 *
	 * @var array|null
	 */
	private static $notice = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menus' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . AJSB_CF_BASENAME, array( __CLASS__, 'action_links' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_head', array( __CLASS__, 'hide_entry_submenu' ) );
	}

	/**
	 * Register admin menus.
	 *
	 * @return void
	 */
	public static function menus() {
		$capability = Ajsb_Contact_Form_Security::capability();

		add_menu_page(
			__( 'AJSB Contact Form', 'ajsb-contact-form' ),
			__( 'AJSB Contact Form', 'ajsb-contact-form' ),
			$capability,
			self::SLUG,
			array( __CLASS__, 'forms_page' ),
			'dashicons-feedback',
			26
		);

		add_submenu_page( self::SLUG, __( 'All Forms', 'ajsb-contact-form' ), __( 'All Forms', 'ajsb-contact-form' ), $capability, self::SLUG, array( __CLASS__, 'forms_page' ) );
		add_submenu_page( self::SLUG, __( 'Add New Form', 'ajsb-contact-form' ), __( 'Add New', 'ajsb-contact-form' ), $capability, 'ajsb-contact-form-editor', array( __CLASS__, 'editor_page' ) );
		add_submenu_page( self::SLUG, __( 'Form Entries', 'ajsb-contact-form' ), __( 'Entries', 'ajsb-contact-form' ), $capability, 'ajsb-contact-form-entries', array( __CLASS__, 'entries_page' ) );
		add_submenu_page( self::SLUG, __( 'Entry Details', 'ajsb-contact-form' ), __( 'Entry Details', 'ajsb-contact-form' ), $capability, 'ajsb-contact-form-entry', array( __CLASS__, 'entry_page' ) );
		add_submenu_page( self::SLUG, __( 'AJSB Contact Form Settings', 'ajsb-contact-form' ), __( 'Settings', 'ajsb-contact-form' ), $capability, Ajsb_Contact_Form_Settings::PAGE, array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Hide the hidden Entry Details submenu without unregistering its page hook.
	 *
	 * Removing the submenu with remove_submenu_page() also breaks direct access
	 * to the page, so hide it visually after WordPress registers the hook.
	 *
	 * @return void
	 */
	public static function hide_entry_submenu() {
		echo '<style id="ajsb-cf-hidden-entry-submenu">#adminmenu a[href*="page=ajsb-contact-form-entry"]{display:none!important;}</style>';
		echo '<script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll(\'#adminmenu a[href*="page=ajsb-contact-form-entry"]\').forEach(function(link){var item=link.closest("li");if(item){item.remove();}});});</script>';
	}

	/**
	 * Handle all admin POST/GET actions.
	 *
	 * @return void
	 */
	public static function handle_actions() {
		// Save a form from the editor.
		if ( isset( $_POST['ajsb_cf_save'] ) ) {
			$form_id = absint( $_POST['ajsb_cf_form_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
			Ajsb_Contact_Form_Security::verify_admin_request( 'ajsb_cf_save_form_' . $form_id );

			$payload  = isset( $_POST['ajsb_cf'] ) && is_array( $_POST['ajsb_cf'] ) ? wp_unslash( $_POST['ajsb_cf'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified above; sanitized by Forms::sanitize().
			$existing = $form_id > 0 ? Ajsb_Contact_Form_Forms::get( $form_id ) : Ajsb_Contact_Form_Forms::default_form();
			$merged   = is_array( $existing ) ? $existing : Ajsb_Contact_Form_Forms::default_form();
			unset( $merged['id'], $merged['slug'] );

			// The editor saves one tab at a time, so preserve values from other tabs.
			foreach ( $payload as $key => $value ) {
				if ( in_array( $key, array( 'conditions', 'steps', 'webhooks', 'layout' ), true ) ) {
					$merged[ $key ] = $value;
				} elseif ( is_array( $value ) && isset( $merged[ $key ] ) && is_array( $merged[ $key ] ) ) {
					$merged[ $key ] = array_replace_recursive( $merged[ $key ], $value );
				} else {
					$merged[ $key ] = $value;
				}
			}

			// An empty repeatable table means "remove all rows" for that tab.
			$tab          = isset( $_POST['ajsb_cf_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['ajsb_cf_active_tab'] ) ) : 'form'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
			$repeater_tabs = array(
				'logic' => array( 'conditions' ),
				'steps' => array( 'steps' ),
				'spam'  => array( 'webhooks' ),
			);
			if ( isset( $repeater_tabs[ $tab ] ) ) {
				foreach ( $repeater_tabs[ $tab ] as $group ) {
					if ( ! isset( $payload[ $group ] ) ) {
						$merged[ $group ] = array();
					}
				}
			}

			$saved = Ajsb_Contact_Form_Forms::save( $form_id, $merged );

			if ( is_wp_error( $saved ) ) {
				self::$notice = array( 'error', $saved->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'ajsb-contact-form-editor', 'form' => absint( $saved ), 'saved' => 1 ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// Forms list actions.
		$form_action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified per action below.
		if ( in_array( $form_action, array( 'duplicate', 'delete' ), true) && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified per action below.
			$form_id = absint( $_GET['form'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
			check_admin_referer( 'ajsb_cf_' . $form_action . '_' . $form_id );

			if ( 'duplicate' === $form_action ) {
				$new_id = Ajsb_Contact_Form_Forms::duplicate( $form_id );
				self::$notice = is_wp_error( $new_id ) ? array( 'error', $new_id->get_error_message() ) : array( 'success', __( 'Form duplicated.', 'ajsb-contact-form' ) );
			} else {
				Ajsb_Contact_Form_Forms::delete( $form_id );
				self::$notice = array( 'success', __( 'Form deleted.', 'ajsb-contact-form' ) );
			}
		}

		// Bulk form delete.
		if ( isset( $_POST['action'] ) && 'delete' === $_POST['action'] && ! empty( $_POST['form_ids'] ) && isset( $_POST['page'] ) && self::SLUG === $_POST['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
			check_admin_referer( 'bulk-forms' );
			foreach ( array_map( 'absint', (array) $_POST['form_ids'] ) as $form_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
				Ajsb_Contact_Form_Forms::delete( $form_id );
			}
			self::$notice = array( 'success', __( 'Selected forms deleted.', 'ajsb-contact-form' ) );
		}

		// CSV export.
		if ( isset( $_GET['ajsb_cf_export'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
			check_admin_referer( 'ajsb_cf_export' );
			Ajsb_Contact_Form_Entries::export_csv( absint( $_GET['form_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified above.
		}

		// Entry actions.
		$entry_action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified per action below.
		if ( in_array( $entry_action, array( 'mark_read', 'mark_unread', 'delete' ), true ) && isset( $_GET['page'] ) && 'ajsb-contact-form-entries' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified per action below.
			$entry_id = absint( $_GET['entry'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
			check_admin_referer( 'ajsb_cf_entry_' . $entry_id );

			if ( 'delete' === $entry_action ) {
				Ajsb_Contact_Form_Entries::delete( $entry_id );
				self::$notice = array( 'success', __( 'Entry deleted.', 'ajsb-contact-form' ) );
			} else {
				Ajsb_Contact_Form_Entries::set_status( $entry_id, 'mark_read' === $entry_action ? 'read' : 'unread' );
			}
		}

		// Bulk entry actions.
		if ( isset( $_POST['action'] ) && in_array( $_POST['action'], array( 'mark_read', 'mark_unread', 'delete' ), true ) && ! empty( $_POST['entry_ids'] ) && isset( $_POST['page'] ) && 'ajsb-contact-form-entries' === $_POST['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
			check_admin_referer( 'bulk-entries' );
			foreach ( array_map( 'absint', (array) $_POST['entry_ids'] ) as $entry_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
				if ( 'delete' === $_POST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
					Ajsb_Contact_Form_Entries::delete( $entry_id );
				} else {
					Ajsb_Contact_Form_Entries::set_status( $entry_id, 'mark_read' === $_POST['action'] ? 'read' : 'unread' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified above.
				}
			}
			self::$notice = array( 'success', __( 'Selected entries updated.', 'ajsb-contact-form' ) );
		}
	}

	/**
	 * Enqueue admin assets on plugin pages only.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'ajsb-contact-form' ) ) {
			return;
		}

		wp_enqueue_style( 'ajsb-cf-admin', AJSB_CF_URL . 'assets/css/ajsb-contact-form-admin.css', array(), AJSB_CF_VERSION );
		wp_enqueue_script( 'ajsb-cf-admin', AJSB_CF_URL . 'assets/js/ajsb-contact-form-admin.js', array( 'jquery' ), AJSB_CF_VERSION, true );
		wp_localize_script(
			'ajsb-cf-admin',
			'ajsbContactFormAdmin',
			array(
				'copyLabel'     => __( 'Shortcode copied', 'ajsb-contact-form' ),
				'addRow'        => __( 'Add rule', 'ajsb-contact-form' ),
				'removeRow'     => __( 'Remove', 'ajsb-contact-form' ),
				'confirmDelete' => __( 'Delete permanently?', 'ajsb-contact-form' ),
				'rowLabel'      => __( 'Row', 'ajsb-contact-form' ),
				'columnLabel'   => __( 'Column', 'ajsb-contact-form' ),
				'emptyColumn'   => __( 'Empty column', 'ajsb-contact-form' ),
				'noRows'        => __( 'No rows yet. Add a row to start building your grid.', 'ajsb-contact-form' ),
				'autoFill'      => __( 'Auto-fill from fields', 'ajsb-contact-form' ),
			)
		);
	}

	/**
	 * Show admin notices.
	 *
	 * @return void
	 */
	public static function notices() {
		if ( isset( $_GET['saved'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['saved'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Form saved.', 'ajsb-contact-form' ) . '</p></div>';
		}

		if ( self::$notice ) {
			list( $class, $message ) = self::$notice;
			echo '<div class="notice notice-' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . Ajsb_Contact_Form_Settings::PAGE ) ) . '">' . esc_html__( 'Settings', 'ajsb-contact-form' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Add a small dashboard widget.
	 *
	 * @return void
	 */
	public static function dashboard_widget() {
		if ( ! Ajsb_Contact_Form_Security::can_manage() ) {
			return;
		}

		wp_add_dashboard_widget(
			'ajsb_cf_dashboard',
			__( 'AJSB Contact Form', 'ajsb-contact-form' ),
			static function () {
				$forms  = Ajsb_Contact_Form_Forms::count();
				$unread = Ajsb_Contact_Form_Entries::count( 0, true );
				$total  = Ajsb_Contact_Form_Entries::count();
				echo '<p>' . esc_html( sprintf( /* translators: 1: forms, 2: entries, 3: unread. */ __( '%1$d forms • %2$d entries • %3$d unread', 'ajsb-contact-form' ), $forms, $total, $unread ) ) . '</p>';
				echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ajsb-contact-form-entries' ) ) . '">' . esc_html__( 'View entries', 'ajsb-contact-form' ) . '</a></p>';
			}
		);
	}

	/**
	 * Forms list page.
	 *
	 * @return void
	 */
	public static function forms_page() {
		$table = new Ajsb_Contact_Form_Forms_List_Table();
		$table->prepare_items();

		echo '<div class="wrap ajsb-cf-wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'AJSB Contact Forms', 'ajsb-contact-form' ) . '</h1>';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=ajsb-contact-form-editor' ) ) . '" class="page-title-action">' . esc_html__( 'Add New', 'ajsb-contact-form' ) . '</a>';
		echo '<hr class="wp-header-end" />';
		echo '<form method="post">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		wp_nonce_field( 'bulk-forms' );
		$table->display();
		echo '</form></div>';
	}

	/**
	 * Form editor page.
	 *
	 * @return void
	 */
	public static function editor_page() {
		$form_id = absint( $_GET['form'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$form    = $form_id > 0 ? Ajsb_Contact_Form_Forms::get( $form_id ) : Ajsb_Contact_Form_Forms::default_form();
		if ( $form_id > 0 && ! $form ) {
			wp_die( esc_html__( 'Form not found.', 'ajsb-contact-form' ) );
		}

		if ( ! is_array( $form ) ) {
			$form = Ajsb_Contact_Form_Forms::default_form();
		}

		$tabs = array(
			'form'     => __( 'Form', 'ajsb-contact-form' ),
			'layout'   => __( 'Layout', 'ajsb-contact-form' ),
			'mail'     => __( 'Mail', 'ajsb-contact-form' ),
			'messages' => __( 'Messages', 'ajsb-contact-form' ),
			'settings' => __( 'Form settings', 'ajsb-contact-form' ),
			'logic'    => __( 'Conditional logic', 'ajsb-contact-form' ),
			'steps'    => __( 'Multi-step', 'ajsb-contact-form' ),
			'spam'     => __( 'Spam & webhooks', 'ajsb-contact-form' ),
		);

		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'form'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $tabs[ $active ] ) ) {
			$active = 'form';
		}

		echo '<div class="wrap ajsb-cf-wrap ajsb-cf-editor">';
		echo '<h1>' . ( $form_id > 0 ? esc_html__( 'Edit form', 'ajsb-contact-form' ) : esc_html__( 'New form', 'ajsb-contact-form' ) ) . '</h1>';
		echo '<form method="post" action="">';
		wp_nonce_field( 'ajsb_cf_save_form_' . $form_id );
		echo '<input type="hidden" name="ajsb_cf_form_id" value="' . absint( $form_id ) . '" />';
		echo '<input type="hidden" name="ajsb_cf_save" value="1" />';
		echo '<input type="hidden" name="ajsb_cf_active_tab" value="' . esc_attr( $active ) . '" />';

		echo '<p class="ajsb-cf-title-row"><label for="ajsb_cf_title">' . esc_html__( 'Form title', 'ajsb-contact-form' ) . '</label> ';
		echo '<input type="text" id="ajsb_cf_title" class="regular-text" name="ajsb_cf[title]" value="' . esc_attr( $form['title'] ) . '" /></p>';

		echo '<nav class="nav-tab-wrapper ajsb-cf-tabs">';
		foreach ( $tabs as $key => $label ) {
			$url = add_query_arg( array( 'page' => 'ajsb-contact-form-editor', 'form' => $form_id, 'tab' => $key ), admin_url( 'admin.php' ) );
			echo '<a href="' . esc_url( $url ) . '" class="nav-tab ' . ( $active === $key ? 'nav-tab-active' : '' ) . '" data-tab="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div class="ajsb-cf-panel">';

		switch ( $active ) {
			case 'layout':
				self::panel_layout( $form );
				break;
			case 'mail':
				self::panel_mail( $form );
				break;
			case 'messages':
				self::panel_messages( $form );
				break;
			case 'settings':
				self::panel_settings( $form );
				break;
			case 'logic':
				self::panel_conditions( $form );
				break;
			case 'steps':
				self::panel_steps( $form );
				break;
			case 'spam':
				self::panel_spam( $form );
				break;
			default:
				self::panel_form( $form );
				break;
		}

		echo '</div>';
		submit_button( __( 'Save form', 'ajsb-contact-form' ) );
		echo '</form></div>';
	}

	/**
	 * Form builder panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_form( $form ) {
		echo '<p class="description">' . esc_html__( 'Build your form with tags. Click a field button to insert a tag; use * after a field type to make it required.', 'ajsb-contact-form' ) . '</p>';
		echo '<div class="ajsb-cf-tag-buttons">';
		foreach ( Ajsb_Contact_Form_Fields::definitions() as $key => $definition ) {
			echo '<button type="button" class="button ajsb-cf-tag-button" data-tag="' . esc_attr( $definition['tag'] ) . '"><span class="dashicons ' . esc_attr( $definition['icon'] ) . '"></span> ' . esc_html( $definition['label'] ) . '</button>';
		}
		echo '</div>';
		echo '<textarea id="ajsb_cf_form" name="ajsb_cf[form]" class="large-text code ajsb-cf-form-template" rows="18">' . esc_textarea( $form['form'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Example: [text* your-name label "Your name"] [email* your-email] [textarea your-message] [submit "Send"]', 'ajsb-contact-form' ) . '</p>';
	}

	/**
	 * Visual grid layout builder panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_layout( $form ) {
		$layout = ajsb_contact_form_get( $form, 'layout', array() );
		$rows   = isset( $layout['rows'] ) && is_array( $layout['rows'] ) ? $layout['rows'] : array();

		$all_fields = Ajsb_Contact_Form_Fields::fields( $form );
		$fields     = array();
		$js_fields  = array();

		foreach ( $all_fields as $name => $field ) {
			if ( in_array( $field['type'], array( 'hidden', 'submit' ), true ) ) {
				continue;
			}

			$label = '' !== $field['label'] ? $field['label'] : ajsb_contact_form_humanize( $name );
			$fields[ $name ] = array(
				'name'  => $name,
				'label' => $label,
				'type'  => $field['type'],
			);
			$js_fields[]     = $fields[ $name ];
		}

		echo '<p class="description">' . esc_html__( 'Arrange fields into responsive rows and columns. Fields not placed in the grid render below it in template order.', 'ajsb-contact-form' ) . '</p>';

		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Use grid layout', 'ajsb-contact-form' ) . '</th><td>';
		echo '<input type="hidden" name="ajsb_cf[layout][enabled]" value="0" />';
		echo '<label><input type="checkbox" name="ajsb_cf[layout][enabled]" value="1" ' . checked( ajsb_contact_form_bool( ajsb_contact_form_get( $layout, 'enabled', 0 ) ), true, false ) . ' /> ' . esc_html__( 'Render fields using the grid below', 'ajsb-contact-form' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Leave unchecked to ignore the grid and use the form template order.', 'ajsb-contact-form' ) . '</p>';
		echo '</td></tr>';
		echo '</tbody></table>';

		echo '<div class="ajsb-cf-grid-builder" data-fields="' . esc_attr( wp_json_encode( $js_fields ) ) . '">';
		echo '<div class="ajsb-cf-grid-toolbar">';
		echo '<button type="button" class="button ajsb-cf-grid-auto">' . esc_html__( 'Auto-fill from fields', 'ajsb-contact-form' ) . '</button>';
		echo '<span class="description">' . esc_html__( 'Choose fields in each column. Use each field only once.', 'ajsb-contact-form' ) . '</span>';
		echo '</div>';

		echo '<div class="ajsb-cf-grid-rows">';
		if ( empty( $rows ) ) {
			echo '<p class="ajsb-cf-grid-empty description">' . esc_html__( 'No rows yet. Add a row to start building your grid.', 'ajsb-contact-form' ) . '</p>';
		} else {
			foreach ( $rows as $index => $row ) {
				self::grid_row( $index, $row, $fields );
			}
		}
		echo '</div>';

		echo '<button type="button" class="button ajsb-cf-grid-add-row">' . esc_html__( 'Add row', 'ajsb-contact-form' ) . '</button>';

		echo '<div class="ajsb-cf-grid-preview-wrap">';
		echo '<h3>' . esc_html__( 'Preview', 'ajsb-contact-form' ) . '</h3>';
		echo '<div class="ajsb-cf-grid-preview"></div>';
		echo '</div>';

		echo '<template class="ajsb-cf-grid-row-template">';
		self::grid_row( '__INDEX__', array(), $fields );
		echo '</template>';
		echo '</div>';
	}

	/**
	 * Render one grid row editor.
	 *
	 * @param int|string $index  Row index or template placeholder.
	 * @param array      $row    Saved row data.
	 * @param array      $fields Available fields keyed by name.
	 * @return void
	 */
	private static function grid_row( $index, $row, $fields ) {
		$columns = isset( $row['columns'] ) ? max( 1, min( 4, absint( $row['columns'] ) ) ) : 2;
		$saved   = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();
		$title   = is_numeric( $index ) ? sprintf( /* translators: %d: row number. */ __( 'Row %d', 'ajsb-contact-form' ), absint( $index ) + 1 ) : __( 'New row', 'ajsb-contact-form' );

		echo '<div class="ajsb-cf-grid-row-editor" data-index="' . esc_attr( $index ) . '">';
		echo '<div class="ajsb-cf-grid-row-head">';
		echo '<strong class="ajsb-cf-grid-row-title">' . esc_html( $title ) . '</strong>';
		echo '<label class="ajsb-cf-grid-columns-label">' . esc_html__( 'Columns', 'ajsb-contact-form' ) . ' ';
		echo '<select class="ajsb-cf-grid-columns" name="ajsb_cf[layout][rows][' . esc_attr( $index ) . '][columns]">';
		foreach ( array( 1, 2, 3, 4 ) as $count ) {
			echo '<option value="' . absint( $count ) . '" ' . selected( $columns, $count, false ) . '>' . absint( $count ) . '</option>';
		}
		echo '</select></label>';
		echo '<button type="button" class="button-link ajsb-cf-grid-move-up" aria-label="' . esc_attr__( 'Move row up', 'ajsb-contact-form' ) . '">&uarr;</button>';
		echo '<button type="button" class="button-link ajsb-cf-grid-move-down" aria-label="' . esc_attr__( 'Move row down', 'ajsb-contact-form' ) . '">&darr;</button>';
		echo '<button type="button" class="button-link ajsb-cf-grid-remove-row">' . esc_html__( 'Remove row', 'ajsb-contact-form' ) . '</button>';
		echo '</div>';

		echo '<div class="ajsb-cf-grid-cols">';
		for ( $column = 0; $column < $columns; $column++ ) {
			$selected = isset( $saved[ $column ] ) ? (array) $saved[ $column ] : array();
			echo '<div class="ajsb-cf-grid-col-editor" data-column="' . absint( $column ) . '">';
			echo '<label>' . sprintf( /* translators: %d: column number. */ esc_html__( 'Column %d', 'ajsb-contact-form' ), absint( $column + 1 ) ) . '</label>';
			echo '<select multiple="multiple" size="5" name="ajsb_cf[layout][rows][' . esc_attr( $index ) . '][fields][' . absint( $column ) . '][]">';
			foreach ( $fields as $name => $field ) {
				echo '<option value="' . esc_attr( $name ) . '" ' . selected( in_array( $name, $selected, true ), true, false ) . '>' . esc_html( $field['label'] ) . ' (' . esc_html( $name ) . ')</option>';
			}
			echo '</select>';
			echo '</div>';
		}
		echo '</div></div>';
	}

	/**
	 * Mail panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_mail( $form ) {
		$mail      = $form['mail'];
		$templates = Ajsb_Contact_Form_Settings::templates();

		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Email template', 'ajsb-contact-form' ) . '</th><td><select name="ajsb_cf[mail][template]">';
		foreach ( $templates as $key => $template ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $mail['template'], $key, false ) . '>' . esc_html( $template['name'] ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Choose a template from Settings. Leaving subject/body empty below uses the template.', 'ajsb-contact-form' ) . '</p></td></tr>';

		$text_fields = array(
			'to'       => __( 'To', 'ajsb-contact-form' ),
			'from'     => __( 'From email', 'ajsb-contact-form' ),
			'reply_to' => __( 'Reply-To', 'ajsb-contact-form' ),
			'cc'       => __( 'Cc', 'ajsb-contact-form' ),
			'bcc'      => __( 'Bcc', 'ajsb-contact-form' ),
			'subject'  => __( 'Subject', 'ajsb-contact-form' ),
		);
		foreach ( $text_fields as $key => $label ) {
			echo '<tr><th scope="row"><label for="ajsb_cf_mail_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" id="ajsb_cf_mail_' . esc_attr( $key ) . '" class="regular-text" name="ajsb_cf[mail][' . esc_attr( $key ) . ']" value="' . esc_attr( $mail[ $key ] ) . '" /></td></tr>';
		}

		$mail_tags = array( 'all-fields' );
		foreach ( array_keys( Ajsb_Contact_Form_Fields::fields( $form ) ) as $field_name ) {
			$mail_tags[] = $field_name;
		}
		$tag_list = array();
		foreach ( $mail_tags as $mail_tag ) {
			$tag_list[] = '[' . $mail_tag . ']';
		}

		echo '<tr><th scope="row">' . esc_html__( 'Message body', 'ajsb-contact-form' ) . '</th><td><textarea name="ajsb_cf[mail][body]" class="large-text code" rows="12">' . esc_textarea( $mail['body'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Available tags:', 'ajsb-contact-form' ) . ' <code>' . esc_html( implode( ', ', $tag_list ) ) . '</code></p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Options', 'ajsb-contact-form' ) . '</th><td>';
		echo '<input type="hidden" name="ajsb_cf[mail][html]" value="0" />';
		echo '<label><input type="checkbox" name="ajsb_cf[mail][html]" value="1" ' . checked( ajsb_contact_form_bool( $mail['html'] ), true, false ) . ' /> ' . esc_html__( 'Send as HTML', 'ajsb-contact-form' ) . '</label><br />';
		echo '<input type="hidden" name="ajsb_cf[mail][attachments]" value="0" />';
		echo '<label><input type="checkbox" name="ajsb_cf[mail][attachments]" value="1" ' . checked( ajsb_contact_form_bool( $mail['attachments'] ), true, false ) . ' /> ' . esc_html__( 'Attach uploaded files', 'ajsb-contact-form' ) . '</label>';
		echo '</td></tr></tbody></table>';
	}

	/**
	 * Messages panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_messages( $form ) {
		echo '<p class="description">' . esc_html__( 'Customize validation and status messages shown to visitors.', 'ajsb-contact-form' ) . '</p>';
		echo '<table class="form-table"><tbody>';
		foreach ( $form['messages'] as $key => $value ) {
			echo '<tr><th scope="row"><label for="ajsb_cf_message_' . esc_attr( $key ) . '">' . esc_html( ajsb_contact_form_humanize( $key ) ) . '</label></th><td>';
			echo '<input type="text" id="ajsb_cf_message_' . esc_attr( $key ) . '" class="regular-text" name="ajsb_cf[messages][' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" />';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Form settings panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_settings( $form ) {
		$settings = $form['settings'];
		echo '<table class="form-table"><tbody>';

		$checks = array(
			'ajax'             => __( 'Submit with AJAX (no page reload)', 'ajsb-contact-form' ),
			'store_entries'    => __( 'Store submissions in the database', 'ajsb-contact-form' ),
			'redirect_enabled' => __( 'Redirect after successful submission', 'ajsb-contact-form' ),
		);
		foreach ( $checks as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( ajsb_contact_form_humanize( $key ) ) . '</th><td><input type="hidden" name="ajsb_cf[settings][' . esc_attr( $key ) . ']" value="0" /><label><input type="checkbox" name="ajsb_cf[settings][' . esc_attr( $key ) . ']" value="1" ' . checked( ajsb_contact_form_bool( $settings[ $key ] ), true, false ) . ' /> ' . esc_html( $label ) . '</label></td></tr>';
		}

		$texts = array(
			'redirect_url'    => __( 'Redirect URL', 'ajsb-contact-form' ),
			'success_message' => __( 'Success message (overrides global)', 'ajsb-contact-form' ),
			'submit_label'    => __( 'Submit button label (overrides tag)', 'ajsb-contact-form' ),
			'extra_class'     => __( 'Extra CSS class on form wrapper', 'ajsb-contact-form' ),
		);
		foreach ( $texts as $key => $label ) {
			echo '<tr><th scope="row"><label for="ajsb_cf_setting_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" id="ajsb_cf_setting_' . esc_attr( $key ) . '" class="regular-text" name="ajsb_cf[settings][' . esc_attr( $key ) . ']" value="' . esc_attr( $settings[ $key ] ) . '" /></td></tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Conditional logic panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_conditions( $form ) {
		echo '<p class="description">' . esc_html__( 'Show, hide or require fields based on the value of another field.', 'ajsb-contact-form' ) . '</p>';
		echo '<table class="form-table ajsb-cf-repeatable" data-group="conditions"><thead><tr><th>' . esc_html__( 'If field', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Operator', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Value', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Action', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Target fields (comma separated)', 'ajsb-contact-form' ) . '</th><th></th></tr></thead><tbody>';

		$rules = $form['conditions'];
		if ( empty( $rules ) ) {
			$rules = array( array() );
		}
		foreach ( $rules as $index => $rule ) {
			self::condition_row( $index, $rule );
		}
		echo '</tbody></table>';
		echo '<button type="button" class="button ajsb-cf-add-row" data-group="conditions">' . esc_html__( 'Add rule', 'ajsb-contact-form' ) . '</button>';
	}

	/**
	 * One conditional logic row.
	 *
	 * @param int|string $index Row index.
	 * @param array      $rule  Rule data.
	 * @return void
	 */
	private static function condition_row( $index, $rule ) {
		$operators = array(
			'equals'     => __( 'equals', 'ajsb-contact-form' ),
			'not_equals' => __( 'does not equal', 'ajsb-contact-form' ),
			'contains'   => __( 'contains', 'ajsb-contact-form' ),
			'empty'      => __( 'is empty', 'ajsb-contact-form' ),
			'not_empty'  => __( 'is not empty', 'ajsb-contact-form' ),
			'greater'    => __( 'greater than', 'ajsb-contact-form' ),
			'less'       => __( 'less than', 'ajsb-contact-form' ),
		);
		$actions = array(
			'show'    => __( 'show', 'ajsb-contact-form' ),
			'hide'    => __( 'hide', 'ajsb-contact-form' ),
			'require' => __( 'require', 'ajsb-contact-form' ),
		);

		echo '<tr class="ajsb-cf-row">';
		echo '<td><input type="text" name="ajsb_cf[conditions][' . esc_attr( $index ) . '][field]" value="' . esc_attr( $rule['field'] ?? '' ) . '" placeholder="your-field" /></td>';
		echo '<td><select name="ajsb_cf[conditions][' . esc_attr( $index ) . '][operator]">';
		foreach ( $operators as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $rule['operator'] ?? 'equals', $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td>';
		echo '<td><input type="text" name="ajsb_cf[conditions][' . esc_attr( $index ) . '][value]" value="' . esc_attr( $rule['value'] ?? '' ) . '" /></td>';
		echo '<td><select name="ajsb_cf[conditions][' . esc_attr( $index ) . '][action]">';
		foreach ( $actions as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $rule['action'] ?? 'show', $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td>';
		echo '<td><input type="text" name="ajsb_cf[conditions][' . esc_attr( $index ) . '][targets]" value="' . esc_attr( implode( ',', $rule['targets'] ?? array() ) ) . '" placeholder="field-a, field-b" /></td>';
		echo '<td><button type="button" class="button-link ajsb-cf-remove-row">' . esc_html__( 'Remove', 'ajsb-contact-form' ) . '</button></td>';
		echo '</tr>';
	}

	/**
	 * Multi-step panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_steps( $form ) {
		echo '<p class="description">' . esc_html__( 'Split a long form into steps. List the field names that belong to each step, separated by commas.', 'ajsb-contact-form' ) . '</p>';
		echo '<table class="form-table ajsb-cf-repeatable" data-group="steps"><thead><tr><th>' . esc_html__( 'Step title', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Description', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Fields', 'ajsb-contact-form' ) . '</th><th></th></tr></thead><tbody>';

		$steps = $form['steps'];
		if ( empty( $steps ) ) {
			$steps = array( array() );
		}
		foreach ( $steps as $index => $step ) {
			self::step_row( $index, $step );
		}
		echo '</tbody></table>';
		echo '<button type="button" class="button ajsb-cf-add-row" data-group="steps">' . esc_html__( 'Add step', 'ajsb-contact-form' ) . '</button>';
	}

	/**
	 * One step row.
	 *
	 * @param int|string $index Row index.
	 * @param array      $step  Step data.
	 * @return void
	 */
	private static function step_row( $index, $step ) {
		echo '<tr class="ajsb-cf-row">';
		echo '<td><input type="text" name="ajsb_cf[steps][' . esc_attr( $index ) . '][title]" value="' . esc_attr( $step['title'] ?? '' ) . '" placeholder="Step 1" /></td>';
		echo '<td><input type="text" name="ajsb_cf[steps][' . esc_attr( $index ) . '][description]" value="' . esc_attr( $step['description'] ?? '' ) . '" /></td>';
		echo '<td><input type="text" name="ajsb_cf[steps][' . esc_attr( $index ) . '][fields]" value="' . esc_attr( implode( ',', $step['fields'] ?? array() ) ) . '" placeholder="your-name, your-email" /></td>';
		echo '<td><button type="button" class="button-link ajsb-cf-remove-row">' . esc_html__( 'Remove', 'ajsb-contact-form' ) . '</button></td>';
		echo '</tr>';
	}

	/**
	 * Spam and webhook panel.
	 *
	 * @param array $form Form configuration.
	 * @return void
	 */
	private static function panel_spam( $form ) {
		$spam = $form['spam'];
		echo '<table class="form-table"><tbody>';
		foreach ( array(
			'honeypot'  => __( 'Honeypot field', 'ajsb-contact-form' ),
			'time_trap' => __( 'Time trap', 'ajsb-contact-form' ),
			'recaptcha' => __( 'Require reCAPTCHA on this form (configure keys in Settings)', 'ajsb-contact-form' ),
		) as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( ajsb_contact_form_humanize( $key ) ) . '</th><td><input type="hidden" name="ajsb_cf[spam][' . esc_attr( $key ) . ']" value="0" /><label><input type="checkbox" name="ajsb_cf[spam][' . esc_attr( $key ) . ']" value="1" ' . checked( ajsb_contact_form_bool( $spam[ $key ] ), true, false ) . ' /> ' . esc_html( $label ) . '</label></td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Webhooks', 'ajsb-contact-form' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'POST submission data as JSON to each URL. A signing secret is sent in the X-AJSB-CF-Signature header.', 'ajsb-contact-form' ) . '</p>';
		echo '<table class="form-table ajsb-cf-repeatable" data-group="webhooks"><thead><tr><th>' . esc_html__( 'URL', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Secret', 'ajsb-contact-form' ) . '</th><th>' . esc_html__( 'Event', 'ajsb-contact-form' ) . '</th><th></th></tr></thead><tbody>';

		$webhooks = $form['webhooks'];
		if ( empty( $webhooks ) ) {
			$webhooks = array( array() );
		}
		foreach ( $webhooks as $index => $hook ) {
			self::webhook_row( $index, $hook );
		}
		echo '</tbody></table>';
		echo '<button type="button" class="button ajsb-cf-add-row" data-group="webhooks">' . esc_html__( 'Add webhook', 'ajsb-contact-form' ) . '</button>';
	}

	/**
	 * One webhook row.
	 *
	 * @param int|string $index Row index.
	 * @param array      $hook  Hook data.
	 * @return void
	 */
	private static function webhook_row( $index, $hook ) {
		echo '<tr class="ajsb-cf-row">';
		echo '<td><input type="url" class="regular-text" name="ajsb_cf[webhooks][' . esc_attr( $index ) . '][url]" value="' . esc_attr( $hook['url'] ?? '' ) . '" placeholder="https://example.com/webhook" /></td>';
		echo '<td><input type="text" name="ajsb_cf[webhooks][' . esc_attr( $index ) . '][secret]" value="' . esc_attr( $hook['secret'] ?? '' ) . '" /></td>';
		echo '<td><select name="ajsb_cf[webhooks][' . esc_attr( $index ) . '][event]"><option value="success" ' . selected( $hook['event'] ?? 'success', 'success', false ) . '>' . esc_html__( 'Successful submission', 'ajsb-contact-form' ) . '</option><option value="validation_failed" ' . selected( $hook['event'] ?? '', 'validation_failed', false ) . '>' . esc_html__( 'Validation failed', 'ajsb-contact-form' ) . '</option></select></td>';
		echo '<td><button type="button" class="button-link ajsb-cf-remove-row">' . esc_html__( 'Remove', 'ajsb-contact-form' ) . '</button></td>';
		echo '</tr>';
	}

	/**
	 * Entries list page.
	 *
	 * @return void
	 */
	public static function entries_page() {
		$form_id = absint( $_GET['form_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$unread  = isset( $_GET['unread'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

		$table = new Ajsb_Contact_Form_Entries_List_Table();
		$table->prepare_items(
			array(
				'form_id'     => $form_id,
				'unread_only' => $unread,
				'search'      => $search,
			)
		);

		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'page'    => 'ajsb-contact-form-entries',
					'ajsb_cf_export' => 1,
					'form_id' => $form_id,
				),
				admin_url( 'admin.php' )
			),
			'ajsb_cf_export'
		);

		echo '<div class="wrap ajsb-cf-wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Form Entries', 'ajsb-contact-form' ) . '</h1>';
		echo '<a href="' . esc_url( $export_url ) . '" class="page-title-action">' . esc_html__( 'Export CSV', 'ajsb-contact-form' ) . '</a>';

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ajsb-cf-filters">';
		echo '<input type="hidden" name="page" value="ajsb-contact-form-entries" />';
		echo '<select name="form_id"><option value="0">' . esc_html__( 'All forms', 'ajsb-contact-form' ) . '</option>';
		foreach ( Ajsb_Contact_Form_Forms::all() as $form ) {
			echo '<option value="' . absint( $form['id'] ) . '" ' . selected( $form_id, $form['id'], false ) . '>' . esc_html( $form['title'] ) . '</option>';
		}
		echo '</select>';
		echo '<label><input type="checkbox" name="unread" value="1" ' . checked( (bool) $unread, true, false ) . ' /> ' . esc_html__( 'Unread only', 'ajsb-contact-form' ) . '</label>';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search entries', 'ajsb-contact-form' ) . '" />';
		submit_button( __( 'Filter', 'ajsb-contact-form' ), 'secondary', '', false );
		echo '</form>';

		echo '<form method="post">';
		echo '<input type="hidden" name="page" value="ajsb-contact-form-entries" />';
		wp_nonce_field( 'bulk-entries' );
		$table->display();
		echo '</form></div>';
	}

	/**
	 * Entry detail page.
	 *
	 * @return void
	 */
	public static function entry_page() {
		$entry = Ajsb_Contact_Form_Entries::get( absint( $_GET['entry'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! $entry ) {
			wp_die( esc_html__( 'Entry not found.', 'ajsb-contact-form' ) );
		}

		if ( 'unread' === $entry['status'] ) {
			Ajsb_Contact_Form_Entries::set_status( $entry['id'], 'read' );
		}

		echo '<div class="wrap ajsb-cf-wrap">';
		echo '<h1>' . esc_html( sprintf( /* translators: %d: entry id. */ __( 'Entry #%d', 'ajsb-contact-form' ), $entry['id'] ) ) . '</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ajsb-contact-form-entries' ) ) . '">&larr; ' . esc_html__( 'Back to entries', 'ajsb-contact-form' ) . '</a></p>';

		echo '<table class="form-table ajsb-cf-entry-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Form', 'ajsb-contact-form' ) . '</th><td>' . esc_html( $entry['form_title'] ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Date', 'ajsb-contact-form' ) . '</th><td>' . esc_html( $entry['date'] ) . '</td></tr>';
		foreach ( $entry['fields'] as $name => $value ) {
			echo '<tr><th>' . esc_html( ajsb_contact_form_humanize( $name ) ) . '</th><td>' . esc_html( is_array( $value ) ? implode( ', ', $value ) : $value ) . '</td></tr>';
		}
		foreach ( $entry['files'] as $files ) {
			foreach ( (array) $files as $file ) {
				echo '<tr><th>' . esc_html__( 'File', 'ajsb-contact-form' ) . '</th><td><a href="' . esc_url( $file['url'] ?? '' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $file['name'] ?? '' ) . '</a></td></tr>';
			}
		}
		$meta = $entry['meta'];
		echo '<tr><th>' . esc_html__( 'IP address', 'ajsb-contact-form' ) . '</th><td>' . esc_html( ajsb_contact_form_get( $meta, 'ip', '—' ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Referrer', 'ajsb-contact-form' ) . '</th><td>' . esc_html( ajsb_contact_form_get( $meta, 'referrer', '—' ) ) . '</td></tr>';
		echo '</tbody></table></div>';
	}

	/**
	 * Global settings page.
	 *
	 * @return void
	 */
	public static function settings_page() {
		echo '<div class="wrap ajsb-cf-wrap">';
		echo '<h1>' . esc_html__( 'AJSB Contact Form Settings', 'ajsb-contact-form' ) . '</h1>';
		echo '<form method="post" action="options.php">';
		settings_fields( Ajsb_Contact_Form_Settings::GROUP );
		do_settings_sections( Ajsb_Contact_Form_Settings::PAGE );
		submit_button();
		echo '</form></div>';
	}
}
