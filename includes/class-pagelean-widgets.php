<?php
/**
 * Widget usage scanner and "disable unused widgets in the editor".
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Widgets.
 */
class PageLean_Widgets {

	const USAGE_OPTION = 'pagelean_widget_usage';

	/**
	 * When true, disabled widgets are not removed (used to list all widgets).
	 *
	 * @var bool
	 */
	public static $bypass = false;

	/**
	 * Internal Elementor widget types that must never be unregistered.
	 * "common*" hold the Advanced tab controls of every widget: removing
	 * them makes the editor fail with a fatal error.
	 *
	 * @var string[]
	 */
	const PROTECTED_WIDGETS = array( 'common', 'common-base', 'common-optimized', 'inner-section' );

	/**
	 * May this widget type be hidden?
	 *
	 * @param string $name Widget type.
	 * @return bool
	 */
	public static function can_hide( $name ) {
		$name = (string) $name;
		return '' !== $name && 0 !== strpos( $name, 'common' ) && ! in_array( $name, self::PROTECTED_WIDGETS, true );
	}

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'unregister' ), 9999 );
	}

	/**
	 * Unregister disabled widgets in the editor only, so pages on the front end
	 * always render exactly as before.
	 *
	 * @param object $manager Elementor widgets manager.
	 */
	public static function unregister( $manager ) {
		if ( self::$bypass || ! is_object( $manager ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only context check.
		$editor_context = is_admin() || isset( $_GET['elementor-preview'] );
		if ( ! $editor_context ) {
			return;
		}
		$disabled = (array) PageLean_Plugin::get( 'disabled_widgets' );
		foreach ( $disabled as $name ) {
			if ( ! self::can_hide( $name ) ) {
				continue;
			}
			if ( method_exists( $manager, 'unregister' ) ) {
				$manager->unregister( $name );
			} elseif ( method_exists( $manager, 'unregister_widget_type' ) ) {
				$manager->unregister_widget_type( $name );
			}
		}
	}

	/**
	 * Scan one batch of Elementor documents.
	 *
	 * @param int $after_id Continue after this post ID (0 = start).
	 * @return array Progress.
	 */
	public static function scan_batch( $after_id ) {
		global $wpdb;
		$after_id = absint( $after_id );
		$usage    = get_option( self::USAGE_OPTION, array() );
		if ( 0 === $after_id || ! is_array( $usage ) || empty( $usage['running'] ) ) {
			$usage = array(
				'counts'  => array(),
				'pages'   => array(),
				'scanned' => 0,
				'running' => 1,
				'time'    => 0,
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched scan, ordered by ID.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT m.post_id, m.meta_value FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type <> %s AND p.post_status <> %s AND m.post_id > %d ORDER BY m.post_id ASC LIMIT %d',
				$wpdb->postmeta,
				$wpdb->posts,
				'_elementor_data',
				'revision',
				'trash',
				$after_id,
				20
			),
			ARRAY_A
		);

		$last = $after_id;
		foreach ( $rows as $row ) {
			$last = (int) $row['post_id'];
			++$usage['scanned'];
			$data = json_decode( (string) $row['meta_value'], true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$found = array();
			self::walk( $data, $found );
			foreach ( $found as $name => $count ) {
				if ( ! isset( $usage['counts'][ $name ] ) ) {
					$usage['counts'][ $name ] = 0;
					$usage['pages'][ $name ]  = array();
				}
				$usage['counts'][ $name ] += $count;
				if ( count( $usage['pages'][ $name ] ) < 10 ) {
					$usage['pages'][ $name ][] = $last;
				}
			}
		}

		$done = count( $rows ) < 20;
		if ( $done ) {
			$usage['running'] = 0;
			$usage['time']    = time();
			arsort( $usage['counts'] );
		}
		update_option( self::USAGE_OPTION, $usage, false );

		return array(
			'last'    => $last,
			'scanned' => $usage['scanned'],
			'done'    => $done,
		);
	}

	/**
	 * Collect widget types from Elementor element tree.
	 *
	 * @param array $elements Elements.
	 * @param array $found    Counts (by reference).
	 */
	private static function walk( array $elements, array &$found ) {
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['elType'] ) && 'widget' === $el['elType'] && ! empty( $el['widgetType'] ) ) {
				$name = sanitize_key( $el['widgetType'] );
				if ( ! isset( $found[ $name ] ) ) {
					$found[ $name ] = 0;
				}
				++$found[ $name ];
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::walk( $el['elements'], $found );
			}
		}
	}

	/**
	 * Usage data for the UI: every registered widget with its count.
	 *
	 * @return array
	 */
	public static function report() {
		$usage      = get_option( self::USAGE_OPTION, array() );
		$registered = PageLean_Elementor::registered_widgets();
		$counts     = isset( $usage['counts'] ) ? (array) $usage['counts'] : array();
		$pages      = isset( $usage['pages'] ) ? (array) $usage['pages'] : array();
		$disabled   = (array) PageLean_Plugin::get( 'disabled_widgets' );

		$rows = array();
		foreach ( $registered as $name => $title ) {
			$rows[ $name ] = array(
				'name'     => $name,
				'title'    => $title,
				'count'    => isset( $counts[ $name ] ) ? (int) $counts[ $name ] : 0,
				'pages'    => isset( $pages[ $name ] ) ? array_map( 'intval', $pages[ $name ] ) : array(),
				'disabled' => in_array( $name, $disabled, true ),
			);
		}
		// Disabled widgets are always listed so they can be enabled again.
		foreach ( $disabled as $name ) {
			if ( self::can_hide( $name ) && ! isset( $rows[ $name ] ) ) {
				$rows[ $name ] = array(
					'name'     => $name,
					'title'    => $name,
					'count'    => isset( $counts[ $name ] ) ? (int) $counts[ $name ] : 0,
					'pages'    => isset( $pages[ $name ] ) ? array_map( 'intval', $pages[ $name ] ) : array(),
					'disabled' => true,
				);
			}
		}
		// Widgets used in content but not registered (plugin removed?).
		foreach ( $counts as $name => $count ) {
			if ( ! isset( $rows[ $name ] ) ) {
				$rows[ $name ] = array(
					'name'     => $name,
					'title'    => $name,
					'count'    => (int) $count,
					'pages'    => isset( $pages[ $name ] ) ? array_map( 'intval', $pages[ $name ] ) : array(),
					'disabled' => in_array( $name, $disabled, true ),
					'missing'  => true,
				);
			}
		}
		uasort(
			$rows,
			static function ( $a, $b ) {
				$diff = $b['count'] <=> $a['count'];
				return 0 !== $diff ? $diff : strcmp( $a['name'], $b['name'] );
			}
		);

		return array(
			'rows'    => array_values( $rows ),
			'scanned' => isset( $usage['scanned'] ) ? (int) $usage['scanned'] : 0,
			'time'    => isset( $usage['time'] ) ? (int) $usage['time'] : 0,
		);
	}
}
