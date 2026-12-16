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
			// Only widgets a user can pick from the editor panel. Internal types
			// ("common", floating buttons, link in bio…) are not listed.
			if ( ! PageLean_Widgets::can_hide( $name ) || ( is_object( $widget ) && method_exists( $widget, 'show_in_panel' ) && ! $widget->show_in_panel() ) ) {
				continue;
			}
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
	 * Read Elementor performance-related settings.
	 * "value" is what is stored in the database (null = not set), "effective"
	 * is what Elementor actually uses (its default when nothing is stored).
	 *
	 * @return array[] List of checks.
	 */
	public static function performance_settings() {
		$checks = array(
			array(
				'option'  => 'elementor_css_print_method',
				'label'   => __( 'CSS print method', 'pagelean' ),
				'default' => 'external',
				'good'    => array( 'external' ),
				'advice'  => __( 'External files can be cached by the browser. Elementor › Settings › Performance › CSS Print Method: External File.', 'pagelean' ),
			),
			array(
				'option'  => 'elementor_google_font',
				'label'   => __( 'Google Fonts', 'pagelean' ),
				'default' => '1',
				'good'    => array( '0' ),
				'advice'  => __( 'If your theme already provides fonts, turn off Google Fonts in Elementor › Settings › Advanced (or use the PageLean option).', 'pagelean' ),
			),
			array(
				'option'  => 'elementor_font_display',
				'label'   => __( 'Google Fonts display', 'pagelean' ),
				'default' => 'auto',
				'good'    => array( 'swap', 'optional' ),
				'advice'  => __( 'Use "swap" so text is visible while fonts load. Elementor › Settings › Advanced › Google Fonts Load.', 'pagelean' ),
			),
			array(
				'option'  => 'elementor_local_google_fonts',
				'label'   => __( 'Load Google Fonts locally', 'pagelean' ),
				'default' => '0',
				'good'    => array( '1', 'yes' ),
				'advice'  => __( 'Serving fonts from your own domain avoids an extra connection. Elementor › Settings › Performance › Load Google Fonts Locally.', 'pagelean' ),
			),
			array(
				'option'  => 'elementor_load_fa4_shim',
				'label'   => __( 'Font Awesome 4 support', 'pagelean' ),
				'default' => '',
				'good'    => array( '', 'no' ),
				'advice'  => __( 'The Font Awesome 4 shim is only needed for very old content. Elementor › Settings › Advanced › Load Font Awesome 4 Support: No.', 'pagelean' ),
			),
			array(
				'option'     => 'elementor_experiment-e_font_icon_svg',
				'label'      => __( 'Inline Font Icons (SVG)', 'pagelean' ),
				'experiment' => 'e_font_icon_svg',
				'good'       => array( 'active' ),
				'advice'     => __( 'Renders icons as inline SVG instead of loading whole icon fonts. Elementor › Settings › Features.', 'pagelean' ),
			),
			array(
				'option'     => 'elementor_experiment-e_optimized_markup',
				'label'      => __( 'Optimized Markup', 'pagelean' ),
				'experiment' => 'e_optimized_markup',
				'good'       => array( 'active' ),
				'advice'     => __( 'Removes extra wrapper elements and reduces DOM size. Elementor › Settings › Features.', 'pagelean' ),
			),
			array(
				'option'  => 'elementor_element_cache_ttl',
				'label'   => __( 'Element caching', 'pagelean' ),
				'default' => '24',
				'bad'     => array( 'disable' ),
				'advice'  => __( 'Element caching stores rendered widgets. Elementor › Settings › Performance › Element Caching.', 'pagelean' ),
			),
		);

		$out = array();
		foreach ( $checks as $check ) {
			$value     = get_option( $check['option'], null );
			$value     = null === $value ? null : (string) $value;
			$effective = $value;
			if ( ! empty( $check['experiment'] ) ) {
				$effective = self::experiment_state( $check['experiment'] );
			} elseif ( null === $value || ( '' === $value && '' !== $check['default'] ) ) {
				// Elementor falls back to its default when the option is missing or empty.
				$effective = $check['default'];
			}

			if ( null === $effective ) {
				$status = 'unknown';
			} elseif ( isset( $check['bad'] ) ) {
				$status = in_array( $effective, $check['bad'], true ) ? 'improve' : 'good';
			} else {
				$status = in_array( $effective, $check['good'], true ) ? 'good' : 'improve';
			}
			$out[] = array(
				'label'     => $check['label'],
				'option'    => $check['option'],
				'value'     => $value,
				'effective' => $effective,
				'status'    => $status,
				'advice'    => $check['advice'],
			);
		}
		return $out;
	}

	/**
	 * Real state of an Elementor feature ("experiment"), taking its default into account.
	 *
	 * @param string $feature Feature name.
	 * @return string|null "active", "inactive" or null when it cannot be read.
	 */
	public static function experiment_state( $feature ) {
		if ( ! self::active() ) {
			return null;
		}
		$plugin = \Elementor\Plugin::$instance;
		if ( ! isset( $plugin->experiments ) || ! is_object( $plugin->experiments ) || ! method_exists( $plugin->experiments, 'is_feature_active' ) ) {
			return null;
		}
		if ( method_exists( $plugin->experiments, 'get_features' ) && null === $plugin->experiments->get_features( $feature ) ) {
			return null;
		}
		return $plugin->experiments->is_feature_active( $feature ) ? 'active' : 'inactive';
	}
}
