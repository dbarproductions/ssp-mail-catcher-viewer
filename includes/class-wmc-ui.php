<?php
/**
 * UI layer for SSP Mail Catcher & Viewer.
 *
 * Responsibilities:
 *  - Settings page (Settings > Mail Catcher) with enable toggle.
 *  - WordPress admin bar item: mail icon + unread count badge.
 *  - Enqueue JS/CSS assets when the admin bar is showing and catching is enabled.
 *  - Render the hidden inbox panel HTML (shown/hidden via JS).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_UI {

	public static function init() {
		// Settings
		add_action( 'admin_menu',  array( __CLASS__, 'register_settings_page' ) );
		add_action( 'admin_init',  array( __CLASS__, 'register_settings' ) );

		// Admin bar
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_item' ), 999 );

		// Assets + panel HTML (both frontend and wp-admin)
		add_action( 'wp_enqueue_scripts',    array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_footer',    array( __CLASS__, 'render_panel' ) );
		add_action( 'admin_footer', array( __CLASS__, 'render_panel' ) );
	}

	// ------------------------------------------------------------------
	// Settings page
	// ------------------------------------------------------------------

	public static function register_settings_page() {
		add_options_page(
			__( 'SSP Mail Catcher & Viewer', 'ssp-mail-catcher-viewer' ),
			__( 'Mail Catcher', 'ssp-mail-catcher-viewer' ),
			'manage_options',
			'ssp-mail-catcher-viewer',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'wmc_settings_group',
			'wmc_enabled',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 0,
			)
		);

		add_settings_section(
			'wmc_main_section',
			'',
			'__return_null',
			'ssp-mail-catcher-viewer'
		);

		add_settings_field(
			'wmc_enabled',
			__( 'Enable Mail Catcher', 'ssp-mail-catcher-viewer' ),
			array( __CLASS__, 'render_field_enabled' ),
			'ssp-mail-catcher-viewer',
			'wmc_main_section'
		);
	}

	public static function render_field_enabled() {
		$enabled = get_option( 'wmc_enabled', 0 );
		?>
		<label>
			<input type="checkbox" name="wmc_enabled" value="1" <?php checked( 1, $enabled ); ?>>
			<?php esc_html_e( 'Intercept all outgoing emails on this site and store them in the inbox. No real emails will be sent while this is enabled.', 'ssp-mail-catcher-viewer' ); ?>
		</label>
		<?php
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Handle "Clear All" action submitted from the settings page.
		if ( ! empty( $_POST['wmc_clear_all'] ) && check_admin_referer( 'wmc_clear_all_action' ) ) {
			WMC_DB::delete_all();
			add_settings_error( 'wmc_messages', 'wmc_cleared', __( 'All captured emails deleted.', 'ssp-mail-catcher-viewer' ), 'updated' );
		}

		settings_errors( 'wmc_messages' );

		$total = WMC_DB::get_all( 1, 1 )['total'];
		$unread = WMC_DB::get_unread_count();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SSP Mail Catcher & Viewer', 'ssp-mail-catcher-viewer' ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'wmc_settings_group' );
				do_settings_sections( 'ssp-mail-catcher-viewer' );
				submit_button( __( 'Save Settings', 'ssp-mail-catcher-viewer' ) );
				?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Inbox Status', 'ssp-mail-catcher-viewer' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: total email count, 2: unread count */
					esc_html__( '%1$d email(s) stored — %2$d unread. Use the mail icon in the admin bar to read them.', 'ssp-mail-catcher-viewer' ),
					$total,
					$unread
				);
				?>
			</p>

			<?php if ( $total > 0 ) : ?>
				<form method="post">
					<?php wp_nonce_field( 'wmc_clear_all_action' ); ?>
					<input
						type="submit"
						name="wmc_clear_all"
						class="button button-secondary"
						value="<?php esc_attr_e( 'Clear All Emails', 'ssp-mail-catcher-viewer' ); ?>"
						onclick="return confirm('<?php esc_attr_e( 'Delete all captured emails? This cannot be undone.', 'ssp-mail-catcher-viewer' ); ?>')"
					>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	// ------------------------------------------------------------------
	// Admin bar item
	// ------------------------------------------------------------------

	public static function add_admin_bar_item( $wp_admin_bar ) {
		if ( ! is_admin_bar_showing() || ! is_user_logged_in() || ! wmc_is_enabled() ) {
			return;
		}

		/** @see WMC_Ajax::verify() */
		$cap = apply_filters( 'wmc_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			return;
		}

		$count = WMC_DB::get_unread_count();
		$badge = $count > 0
			? '<span class="wmc-badge" aria-label="' . esc_attr( sprintf( _n( '%d unread email', '%d unread emails', $count, 'ssp-mail-catcher-viewer' ), $count ) ) . '">' . esc_html( $count ) . '</span>'
			: '';

		$title = '<span class="ab-icon dashicons dashicons-email-alt2" aria-hidden="true"></span>'
		       . '<span class="ab-label wmc-ab-label">' . esc_html__( 'Inbox', 'ssp-mail-catcher-viewer' ) . $badge . '</span>';

		$wp_admin_bar->add_node( array(
			'id'    => 'wmc-inbox',
			'title' => $title,
			'href'  => '#',
			'meta'  => array(
				'class' => 'wmc-admin-bar-item',
				'title' => __( 'Captured Emails Inbox', 'ssp-mail-catcher-viewer' ),
			),
		) );
	}

	// ------------------------------------------------------------------
	// Assets + panel HTML
	// ------------------------------------------------------------------

	/**
	 * Only enqueue assets when the admin bar is active, the user is logged in,
	 * catching is enabled, and the user has the required capability.
	 */
	public static function enqueue_assets() {
		if ( ! is_admin_bar_showing() || ! is_user_logged_in() || ! wmc_is_enabled() ) {
			return;
		}
		$cap = apply_filters( 'wmc_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			return;
		}

		wp_enqueue_style(
			'wmc-inbox',
			WMC_PLUGIN_URL . 'assets/wmc-inbox.css',
			array(),
			WMC_VERSION
		);

		wp_enqueue_script(
			'wmc-inbox',
			WMC_PLUGIN_URL . 'assets/wmc-inbox.js',
			array(),
			WMC_VERSION,
			true  // Load in footer.
		);

		wp_localize_script( 'wmc-inbox', 'wmcData', array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wmc_nonce' ),
			'i18n'    => array(
				'loading'     => __( 'Loading…', 'ssp-mail-catcher-viewer' ),
				'no_emails'   => __( 'No emails captured yet.', 'ssp-mail-catcher-viewer' ),
				'back'        => __( '← Back', 'ssp-mail-catcher-viewer' ),
				'delete'      => __( 'Delete', 'ssp-mail-catcher-viewer' ),
				'clear_all'   => __( 'Clear All', 'ssp-mail-catcher-viewer' ),
				'confirm_del' => __( 'Delete this email?', 'ssp-mail-catcher-viewer' ),
				'confirm_all' => __( 'Delete all captured emails?', 'ssp-mail-catcher-viewer' ),
				'to'          => __( 'To:', 'ssp-mail-catcher-viewer' ),
				'error'       => __( 'An error occurred. Please try again.', 'ssp-mail-catcher-viewer' ),
				'no_subject'  => __( '(no subject)', 'ssp-mail-catcher-viewer' ),
				'yesterday'   => __( 'Yesterday', 'ssp-mail-catcher-viewer' ),
			),
		) );
	}

	/**
	 * Render the inbox panel and overlay into the page footer.
	 * The panel starts hidden; JS shows it when the admin bar icon is clicked.
	 */
	public static function render_panel() {
		if ( ! is_admin_bar_showing() || ! is_user_logged_in() || ! wmc_is_enabled() ) {
			return;
		}
		$cap = apply_filters( 'wmc_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			return;
		}
		?>
		<div id="wmc-overlay" class="wmc-overlay"></div>
		<div id="wmc-panel"
		     class="wmc-panel"
		     role="dialog"
		     aria-modal="true"
		     aria-label="<?php esc_attr_e( 'Mail Inbox', 'ssp-mail-catcher-viewer' ); ?>">

			<div class="wmc-panel-header">
				<span class="wmc-panel-title"><?php esc_html_e( 'Mail Inbox', 'ssp-mail-catcher-viewer' ); ?></span>
				<button class="wmc-panel-close"
				        aria-label="<?php esc_attr_e( 'Close inbox', 'ssp-mail-catcher-viewer' ); ?>">
					&#x2715;
				</button>
			</div>

			<div id="wmc-list-view" class="wmc-panel-body wmc-list-view">
				<p class="wmc-loading"><?php esc_html_e( 'Loading…', 'ssp-mail-catcher-viewer' ); ?></p>
			</div>

			<div id="wmc-detail-view" class="wmc-panel-body wmc-detail-view"></div>
		</div>
		<?php
	}
}
