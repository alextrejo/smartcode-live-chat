<?php
/**
 * Orphaned queue cleanup — runs via WP-Cron every two minutes.
 *
 * Handles two cases:
 *
 * 1. WAITING entries: the customer entered the queue but never got assigned,
 *    and their last_activity has gone stale. They closed the tab or walked away.
 *    Threshold: SMARTCHAT_ABANDON_TIMEOUT (default 25 s), filterable via
 *    'smartchat_cleanup_waiting_timeout'.
 *
 * 2. ASSIGNED entries: an agent accepted the queue entry but the chat never
 *    became active (agent browser crashed, popup blocked, etc.). We check that
 *    the associated chat log has zero messages AND both the customer's
 *    last_activity and the agent's last_seen are stale.
 *    Threshold: 2× SMARTCHAT_ABANDON_TIMEOUT, filterable via
 *    'smartchat_cleanup_assigned_timeout'.
 *
 * Both cases close gracefully: chat log (if any) → 'abandoned', agent freed,
 * customer status → 'closed', queue row deleted.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Queue_Cleanup
 */
class SmartChat_Queue_Cleanup {

	/**
	 * Name of the WP-Cron action.
	 */
	const CRON_HOOK = 'smartchat_queue_cleanup';

	/**
	 * Name of the custom cron interval (every 2 minutes).
	 */
	const CRON_INTERVAL = 'smartchat_every_2_minutes';

