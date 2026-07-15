<?php
/**
 * Admin Bar nodes for Smart Chat.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Admin_Bar
 */
class SmartChat_Admin_Bar {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'add_nodes' ), 100 );
	}

	/**
	 * Add admin bar nodes.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function add_nodes( $wp_admin_bar ) {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$is_agent   = SmartChat_Roles::current_user_is_agent();
		$is_manager = SmartChat_Roles::current_user_is_manager();

		if ( ! $is_agent && ! $is_manager ) {
			return;
		}

		// ---- Agent nodes ----
		if ( $is_agent ) {
			$agent_id  = get_current_user_id();
			$status    = SmartChat_DB::get_agent_status( $agent_id );
			$is_online = $status ? (int) $status->is_online : 0;
			$chatting  = $status ? (int) $status->is_chatting : 0;
			$queue     = SmartChat_DB::get_queue_count();

			// Online / Offline toggle.
			$wp_admin_bar->add_node(
				array(
					'id'    => 'smartchat-toggle',
					'title' => sprintf(
						'<span id="smartchat-bar-status" class="smartchat-bar-dot %s"></span> %s',
						$is_online ? 'online' : 'offline',
						$is_online ? esc_html__( 'Chat: Online', 'smartcode-live-chat' ) : esc_html__( 'Chat: Offline', 'smartcode-live-chat' )
					),
					'href'  => '#',
					'meta'  => array(
						'class' => 'smartchat-adminbar-item',
						'title' => __( 'Toggle your chat availability', 'smartcode-live-chat' ),
					),
				)
			);

			// Start new chat button.
			$can_start = $is_online && ! $chatting && $queue > 0;
			$wp_admin_bar->add_node(
				array(
					'id'    => 'smartchat-start',
					'title' => sprintf(
						'<span id="smartchat-bar-start" class="%s">%s (%d)</span>',
						$can_start ? 'smartchat-btn-start' : 'smartchat-btn-start disabled',
						esc_html__( 'New Chat', 'smartcode-live-chat' ),
						$queue
					),
					'href'  => '#',
					'meta'  => array(
						'class' => 'smartchat-adminbar-item',
						'title' => __( 'Start chat with next customer in queue', 'smartcode-live-chat' ),
					),
				)
			);
		}

		// ---- Manager nodes ----
		if ( $is_manager ) {
			$queue_count  = SmartChat_DB::get_queue_count();
			// Exclude the logged-in manager from the online agent count.
			$agent_count  = SmartChat_DB::get_online_agent_count( get_current_user_id() );

			$wp_admin_bar->add_node(
				array(
					'id'    => 'smartchat-queue',
					'title' => sprintf(
						/* translators: %d: queue count */
						esc_html__( 'Chat Queue: %d', 'smartcode-live-chat' ),
						$queue_count
					),
					'href'  => admin_url( 'admin.php?page=smartchat-queue' ),
					'meta'  => array( 'class' => 'smartchat-adminbar-item smartchat-manager-item' ),
				)
			);

			$wp_admin_bar->add_node(
				array(
					'id'    => 'smartchat-online-agents',
					'title' => sprintf(
						/* translators: %d: online agent count */
						esc_html__( 'Online Agents: %d', 'smartcode-live-chat' ),
						$agent_count
					),
					'href'  => admin_url( 'admin.php?page=smartchat-agents' ),
					'meta'  => array( 'class' => 'smartchat-adminbar-item smartchat-manager-item' ),
				)
			);
		}

		do_action( 'smartchat_admin_bar_nodes', $wp_admin_bar );
	}
}
