<?php
/**
 * Handles custom user roles for Smart Chat.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Roles
 */
class SmartChat_Roles {

	/**
	 * Constructor.
	 */
	public function __construct() {
	}

	/* -------------------------------------------------------------------------
	 * Role creation / removal
	 * ---------------------------------------------------------------------- */

	/**
	 * Create plugin roles on activation.
	 */
	public static function create_roles() {
		add_role(
			'chat_agent',
			__( 'Chat Agent', 'smartcode-live-chat' ),
			array(
				'read'            => true,
				'smartchat_agent' => true,
				'upload_files'    => true,
			)
		);

		add_role(
			'chat_manager',
			__( 'Chat Manager', 'smartcode-live-chat' ),
			array(
				'read'              => true,
				'smartchat_agent'   => true,
				'smartchat_manager' => true,
				'upload_files'      => true,
			)
		);

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'smartchat_agent' );
			$admin->add_cap( 'smartchat_manager' );
		}
	}

	/**
	 * Remove plugin roles on uninstall.
	 */
	public static function remove_roles() {
		remove_role( 'chat_agent' );
		remove_role( 'chat_manager' );
	}

	/* -------------------------------------------------------------------------
	 * Capability checks
	 * ---------------------------------------------------------------------- */

	/**
	 * Whether the current user is a chat agent.
	 *
	 * @return bool
	 */
	public static function current_user_is_agent() {
		return current_user_can( 'smartchat_agent' );
	}

	/**
	 * Whether the current user is a chat manager.
	 *
	 * @return bool
	 */
	public static function current_user_is_manager() {
		return current_user_can( 'smartchat_manager' );
	}

	/**
	 * Get all users with chat agent access.
	 *
	 * @return WP_User[]
	 */
	public static function get_agents() {
		return get_users(
			array(
				'capability' => 'smartchat_agent',
				'orderby'    => 'display_name',
			)
		);
	}
}
