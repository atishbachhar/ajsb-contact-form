<?php
/**
 * Shared helper functions.
 *
 * @package AJSB_Contact_Form
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'ajsb_contact_form_get' ) ) {
	/**
	 * Read a key from an array, treating '', null and array() as "not set".
	 *
	 * Mirrors the ajsb-builder / ajs-slider helper convention.
	 *
	 * @param mixed  $settings Array to read from.
	 * @param string $key      Key to look up.
	 * @param mixed  $default  Fallback value.
	 * @return mixed
	 */
	function ajsb_contact_form_get( $settings, $key, $default = '' ) {
		if ( null === $key ) {
			return is_array( $settings ) ? $settings : $default;
		}

		// An array key is treated as a path, e.g. array( 'settings', 'submit_label' ).
		if ( is_array( $key ) ) {
			$value = $settings;
			foreach ( $key as $segment ) {
				if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
					return $default;
				}
				$value = $value[ $segment ];
			}
			return ( '' === $value || null === $value || array() === $value ) ? $default : $value;
		}

		if ( is_array( $settings ) && isset( $settings[ $key ] ) && '' !== $settings[ $key ] && null !== $settings[ $key ] && array() !== $settings[ $key ] ) {
			return $settings[ $key ];
		}
		return $default;
	}
}

if ( ! function_exists( 'ajsb_contact_form_humanize' ) ) {
	/**
	 * Turn a field slug into a readable label.
	 *
	 * @param string $slug Field name.
	 * @return string
	 */
	function ajsb_contact_form_humanize( $slug ) {
		$slug = str_replace( array( '-', '_' ), ' ', (string) $slug );
		$slug = preg_replace( '/\s+/', ' ', $slug );
		return trim( ucwords( strtolower( $slug ) ) );
	}
}

if ( ! function_exists( 'ajsb_contact_form_bool' ) ) {
	/**
	 * Loose boolean check used for checkbox-style settings and form flags.
	 *
	 * @param mixed $value Value to test.
	 * @return bool
	 */
	function ajsb_contact_form_bool( $value ) {
		return ! empty( $value ) && ! in_array( $value, array( '0', 'false', 'off', 'no', 'none' ), true );
	}
}

if ( ! function_exists( 'ajsb_contact_form_uid' ) ) {
	/**
	 * Generate a unique, URL-safe id (used for field ids and form instances).
	 *
	 * @param string $prefix Optional prefix.
	 * @return string
	 */
	function ajsb_contact_form_uid( $prefix = '' ) {
		return $prefix . substr( md5( wp_generate_password( 20, true, true ) . microtime( true ) . wp_rand() ), 0, 10 );
	}
}
