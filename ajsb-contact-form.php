<?php
/**
 * Plugin Name:       AJSB Contact Form
 * Description:       A powerful, dependency-free contact form builder for WordPress with a visual tag editor, multi-step forms, conditional logic, file uploads, entry management, CSV export, email templates, spam protection, webhooks and a REST API.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Indotech Solutions
 * Author URI:        https://indotechsol.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ajsb-contact-form
 *
 * @package AJSB_Contact_Form
 *
 * Extension points:
 *  - Filters: ajsb_contact_form_capability, ajsb_contact_form_default_form,
 *             ajsb_contact_form_fields, ajsb_contact_form_validation_messages,
 *             ajsb_contact_form_mail_tags, ajsb_contact_form_submission_data,
 *             ajsb_contact_form_spam_check, ajsb_contact_form_submit_response
 *  - Actions: ajsb_contact_form_saved, ajsb_contact_form_submitted,
 *             ajsb_contact_form_validation_failed, ajsb_contact_form_mail_sent
 */

defined( 'ABSPATH' ) || exit;

// Guard against a second copy being loaded from a theme or another plugin.
if ( class_exists( 'Ajsb_Contact_Form_Forms', false ) ) {
	return;
}

define( 'AJSB_CF_VERSION', '1.0.0' );
define( 'AJSB_CF_FILE', __FILE__ );
define( 'AJSB_CF_DIR', plugin_dir_path( __FILE__ ) );
define( 'AJSB_CF_URL', plugin_dir_url( __FILE__ ) );
define( 'AJSB_CF_BASENAME', plugin_basename( __FILE__ ) );
define( 'AJSB_CF_OPTION', 'ajsb_contact_form_settings' );
define( 'AJSB_CF_FORM_POST_TYPE', 'ajsb_cf_form' );
define( 'AJSB_CF_ENTRY_POST_TYPE', 'ajsb_cf_entry' );
define( 'AJSB_CF_FORM_META', '_ajsb_cf_form' );
define( 'AJSB_CF_ENTRY_META', '_ajsb_cf_data' );
define( 'AJSB_CF_TEXT_DOMAIN', 'ajsb-contact-form' );
define( 'AJSB_CF_UPLOAD_DIR', 'ajsb-contact-form' );

require_once AJSB_CF_DIR . 'includes/helpers.php';
require_once AJSB_CF_DIR . 'includes/class-security.php';
require_once AJSB_CF_DIR . 'includes/class-settings.php';
require_once AJSB_CF_DIR . 'includes/class-forms.php';
require_once AJSB_CF_DIR . 'includes/class-fields.php';
require_once AJSB_CF_DIR . 'includes/class-mail.php';
require_once AJSB_CF_DIR . 'includes/class-entries.php';
require_once AJSB_CF_DIR . 'includes/class-submission.php';
require_once AJSB_CF_DIR . 'includes/class-frontend.php';
require_once AJSB_CF_DIR . 'includes/class-rest.php';
require_once AJSB_CF_DIR . 'includes/class-privacy.php';

Ajsb_Contact_Form_Settings::init();
Ajsb_Contact_Form_Security::init();
Ajsb_Contact_Form_Forms::init();
Ajsb_Contact_Form_Entries::init();
Ajsb_Contact_Form_Submission::init();
Ajsb_Contact_Form_Frontend::init();
Ajsb_Contact_Form_REST::init();
Ajsb_Contact_Form_Privacy::init();

if ( is_admin() ) {
	require_once AJSB_CF_DIR . 'includes/class-list-table.php';
	require_once AJSB_CF_DIR . 'includes/class-admin.php';
	Ajsb_Contact_Form_Admin::init();
}

/**
 * Activation: register post types, seed settings and create protected upload directory.
 *
 * @return void
 */
function ajsb_contact_form_activate() {
	Ajsb_Contact_Form_Forms::register_post_types();
	Ajsb_Contact_Form_Settings::get();
	Ajsb_Contact_Form_Security::ensure_upload_dir();
	flush_rewrite_rules( false );
}
register_activation_hook( __FILE__, 'ajsb_contact_form_activate' );

/**
 * Deactivation: flush rewrite rules cleanly.
 *
 * @return void
 */
function ajsb_contact_form_deactivate() {
	flush_rewrite_rules( false );
}
register_deactivation_hook( __FILE__, 'ajsb_contact_form_deactivate' );

// Translations load automatically from wp.org / WP 4.6+; no load_plugin_textdomain() call needed.
