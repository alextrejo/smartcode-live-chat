<?php
/**
 * Plugin Name: Smartcode Live Chat
 * Plugin URI:  https://smartcode.net/live-chat
 * Description: A live chat plugin for WordPress. Connect customers with agents in real time.
 * Version:     1.0.0
 * Author:      Alexander Trejo @ Smartcode.net
 * Author URI:  https://smartcode.net
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: smartcode-live-chat
 * Domain Path: /languages
 * Requires at least: 6.2
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'SMARTCHAT_VERSION', '1.0.0' );

/**
 * Seconds of customer inactivity before an active chat is auto-closed
 * as abandoned. The customer polls every 3 s, so 25 s = ~8 missed polls.
 * Override in wp-config.php: define( 'SMARTCHAT_ABANDON_TIMEOUT', 45 );
 */
if ( ! defined( 'SMARTCHAT_ABANDON_TIMEOUT' ) ) {
	define( 'SMARTCHAT_ABANDON_TIMEOUT', 25 );
}
define( 'SMARTCHAT_PLUGIN_FILE', __FILE__ );
define( 'SMARTCHAT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMARTCHAT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// ── Core — loaded on every request (admin, front end, AJAX, cron) ────────────
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-install.php';
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-poll-token.php';
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-roles.php';
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-db.php';
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-ajax.php';
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-settings.php';
require_once SMARTCHAT_PLUGIN_DIR . 'includes/class-smartchat-queue-cleanup.php';

// SmartChat_Admin is always loaded: its static methods login_redirect() and
// on_logout() are registered as hooks before any admin/front-end check runs.
require_once SMARTCHAT_PLUGIN_DIR . 'admin/class-smartchat-admin.php';

// Admin bar is needed on both admin pages and the front end (agents browsing
// the site need the toggle/queue nodes). Load everywhere; instantiation is
// gated by is_user_logged_in() in init_hooks().
require_once SMARTCHAT_PLUGIN_DIR . 'admin/class-smartchat-admin-bar.php';

// ── Admin only — never needed on the public front end ─────────────────────────
if ( is_admin() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
	require_once SMARTCHAT_PLUGIN_DIR . 'admin/class-smartchat-reports.php';
}

// ── Front end only — never needed in wp-admin ──────────────────────────────────
if ( ! is_admin() ) {
	require_once SMARTCHAT_PLUGIN_DIR . 'public/class-smartchat-frontend.php';
}

/**
 * Main plugin class.
 */
final class SmartChat {

	/**
	 * Single instance.
	 *
	 * @var SmartChat
	 */
	private static $instance = null;

	/**
	 * Get single instance.
	 *
	 * @return SmartChat
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init WordPress hooks.
	 */
	private function init_hooks() {
		// Registered immediately — both hooks must be in place before the auth events fire.
		add_filter( 'login_redirect', array( 'SmartChat_Admin', 'login_redirect' ), 10, 3 );
		add_action( 'wp_logout',       array( 'SmartChat_Admin', 'on_logout' ),       10, 1 );
		add_action( 'plugins_loaded', array( 'SmartChat_Install', 'maybe_upgrade' ) );
		add_action( 'init', array( $this, 'init' ) );

		// Queue cleanup cron: interval filter must be registered before WP reads schedules.
		SmartChat_Queue_Cleanup::register();

		// Roles enforcement — must run on every context (admin, front end, AJAX, cron).
		new SmartChat_Roles();

		// AJAX handlers — admin-ajax.php is technically admin context but serves
		// guest customers too, so always load.
		new SmartChat_Ajax();

		if ( is_admin() ) {
			// Back-end only: menus, reports, settings, enqueue scripts.
			new SmartChat_Admin();
			new SmartChat_Reports();
		}

		if ( ! is_admin() ) {
			// Front-end only: chat widget HTML + scripts.
			new SmartChat_Frontend();
		}

		// Admin bar renders on both front end and back end for logged-in agents/managers.
		// Load only when a user is logged in — skips anonymous front-end visitors entirely.
		if ( is_user_logged_in() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			new SmartChat_Admin_Bar();
		}

		// Hook: allow plugin to extend.
		do_action( 'smartchat_loaded' );
	}

	/**
	 * Init.
	 */
	public function init() {
		do_action( 'smartchat_init' );
	}
}

/**
 * Activation / Deactivation hooks.
 */
register_activation_hook( __FILE__, array( 'SmartChat_Install', 'activate' ) );
register_activation_hook( __FILE__, array( 'SmartChat_Queue_Cleanup', 'schedule' ) );
register_deactivation_hook( __FILE__, array( 'SmartChat_Install', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'SmartChat_Queue_Cleanup', 'unschedule' ) );

/**
 * Boot the plugin.
 */
function smartchat() {
	return SmartChat::instance();
}
add_action( 'plugins_loaded', 'smartchat' );
