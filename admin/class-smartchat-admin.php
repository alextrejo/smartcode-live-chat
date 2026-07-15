<?php
/**
 * Admin pages for Smart Chat.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Admin
 */
class SmartChat_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_post_smartchat_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_to_welcome' ) );
	}

	/**
	 * Register admin menus.
	 */
	public function add_menus() {
		// Main menu visible to agents and managers.
		add_menu_page(
			__( 'Smart Chat', 'smartcode-live-chat' ),
			__( 'Smart Chat', 'smartcode-live-chat' ),
			'smartchat_agent',
			'smartchat',
			array( $this, 'page_agent_dashboard' ),
			'dashicons-format-chat',
			58
		);

		// Agent dashboard (my chats).
		add_submenu_page(
			'smartchat',
			__( 'My Chats', 'smartcode-live-chat' ),
			__( 'My Chats', 'smartcode-live-chat' ),
			'smartchat_agent',
			'smartchat',
			array( $this, 'page_agent_dashboard' )
		);

		// Queue page (managers).
		add_submenu_page(
			'smartchat',
			__( 'Chat Queue', 'smartcode-live-chat' ),
			__( 'Chat Queue', 'smartcode-live-chat' ),
			'smartchat_manager',
			'smartchat-queue',
			array( $this, 'page_queue' )
		);

		// Online Agents page (managers).
		add_submenu_page(
			'smartchat',
			__( 'Online Agents', 'smartcode-live-chat' ),
			__( 'Online Agents', 'smartcode-live-chat' ),
			'smartchat_manager',
			'smartchat-agents',
			array( $this, 'page_agents' )
		);

		// Settings page (managers).
		add_submenu_page(
			'smartchat',
			__( 'Settings', 'smartcode-live-chat' ),
			__( 'Settings', 'smartcode-live-chat' ),
			'smartchat_manager',
			'smartchat-settings',
			array( $this, 'page_settings' )
		);

		// Welcome/help page — registered but hidden from navigation.
		add_submenu_page(
			null,
			__( 'Welcome to Smart Chat', 'smartcode-live-chat' ),
			__( 'Welcome', 'smartcode-live-chat' ),
			'manage_options',
			'smartchat-welcome',
			array( $this, 'page_welcome' )
		);

		do_action( 'smartchat_admin_menus' );
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if(strpos( $hook, 'smartchat' ) === false && !SmartChat_Roles::current_user_is_agent()) return;

		wp_enqueue_style( 'smartchat-admin', SMARTCHAT_PLUGIN_URL . 'admin/css/smartchat-admin.css', array(), SMARTCHAT_VERSION );
		wp_enqueue_script(
			'smartchat-agent',
			SMARTCHAT_PLUGIN_URL . 'admin/js/smartchat-agent-backend.js',
			array(),
			SMARTCHAT_VERSION,
			true
		);
		wp_localize_script( 'smartchat-agent', 'SmartChatAgent', self::get_agent_js_data() );

		if ( false !== strpos( $hook, 'smartchat-settings' ) ) {
			wp_enqueue_script(
				'smartchat-settings',
				SMARTCHAT_PLUGIN_URL . 'admin/js/smartchat-settings.js',
				array(),
				SMARTCHAT_VERSION,
				true
			);
		}
	}

	/**
	 * JS data for agent script.
	 *
	 * Public/static so SmartChat_Frontend can reuse it to localize the same
	 * script when enqueued on the front end for the admin bar nodes.
	 *
	 * @return array
	 */
	public static function get_agent_js_data() {
		$agent_id = get_current_user_id();
		$status   = SmartChat_DB::get_agent_status( $agent_id );
		return array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( 'smartchat_agent_nonce' ),
			// HMAC-authenticated polling action through admin-ajax.php.
			'pollUrl'    => admin_url( 'admin-ajax.php' ),
			'pollToken'  => SmartChat_Poll_Token::issue( 'agent', $agent_id ),
			'agentId'    => $agent_id,
			'isOnline'   => $status ? (int) $status->is_online : 0,
			'isChatting' => $status ? (int) $status->is_chatting : 0,
			'currentChat'=> $status ? (int) $status->current_chat_id : 0,
			'popupScriptUrl' => plugins_url( 'admin/js/smartchat-agent-popup.js', SMARTCHAT_PLUGIN_FILE ) . '?ver=' . SMARTCHAT_VERSION,
			'queueCount' => SmartChat_DB::get_queue_count(),
			'i18n'       => array(
				'online'          => __( 'Online', 'smartcode-live-chat' ),
				'available'       => __( 'Available', 'smartcode-live-chat' ),
				'inChat'          => __( 'In Chat', 'smartcode-live-chat' ),
				'offline'         => __( 'Offline', 'smartcode-live-chat' ),
				'startChat'       => __( 'Start Chat', 'smartcode-live-chat' ),
				'endChat'         => __( 'End Chat', 'smartcode-live-chat' ),
				'sendMessage'     => __( 'Send', 'smartcode-live-chat' ),
				'typeMessage'     => __( 'Type a message...', 'smartcode-live-chat' ),
				'chatEnded'       => __( 'Chat ended.', 'smartcode-live-chat' ),
				'noQueue'         => __( 'No customers waiting.', 'smartcode-live-chat' ),
				'confirmEnd'      => __( 'End this chat?', 'smartcode-live-chat' ),
				'chatWith'        => __( 'Chat with', 'smartcode-live-chat' ),
				'popupBlocked'    => __( 'Please allow popups for this site to open the chat window.', 'smartcode-live-chat' ),
				'you'             => __( 'You', 'smartcode-live-chat' ),
				'customer'        => __( 'Customer', 'smartcode-live-chat' ),
				'isTyping'        => __( 'is typing...', 'smartcode-live-chat' ),
				'abandoned'       => __( 'User has abandoned the chat.', 'smartcode-live-chat' ),
			),
		);
	}

	/**
	 * Agent dashboard page — own chats with filters, sorting, search and transcript view.
	 */
	public function page_agent_dashboard() {
		if ( ! current_user_can( 'smartchat_agent' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'smartcode-live-chat' ) );
		}

		// ── Transcript sub-view (agents may view their own chats only) ────────
		if ( isset( $_GET['view_chat'] ) ) {
			check_admin_referer( 'smartchat_view_agent_chat' );

			$chat_id = absint( wp_unslash( $_GET['view_chat'] ) );
			$chat    = SmartChat_DB::get_chat( $chat_id );

				// Agents can only view their own transcripts.
				if ( ! $chat || ( ! current_user_can( 'smartchat_manager' )
					&& (int) $chat->agent_id !== get_current_user_id() ) ) {
				wp_die( esc_html__( 'You do not have permission to view this transcript.', 'smartcode-live-chat' ) );
			}

			$transcript = SmartChat_DB::get_transcript( $chat_id );
			include SMARTCHAT_PLUGIN_DIR . 'admin/views/partial-transcript.php';
			return;
		}

		$agent_id = get_current_user_id();
		$status   = SmartChat_DB::get_agent_status( $agent_id );

		// ── Filters ───────────────────────────────────────────────────────────
		if ( $this->has_agent_dashboard_query_input() ) {
			check_admin_referer( 'smartchat_agent_dashboard_filter' );
		}

		$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
		$search = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';

		// ── Sorting ───────────────────────────────────────────────────────────
		$allowed_order = array( 'chat_started', 'customer_name' );
		$allowed_dir   = array( 'ASC', 'DESC' );
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order = isset( $_GET['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : '';
		$orderby       = in_array( $orderby, $allowed_order, true ) ? $orderby : 'chat_started';
		$order         = in_array( $order, $allowed_dir, true ) ? $order : 'DESC';

		// ── Build query ───────────────────────────────────────────────────────
		global $wpdb;
		$lt = $wpdb->prefix . 'smart_chat_log';
		$ut = $wpdb->prefix . 'smart_chat_users';

		$where = $wpdb->prepare( 'WHERE l.agent_id = %d', $agent_id );

		if ( $date_from ) {
			$where .= $wpdb->prepare( ' AND DATE(l.chat_started) >= %s', $date_from );
		}
		if ( $date_to ) {
			$where .= $wpdb->prepare( ' AND DATE(l.chat_started) <= %s', $date_to );
		}
		if ( $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND (u.name LIKE %s OR u.email LIKE %s)', $like, $like );
		}

		// Map orderby to a result-set identifier that can be safely escaped with %i.
		$order_col = ( 'customer_name' === $orderby ) ? 'customer_name' : 'chat_started';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table query with sanitized identifiers and prepared WHERE fragments.
		if ( 'ASC' === $order ) {
			$chats = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT l.*, u.name AS customer_name, u.email AS customer_email
				 FROM %i l
				 LEFT JOIN %i u ON u.id = l.customer_id
				 $where
				 ORDER BY %i ASC
				 LIMIT 100",
					$lt,
					$ut,
					$order_col
				)
			);
		} else {
			$chats = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT l.*, u.name AS customer_name, u.email AS customer_email
				 FROM %i l
				 LEFT JOIN %i u ON u.id = l.customer_id
				 $where
				 ORDER BY %i DESC
				 LIMIT 100",
					$lt,
					$ut,
					$order_col
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-agent-dashboard.php';
	}

	/**
	 * Queue page.
	 */
	public function page_queue() {
		if ( ! SmartChat_Roles::current_user_is_manager() ) {
			wp_die( esc_html__( 'You do not have permission.', 'smartcode-live-chat' ) );
		}
		$queue = SmartChat_DB::get_queue();
		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-queue.php';
	}

	/**
	 * Online agents page.
	 */
	public function page_agents() {
		if ( ! SmartChat_Roles::current_user_is_manager() ) {
			wp_die( esc_html__( 'You do not have permission.', 'smartcode-live-chat' ) );
		}
		$agents        = SmartChat_Roles::get_agents();
		// Exclude the current manager from the online agents list/count.
		$online_agents = SmartChat_DB::get_online_agents( get_current_user_id() );
		$online_ids    = array_column( $online_agents, 'agent_id' );
		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-agents.php';
	}

	/**
	 * Settings page.
	 */
	public function page_settings() {
		if ( ! SmartChat_Roles::current_user_is_manager() ) {
			wp_die( esc_html__( 'You do not have permission.', 'smartcode-live-chat' ) );
		}
		$settings = SmartChat_Settings::get_all();
		$pages    = get_pages();
		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-settings.php';
	}

	/**
	 * Handle settings form POST.
	 */
	public function save_settings() {
		if ( ! current_user_can( 'smartchat_manager' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'smartcode-live-chat' ) );
		}
		check_admin_referer( 'smartchat_settings_save' );

		$settings_data = SmartChat_Settings::sanitize_input( $this->settings_post_input() );
		SmartChat_Settings::save( $settings_data );

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'smartchat-settings', 'updated' => '1' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Admin notices.
	 */
	public function admin_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flag.
		$updated = isset( $_GET['updated'] ) ? absint( wp_unslash( $_GET['updated'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page parameter.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 1 === $updated && 'smartchat-settings' === $page ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'smartcode-live-chat' ) . '</p></div>';
		}
	}

	/**
	 * Redirect chat agents and managers to their respective Smart Chat pages after login.
	 *
	 * Managers go to: Smart Chat > Online Agents
	 * Agents go to:   Smart Chat (dashboard)
	 * Everyone else:  default WordPress redirect (untouched).
	 *
	 * @param string           $redirect_to           Requested redirect URL.
	 * @param string           $requested_redirect_to Original requested redirect.
	 * @param WP_User|WP_Error $user                  Logged-in user object.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return $redirect_to;
		}

		// Check roles directly so administrators (who also hold chat caps) are never redirected.
		if ( isset( $user->roles ) && is_array( $user->roles ) ) {
			if ( in_array( 'chat_manager', $user->roles, true ) ) {
				return admin_url( 'admin.php?page=smartchat-agents' );
			}
			if ( in_array( 'chat_agent', $user->roles, true ) ) {
				return admin_url( 'admin.php?page=smartchat' );
			}
		}

		return $redirect_to;
	}

	/**
	 * Set agent is_online = 0 when a chat agent or manager logs out.
	 * Hooked early in smartcode-live-chat.php so it fires regardless of whether
	 * SmartChat_Admin has been instantiated.
	 *
	 * @param int $user_id WordPress user ID of the user logging out.
	 */
	public static function on_logout( int $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table update on logout.
		$wpdb->update(
			$wpdb->prefix . 'smart_chat_agent_status',
			array( 'is_online' => 0 ),
			array( 'agent_id'  => $user_id )
		);
	}

	/**
	 * Redirect to the welcome page after plugin activation.
	 * Fires on admin_init; reads and deletes the transient set during activate().
	 */
	public function maybe_redirect_to_welcome() {
		if ( ! get_transient( 'smartchat_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'smartchat_activation_redirect' );

		// Don't redirect on bulk activation or AJAX.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Core activation flow flag; no plugin state change occurs here.
		if ( isset( $_GET['activate-multi'] ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=smartchat-welcome' ) );
		exit;
	}

	/**
	 * Welcome / Getting Started page.
	 */
	public function page_welcome() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'smartcode-live-chat' ) );
		}
		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-welcome.php';
	}

	/**
	 * Return allowlisted settings POST input after nonce verification.
	 *
	 * SmartChat_Settings performs final validation and default fallback.
	 *
	 * @return array
	 */
	private function settings_post_input(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- save_settings() verifies the nonce before calling this helper.
		$selected_pages = array();
		if ( isset( $_POST['selected_pages'] ) && is_array( $_POST['selected_pages'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array values are sanitized individually with absint() below.
			$posted_pages = wp_unslash( $_POST['selected_pages'] );
			foreach ( $posted_pages as $posted_page ) {
				if ( is_scalar( $posted_page ) ) {
					$selected_pages[] = absint( $posted_page );
				}
			}
		}

		return array(
			'position'         => isset( $_POST['position'] ) ? sanitize_key( wp_unslash( $_POST['position'] ) ) : '',
			'primary_color'    => isset( $_POST['primary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['primary_color'] ) ) : '',
			'welcome_message'  => isset( $_POST['welcome_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['welcome_message'] ) ) : '',
			'offline_message'  => isset( $_POST['offline_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['offline_message'] ) ) : '',
			'email_recipients' => isset( $_POST['email_recipients'] ) ? sanitize_textarea_field( wp_unslash( $_POST['email_recipients'] ) ) : '',
			'show_on'          => isset( $_POST['show_on'] ) ? sanitize_key( wp_unslash( $_POST['show_on'] ) ) : '',
			'selected_pages'   => $selected_pages,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Determine whether the agent dashboard received user-controlled query input.
	 *
	 * @return bool
	 */
	private function has_agent_dashboard_query_input(): bool {
		foreach ( array( 'date_from', 'date_to', 'search', 'orderby', 'order' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This helper only detects whether filter input exists so the caller can enforce check_admin_referer() before reading values.
			if ( isset( $_GET[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}
}
