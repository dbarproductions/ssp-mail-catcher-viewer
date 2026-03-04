<?php
/**
 * AJAX handlers for SSP Mail Catcher & Viewer inbox operations.
 *
 * All endpoints:
 *  - Require the user to be logged in.
 *  - Verify a nonce (wmc_nonce).
 *  - Check the wmc_capability filter (default: manage_options).
 *  - Only operate when wmc_is_enabled() returns true.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Ajax {

	public static function init() {
		add_action( 'wp_ajax_wmc_get_list',     array( __CLASS__, 'get_list' ) );
		add_action( 'wp_ajax_wmc_get_email',    array( __CLASS__, 'get_email' ) );
		add_action( 'wp_ajax_wmc_delete_email', array( __CLASS__, 'delete_email' ) );
		add_action( 'wp_ajax_wmc_clear_all',    array( __CLASS__, 'clear_all' ) );
	}

	// ------------------------------------------------------------------
	// Shared validation helpers
	// ------------------------------------------------------------------

	/**
	 * Verify nonce, login state, enabled state, and capability.
	 * Sends a JSON error and exits on failure.
	 */
	private static function verify() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Not logged in.', 'ssp-mail-catcher-viewer' ) ), 403 );
		}

		if ( ! check_ajax_referer( 'wmc_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'ssp-mail-catcher-viewer' ) ), 403 );
		}

		if ( ! wmc_is_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Mail catcher is not enabled.', 'ssp-mail-catcher-viewer' ) ), 403 );
		}

		/**
		 * Filter the capability required to view the inbox.
		 *
		 * @param string $cap Default: 'manage_options'.
		 */
		$cap = apply_filters( 'wmc_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'ssp-mail-catcher-viewer' ) ), 403 );
		}
	}

	// ------------------------------------------------------------------
	// Handlers
	// ------------------------------------------------------------------

	/**
	 * Return a paginated list of emails (metadata only — no body).
	 *
	 * POST params: page (int, optional)
	 * Returns: { items: [...], total: int }
	 */
	public static function get_list() {
		self::verify();

		$page   = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$result = WMC_DB::get_all( $page, 30 );

		wp_send_json_success( $result );
	}

	/**
	 * Return a single email (full body) and mark it read.
	 *
	 * POST params: id (int)
	 * Returns: email row array + unread_count
	 */
	public static function get_email() {
		self::verify();

		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$email = $id ? WMC_DB::get_by_id( $id ) : null;

		if ( ! $email ) {
			wp_send_json_error( array( 'message' => __( 'Email not found.', 'ssp-mail-catcher-viewer' ) ), 404 );
		}

		WMC_DB::mark_read( $id );
		$email['is_read']     = 1;
		$email['unread_count'] = WMC_DB::get_unread_count();

		wp_send_json_success( $email );
	}

	/**
	 * Delete a single email.
	 *
	 * POST params: id (int)
	 * Returns: { unread_count: int }
	 */
	public static function delete_email() {
		self::verify();

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! $id || ! WMC_DB::delete( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not delete email.', 'ssp-mail-catcher-viewer' ) ), 400 );
		}

		wp_send_json_success( array( 'unread_count' => WMC_DB::get_unread_count() ) );
	}

	/**
	 * Delete all emails for the current site.
	 *
	 * Returns: { unread_count: 0 }
	 */
	public static function clear_all() {
		self::verify();

		WMC_DB::delete_all();

		wp_send_json_success( array( 'unread_count' => 0 ) );
	}
}
