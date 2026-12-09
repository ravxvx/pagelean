<?php
/**
 * Backups of everything a cleanup deletes, stored in a custom table so it can
 * be restored with one click or downloaded as a JSON Lines file.
 *
 * @package PageLean
 */

defined( 'ABSPATH' ) || exit;

/**
 * Backups.
 */
class PageLean_Backups {

	const DB_VERSION = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pagelean_backups';
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				backup_id varchar(40) NOT NULL,
				created datetime NOT NULL,
				task varchar(40) NOT NULL,
				item_type varchar(10) NOT NULL,
				payload longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY backup_id (backup_id)
			) {$charset};"
		);
		update_option( 'pagelean_db_version', self::DB_VERSION, false );
	}

	/**
	 * Install the table when missing (e.g. after an update without activation).
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( 'pagelean_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * New backup id.
	 *
	 * @param string $task Task key.
	 * @return string
	 */
	public static function new_id( $task ) {
		return sanitize_key( $task ) . '-' . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 6, false, false ) );
	}

	/**
	 * Save full posts (row + all meta) into a backup.
	 *
	 * @param string $backup_id Backup id.
	 * @param string $task      Task.
	 * @param int[]  $post_ids  Post IDs.
	 */
	public static function add_posts( $backup_id, $task, array $post_ids ) {
		global $wpdb;
		foreach ( $post_ids as $post_id ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact raw copy is required for a faithful restore.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ID = %d', $wpdb->posts, $post_id ), ARRAY_A );
			if ( ! $row ) {
				continue;
			}
			$meta = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, meta_key, meta_value FROM %i WHERE post_id = %d', $wpdb->postmeta, $post_id ), ARRAY_A );
			// phpcs:enable
			self::insert(
				$backup_id,
				$task,
				'post',
				array(
					'post' => $row,
					'meta' => $meta,
				)
			);
		}
	}

	/**
	 * Save raw postmeta rows into a backup.
	 *
	 * @param string $backup_id Backup id.
	 * @param string $task      Task.
	 * @param array  $rows      Rows with meta_id, post_id, meta_key, meta_value.
	 */
	public static function add_meta_rows( $backup_id, $task, array $rows ) {
		foreach ( $rows as $row ) {
			self::insert( $backup_id, $task, 'meta', $row );
		}
	}

	/**
	 * Insert one backup item.
	 *
	 * @param string $backup_id Backup id.
	 * @param string $task      Task.
	 * @param string $type      post|meta.
	 * @param array  $payload   Data.
	 */
	private static function insert( $backup_id, $task, $type, array $payload ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->insert(
			self::table(),
			array(
				'backup_id' => $backup_id,
				'created'   => current_time( 'mysql', true ),
				'task'      => $task,
				'item_type' => $type,
				'payload'   => wp_json_encode( $payload ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * List backups.
	 *
	 * @return array[]
	 */
	public static function all() {
		global $wpdb;
		self::maybe_install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT backup_id, task, MIN(created) AS created, COUNT(*) AS items, SUM(LENGTH(payload)) AS bytes FROM %i GROUP BY backup_id, task ORDER BY created DESC LIMIT %d',
				self::table(),
				100
			),
			ARRAY_A
		);
	}

	/**
	 * Restore a backup. Items whose ID is already taken are skipped (never overwritten).
	 *
	 * @param string $backup_id Backup id.
	 * @return array Counts.
	 */
	public static function restore( $backup_id ) {
		global $wpdb;
		$done = array(
			'posts'   => 0,
			'meta'    => 0,
			'skipped' => 0,
		);
		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, batched.
			$items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, item_type, payload FROM %i WHERE backup_id = %s AND id > %d ORDER BY id ASC LIMIT %d',
					self::table(),
					$backup_id,
					$last,
					50
				),
				ARRAY_A
			);
			foreach ( $items as $item ) {
				$last = (int) $item['id'];
				$data = json_decode( $item['payload'], true );
				if ( ! is_array( $data ) ) {
					++$done['skipped'];
					continue;
				}
				if ( 'post' === $item['item_type'] && ! empty( $data['post']['ID'] ) ) {
					if ( get_post( (int) $data['post']['ID'] ) ) {
						++$done['skipped'];
						continue;
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Raw restore keeps the original ID and data.
					if ( $wpdb->insert( $wpdb->posts, $data['post'] ) ) {
						++$done['posts'];
						foreach ( (array) $data['meta'] as $meta ) {
							self::insert_meta_row( (int) $data['post']['ID'], $meta );
						}
						clean_post_cache( (int) $data['post']['ID'] );
					} else {
						++$done['skipped'];
					}
				} elseif ( 'meta' === $item['item_type'] && isset( $data['post_id'] ) ) {
					if ( self::insert_meta_row( (int) $data['post_id'], $data ) ) {
						++$done['meta'];
					} else {
						++$done['skipped'];
					}
				}
			}
		} while ( ! empty( $items ) );
		return $done;
	}

	/**
	 * Insert a raw postmeta row, keeping meta_id when free.
	 *
	 * @param int   $post_id Post id.
	 * @param array $meta    Row.
	 * @return bool
	 */
	private static function insert_meta_row( $post_id, array $meta ) {
		global $wpdb;
		$row = array(
			'post_id'    => $post_id,
			'meta_key'   => isset( $meta['meta_key'] ) ? (string) $meta['meta_key'] : '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Insert, not a query.
			'meta_value' => isset( $meta['meta_value'] ) ? (string) $meta['meta_value'] : '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Insert, not a query.
		);
		if ( '' === $row['meta_key'] ) {
			return false;
		}
		if ( ! empty( $meta['meta_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence check for exact restore.
			$taken = $wpdb->get_var( $wpdb->prepare( 'SELECT meta_id FROM %i WHERE meta_id = %d', $wpdb->postmeta, (int) $meta['meta_id'] ) );
			if ( ! $taken ) {
				$row['meta_id'] = (int) $meta['meta_id'];
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Raw restore.
		$ok = (bool) $wpdb->insert( $wpdb->postmeta, $row );
		wp_cache_delete( $post_id, 'post_meta' );
		return $ok;
	}

	/**
	 * Delete a backup.
	 *
	 * @param string $backup_id Backup id.
	 */
	public static function delete( $backup_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->delete( self::table(), array( 'backup_id' => $backup_id ), array( '%s' ) );
	}

	/**
	 * Stream a backup as JSON Lines.
	 *
	 * @param string $backup_id Backup id.
	 */
	public static function download( $backup_id ) {
		global $wpdb;
		nocache_headers();
		header( 'Content-Type: application/x-ndjson; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="pagelean-' . sanitize_file_name( $backup_id ) . '.jsonl"' );
		$last = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, batched.
			$items = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, item_type, payload FROM %i WHERE backup_id = %s AND id > %d ORDER BY id ASC LIMIT %d',
					self::table(),
					$backup_id,
					$last,
					100
				),
				ARRAY_A
			);
			foreach ( $items as $item ) {
				$last = (int) $item['id'];
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON Lines file download, not HTML.
				echo wp_json_encode(
					array(
						'type' => $item['item_type'],
						'data' => json_decode( $item['payload'], true ),
					)
				) . "\n";
			}
		} while ( ! empty( $items ) );
		exit;
	}
}
