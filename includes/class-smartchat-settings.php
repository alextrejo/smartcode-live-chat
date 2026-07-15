<?php
/**
 * Plugin Settings.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Settings
 */
class SmartChat_Settings {

	/**
	 * Option key.
	 */
	const OPTION_KEY = 'smartchat_settings';

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$defaults = array(
			'position'        => 'bottom-right',
			'welcome_message' => __( 'Hello! How can we help you today?', 'smartcode-live-chat' ),
			'offline_message' => __( 'We are currently offline. Please leave us a message.', 'smartcode-live-chat' ),
			'email_recipients' => '',
			'show_on'         => 'all',
			'selected_pages'  => array(),
			'primary_color'   => '#2563eb',
		);
		$saved = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$settings = self::get_all();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Save settings array.
	 *
	 * @param array $data Settings data.
	 */
	public static function save( $data ) {
		$data     = self::sanitize_input( $data );
		$settings = array(
			'position'         => in_array( $data['position'] ?? '', array( 'bottom-left', 'bottom-right' ), true ) ? $data['position'] : 'bottom-right',
			'welcome_message'  => $data['welcome_message'] ?? '',
			'offline_message'  => $data['offline_message'] ?? '',
			'email_recipients' => $data['email_recipients'] ?? '',
			'show_on'          => in_array( $data['show_on'] ?? '', array( 'all', 'selected' ), true ) ? $data['show_on'] : 'all',
			'selected_pages'   => $data['selected_pages'] ?? array(),
			'primary_color'    => $data['primary_color'] ?? '#2563eb',
		);

		// Hook to add extra settings.
		$settings = apply_filters( 'smartchat_save_settings', $settings, $data );

		update_option( self::OPTION_KEY, $settings );
	}

	/**
	 * Sanitize settings input before saving or passing to filters.
	 *
	 * @param array $data Settings input data.
	 * @return array
	 */
	public static function sanitize_input( $data ) {
		if ( ! is_array( $data ) ) {
			return array();
		}

		$sanitized = self::sanitize_input_values( $data );

		$sanitized['position']         = in_array( $sanitized['position'] ?? '', array( 'bottom-left', 'bottom-right' ), true ) ? $sanitized['position'] : 'bottom-right';
		$sanitized['welcome_message']  = sanitize_textarea_field( self::get_scalar_input( $data, 'welcome_message' ) );
		$sanitized['offline_message']  = sanitize_textarea_field( self::get_scalar_input( $data, 'offline_message' ) );
		$sanitized['email_recipients'] = sanitize_textarea_field( self::get_scalar_input( $data, 'email_recipients' ) );
		$sanitized['show_on']          = in_array( $sanitized['show_on'] ?? '', array( 'all', 'selected' ), true ) ? $sanitized['show_on'] : 'all';
		$sanitized['selected_pages']   = array_map( 'absint', (array) ( $data['selected_pages'] ?? array() ) );
		$sanitized['primary_color']    = self::sanitize_hex_color( self::get_scalar_input( $data, 'primary_color', '#2563eb' ) );

		return $sanitized;
	}

	/**
	 * Recursively sanitize arbitrary settings input for extension filters.
	 *
	 * @param mixed $value Input value.
	 * @return mixed
	 */
	private static function sanitize_input_values( $value ) {
		if ( is_array( $value ) ) {
			$sanitized = array();

			foreach ( $value as $key => $item ) {
				$sanitized[ sanitize_key( $key ) ] = self::sanitize_input_values( $item );
			}

			return $sanitized;
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Get a scalar input value by key.
	 *
	 * @param array  $data    Input data.
	 * @param string $key     Input key.
	 * @param string $default Default value.
	 * @return string
	 */
	private static function get_scalar_input( array $data, string $key, string $default = '' ): string {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : $default;
	}

	/**
	 * Get email recipients as array.
	 *
	 * @return string[]
	 */
	public static function get_email_recipients() {
		$raw = self::get( 'email_recipients', '' );
		$emails = array_map( 'trim', explode( "\n", $raw ) );
		return array_filter( $emails, 'is_email' );
	}

	/**
	 * Check if the chat box should be shown on the current page.
	 *
	 * @return bool
	 */
	public static function should_show_on_current_page() {
		$show_on = self::get( 'show_on', 'all' );
		if ( 'all' === $show_on ) {
			return true;
		}
		// 'selected' pages.
		$pages = self::get( 'selected_pages', array() );
		return in_array( get_queried_object_id(), array_map( 'intval', $pages ), true );
	}

	/**
	 * Sanitize a hex color value. Returns the default if invalid.
	 *
	 * @param string $color    Raw color string.
	 * @param string $default  Fallback hex color.
	 * @return string
	 */
	private static function sanitize_hex_color( string $color, string $default = '#2563eb' ): string {
		$color = trim( $color );
		if ( preg_match( '/^#([0-9a-fA-F]{3}){1,2}$/', $color ) ) {
			return strtolower( $color );
		}
		return $default;
	}
}
