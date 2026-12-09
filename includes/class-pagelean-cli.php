<?php
/**
 * WP-CLI commands.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Measure Elementor pages and clean Elementor data.
 */
class PageLean_CLI {

	/**
	 * Show Elementor health numbers.
	 *
	 * ## EXAMPLES
	 *
	 *     wp pagelean status
	 *
	 * @param array $args       Args.
	 * @param array $assoc_args Assoc args.
	 */
	public function status( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$s = PageLean_Health::stats();
		WP_CLI::line( 'Elementor: ' . ( $s['elementor'] ? $s['elementor'] : 'not active' ) );
		WP_CLI::line( 'Elementor pages: ' . $s['elementor_posts'] );
		WP_CLI::line( 'Elementor revisions: ' . $s['elementor_revisions'] . ' (' . size_format( $s['revision_data_bytes'], 1 ) . ' layout data)' );
		WP_CLI::line( 'Orphaned Elementor meta: ' . $s['orphan_meta'] );
		WP_CLI::line( 'Autoloaded options: ' . size_format( $s['autoload_bytes'], 1 ) );
		WP_CLI::line( 'Expired transients: ' . $s['expired_transients'] );
	}

	/**
	 * Measure a page of this site.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Page URL on this site.
	 *
	 * [--optimized]
	 * : Measure with PageLean speed settings applied.
	 *
	 * ## EXAMPLES
	 *
	 *     wp pagelean audit https://example.com/about/
	 *
	 * @param array $args       Args.
	 * @param array $assoc_args Assoc args.
	 */
	public function audit( $args, $assoc_args ) {
		$r = PageLean_Audit::run( $args[0], ! empty( $assoc_args['optimized'] ) );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $r->get_error_message() );
		}
		WP_CLI::line( sprintf( 'DOM elements: %d (depth %d)', $r['dom_nodes'], $r['max_depth'] ) );
		WP_CLI::line( sprintf( 'CSS files: %d, JS files: %d, render-blocking JS: %d', count( $r['styles'] ), count( $r['scripts'] ), $r['render_blocking_js'] ) );
		WP_CLI::line( sprintf( 'Elementor files: %d (%s)', $r['elementor_assets'], size_format( $r['elementor_bytes'], 1 ) ) );
		foreach ( $r['findings'] as $f ) {
			WP_CLI::line( '- [' . $f['level'] . '] ' . $f['text'] );
		}
	}

	/**
	 * Run a cleanup task (a backup is saved first).
	 *
	 * ## OPTIONS
	 *
	 * <task>
	 * : revisions, orphan_meta, templates, transients or css_cache.
	 *
	 * [--keep=<number>]
	 * : Revisions to keep per page.
	 * ---
	 * default: 5
	 * ---
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param array $args       Args.
	 * @param array $assoc_args Assoc args.
	 */
	public function cleanup( $args, $assoc_args ) {
		$task = sanitize_key( $args[0] );
		WP_CLI::confirm( sprintf( 'Run cleanup "%s"? A PageLean backup is saved first.', $task ), $assoc_args );
		$backup = '';
		$total  = 0;
		do {
			$r = PageLean_Cleanup::run_batch( $task, $backup, absint( $assoc_args['keep'] ) );
			if ( is_wp_error( $r ) ) {
				WP_CLI::error( $r->get_error_message() );
			}
			$backup = $r['backup_id'];
			$total += $r['removed'];
		} while ( ! $r['done'] );
		WP_CLI::success( sprintf( 'Removed %d. Backup: %s', $total, $backup ? $backup : 'not needed' ) );
	}
}
