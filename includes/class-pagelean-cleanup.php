<?php
/**
 * Cleanup tasks. Destructive tasks always save a backup first and run in batches.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cleanup.
 */
class PageLean_Cleanup {

	const BATCH = 25;

	/**
	 * Task definitions.
	 *
	 * @return array
	 */
	public static function tasks() {
		return array(
			'revisions'   => array(
				'title'       => __( 'Old Elementor revisions', 'pagelean' ),
				'description' => __( 'Every Elementor save stores a full copy of the page layout. Keeps the newest revisions of each page and deletes the older ones.', 'pagelean' ),
				'destructive' => true,
			),
			'orphan_meta' => array(
				'title'       => __( 'Leftover Elementor data of deleted posts', 'pagelean' ),
				'description' => __( 'Elementor data rows (post meta) whose post no longer exists.', 'pagelean' ),
				'destructive' => true,
			),
			'templates'   => array(
				'title'       => __( 'Trashed and auto-draft Elementor templates', 'pagelean' ),
				'description' => __( 'Templates in the trash and empty auto-drafts in the Elementor template library.', 'pagelean' ),
				'destructive' => true,
			),
			'transients'  => array(
				'title'       => __( 'Expired transients', 'pagelean' ),
				'description' => __( 'Temporary cached values that have already expired. WordPress would delete them later anyway.', 'pagelean' ),
				'destructive' => false,
			),
			'css_cache'   => array(
				'title'       => __( 'Regenerate Elementor CSS & data', 'pagelean' ),
				'description' => __( 'Asks Elementor to delete its generated CSS files and element cache. Elementor rebuilds them on the next visit. Fixes broken styles after updates.', 'pagelean' ),
				'destructive' => false,
			),
		);
	}

	/**
	 * Count what each task would remove (dry run).
	 *
	 * @param int $keep Revisions to keep per page.
	 * @return array
	 */
	public static function preview( $keep ) {
		$stats = PageLean_Health::stats();
		$css   = PageLean_Health::css_files();
		return array(
			'revisions'   => self::count_revisions_to_delete( $keep ),
			'orphan_meta' => $stats['orphan_meta'],
			'templates'   => $stats['trashed_templates'],
			'transients'  => $stats['expired_transients'],
			'css_cache'   => $css['count'],
		);
	}

