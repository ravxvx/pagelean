<?php
/**
 * Elementor detection helpers. Every call is defensive so the plugin
 * never fatals when Elementor changes or is missing.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor helpers.
 */
class PageLean_Elementor {

	/**
	 * Is Elementor loaded?
	 *
	 * @return bool
	 */
	public static function active() {
		return defined( 'ELEMENTOR_VERSION' ) && class_exists( '\Elementor\Plugin' );
	}

	/**
	 * Elementor version or empty string.
	 *
	 * @return string
	 */
	public static function version() {
		return defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '';
	}

	/**
	 * Elementor Pro version or empty string.
	 *
	 * @return string
	 */
	public static function pro_version() {
		return defined( 'ELEMENTOR_PRO_VERSION' ) ? (string) ELEMENTOR_PRO_VERSION : '';
	}

	/**
	 * Was this post built with Elementor?
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_built_with_elementor( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return false;
		}
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Are there published Elementor theme templates (header, footer, single,
	 * archive, popup…) or display conditions that may load Elementor on any page?
	 *
	 * @return bool
	 */
	public static function has_site_wide_templates() {
		$conditions = get_option( 'elementor_pro_theme_builder_conditions', array() );
		if ( ! empty( $conditions ) ) {
			return true;
		}

		$cached = wp_cache_get( 'pagelean_site_wide_templates', 'pagelean' );
		if ( false !== $cached ) {
			return (bool) $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'elementor_library',
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small, cached lookup.
				'meta_query'             => array(
					array(
						'key'     => '_elementor_template_type',
						'value'   => array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'popup', 'loop-item' ),
						'compare' => 'IN',
					),
				),
			)
		);
		$found = ! empty( $query->posts );
		wp_cache_set( 'pagelean_site_wide_templates', $found ? 1 : 0, 'pagelean', HOUR_IN_SECONDS );
		return $found;
	}

	/**
	 * Clear Elementor's generated CSS and data cache using Elementor's own API.
	 *
	 * @return bool True when Elementor did the work.
	 */
	public static function clear_cache() {
		if ( ! self::active() ) {
			return false;
		}
		$plugin = \Elementor\Plugin::$instance;
		if ( isset( $plugin->files_manager ) && is_object( $plugin->files_manager ) && method_exists( $plugin->files_manager, 'clear_cache' ) ) {
			$plugin->files_manager->clear_cache();
			return true;
		}
		return false;
	}

	/**
	 * Registered widget types as name => title.
	 *
	 * @return array
	 */
	public static function registered_widgets() {
		if ( ! self::active() ) {
			return array();
		}
		$plugin = \Elementor\Plugin::$instance;
		if ( ! isset( $plugin->widgets_manager ) || ! is_object( $plugin->widgets_manager ) ) {
			return array();
		}
		$manager = $plugin->widgets_manager;
		$types   = array();
		if ( method_exists( $manager, 'get_widget_types' ) ) {
			// Make sure our own filter does not hide disabled widgets from this list.
			PageLean_Widgets::$bypass = true;
			$types                    = (array) $manager->get_widget_types();
			PageLean_Widgets::$bypass = false;
		}
		$out = array();
		foreach ( $types as $name => $widget ) {
			$title = $name;
			if ( is_object( $widget ) && method_exists( $widget, 'get_title' ) ) {
				$title = (string) $widget->get_title();
			}
			$out[ sanitize_key( $name ) ] = $title;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Read Elementor performance-related settings that are stored in options.
	 * Returns only facts read from the database; "null" means not set (Elementor default).
	 *
	 * @return array[] List of checks.
	 */
	public static function performance_settings() {
		$checks = array(
			array(
				'option'   => 'elementor_css_print_method',
				'label'    => __( 'CSS print method', 'pagelean' ),
				'good'     => array( 'external' ),
				'advice'   => __( 'External files can be cached by the browser. Elementor › Settings › Performance › CSS Print Method: External File.', 'pagelean' ),
				'unset_ok' => true,
			),
			array(
				'option'   => 'elementor_google_font',
				'label'    => __( 'Google Fonts', 'pagelean' ),
				'good'     => array( '0' ),
				'advice'   => __( 'If your theme already provides fonts, turn off Google Fonts in Elementor › Settings › Advanced (or use the PageLean option).', 'pagelean' ),
				'unset_ok' => false,
			),
			array(
				'option'   => 'elementor_font_display',
				'label'    => __( 'Google Fonts display', 'pagelean' ),
				'good'     => array( 'swap', 'optional' ),
				'advice'   => __( 'Use "swap" so text is visible while fonts load. Elementor › Settings › Advanced › Google Fonts Load.', 'pagelean' ),
				'unset_ok' => false,
			),
			array(
				'option'   => 'elementor_local_google_fonts',
				'label'    => __( 'Load Google Fonts locally', 'pagelean' ),
				'good'     => array( '1', 'yes' ),
				'advice'   => __( 'Serving fonts from your own domain avoids an extra connection. Elementor › Settings › Performance › Load Google Fonts Locally.', 'pagelean' ),
				'unset_ok' => false,
			),
			array(
				'option'   => 'elementor_load_fa4_shim',
				'label'    => __( 'Font Awesome 4 support', 'pagelean' ),
				'good'     => array( '', 'no' ),
				'advice'   => __( 'The Font Awesome 4 shim is only needed for very old content. Elementor › Settings › Advanced › Load Font Awesome 4 Support: No.', 'pagelean' ),
				'unset_ok' => true,
			),
			array(
				'option'   => 'elementor_experiment-e_font_icon_svg',
				'label'    => __( 'Inline Font Icons (SVG)', 'pagelean' ),
				'good'     => array( 'active' ),
				'advice'   => __( 'Renders icons as inline SVG instead of loading whole icon fonts. Elementor › Settings › Features.', 'pagelean' ),
				'unset_ok' => false,
			),
			array(
				'option'   => 'elementor_experiment-e_optimized_markup',
				'label'    => __( 'Optimized Markup', 'pagelean' ),
				'good'     => array( 'active' ),
				'advice'   => __( 'Removes extra wrapper elements and reduces DOM size. Elementor › Settings › Features.', 'pagelean' ),
				'unset_ok' => false,
			),
			array(
				'option'   => 'elementor_element_cache_ttl',
				'label'    => __( 'Element caching', 'pagelean' ),
				'good'     => array( '1', '6', '12', '24', '48', '168', '720' ),
				'advice'   => __( 'Element caching stores rendered widgets. Elementor › Settings › Performance › Element Caching.', 'pagelean' ),
				'unset_ok' => false,
			),
		);

		$out = array();
		foreach ( $checks as $check ) {
			$value = get_option( $check['option'], null );
			if ( null === $value ) {
				$status = $check['unset_ok'] ? 'good' : 'unknown';
			} else {
				$status = in_array( (string) $value, $check['good'], true ) ? 'good' : 'improve';
			}
			$out[] = array(
				'label'  => $check['label'],
				'option' => $check['option'],
				'value'  => null === $value ? null : (string) $value,
				'status' => $status,
				'advice' => $check['advice'],
			);
		}
		return $out;
	}
}
