<?php
/**
 * Front-end optimisations. All of them are off by default and, in test mode,
 * only apply to logged-in administrators.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Optimizer.
 */
class PageLean_Optimizer {

	/**
	 * Cached decision for the current request.
	 *
	 * @var bool|null
	 */
	private static $apply = null;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'wp_revisions_to_keep', array( __CLASS__, 'revisions_to_keep' ), 20, 2 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ), 100 );

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'wp', array( __CLASS__, 'setup_front' ) );
	}

	/**
	 * Register front-end hooks once the query is known.
	 */
	public static function setup_front() {
		if ( ! self::should_apply() ) {
			return;
		}
		$s = PageLean_Plugin::settings();

		if ( ! empty( $s['disable_google_fonts'] ) ) {
			add_filter( 'elementor/frontend/print_google_fonts', '__return_false' );
		}
		if ( ! empty( $s['remove_eicons'] ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'remove_eicons' ), PHP_INT_MAX );
			add_action( 'wp_footer', array( __CLASS__, 'remove_eicons' ), 1 );
		}
		if ( ! empty( $s['unload_non_elementor'] ) && self::can_unload_here() ) {
			add_action( 'wp_print_styles', array( __CLASS__, 'unload_elementor_styles' ), 1 );
			add_action( 'wp_print_scripts', array( __CLASS__, 'unload_elementor_scripts' ), 1 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'unload_elementor_styles' ), 1 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'unload_elementor_scripts' ), 1 );
		}
	}

	/**
	 * Should optimisations apply to this request?
	 *
	 * @return bool
	 */
	public static function should_apply() {
		if ( null !== self::$apply ) {
			return self::$apply;
		}
		self::$apply = false;

		if ( is_admin() || is_customize_preview() || is_feed() || is_embed() ) {
			return false;
		}
		// Never touch the Elementor editor or its preview frame.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only checks of the request context.
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) || ( isset( $_GET['action'] ) && 'elementor' === $_GET['action'] ) ) {
			return false;
		}
		// phpcs:enable
		if ( PageLean_Audit::is_preview_request() ) {
			self::$apply = true;
			return true;
		}
		$mode        = PageLean_Plugin::get( 'mode' );
		self::$apply = ( 'live' === $mode ) || current_user_can( 'manage_options' );
		return self::$apply;
	}

	/**
	 * May Elementor assets be removed on the current page?
	 *
	 * @return bool
	 */
	public static function can_unload_here() {
		if ( ! PageLean_Elementor::active() ) {
			return false;
		}
		// Header, footer, archive or popup templates can load Elementor anywhere.
		if ( PageLean_Elementor::has_site_wide_templates() ) {
			return false;
		}
		if ( is_singular() ) {
			$id = (int) get_queried_object_id();
			if ( in_array( $id, array_map( 'intval', (array) PageLean_Plugin::get( 'exclude_ids' ) ), true ) ) {
				return false;
			}
			if ( 'elementor_library' === get_post_type( $id ) || PageLean_Elementor::is_built_with_elementor( $id ) ) {
				return false;
			}
			$post = get_post( $id );
			if ( $post && false !== strpos( (string) $post->post_content, '[elementor-template' ) ) {
				return false;
			}
		}
		/**
		 * Filter whether PageLean may unload Elementor assets on this request.
		 *
		 * @param bool $can True when the page does not use Elementor.
		 */
		return (bool) apply_filters( 'pagelean_can_unload_elementor', true );
	}

	/**
	 * Dequeue Elementor styles.
	 */
	public static function unload_elementor_styles() {
		self::dequeue_matching( wp_styles(), 'style' );
	}

	/**
	 * Dequeue Elementor scripts.
	 */
	public static function unload_elementor_scripts() {
		self::dequeue_matching( wp_scripts(), 'script' );
	}

	/**
	 * Dequeue every queued handle whose file belongs to Elementor.
	 *
	 * @param WP_Dependencies $deps Dependencies object.
	 * @param string          $type style|script.
	 */
	private static function dequeue_matching( $deps, $type ) {
		if ( ! $deps instanceof WP_Dependencies ) {
			return;
		}
		$markers = PageLean_Audit::elementor_url_markers();
		foreach ( (array) $deps->queue as $handle ) {
			if ( ! isset( $deps->registered[ $handle ] ) ) {
				continue;
			}
			$src = (string) $deps->registered[ $handle ]->src;
			if ( '' !== $src && PageLean_Audit::is_elementor_url( $src, $markers ) ) {
				if ( 'style' === $type ) {
					wp_dequeue_style( $handle );
				} else {
					wp_dequeue_script( $handle );
				}
			}
		}
	}

	/**
	 * Remove the Elementor editor icon font (eicons) for visitors.
	 */
	public static function remove_eicons() {
		wp_dequeue_style( 'elementor-icons' );
	}

	/**
	 * Limit revisions for Elementor pages.
	 *
	 * @param int     $num  Revisions to keep.
	 * @param WP_Post $post Post.
	 * @return int
	 */
	public static function revisions_to_keep( $num, $post ) {
		$limit = (int) PageLean_Plugin::get( 'revisions_limit' );
		if ( $limit > 0 && $post instanceof WP_Post && PageLean_Elementor::is_built_with_elementor( $post->ID ) ) {
			if ( $num < 0 || $num > $limit ) {
				return $limit;
			}
		}
		return $num;
	}

	/**
	 * Remove the Elementor dashboard widget.
	 */
	public static function dashboard() {
		if ( PageLean_Plugin::get( 'hide_dashboard_widget' ) ) {
			remove_meta_box( 'e-dashboard-overview', 'dashboard', 'normal' );
		}
	}
}
