<?php
/**
 * Site-wide Elementor health numbers (read-only queries).
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Health stats.
 */
class PageLean_Health {

	/**
	 * Collect stats. All values are counted from the database or the file system.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate read-only stats, computed on request in the admin.
		$stats = array();

		$stats['elementor_posts'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT m.post_id) FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type NOT IN (%s, %s) AND p.post_status <> %s',
				$wpdb->postmeta,
				$wpdb->posts,
				'_elementor_edit_mode',
				'builder',
				'revision',
				'elementor_library',
				'trash'
			)
		);

		$stats['elementor_revisions'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i r INNER JOIN %i m ON m.post_id = r.post_parent AND m.meta_key = %s AND m.meta_value = %s WHERE r.post_type = %s',
				$wpdb->posts,
				$wpdb->postmeta,
				'_elementor_edit_mode',
				'builder',
				'revision'
			)
		);

		$stats['all_revisions'] = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, 'revision' )
		);

		$stats['elementor_data_bytes'] = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COALESCE(SUM(LENGTH(meta_value)),0) FROM %i WHERE meta_key = %s', $wpdb->postmeta, '_elementor_data' )
		);

		$stats['revision_data_bytes'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(LENGTH(m.meta_value)),0) FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s',
				$wpdb->postmeta,
				$wpdb->posts,
				'_elementor_data',
				'revision'
			)
		);

		$stats['orphan_meta'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i m LEFT JOIN %i p ON p.ID = m.post_id WHERE p.ID IS NULL AND m.meta_key LIKE %s',
				$wpdb->postmeta,
				$wpdb->posts,
				$wpdb->esc_like( '_elementor' ) . '%'
			)
		);

		$stats['trashed_templates'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status IN (%s, %s)',
				$wpdb->posts,
				'elementor_library',
				'trash',
				'auto-draft'
			)
		);

		$stats['expired_transients'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s AND option_value < %d',
				$wpdb->options,
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);

		$autoload_values = function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
		$autoload_values = array_values( array_slice( (array) $autoload_values, 0, 4 ) );
		$autoload_values = array_pad( $autoload_values, 4, $autoload_values[0] );

		$stats['autoload_bytes'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM %i WHERE autoload IN (%s, %s, %s, %s)',
				$wpdb->options,
				$autoload_values[0],
				$autoload_values[1],
				$autoload_values[2],
				$autoload_values[3]
			)
		);

		$stats['autoload_elementor'] = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT option_name, LENGTH(option_value) AS bytes FROM %i WHERE option_name LIKE %s AND autoload IN (%s, %s, %s, %s) ORDER BY bytes DESC LIMIT 10',
				$wpdb->options,
				$wpdb->esc_like( 'elementor' ) . '%',
				$autoload_values[0],
				$autoload_values[1],
				$autoload_values[2],
				$autoload_values[3]
			),
			ARRAY_A
		);
		// phpcs:enable

		$files                  = self::css_files();
		$stats['css_files']     = $files['count'];
		$stats['css_bytes']     = $files['bytes'];
		$stats['settings']      = PageLean_Elementor::performance_settings();
		$stats['elementor']     = PageLean_Elementor::version();
		$stats['elementor_pro'] = PageLean_Elementor::pro_version();
		$stats['site_wide']     = PageLean_Elementor::has_site_wide_templates();

		return $stats;
	}

	/**
	 * Count Elementor generated CSS files.
	 *
	 * @return array
	 */
	public static function css_files() {
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'elementor/css';
		$out     = array(
			'count' => 0,
			'bytes' => 0,
		);
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		$files = glob( $dir . '/*.css' );
		if ( ! $files ) {
			return $out;
		}
		foreach ( $files as $file ) {
			++$out['count'];
			$out['bytes'] += (int) filesize( $file );
		}
		return $out;
	}
}