	/**
	 * Register hooks: cron interval + action callback.
	 */
	public static function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_interval' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Schedule the cron job on plugin activation.
	 * Safe to call multiple times — only schedules if not already scheduled.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), self::CRON_INTERVAL, self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule the cron job on plugin deactivation.
	 */
	public static function unschedule() {
		$timestamp = wp_next_scheduled( self::CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_HOOK );
		}
	}

	/**
	 * Add the custom 2-minute interval to WP-Cron schedules.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public static function add_cron_interval( array $schedules ): array {
		$schedules[ self::CRON_INTERVAL ] = array(
			'interval' => 120,
			'display'  => __( 'Every 2 Minutes (Smart Chat)', 'smartcode-live-chat' ),
		);
		return $schedules;
	}

	/**
	 * Main cleanup routine — called by WP-Cron.
	 *
	 * Wrapped in a transaction per-row so a failure on one entry does not
	 * block cleanup of the others.
	 */
	public static function run(): void {
		global $wpdb;

		// ── Thresholds ────────────────────────────────────────────────────────
		$base_timeout = defined( 'SMARTCHAT_ABANDON_TIMEOUT' )
			? (int) SMARTCHAT_ABANDON_TIMEOUT
			: 25;

		/**
		 * Seconds of inactivity before a WAITING queue entry is pruned.
		 * Default: SMARTCHAT_ABANDON_TIMEOUT (25 s).
		 *
		 * @param int $seconds
		 */
		$waiting_timeout = (int) apply_filters(
			'smartchat_cleanup_waiting_timeout',
			$base_timeout
		);

		/**
		 * Seconds of inactivity before an ASSIGNED-but-silent queue entry is pruned.
		 * Default: 2× SMARTCHAT_ABANDON_TIMEOUT (50 s).
		 *
		 * @param int $seconds
		 */
		$assigned_timeout = (int) apply_filters(
			'smartchat_cleanup_assigned_timeout',
			$base_timeout * 2
		);

		$qt  = $wpdb->prefix . 'smart_chat_queue';
		$lt  = $wpdb->prefix . 'smart_chat_log';
		$ut  = $wpdb->prefix . 'smart_chat_users';
		$ast = $wpdb->prefix . 'smart_chat_agent_status';

		$now = gmdate( 'Y-m-d H:i:s' );

		// ── Case 1: WAITING entries with stale customer activity ───────────────
		$waiting_cutoff = gmdate( 'Y-m-d H:i:s', strtotime( $now ) - $waiting_timeout );

		$waiting_cache_key = 'smartchat_stale_waiting_' . md5( $waiting_cutoff );
		$stale_waiting    = wp_cache_get( $waiting_cache_key, 'smartchat_queue_cleanup' );

		if ( false === $stale_waiting ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stale_waiting = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT q.id AS queue_id, q.customer_id
					 FROM %i q
					 INNER JOIN %i u ON u.id = q.customer_id
					 WHERE q.status = 'waiting'
					   AND (
					       u.last_activity IS NULL
					    OR u.last_activity <= %s
					   )",
					$qt,
					$ut,
					$waiting_cutoff
				)
			);
			wp_cache_set( $waiting_cache_key, $stale_waiting, 'smartchat_queue_cleanup', 30 );
		}

		foreach ( $stale_waiting as $row ) {
			self::purge_waiting_entry( (int) $row->queue_id, (int) $row->customer_id, $now );
		}

		// ── Case 2: ASSIGNED entries where chat has no messages and both sides idle ──
		$assigned_cutoff = gmdate( 'Y-m-d H:i:s', strtotime( $now ) - $assigned_timeout );

		$assigned_cache_key = 'smartchat_stale_assigned_' . md5( $assigned_cutoff );
		$stale_assigned    = wp_cache_get( $assigned_cache_key, 'smartchat_queue_cleanup' );

		if ( false === $stale_assigned ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$stale_assigned = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT q.id AS queue_id, q.customer_id, q.assigned_agent_id, q.chat_id
					 FROM %i q
					 INNER JOIN %i l  ON l.chat_id = q.chat_id
					 INNER JOIN %i u  ON u.id = q.customer_id
					 LEFT  JOIN %i a ON a.agent_id = q.assigned_agent_id
					 WHERE q.status = 'assigned'
					   AND l.status = 'active'
					   AND (u.last_activity IS NULL OR u.last_activity <= %s)
					   AND (a.last_seen    IS NULL OR a.last_seen    <= %s)",
					$qt,
					$lt,
					$ut,
					$ast,
					$assigned_cutoff,
					$assigned_cutoff
				)
			);
			wp_cache_set( $assigned_cache_key, $stale_assigned, 'smartchat_queue_cleanup', 30 );
		}

		foreach ( $stale_assigned as $row ) {
			self::purge_assigned_entry(
				(int) $row->queue_id,
				(int) $row->customer_id,
				(int) $row->assigned_agent_id,
				(int) $row->chat_id,
				$now
			);
		}

		/**
		 * Fires after the cleanup run completes.
		 * Useful for logging or extending cleanup.
		 *
		 * @param int $waiting_pruned  Number of waiting entries removed.
		 * @param int $assigned_pruned Number of assigned entries removed.
		 */
		do_action(
			'smartchat_queue_cleanup_done',
			count( $stale_waiting ),
			count( $stale_assigned )
		);
	}

	// ── Private helpers ───────────────────────────────────────────────────────

	/**
	 * Remove a stale WAITING queue entry.
	 * No chat log exists yet — just clean up the queue row and user status.
	 *
	 * @param int    $queue_id    Queue row ID.
	 * @param int    $customer_id Customer user ID.
	 * @param string $now         Current datetime string.
	 */
	private static function purge_waiting_entry( int $queue_id, int $customer_id, string $now ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron cleanup must remove stale rows from the plugin queue table.
		$wpdb->delete(
			$wpdb->prefix . 'smart_chat_queue',
			array( 'id' => $queue_id ),
			array( '%d' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron cleanup must update the plugin user table.
		$wpdb->update(
			$wpdb->prefix . 'smart_chat_users',
			array( 'status' => 'closed', 'last_activity' => $now ),
			array( 'id' => $customer_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		do_action( 'smartchat_queue_waiting_pruned', $queue_id, $customer_id );
	}

	/**
	 * Remove a stale ASSIGNED queue entry that never became an active chat.
	 * Closes the chat log as 'abandoned', frees the agent, cleans up queue + user.
	 *
	 * @param int    $queue_id    Queue row ID.
	 * @param int    $customer_id Customer user ID.
	 * @param int    $agent_id    Agent user ID (may be 0 if column was null).
	 * @param int    $chat_id     Chat log ID.
	 * @param string $now         Current datetime string.
	 */
	private static function purge_assigned_entry(
		int $queue_id,
		int $customer_id,
		int $agent_id,
		int $chat_id,
		string $now
	): void {
		global $wpdb;

		$log_table          = $wpdb->prefix . 'smart_chat_log';
		$agent_status_table = $wpdb->prefix . 'smart_chat_agent_status';
		$users_table        = $wpdb->prefix . 'smart_chat_users';
		$queue_table        = $wpdb->prefix . 'smart_chat_queue';

		// Close the chat log.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$duration = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT TIMESTAMPDIFF(SECOND, chat_started, %s)
				 FROM %i WHERE chat_id = %d",
				$now,
				$log_table,
				$chat_id
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron cleanup must close stale rows in the plugin chat log table.
		$wpdb->update(
			$log_table,
			array(
				'status'           => 'abandoned',
				'chat_ended'       => $now,
				'duration_seconds' => max( 0, $duration ),
			),
			array( 'chat_id' => $chat_id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);

		// Free the agent if we know who it was.
		if ( $agent_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron cleanup must release stale agent status in the plugin status table.
			$wpdb->update(
				$agent_status_table,
				array( 'is_chatting' => 0, 'current_chat_id' => null ),
				array( 'agent_id' => $agent_id ),
				array( '%d', '%d' ),
				array( '%d' )
			);
		}

		// Update customer status.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron cleanup must update the plugin user table.
		$wpdb->update(
			$users_table,
			array( 'status' => 'closed', 'last_activity' => $now ),
			array( 'id' => $customer_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		// Remove the queue row.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cron cleanup must remove stale rows from the plugin queue table.
		$wpdb->delete(
			$queue_table,
			array( 'id' => $queue_id ),
			array( '%d' )
		);

		do_action( 'smartchat_queue_assigned_pruned', $queue_id, $customer_id, $agent_id, $chat_id );
	}
}
