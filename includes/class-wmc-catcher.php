<?php
/**
 * Email interception for SSP Mail Catcher & Viewer.
 *
 * Uses two hooks, both at priority 1:
 *  - wp_mail filter       → captures the email data and saves it to the DB.
 *  - pre_wp_mail filter   → short-circuits wp_mail() so PHPMailer never runs.
 *
 * Priority 1 ensures these run before any SMTP plugin or other mail handler.
 * Returning true from pre_wp_mail tells the calling code that the send succeeded.
 *
 * Requires WordPress 5.7+ for pre_wp_mail (released May 2021).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Catcher {

	public static function init() {
		// Capture first so we have the data before we block sending.
		add_filter( 'wp_mail',     array( __CLASS__, 'capture_email' ),  1, 1 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'prevent_send' ),   1, 2 );
	}

	/**
	 * Save the email to the database.
	 *
	 * Runs on the wp_mail filter — receives and must return the args array unchanged.
	 *
	 * @param array $args wp_mail() args: to, subject, message, headers, attachments.
	 * @return array Unchanged args.
	 */
	public static function capture_email( $args ) {
		if ( wmc_is_enabled() ) {
			wmc_store_email( $args );
		}
		return $args;
	}

	/**
	 * Short-circuit wp_mail() to prevent real sending.
	 *
	 * Runs on the pre_wp_mail filter.
	 * - Returning true  → wp_mail() returns true (caller sees "send succeeded").
	 * - Returning null  → wp_mail() proceeds normally.
	 *
	 * @param null|bool $return Current filter value (null = not intercepted yet).
	 * @param array     $atts   The same args passed to wp_mail().
	 * @return null|bool
	 */
	public static function prevent_send( $return, $atts ) {
		if ( wmc_is_enabled() ) {
			return true; // Fake success — PHPMailer never instantiated.
		}
		return $return; // null = proceed normally.
	}
}
