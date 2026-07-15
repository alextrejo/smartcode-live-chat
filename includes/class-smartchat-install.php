<?php
/**
 * Plugin installation: creates DB tables and sets defaults.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Install
 */
class SmartChat_Install {

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		SmartChat_Roles::create_roles();
		self::set_default_options();
		flush_rewrite_rules();
		// Flag so admin_init can redirect to the welcome/help page.
		set_transient( 'smartchat_activation_redirect', true, 30 );
		do_action( 'smartchat_activated' );
	}

	/**
	 * Run DB upgrades when plugin version changes.
	 * Safe to call on every load — dbDelta only alters what's needed.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'smartchat_db_version' ) !== SMARTCHAT_VERSION ) {
			self::create_tables();
			update_option( 'smartchat_db_version', SMARTCHAT_VERSION );
			// Ensure the cleanup cron is scheduled after an upgrade.
			SmartChat_Queue_Cleanup::schedule();
		}
	}

	/**
	 * Plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
		do_action( 'smartchat_deactivated' );
	}

	/**
	 * Create all required database tables.
	 */
	public static function create_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// smart_chat_users.
		$sql = "CREATE TABLE {$wpdb->prefix}smart_chat_users (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			name VARCHAR(150) NOT NULL,
			email VARCHAR(190) NOT NULL,
			phone VARCHAR(30) NULL,
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			is_mobile TINYINT(1) DEFAULT 0,
			status ENUM('waiting','assigned','chatting','closed', 'cancelled') DEFAULT 'waiting',
			entry_date DATETIME NOT NULL,
			last_activity DATETIME NULL,
			is_typing TINYINT(1) DEFAULT 0,
			INDEX idx_email (email),
			INDEX idx_status (status),
			INDEX idx_ip (ip_address),
			INDEX idx_entry_date (entry_date)
		) $charset_collate;";
		dbDelta( $sql );

		// smart_chat_queue.
		$sql = "CREATE TABLE {$wpdb->prefix}smart_chat_queue (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			customer_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NULL,
			status ENUM('waiting','assigned') DEFAULT 'waiting',
			priority TINYINT DEFAULT 0,
			assigned_agent_id BIGINT UNSIGNED NULL,
			chat_id BIGINT UNSIGNED NULL,
			date_added DATETIME NOT NULL,
			INDEX idx_status_date (status, date_added),
			INDEX idx_customer (customer_id),
			INDEX idx_chat (chat_id)
		) $charset_collate;";
		dbDelta( $sql );

		// smart_chat_log.
		$sql = "CREATE TABLE {$wpdb->prefix}smart_chat_log (
			chat_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			customer_id BIGINT UNSIGNED NOT NULL,
			agent_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NULL,
			chat_started DATETIME NOT NULL,
			chat_ended DATETIME NULL,
			first_client_message_at DATETIME NULL,
			first_agent_response_at DATETIME NULL,
			total_client_messages INT DEFAULT 0,
			total_agent_messages INT DEFAULT 0,
			duration_seconds INT UNSIGNED NULL,
			status ENUM('active','closed','abandoned','cancelled') DEFAULT 'active',
			rating TINYINT DEFAULT 0,
			INDEX idx_customer (customer_id),
			INDEX idx_started (chat_started),
			INDEX idx_status (status),
			INDEX idx_agent_chatstarted (agent_id, chat_started),
			INDEX idx_rating (rating)
		) $charset_collate;";
		dbDelta( $sql );

		// smart_chat_details.
		$sql = "CREATE TABLE {$wpdb->prefix}smart_chat_details (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			chat_id BIGINT UNSIGNED NOT NULL,
			sender ENUM('client','agent') NOT NULL,
			message TEXT NOT NULL,
			created_at DATETIME NOT NULL,
			INDEX idx_chat_message (chat_id, id),
			INDEX idx_created (created_at)
		) $charset_collate;";
		dbDelta( $sql );

		// smart_chat_agent_status.
		$sql = "CREATE TABLE {$wpdb->prefix}smart_chat_agent_status (
			agent_id BIGINT UNSIGNED PRIMARY KEY,
			current_chat_id BIGINT UNSIGNED NULL,
			is_online TINYINT(1) DEFAULT 0,
			is_chatting TINYINT(1) DEFAULT 0,
			is_typing TINYINT(1) DEFAULT 0,
			last_seen DATETIME NOT NULL,
			INDEX idx_online (is_online),
			INDEX idx_last_seen (last_seen)
		) $charset_collate;";
		dbDelta( $sql );

		// smart_chat_emails.
		$sql = "CREATE TABLE {$wpdb->prefix}smart_chat_emails (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			customer_id BIGINT UNSIGNED NOT NULL,
			department_id BIGINT UNSIGNED NULL,
			subject VARCHAR(190) NULL,
			message TEXT NOT NULL,
			status ENUM('sent','failed') DEFAULT 'sent',
			email_date DATETIME NOT NULL,
			INDEX idx_customer (customer_id),
			INDEX idx_date (email_date)
		) $charset_collate;";
		dbDelta( $sql );

		update_option( 'smartchat_db_version', SMARTCHAT_VERSION );
	}

	/**
	 * Set default plugin options on first install.
	 */
	private static function set_default_options() {
		$defaults = array(
			'position'        => 'bottom-right',
			'welcome_message' => __( 'Hello! How can we help you today?', 'smartcode-live-chat' ),
			'offline_message' => __( 'We are currently offline. Please leave us a message.', 'smartcode-live-chat' ),
			'email_recipients' => get_option( 'admin_email', '' ),
			'show_on'         => 'all',
			'selected_pages'  => array(),
		);

		if ( ! get_option( 'smartchat_settings' ) ) {
			update_option( 'smartchat_settings', $defaults );
		}
	}
}
