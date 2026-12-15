=== AJSB Contact Form ===
Contributors: atishbachhar
Author: Shuddha Coding
Author URI: https://shuddha.co.in/
Tags: contact form, forms, multi-step, conditional logic, file upload
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Standalone contact form builder with grid layouts, multi-step forms, conditional logic, uploads, entries, CSV export and webhooks.

== Description ==

AJSB Contact Form is a standalone WordPress form plugin inspired by the flexibility of Contact Form 7, with a much larger feature set built in. It does not require Contact Form 7 or any other plugin.

Features:

* **Visual tag editor** — insert fields with one click, edit the tag template directly, and use familiar tags such as `[text* your-name]` and `[email* your-email]`.
* **18 field types** — text, email, URL, telephone, password, number, date, color, range, textarea, select, radio, checkbox, acceptance, file, hidden, submit and raw HTML.
* **Grid layout builder** — arrange fields into responsive rows and columns (1–4 columns) with a visual editor and live preview.
* **Multi-step forms** — split long forms into steps with progress indicator, next/previous navigation and per-step validation.
* **Conditional logic** — show, hide or require fields based on the value of another field.
* **File uploads** — per-field type, size and count limits, stored in a protected uploads directory and attached to notification emails.
* **Entry management** — every submission is stored in WordPress, with an admin list, filters, detail view, read/unread status and bulk actions.
* **CSV export** — export all entries or just one form, with UTF-8 BOM and spreadsheet-safe cell escaping.
* **Email templates** — reusable global templates, per-form sender, recipients, subject, body, reply-to, CC/BCC, HTML or plain text, and `[all-fields]` mail tags.
* **Spam protection** — per-form nonce, honeypot, time trap, per-IP rate limiting and optional Google reCAPTCHA v2/v3.
* **Webhooks and REST API** — send JSON payloads with HMAC signatures, and submit/read forms through `/wp-json/ajsb-contact-form/v1/`.
* **No-JS fallback** — forms still work when JavaScript is disabled.
* **Privacy support** — personal data exporter and eraser hooks.

== Installation ==

1. Upload the `ajsb-contact-form` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **AJSB Contact Form → Add New** to create your first form.
4. Place `[ajsb_contact_form id="123"]` in a page, post or widget (replace `123` with your form ID).

For theme or template usage:

`echo do_shortcode( '[ajsb_contact_form id="123"]' );`

== Frequently Asked Questions ==

= Is Contact Form 7 required? =

No. AJSB Contact Form is completely standalone.

= Where are uploaded files stored? =

In `wp-content/uploads/ajsb-contact-form/`, protected by `.htaccess`, `web.config` and `index.php` guard files.

= How do I add a field to a form? =

Open the form editor, choose a field from the tag generator and edit its name/label in the **Form** tab. Fields marked with `*` are required.

= Can I use my own field types? =

Yes. Register them with the `ajsb_contact_form_field_definitions` filter and add matching validation via `ajsb_contact_form_fields` / `ajsb_contact_form_validation_errors`.

= Can I disable stored entries? =

Yes. Turn them off globally in **Settings** or per form under **Form settings**.

== Changelog ==

= 1.0.0 =
* Initial release.
