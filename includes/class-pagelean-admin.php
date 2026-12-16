<?php
/**
 * Admin screens and AJAX handlers.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class PageLean_Admin {

	const SLUG = 'pagelean';
	const CAP  = 'manage_options';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_pagelean_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_pagelean_backup', array( __CLASS__, 'handle_backup' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PAGELEAN_FILE ), array( __CLASS__, 'action_links' ) );

		foreach ( array( 'audit', 'cleanup', 'scan' ) as $action ) {
			add_action( 'wp_ajax_pagelean_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'PageLean', 'pagelean' ),
			__( 'PageLean', 'pagelean' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-performance',
			59
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Dashboard', 'pagelean' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueue admin assets on our page only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'pagelean-admin', PAGELEAN_URL . 'assets/admin.css', array(), PAGELEAN_VERSION );
		wp_enqueue_script( 'pagelean-admin', PAGELEAN_URL . 'assets/admin.js', array( 'wp-i18n' ), PAGELEAN_VERSION, true );
		wp_set_script_translations( 'pagelean-admin', 'pagelean' );
		wp_localize_script(
			'pagelean-admin',
			'PageLeanAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'pagelean_ajax' ),
			)
		);
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private static function tab() {
		$tabs = array_keys( self::tabs() );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		return in_array( $tab, $tabs, true ) ? $tab : 'overview';
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'overview' => __( 'Overview', 'pagelean' ),
			'audit'    => __( 'Page speed audit', 'pagelean' ),
			'speed'    => __( 'Speed settings', 'pagelean' ),
			'widgets'  => __( 'Widgets', 'pagelean' ),
			'cleanup'  => __( 'Cleanup', 'pagelean' ),
			'backups'  => __( 'Backups', 'pagelean' ),
		);
	}

	/**
	 * Page URL for a tab.
	 *
	 * @param string $tab Tab.
	 * @param array  $args Extra args.
	 * @return string
	 */
	public static function url( $tab, $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Render page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab = self::tab();
		echo '<div class="wrap pagelean">';
		echo '<h1 class="pagelean-title"><span class="dashicons dashicons-performance" aria-hidden="true"></span> ' . esc_html__( 'PageLean – Elementor Speed Optimizer & Cleanup', 'pagelean' ) . '</h1>';

		self::notices();

		if ( ! PageLean_Elementor::active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Elementor is not active. The page audit works on any site, but cleanup of Elementor data, widget tools and asset unloading need Elementor.', 'pagelean' ) . '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'PageLean sections', 'pagelean' ) . '">';
		foreach ( self::tabs() as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				$key === $tab ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav><div class="pagelean-body">';

		switch ( $tab ) {
			case 'audit':
				self::render_audit();
				break;
			case 'speed':
				self::render_speed();
				break;
			case 'widgets':
				self::render_widgets();
				break;
			case 'cleanup':
				self::render_cleanup();
				break;
			case 'backups':
				self::render_backups();
				break;
			default:
				self::render_overview();
		}
		echo '</div></div>';
	}

	/**
	 * Notices after redirects.
	 */
	private static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( empty( $_GET['pagelean_msg'] ) ) {
			return;
		}
		$msg = sanitize_key( wp_unslash( $_GET['pagelean_msg'] ) );
		// phpcs:enable
		$messages = array(
			'saved'    => __( 'Settings saved.', 'pagelean' ),
			'restored' => __( 'Backup restored. Items whose ID was already in use were skipped.', 'pagelean' ),
			'deleted'  => __( 'Backup deleted.', 'pagelean' ),
		);
		if ( isset( $messages[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $msg ] ) . '</p></div>';
		}
	}

	/**
	 * Card helper.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $note  Note.
	 * @param string $state good|warn|bad|''.
	 */
	private static function card( $label, $value, $note = '', $state = '' ) {
		echo '<div class="pagelean-card ' . esc_attr( $state ? 'is-' . $state : '' ) . '">';
		echo '<div class="pagelean-card-label">' . esc_html( $label ) . '</div>';
		echo '<div class="pagelean-card-value">' . esc_html( $value ) . '</div>';
		if ( $note ) {
			echo '<div class="pagelean-card-note">' . esc_html( $note ) . '</div>';
		}
		echo '</div>';
	}

	/**
	 * Overview tab.
	 */
	private static function render_overview() {
		$s = PageLean_Health::stats();

		echo '<p class="pagelean-intro">' . esc_html__( 'All numbers below are counted from your database and files right now. Nothing is estimated.', 'pagelean' ) . '</p>';

		echo '<div class="pagelean-cards">';
		self::card( __( 'Elementor', 'pagelean' ), $s['elementor'] ? $s['elementor'] : __( 'Not active', 'pagelean' ), $s['elementor_pro'] ? sprintf( /* translators: %s: version. */ __( 'Pro %s', 'pagelean' ), $s['elementor_pro'] ) : '' );
		self::card( __( 'Pages built with Elementor', 'pagelean' ), number_format_i18n( $s['elementor_posts'] ) );
		self::card(
			__( 'Elementor revisions', 'pagelean' ),
			number_format_i18n( $s['elementor_revisions'] ),
			/* translators: %s: size. */
			sprintf( __( 'Layout data in revisions: %s', 'pagelean' ), size_format( $s['revision_data_bytes'], 1 ) ),
			$s['elementor_revisions'] > max( 50, $s['elementor_posts'] * 10 ) ? 'warn' : ''
		);
		self::card( __( 'Elementor layout data', 'pagelean' ), size_format( $s['elementor_data_bytes'], 1 ), __( 'All _elementor_data rows, revisions included', 'pagelean' ) );
		self::card( __( 'Leftover data of deleted posts', 'pagelean' ), number_format_i18n( $s['orphan_meta'] ), __( 'Orphaned Elementor meta rows', 'pagelean' ), $s['orphan_meta'] > 0 ? 'warn' : 'good' );
		self::card(
			__( 'Autoloaded options', 'pagelean' ),
			size_format( $s['autoload_bytes'], 1 ),
			__( 'Loaded on every request. Above 800 KB slows every page.', 'pagelean' ),
			$s['autoload_bytes'] > 800 * 1024 ? 'bad' : ( $s['autoload_bytes'] > 500 * 1024 ? 'warn' : 'good' )
		);
		self::card(
			__( 'Generated CSS files', 'pagelean' ),
			number_format_i18n( $s['css_files'] ),
			size_format( $s['css_bytes'], 1 )
		);
		self::card( __( 'Expired transients', 'pagelean' ), number_format_i18n( $s['expired_transients'] ), '', $s['expired_transients'] > 100 ? 'warn' : '' );
		echo '</div>';

		echo '<h2>' . esc_html__( 'Elementor performance settings', 'pagelean' ) . '</h2>';
		echo '<p>' . esc_html__( 'Read from your Elementor settings. PageLean does not change them – follow the advice in Elementor › Settings.', 'pagelean' ) . '</p>';
		echo '<table class="widefat striped pagelean-table"><thead><tr><th>' . esc_html__( 'Setting', 'pagelean' ) . '</th><th>' . esc_html__( 'Current value', 'pagelean' ) . '</th><th>' . esc_html__( 'Status', 'pagelean' ) . '</th><th>' . esc_html__( 'Advice', 'pagelean' ) . '</th></tr></thead><tbody>';
		$labels = array(
			'good'    => __( 'Good', 'pagelean' ),
			'improve' => __( 'Can be improved', 'pagelean' ),
			'unknown' => __( 'Unknown', 'pagelean' ),
		);
		foreach ( $s['settings'] as $row ) {
			echo '<tr><td>' . esc_html( $row['label'] ) . '<br><code>' . esc_html( $row['option'] ) . '</code></td>';
			$effective = isset( $row['effective'] ) ? $row['effective'] : null;
			if ( null !== $effective && $effective !== $row['value'] ) {
				$current = '<code>' . esc_html( '' === $effective ? '""' : $effective ) . '</code> <em>' . esc_html__( '(Elementor default)', 'pagelean' ) . '</em>';
			} elseif ( null === $row['value'] ) {
				$current = '<em>' . esc_html__( 'not set', 'pagelean' ) . '</em>';
			} else {
				$current = '<code>' . esc_html( '' === $row['value'] ? '""' : $row['value'] ) . '</code>';
			}
			echo '<td>' . wp_kses( $current, array( 'code' => array(), 'em' => array() ) ) . '</td>';
			echo '<td><span class="pagelean-badge is-' . esc_attr( $row['status'] ) . '">' . esc_html( $labels[ $row['status'] ] ) . '</span></td>';
			echo '<td>' . esc_html( $row['advice'] ) . '</td></tr>';
		}
		echo '</tbody></table>';

		if ( ! empty( $s['autoload_elementor'] ) ) {
			echo '<h2>' . esc_html__( 'Largest autoloaded Elementor options', 'pagelean' ) . '</h2>';
			echo '<table class="widefat striped pagelean-table"><thead><tr><th>' . esc_html__( 'Option', 'pagelean' ) . '</th><th>' . esc_html__( 'Size', 'pagelean' ) . '</th></tr></thead><tbody>';
			foreach ( $s['autoload_elementor'] as $row ) {
				echo '<tr><td><code>' . esc_html( $row['option_name'] ) . '</code></td><td>' . esc_html( size_format( (int) $row['bytes'], 1 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Next steps', 'pagelean' ) . '</h2><ol class="pagelean-steps">';
		echo '<li><a href="' . esc_url( self::url( 'audit' ) ) . '">' . esc_html__( 'Measure your heaviest page', 'pagelean' ) . '</a></li>';
		echo '<li><a href="' . esc_url( self::url( 'speed' ) ) . '">' . esc_html__( 'Turn on speed settings in test mode, compare, then go live', 'pagelean' ) . '</a></li>';
		echo '<li><a href="' . esc_url( self::url( 'cleanup' ) ) . '">' . esc_html__( 'Clean old revisions and leftover data (with backup)', 'pagelean' ) . '</a></li>';
		echo '</ol>';
	}

	/**
	 * Audit tab.
	 */
	private static function render_audit() {
		$pages = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'modified',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin list, 50 rows.
				'meta_key'       => '_elementor_edit_mode',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
				'meta_value'     => 'builder',
			)
		);
		echo '<p class="pagelean-intro">' . esc_html__( 'PageLean loads the page from your own server and measures what the browser has to download: files, sizes, DOM size, fonts and images. Tick "compare" to see the same page with PageLean speed settings applied, even while they are still in test mode.', 'pagelean' ) . '</p>';
		echo '<form id="pagelean-audit-form" class="pagelean-panel">';
		echo '<label for="pagelean-audit-page">' . esc_html__( 'Page', 'pagelean' ) . '</label> ';
		echo '<select id="pagelean-audit-page"><option value="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home page', 'pagelean' ) . '</option>';
		foreach ( $pages as $p ) {
			echo '<option value="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ? get_the_title( $p ) : '#' . $p->ID ) . ' (' . esc_html( $p->post_type ) . ')</option>';
		}
		echo '<option value="">' . esc_html__( 'Other URL…', 'pagelean' ) . '</option></select> ';
		echo '<input type="url" id="pagelean-audit-url" class="regular-text" placeholder="' . esc_attr( home_url( '/example/' ) ) . '" hidden> ';
		echo '<label><input type="checkbox" id="pagelean-audit-compare" checked> ' . esc_html__( 'Compare with PageLean speed settings', 'pagelean' ) . '</label> ';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Measure page', 'pagelean' ) . '</button>';
		echo '</form><div id="pagelean-audit-result" aria-live="polite"></div>';
	}

	/**
	 * Speed settings tab.
	 */
	private static function render_speed() {
		$s         = PageLean_Plugin::settings();
		$site_wide = PageLean_Elementor::has_site_wide_templates();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pagelean_save' );
		echo '<input type="hidden" name="action" value="pagelean_save"><input type="hidden" name="tab" value="speed">';

		echo '<div class="pagelean-panel"><h2>' . esc_html__( 'Mode', 'pagelean' ) . '</h2>';
		echo '<p><label><input type="radio" name="pagelean[mode]" value="test" ' . checked( 'test', $s['mode'], false ) . '> <strong>' . esc_html__( 'Test mode', 'pagelean' ) . '</strong> – ' . esc_html__( 'only logged-in administrators see the changes. Visitors see the site as before.', 'pagelean' ) . '</label></p>';
		echo '<p><label><input type="radio" name="pagelean[mode]" value="live" ' . checked( 'live', $s['mode'], false ) . '> <strong>' . esc_html__( 'Live', 'pagelean' ) . '</strong> – ' . esc_html__( 'everyone gets the faster pages. Clear your page cache after switching.', 'pagelean' ) . '</label></p></div>';

		echo '<div class="pagelean-panel"><h2>' . esc_html__( 'Front end', 'pagelean' ) . '</h2>';
		self::toggle( 'unload_non_elementor', $s, __( 'Unload Elementor where it is not used', 'pagelean' ), __( 'Removes all Elementor CSS and JavaScript from posts, pages and archives that are not built with Elementor (for example blog posts written in the block editor). Pages built with Elementor are never touched.', 'pagelean' ) );
		if ( $site_wide ) {
			echo '<p class="pagelean-warning">' . esc_html__( 'Your site uses Elementor theme templates (header, footer, archive, single or popup). They need Elementor on every page, so this option is paused automatically.', 'pagelean' ) . '</p>';
		}
		echo '<p class="pagelean-field"><label for="pagelean-exclude">' . esc_html__( 'Never unload on these post IDs (comma separated)', 'pagelean' ) . '</label><br><input type="text" id="pagelean-exclude" class="regular-text" name="pagelean[exclude_ids]" value="' . esc_attr( implode( ', ', (array) $s['exclude_ids'] ) ) . '"></p>';
		self::toggle( 'disable_google_fonts', $s, __( 'Do not load Google Fonts from Elementor', 'pagelean' ), __( 'Saves one or more font requests. Text will use your theme fonts or the fallback fonts you set in Elementor.', 'pagelean' ) );
		self::toggle( 'remove_eicons', $s, __( 'Remove the Elementor icon font (eicons) for visitors', 'pagelean' ), __( 'eicons is mostly used inside the editor. A few widgets (for example some navigation menu toggles or lightbox arrows) use it on the front end – check them in test mode first.', 'pagelean' ) );
		echo '</div>';

		echo '<div class="pagelean-panel"><h2>' . esc_html__( 'Database & admin', 'pagelean' ) . '</h2>';
		echo '<p class="pagelean-field"><label for="pagelean-revlimit"><strong>' . esc_html__( 'Revisions to keep for Elementor pages', 'pagelean' ) . '</strong></label><br><input type="number" min="0" max="100" id="pagelean-revlimit" name="pagelean[revisions_limit]" value="' . esc_attr( (string) $s['revisions_limit'] ) . '" class="small-text"> <span class="description">' . esc_html__( '0 = WordPress default (unlimited unless set in wp-config.php). Applies to new saves; use Cleanup to remove existing ones.', 'pagelean' ) . '</span></p>';
		self::toggle( 'hide_dashboard_widget', $s, __( 'Hide the "Elementor Overview" dashboard widget', 'pagelean' ), __( 'It loads news from Elementor on every dashboard visit.', 'pagelean' ) );
		echo '</div>';

		submit_button( __( 'Save settings', 'pagelean' ) );
		echo '</form>';
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $key   Key.
	 * @param array  $s     Settings.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function toggle( $key, $s, $label, $help ) {
		echo '<div class="pagelean-toggle"><input type="hidden" name="pagelean[' . esc_attr( $key ) . ']" value="0">';
		echo '<label><input type="checkbox" name="pagelean[' . esc_attr( $key ) . ']" value="1" ' . checked( 1, (int) $s[ $key ], false ) . '> <strong>' . esc_html( $label ) . '</strong></label>';
		echo '<p class="description">' . esc_html( $help ) . '</p></div>';
	}

	/**
	 * Widgets tab.
	 */
	private static function render_widgets() {
		$report = PageLean_Widgets::report();
		echo '<p class="pagelean-intro">' . esc_html__( 'Scan your Elementor content to see which widgets are actually used. Widgets that are used nowhere can be hidden from the editor, which makes the editor load faster and keeps the panel tidy. Pages on the front end always render exactly as before.', 'pagelean' ) . '</p>';
		echo '<p><button type="button" class="button button-secondary" id="pagelean-scan">' . esc_html__( 'Scan widget usage', 'pagelean' ) . '</button> <span id="pagelean-scan-status" aria-live="polite">';
		if ( $report['time'] ) {
			/* translators: 1: number of documents, 2: date. */
			echo esc_html( sprintf( __( 'Last scan: %1$s documents, %2$s.', 'pagelean' ), number_format_i18n( $report['scanned'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $report['time'] ) ) );
		} else {
			esc_html_e( 'Not scanned yet.', 'pagelean' );
		}
		echo '</span></p>';

		if ( empty( $report['rows'] ) ) {
			echo '<p>' . esc_html__( 'No widgets found. Is Elementor active?', 'pagelean' ) . '</p>';
			return;
		}
		$scanned = $report['time'] > 0;

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pagelean_save' );
		echo '<input type="hidden" name="action" value="pagelean_save"><input type="hidden" name="tab" value="widgets"><input type="hidden" name="pagelean[disabled_widgets][]" value="">';
		echo '<table class="widefat striped pagelean-table"><thead><tr><th>' . esc_html__( 'Hide in editor', 'pagelean' ) . '</th><th>' . esc_html__( 'Widget', 'pagelean' ) . '</th><th>' . esc_html__( 'Times used', 'pagelean' ) . '</th><th>' . esc_html__( 'Used on', 'pagelean' ) . '</th></tr></thead><tbody>';
		foreach ( $report['rows'] as $row ) {
			$can_disable = $scanned && 0 === $row['count'];
			echo '<tr><td>';
			if ( $can_disable || $row['disabled'] ) {
				echo '<input type="checkbox" name="pagelean[disabled_widgets][]" value="' . esc_attr( $row['name'] ) . '" ' . checked( $row['disabled'], true, false ) . ' aria-label="' . esc_attr( sprintf( /* translators: %s: widget title. */ __( 'Hide %s in the editor', 'pagelean' ), $row['title'] ) ) . '">';
			} else {
				echo '<span class="description">' . esc_html__( 'in use', 'pagelean' ) . '</span>';
			}
			echo '</td><td><strong>' . esc_html( $row['title'] ) . '</strong> <code>' . esc_html( $row['name'] ) . '</code>';
			if ( ! empty( $row['missing'] ) ) {
				echo ' <span class="pagelean-badge is-improve">' . esc_html__( 'used in content but not registered – its plugin may be inactive', 'pagelean' ) . '</span>';
			}
			echo '</td><td>' . esc_html( $scanned ? number_format_i18n( $row['count'] ) : '–' ) . '</td><td>';
			$links = array();
			foreach ( $row['pages'] as $pid ) {
				$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ? get_the_title( $pid ) : '#' . $pid ) . '</a>';
			}
			echo wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => true ) ) );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save widget settings', 'pagelean' ) );
		echo '</form>';
	}

	/**
	 * Cleanup tab.
	 */
	private static function render_cleanup() {
		$keep    = (int) PageLean_Plugin::get( 'revisions_limit' );
		$keep    = $keep > 0 ? $keep : 5;
		$preview = PageLean_Cleanup::preview( $keep );

		echo '<p class="pagelean-intro">' . esc_html__( 'Counts below are a dry run – nothing has been deleted yet. Every deleting task first saves what it removes to a PageLean backup that you can restore with one click (see Backups). We still recommend a full site backup before any cleanup.', 'pagelean' ) . '</p>';
		echo '<div class="pagelean-panel"><p class="pagelean-field"><label for="pagelean-keep"><strong>' . esc_html__( 'Keep the newest revisions per page', 'pagelean' ) . '</strong></label> <input type="number" id="pagelean-keep" min="1" max="100" value="' . esc_attr( (string) $keep ) . '" class="small-text"> <button type="button" class="button" id="pagelean-recount">' . esc_html__( 'Recount', 'pagelean' ) . '</button></p>';
		echo '<p><label><input type="checkbox" id="pagelean-confirm"> ' . esc_html__( 'I understand that deleting tasks remove data from the database and I have a backup.', 'pagelean' ) . '</label></p></div>';

		echo '<table class="widefat striped pagelean-table" id="pagelean-cleanup"><thead><tr><th>' . esc_html__( 'Task', 'pagelean' ) . '</th><th>' . esc_html__( 'Found', 'pagelean' ) . '</th><th>' . esc_html__( 'Action', 'pagelean' ) . '</th></tr></thead><tbody>';
		foreach ( PageLean_Cleanup::tasks() as $key => $task ) {
			$count = isset( $preview[ $key ] ) ? (int) $preview[ $key ] : 0;
			echo '<tr data-task="' . esc_attr( $key ) . '" data-destructive="' . ( $task['destructive'] ? '1' : '0' ) . '">';
			echo '<td><strong>' . esc_html( $task['title'] ) . '</strong><p class="description">' . esc_html( $task['description'] ) . '</p></td>';
			echo '<td class="pagelean-count">' . esc_html( number_format_i18n( $count ) ) . '</td>';
			echo '<td><button type="button" class="button pagelean-run"' . ( 0 === $count && 'css_cache' !== $key ? ' disabled' : '' ) . '>' . esc_html( $task['destructive'] ? __( 'Back up & clean', 'pagelean' ) : __( 'Run', 'pagelean' ) ) . '</button> <span class="pagelean-run-status" aria-live="polite"></span></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Backups tab.
	 */
	private static function render_backups() {
		$backups = PageLean_Backups::all();
		$tasks   = PageLean_Cleanup::tasks();
		echo '<p class="pagelean-intro">' . esc_html__( 'Everything a cleanup deletes is stored here. Restore puts posts and data back with their original IDs (items whose ID is already taken are skipped, never overwritten). Delete backups you no longer need – they take space in your database.', 'pagelean' ) . '</p>';
		if ( empty( $backups ) ) {
			echo '<p>' . esc_html__( 'No backups yet.', 'pagelean' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped pagelean-table"><thead><tr><th>' . esc_html__( 'Backup', 'pagelean' ) . '</th><th>' . esc_html__( 'Created', 'pagelean' ) . '</th><th>' . esc_html__( 'Items', 'pagelean' ) . '</th><th>' . esc_html__( 'Size', 'pagelean' ) . '</th><th>' . esc_html__( 'Actions', 'pagelean' ) . '</th></tr></thead><tbody>';
		foreach ( $backups as $b ) {
			$base  = array(
				'action'    => 'pagelean_backup',
				'backup_id' => $b['backup_id'],
			);
			$url   = static function ( $todo ) use ( $base ) {
				return wp_nonce_url( add_query_arg( array_merge( $base, array( 'do' => $todo ) ), admin_url( 'admin-post.php' ) ), 'pagelean_backup_' . $base['backup_id'] );
			};
			$title = isset( $tasks[ $b['task'] ] ) ? $tasks[ $b['task'] ]['title'] : $b['task'];
			echo '<tr><td><strong>' . esc_html( $title ) . '</strong><br><code>' . esc_html( $b['backup_id'] ) . '</code></td>';
			echo '<td>' . esc_html( get_date_from_gmt( $b['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $b['items'] ) ) . '</td><td>' . esc_html( size_format( (int) $b['bytes'], 1 ) ) . '</td><td>';
			echo '<a class="button button-small" href="' . esc_url( $url( 'restore' ) ) . '" data-confirm="' . esc_attr__( 'Restore this backup?', 'pagelean' ) . '">' . esc_html__( 'Restore', 'pagelean' ) . '</a> ';
			echo '<a class="button button-small" href="' . esc_url( $url( 'download' ) ) . '">' . esc_html__( 'Download', 'pagelean' ) . '</a> ';
			echo '<a class="button button-small button-link-delete" href="' . esc_url( $url( 'delete' ) ) . '" data-confirm="' . esc_attr__( 'Delete this backup permanently?', 'pagelean' ) . '">' . esc_html__( 'Delete', 'pagelean' ) . '</a>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Save settings.
	 */
	public static function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pagelean' ), 403 );
		}
		check_admin_referer( 'pagelean_save' );
		$input = isset( $_POST['pagelean'] ) && is_array( $_POST['pagelean'] ) ? map_deep( wp_unslash( $_POST['pagelean'] ), 'sanitize_text_field' ) : array();
		PageLean_Plugin::save( $input );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'speed';
		wp_safe_redirect( self::url( $tab, array( 'pagelean_msg' => 'saved' ) ) );
		exit;
	}

	/**
	 * Backup actions.
	 */
	public static function handle_backup() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pagelean' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce action contains this id and is verified on the next line.
		$id = isset( $_GET['backup_id'] ) ? sanitize_text_field( wp_unslash( $_GET['backup_id'] ) ) : '';
		check_admin_referer( 'pagelean_backup_' . $id );
		$todo = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( '' === $id ) {
			wp_safe_redirect( self::url( 'backups' ) );
			exit;
		}
		if ( 'download' === $todo ) {
			PageLean_Backups::download( $id );
		} elseif ( 'restore' === $todo ) {
			PageLean_Backups::restore( $id );
			wp_safe_redirect( self::url( 'backups', array( 'pagelean_msg' => 'restored' ) ) );
			exit;
		} elseif ( 'delete' === $todo ) {
			PageLean_Backups::delete( $id );
			wp_safe_redirect( self::url( 'backups', array( 'pagelean_msg' => 'deleted' ) ) );
			exit;
		}
		wp_safe_redirect( self::url( 'backups' ) );
		exit;
	}

	/**
	 * Verify AJAX request.
	 */
	private static function verify_ajax() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'pagelean' ) ), 403 );
		}
	}

	/**
	 * AJAX: audit a page.
	 */
	public static function ajax_audit() {
		check_ajax_referer( 'pagelean_ajax', 'nonce' );
		self::verify_ajax();
		$url     = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		$compare = ! empty( $_POST['compare'] );

		$before = PageLean_Audit::run( $url, false );
		if ( is_wp_error( $before ) ) {
			wp_send_json_error( array( 'message' => $before->get_error_message() ) );
		}
		$after = null;
		if ( $compare ) {
			$after = PageLean_Audit::run( $url, true );
			if ( is_wp_error( $after ) ) {
				$after = null;
			}
		}
		wp_send_json_success(
			array(
				'before' => $before,
				'after'  => $after,
			)
		);
	}

	/**
	 * AJAX: run one cleanup batch, or recount.
	 */
	public static function ajax_cleanup() {
		check_ajax_referer( 'pagelean_ajax', 'nonce' );
		self::verify_ajax();
		$task      = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$backup_id = isset( $_POST['backup_id'] ) ? sanitize_text_field( wp_unslash( $_POST['backup_id'] ) ) : '';
		$keep      = isset( $_POST['keep'] ) ? max( 1, min( 100, absint( $_POST['keep'] ) ) ) : 5;

		if ( 'recount' === $task ) {
			wp_send_json_success( array( 'counts' => PageLean_Cleanup::preview( $keep ) ) );
		}

		$tasks = PageLean_Cleanup::tasks();
		if ( isset( $tasks[ $task ] ) && $tasks[ $task ]['destructive'] && empty( $_POST['confirmed'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please confirm that you have a backup first.', 'pagelean' ) ) );
		}
		$result = PageLean_Cleanup::run_batch( $task, $backup_id, $keep );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: widget scan batch.
	 */
	public static function ajax_scan() {
		check_ajax_referer( 'pagelean_ajax', 'nonce' );
		self::verify_ajax();
		$after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
		wp_send_json_success( PageLean_Widgets::scan_batch( $after ) );
	}
}