	/**
	 * Parents whose revision count is above $keep, with that count.
	 *
	 * @param int $keep  Revisions to keep.
	 * @param int $limit Max parents.
	 * @return array[]
	 */
	private static function revision_parents( $keep, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Grouped admin query, results change after every batch.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.post_parent AS parent, COUNT(*) AS total FROM %i r INNER JOIN %i m ON m.post_id = r.post_parent AND m.meta_key = %s AND m.meta_value = %s WHERE r.post_type = %s GROUP BY r.post_parent HAVING COUNT(*) > %d LIMIT %d',
				$wpdb->posts,
				$wpdb->postmeta,
				'_elementor_edit_mode',
				'builder',
				'revision',
				$keep,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Count revisions over the limit.
	 *
	 * @param int $keep Revisions to keep.
	 * @return int
	 */
	public static function count_revisions_to_delete( $keep ) {
		$total = 0;
		foreach ( self::revision_parents( $keep, 100000 ) as $row ) {
			$total += (int) $row['total'] - $keep;
		}
		return $total;
	}

	/**
	 * Run one batch of a task.
	 *
	 * @param string $task      Task key.
	 * @param string $backup_id Backup id from the previous batch (or empty).
	 * @param int    $keep      Revisions to keep.
	 * @return array|WP_Error
	 */
	public static function run_batch( $task, $backup_id, $keep ) {
		$tasks = self::tasks();
		if ( ! isset( $tasks[ $task ] ) ) {
			return new WP_Error( 'pagelean_task', __( 'Unknown task.', 'pagelean' ) );
		}
		if ( $tasks[ $task ]['destructive'] ) {
			PageLean_Backups::maybe_install();
			if ( '' === $backup_id ) {
				$backup_id = PageLean_Backups::new_id( $task );
			}
		}

		switch ( $task ) {
			case 'revisions':
				$removed = self::batch_revisions( $backup_id, max( 1, (int) $keep ) );
				$left    = self::count_revisions_to_delete( max( 1, (int) $keep ) );
				break;
			case 'orphan_meta':
				$removed = self::batch_orphan_meta( $backup_id );
				$left    = (int) PageLean_Health::stats()['orphan_meta'];
				break;
			case 'templates':
				$removed = self::batch_templates( $backup_id );
				$left    = (int) PageLean_Health::stats()['trashed_templates'];
				break;
			case 'transients':
				$before = (int) PageLean_Health::stats()['expired_transients'];
				delete_expired_transients( true );
				$removed = max( 0, $before - (int) PageLean_Health::stats()['expired_transients'] );
				$left    = 0;
				break;
			case 'css_cache':
				if ( ! PageLean_Elementor::clear_cache() ) {
					return new WP_Error( 'pagelean_elementor', __( 'Elementor is not active, so its cache cannot be regenerated.', 'pagelean' ) );
				}
				$removed = 1;
				$left    = 0;
				break;
			default:
				$removed = 0;
				$left    = 0;
		}

		// Stop when nothing could be removed to avoid endless loops.
		$done = 0 === $left || 0 === $removed;

		return array(
			'task'      => $task,
			'removed'   => $removed,
			'remaining' => $left,
			'done'      => $done,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Delete old revisions for a few parents.
	 *
	 * @param string $backup_id Backup id.
	 * @param int    $keep      Revisions to keep.
	 * @return int Deleted.
	 */
	private static function batch_revisions( $backup_id, $keep ) {
		$deleted = 0;
		foreach ( self::revision_parents( $keep, 5 ) as $row ) {
			$ids = wp_get_post_revisions(
				(int) $row['parent'],
				array(
					'fields'  => 'ids',
					'orderby' => 'date ID',
					'order'   => 'DESC',
				)
			);
			$ids = array_slice( array_values( array_map( 'intval', $ids ) ), $keep, self::BATCH * 2 );
			if ( empty( $ids ) ) {
				continue;
			}
			PageLean_Backups::add_posts( $backup_id, 'revisions', $ids );
			foreach ( $ids as $id ) {
				if ( wp_delete_post_revision( $id ) ) {
					++$deleted;
				}
			}
		}
		return $deleted;
	}

	/**
	 * Delete orphaned Elementor meta rows.
	 *
	 * @param string $backup_id Backup id.
	 * @return int Deleted.
	 */
	private static function batch_orphan_meta( $backup_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Orphans cannot be found through the meta API.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT m.meta_id, m.post_id, m.meta_key, m.meta_value FROM %i m LEFT JOIN %i p ON p.ID = m.post_id WHERE p.ID IS NULL AND m.meta_key LIKE %s LIMIT %d',
				$wpdb->postmeta,
				$wpdb->posts,
				$wpdb->esc_like( '_elementor' ) . '%',
				self::BATCH * 4
			),
			ARRAY_A
		);
		if ( empty( $rows ) ) {
			return 0;
		}
		PageLean_Backups::add_meta_rows( $backup_id, 'orphan_meta', $rows );
		$deleted = 0;
		foreach ( $rows as $row ) {
			if ( delete_metadata_by_mid( 'post', (int) $row['meta_id'] ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Delete trashed and auto-draft templates (with their revisions).
	 *
	 * @param string $backup_id Backup id.
	 * @return int Deleted.
	 */
	private static function batch_templates( $backup_id ) {
		$ids     = get_posts(
			array(
				'post_type'        => 'elementor_library',
				'post_status'      => array( 'trash', 'auto-draft' ),
				'posts_per_page'   => self::BATCH,
				'fields'           => 'ids',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		);
		$deleted = 0;
		foreach ( $ids as $id ) {
			$revisions = wp_get_post_revisions( $id, array( 'fields' => 'ids' ) );
			PageLean_Backups::add_posts( $backup_id, 'templates', array_merge( array( (int) $id ), array_map( 'intval', $revisions ) ) );
			if ( wp_delete_post( $id, true ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}
}
