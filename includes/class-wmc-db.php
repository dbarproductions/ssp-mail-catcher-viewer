<?php
/**
 * Database layer for SSP Mail Catcher & Viewer.
 *
 * Handles table creation and all CRUD operations for captured emails.
 * Each site in a multisite network gets its own table (standard WP prefix behaviour).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_DB {

	// ------------------------------------------------------------------
	// Table name
	// ------------------------------------------------------------------

	/**
	 * Return the full table name for the current site (includes $wpdb->prefix).
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . WMC_TABLE_SUFFIX;
	}

	// ------------------------------------------------------------------
	// Schema
	// ------------------------------------------------------------------

	/**
	 * Create (or upgrade) the emails table using dbDelta.
	 * Safe to call multiple times — dbDelta only adds missing columns.
	 */
	public static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id       bigint(20)   NOT NULL AUTO_INCREMENT,
			to_email text         NOT NULL,
			subject  varchar(500) NOT NULL DEFAULT '',
			body     longtext     NOT NULL,
			headers  text,
			is_read  tinyint(1)   NOT NULL DEFAULT 0,
			captured datetime     NOT NULL,
			PRIMARY KEY (id),
			KEY is_read (is_read),
			KEY captured (captured)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Check whether the table exists for the current site.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) === $table;
	}

	// ------------------------------------------------------------------
	// Write
	// ------------------------------------------------------------------

	/**
	 * Insert a captured email.
	 *
	 * @param array $args  Keys mirror wp_mail() args: to, subject, message, headers, attachments.
	 * @return int|false   Inserted row ID, or false on failure.
	 */
	public static function insert_email( $args ) {
		global $wpdb;

		// Ensure the table exists (lazy creation for sites added before activation).
		if ( ! self::table_exists() ) {
			self::create_table();
		}

		$to = $args['to'] ?? '';
		if ( is_array( $to ) ) {
			$to = implode( ', ', $to );
		}

		$headers = $args['headers'] ?? '';
		if ( is_array( $headers ) ) {
			$headers = implode( "\n", $headers );
		}

		$result = $wpdb->insert(
			self::get_table_name(),
			array(
				'to_email' => (string) $to,
				'subject'  => (string) ( $args['subject'] ?? '' ),
				'body'     => (string) ( $args['message'] ?? '' ),
				'headers'  => (string) $headers,
				'is_read'  => 0,
				'captured' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Mark a single email as read.
	 *
	 * @param int $id
	 */
	public static function mark_read( $id ) {
		global $wpdb;
		$wpdb->update(
			self::get_table_name(),
			array( 'is_read' => 1 ),
			array( 'id'      => (int) $id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	// ------------------------------------------------------------------
	// Read
	// ------------------------------------------------------------------

	/**
	 * Return a paginated list of emails (newest first), metadata only (no body).
	 *
	 * @param int $page     1-based page number.
	 * @param int $per_page Rows per page.
	 * @return array { items: array, total: int }
	 */
	public static function get_all( $page = 1, $per_page = 30 ) {
		global $wpdb;

		$table    = self::get_table_name();
		$page     = max( 1, (int) $page );
		$per_page = max( 1, (int) $per_page );
		$offset   = ( $page - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, to_email, subject, is_read, captured FROM {$table} ORDER BY captured DESC LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return array(
			'items' => $items ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Return a single email row including body.
	 *
	 * @param int $id
	 * @return array|null
	 */
	public static function get_by_id( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::get_table_name() . ' WHERE id = %d',
				(int) $id
			),
			ARRAY_A
		);
	}

	/**
	 * Return the count of unread emails for the current site.
	 *
	 * @return int
	 */
	public static function get_unread_count() {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_read = 0" );
	}

	// ------------------------------------------------------------------
	// Delete
	// ------------------------------------------------------------------

	/**
	 * Delete a single email by ID.
	 *
	 * @param int $id
	 * @return bool True on success.
	 */
	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete(
			self::get_table_name(),
			array( 'id' => (int) $id ),
			array( '%d' )
		);
	}

	/**
	 * Delete all emails for the current site.
	 */
	public static function delete_all() {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
}
