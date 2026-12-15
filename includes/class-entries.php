<?php
/**
 * Submission entry storage, retrieval and export.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

final class Ajsb_Contact_Form_Entries {

	const STATUS_META = '_ajsb_cf_status';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_prune' ) );
	}

	/**
	 * Store a submission as an entry.
	 *
	 * @param array $form       Form configuration.
	 * @param array $submission Submission data.
	 * @return int Entry id.
	 */
	public static function save( $form, $submission ) {
		$fields = ajsb_contact_form_get( $submission, 'fields', array() );
		$name   = '';

		foreach ( array( 'your-name', 'name', 'full-name' ) as $key ) {
			if ( ! empty( $fields[ $key ] ) ) {
				$name = is_array( $fields[ $key ] ) ? implode( ', ', $fields[ $key ] ) : (string) $fields[ $key ];
				break;
			}
		}

		$title = sprintf( /* translators: 1: form title, 2: submitter name. */ __( '%1$s — %2$s', 'ajsb-contact-form' ), ajsb_contact_form_get( $form, 'title', __( 'Form', 'ajsb-contact-form' ) ), '' !== $name ? $name : __( 'Anonymous', 'ajsb-contact-form' ) );

		$entry_id = wp_insert_post(
			array(
				'post_type'    => AJSB_CF_ENTRY_POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_date'    => current_time( 'mysql' ),
			)
		);

		if ( is_wp_error( $entry_id ) || ! $entry_id ) {
			return 0;
		}

		$data = array(
			'form_id'  => absint( ajsb_contact_form_get( $form, 'id', 0 ) ),
			'form_title' => ajsb_contact_form_get( $form, 'title', '' ),
			'fields'   => $fields,
			'files'    => ajsb_contact_form_get( $submission, 'files', array() ),
			'meta'     => ajsb_contact_form_get( $submission, 'meta', array() ),
		);

		update_post_meta( $entry_id, AJSB_CF_ENTRY_META, $data );
		update_post_meta( $entry_id, self::STATUS_META, 'unread' );
		update_post_meta( $entry_id, '_ajsb_cf_form_id', absint( $data['form_id'] ) );

		return absint( $entry_id );
	}

	/**
	 * Get one entry.
	 *
	 * @param int $entry_id Entry id.
	 * @return array|false
	 */
	public static function get( $entry_id ) {
		$entry_id = Ajsb_Contact_Form_Security::is_valid_id( $entry_id );
		if ( 0 === $entry_id ) {
			return false;
		}

		$post = get_post( $entry_id );
		if ( ! $post || AJSB_CF_ENTRY_POST_TYPE !== $post->post_type ) {
			return false;
		}

		$data = get_post_meta( $entry_id, AJSB_CF_ENTRY_META, true );

		return array(
			'id'        => $entry_id,
			'title'     => $post->post_title,
			'date'      => $post->post_date,
			'form_id'   => absint( ajsb_contact_form_get( $data, 'form_id', 0 ) ),
			'form_title'=> ajsb_contact_form_get( $data, 'form_title', '' ),
			'fields'    => ajsb_contact_form_get( $data, 'fields', array() ),
			'files'     => ajsb_contact_form_get( $data, 'files', array() ),
			'meta'      => ajsb_contact_form_get( $data, 'meta', array() ),
			'status'    => get_post_meta( $entry_id, self::STATUS_META, true ) ?: 'unread',
		);
	}

	/**
	 * Query entries.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function all( $args = array() ) {
		$query_args = array(
			'post_type'      => AJSB_CF_ENTRY_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => isset( $args['posts_per_page'] ) ? absint( $args['posts_per_page'] ) : 20,
			'paged'          => isset( $args['paged'] ) ? absint( $args['paged'] ) : 1,
			'orderby'        => isset( $args['orderby'] ) && in_array( $args['orderby'], array( 'date', 'title', 'ID' ), true ) ? $args['orderby'] : 'date',
			'order'          => isset( $args['order'] ) && 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC',
		);

		$meta_query = array( 'relation' => 'AND' );
		if ( ! empty( $args['form_id'] ) ) {
			$meta_query[] = array(
				'key'   => '_ajsb_cf_form_id',
				'value' => absint( $args['form_id'] ),
			);
		}
		if ( ! empty( $args['unread_only'] ) ) {
			$meta_query[] = array(
				'key'   => self::STATUS_META,
				'value' => 'unread',
			);
		}
		if ( count( $meta_query ) > 1 ) {
			$query_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- filtered admin entry list needs form/status metadata.
		}
		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = sanitize_text_field( $args['search'] );
		}

		$query = new WP_Query( $query_args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::get( $post->ID );
		}

		return array(
			'items' => $items,
			'total' => absint( $query->found_posts ),
			'pages' => absint( $query->max_num_pages ),
		);
	}

	/**
	 * Count entries.
	 *
	 * @param int  $form_id     Form id or zero for all.
	 * @param bool $unread_only Only count unread.
	 * @return int
	 */
	public static function count( $form_id = 0, $unread_only = false ) {
		$result = self::all(
			array(
				'form_id'        => $form_id,
				'unread_only'    => $unread_only,
				'posts_per_page' => 1,
			)
		);
		return $result['total'];
	}

	/**
	 * Mark an entry as read or unread.
	 *
	 * @param int    $entry_id Entry id.
	 * @param string $status   read|unread.
	 * @return bool
	 */
	public static function set_status( $entry_id, $status ) {
		$entry_id = Ajsb_Contact_Form_Security::is_valid_id( $entry_id );
		if ( 0 === $entry_id ) {
			return false;
		}
		return (bool) update_post_meta( $entry_id, self::STATUS_META, 'read' === $status ? 'read' : 'unread' );
	}

	/**
	 * Delete an entry.
	 *
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function delete( $entry_id ) {
		$entry_id = Ajsb_Contact_Form_Security::is_valid_id( $entry_id );
		if ( 0 === $entry_id ) {
			return false;
		}
		$post = get_post( $entry_id );
		return $post && AJSB_CF_ENTRY_POST_TYPE === $post->post_type ? (bool) wp_delete_post( $entry_id, true ) : false;
	}

	/**
	 * Stream a CSV export of entries for a form.
	 *
	 * @param int $form_id Form id, or zero for all forms.
	 * @return void
	 */
	public static function export_csv( $form_id = 0 ) {
		$result = self::all(
			array(
				'form_id'        => $form_id,
				'posts_per_page' => -1,
			)
		);

		$field_names = array();
		foreach ( $result['items'] as $entry ) {
			foreach ( array_keys( $entry['fields'] ) as $name ) {
				if ( ! in_array( $name, $field_names, true ) ) {
					$field_names[] = $name;
				}
			}
		}

		$headers = array( 'ID', 'Date', 'Form', 'Status' );
		foreach ( $field_names as $name ) {
			$headers[] = ajsb_contact_form_humanize( $name ) . ' [' . $name . ']';
		}
		$headers[] = 'IP address';
		$headers[] = 'Files';
		$headers[] = 'Referrer';

		$csv = Ajsb_Contact_Form_Security::csv_row( $headers );
		foreach ( $result['items'] as $entry ) {
			$row = array(
				$entry['id'],
				$entry['date'],
				$entry['form_title'],
				$entry['status'],
			);
			foreach ( $field_names as $name ) {
				$value = isset( $entry['fields'][ $name ] ) ? $entry['fields'][ $name ] : '';
				$row[] = is_array( $value ) ? implode( ', ', $value ) : $value;
			}
			$uploads = array();
			foreach ( $entry['files'] as $files ) {
				foreach ( (array) $files as $file ) {
					if ( ! empty( $file['name'] ) ) {
						$uploads[] = $file['name'];
					}
				}
			}
			$row[] = ajsb_contact_form_get( $entry['meta'], 'ip', '' );
			$row[] = implode( ', ', $uploads );
			$row[] = ajsb_contact_form_get( $entry['meta'], 'referrer', '' );
			$csv  .= Ajsb_Contact_Form_Security::csv_row( $row );
		}

		$filename = 'ajsb-contact-form-entries-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Transfer-Encoding: binary' );
		echo "\xEF\xBB\xBF"; // BOM for Excel UTF-8 support.
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download; cells escaped by csv_row().
		exit;
	}

	/**
	 * Run retention cleanup once a week.
	 *
	 * @return void
	 */
	public static function maybe_prune() {
		if ( get_transient( 'ajsb_cf_prune_check' ) ) {
			return;
		}
		set_transient( 'ajsb_cf_prune_check', 1, DAY_IN_SECONDS );

		$days = absint( Ajsb_Contact_Form_Settings::get( 'retention_days', 180 ) );
		if ( 0 === $days ) {
			return;
		}

		$query = new WP_Query(
			array(
				'post_type'      => AJSB_CF_ENTRY_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'date_query'     => array(
					array(
						'before' => gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) ),
					),
				),
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $query->posts as $entry_id ) {
			wp_delete_post( $entry_id, true );
		}
	}
}
