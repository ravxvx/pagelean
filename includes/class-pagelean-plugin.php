<?php
/**
 * Core: settings and bootstrapping.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class PageLean_Plugin {

	const OPTION = 'pagelean_settings';

	/**
	 * Default settings. Every optimisation is off until the user turns it on.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'mode'                  => 'test', // test = only administrators see optimisations, live = everyone.
			'unload_non_elementor'  => 0,
			'disable_google_fonts'  => 0,
			'remove_eicons'         => 0,
			'revisions_limit'       => 0,
			'disabled_widgets'      => array(),
			'hide_dashboard_widget' => 0,
			'exclude_ids'           => array(),
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::settings();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize and save settings.
	 *
	 * @param array $input Raw values.
	 * @return array Saved values.
	 */
	public static function save( array $input ) {
		$current = self::settings();
		$clean   = $current;

		if ( isset( $input['mode'] ) ) {
			$clean['mode'] = in_array( $input['mode'], array( 'test', 'live' ), true ) ? $input['mode'] : 'test';
		}
		foreach ( array( 'unload_non_elementor', 'disable_google_fonts', 'remove_eicons', 'hide_dashboard_widget' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$clean[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
			}
		}
		if ( isset( $input['revisions_limit'] ) ) {
			$clean['revisions_limit'] = max( 0, min( 100, absint( $input['revisions_limit'] ) ) );
		}
		if ( isset( $input['disabled_widgets'] ) ) {
			$clean['disabled_widgets'] = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $input['disabled_widgets'] ), array( 'PageLean_Widgets', 'can_hide' ) ) ) );
		}
		if ( isset( $input['exclude_ids'] ) ) {
			$ids                  = is_array( $input['exclude_ids'] ) ? $input['exclude_ids'] : preg_split( '/[\s,]+/', (string) $input['exclude_ids'] );
			$clean['exclude_ids'] = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		}

		update_option( self::OPTION, $clean, true );
		return $clean;
	}

	/**
	 * Activation: make sure the option exists (autoloaded, small).
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
		PageLean_Backups::install();
	}

	/**
	 * Boot components.
	 */
	public static function init() {
		PageLean_Optimizer::init();
		PageLean_Widgets::init();
		if ( is_admin() ) {
			PageLean_Admin::init();
		}
	}
}
