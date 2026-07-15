<?php
/**
 * Chat Reports for Smart Chat.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Reports
 */
class SmartChat_Reports {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menus' ) );
	}

	/**
	 * Add report sub-menus under Smart Chat.
	 */
	public function add_menus() {
		add_submenu_page(
			'smartchat',
			__( 'Daily Report', 'smartcode-live-chat' ),
			__( 'Daily Report', 'smartcode-live-chat' ),
			'smartchat_manager',
			'smartchat-reports',
			array( $this, 'page_daily_report' )
		);

		add_submenu_page(
			'smartchat',
			__( 'Chat History', 'smartcode-live-chat' ),
			__( 'Chat History', 'smartcode-live-chat' ),
			'smartchat_manager',
			'smartchat-history',
			array( $this, 'page_history' )
		);

		add_submenu_page(
			'smartchat',
			__( 'Chat Overview', 'smartcode-live-chat' ),
			__( 'Chat Overview', 'smartcode-live-chat' ),
			'smartchat_manager',
			'smartchat-chat-overview',
			array( $this, 'page_chat_overview' )
		);
	}

	/**
	 * Daily Report page.
	 */
	public function page_daily_report() {
		if ( ! current_user_can( 'smartchat_manager' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'smartcode-live-chat' ) );
		}

		if ( isset( $_GET['report_date'] ) ) {
			check_admin_referer( 'smartchat_daily_report_filter' );
		}

		$date   = isset( $_GET['report_date'] ) ? sanitize_text_field( wp_unslash( $_GET['report_date'] ) ) : gmdate( 'Y-m-d' );
		$chats  = SmartChat_DB::get_chats_by_date( $date );
		$stats  = SmartChat_DB::get_daily_agent_stats( $date );
		$agents = SmartChat_Roles::get_agents();

		$agent_stats = array();
		foreach ( $stats as $s ) {
			$agent_stats[ $s->agent_id ] = $s;
		}

		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-daily-report.php';
	}

	/**
	 * Chat History page.
	 */
	public function page_history() {
		if ( ! current_user_can( 'smartchat_manager' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'smartcode-live-chat' ) );
		}

		if ( $this->has_history_query_input() ) {
			check_admin_referer( 'smartchat_history_filter' );
		}

		$allowed_order = array( 'chat_started', 'customer_name', 'agent_name' );
		$allowed_dir   = array( 'ASC', 'DESC' );

		$agent_id = isset( $_GET['agent_id'] ) ? absint( wp_unslash( $_GET['agent_id'] ) ) : 0;
		$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '';
		$date_to = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '';
		$rating = isset( $_GET['rating'] ) ? absint( wp_unslash( $_GET['rating'] ) ) : 0;
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order = isset( $_GET['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : '';
		$orderby = in_array( $orderby, $allowed_order, true ) ? $orderby : 'chat_started';
		$order   = in_array( $order, $allowed_dir, true ) ? $order : 'DESC';

		$filters = array(
			'agent_id'  => $agent_id,
			'date_from' => $date_from,
			'date_to'   => $date_to,
			'rating'    => $rating,
			'orderby'   => $orderby,
			'order'     => $order,
		);

		$page   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$result = SmartChat_DB::get_chat_history( $filters, $page );
		$agents = SmartChat_Roles::get_agents();

		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-history.php';
	}

	/**
	 * Chat Overview page — aggregate chat stats over a date range.
	 */
	public function page_chat_overview() {
		if ( ! current_user_can( 'smartchat_manager' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'smartcode-live-chat' ) );
		}

		if ( isset( $_GET['date_from'] ) || isset( $_GET['date_to'] ) ) {
			check_admin_referer( 'smartchat_chat_overview_filter' );
		}

		$date_from = isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : gmdate( 'Y-m-d', strtotime( '-29 days' ) );
		$date_to   = isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : gmdate( 'Y-m-d' );

		$stats = SmartChat_DB::get_chat_overview_stats( $date_from, $date_to );

		include SMARTCHAT_PLUGIN_DIR . 'admin/views/page-chat-overview.php';
	}

	/**
	 * Determine whether the history page received user-controlled query input.
	 *
	 * @return bool
	 */
	private function has_history_query_input(): bool {
		foreach ( array( 'agent_id', 'date_from', 'date_to', 'rating', 'orderby', 'order', 'paged' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This helper only detects whether filter input exists so the caller can enforce check_admin_referer() before reading values.
			if ( isset( $_GET[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}
}
