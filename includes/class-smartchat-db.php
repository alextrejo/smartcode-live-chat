<?php
/**
 * Database helper class.
 *
 * All direct DB interactions live here to keep other classes clean.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This class is the plugin's custom-table data layer; chat and queue rows are intentionally read live.

/**
 * Class SmartChat_DB
 */
class SmartChat_DB {

	/* -------------------------------------------------------------------------
	 * Agent Status
	 * ---------------------------------------------------------------------- */

	/**
	 * Upsert agent status row.
	 *
	 * @param int   $agent_id Agent user ID.
	 * @param array $data     Columns to update.
	 */
	public static function upsert_agent_status( $agent_id, $data ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'smart_chat_agent_status';
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT agent_id FROM %i WHERE agent_id = %d',
				$table,
				$agent_id
			)
		);

		$data['last_seen'] = gmdate( 'Y-m-d H:i:s' );

		if ( $exists ) {
			$wpdb->update( $table, $data, array( 'agent_id' => $agent_id ) );
		} else {
			$data['agent_id'] = $agent_id;
			$wpdb->insert( $table, $data );
		}
	}

	/**
	 * Get agent status row.
	 *
	 * @param int $agent_id Agent user ID.
	 * @return object|null
	 */
	public static function get_agent_status( $agent_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_agent_status';
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE agent_id = %d',
				$table,
				$agent_id
			)
		);
	}

	/**
	 * Add current agent status
	 * 
	 * @param int $agent_id Agent user ID.
	 * @param int is_online Agent is Online
	 * @param int is_typing Agent is currently typing
	 */
	public static function add_agent_status( int $agent_id, int $is_online, int $is_typing ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_agent_status';
		$now         = gmdate( 'Y-m-d H:i:s' );

		$inserted = $wpdb->query(
						$wpdb->prepare(
							"INSERT INTO %i
								(agent_id, is_online, is_chatting, is_typing, last_seen)
							VALUES (%d, %d, 0, %d, %s)
							ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen), is_typing = VALUES(is_typing)",
							$table,
							$agent_id,
							$is_online,
							$is_typing,
							$now
						)
					);

		return $inserted ? $wpdb->insert_id : 0;
	}

	/**
	 * Get the assigned agent's typing state for a chat.
	 *
	 * @param int $chat_id Chat ID.
	 * @return bool
	 */
	public static function get_agent_typing_by_chat( $chat_id ) {
		$chat = self::get_chat( $chat_id );
		if ( ! $chat ) {
			return false;
		}

		$status = self::get_agent_status( $chat->agent_id );
		return $status ? (bool) $status->is_typing : false;
	}

	/**
	 * Get count of online agents, optionally excluding one user ID (e.g. the manager viewing the page).
	 *
	 * @param int $exclude_id User ID to exclude. 0 = no exclusion.
	 * @return int
	 */
	public static function get_online_agent_count( int $exclude_id = 0 ) {
		global $wpdb;
		$table    = $wpdb->prefix . 'smart_chat_agent_status';
		$stale_dt = gmdate( 'Y-m-d H:i:s', strtotime( '-90 seconds' ) );

		if ( $exclude_id ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE is_online = 1 AND last_seen >= %s AND agent_id != %d',
					$table,
					$stale_dt,
					$exclude_id
				)
			);
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE is_online = 1 AND last_seen >= %s',
				$table,
				$stale_dt
			)
		);
	}

	/**
	 * Get all online agents, optionally excluding one user ID.
	 *
	 * @param int $exclude_id User ID to exclude. 0 = no exclusion.
	 * @return array
	 */
	public static function get_online_agents( int $exclude_id = 0 ) {
		global $wpdb;
		$table    = $wpdb->prefix . 'smart_chat_agent_status';
		$stale_dt = gmdate( 'Y-m-d H:i:s', strtotime( '-90 seconds' ) );

		if ( $exclude_id ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE is_online = 1 AND last_seen >= %s AND agent_id != %d ORDER BY last_seen DESC',
					$table,
					$stale_dt,
					$exclude_id
				)
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE is_online = 1 AND last_seen >= %s ORDER BY last_seen DESC',
				$table,
				$stale_dt
			)
		);
	}

	/**
	 * Set agent online/offline.
	 *
	 * @param int $agent_id  Agent user ID.
	 * @param int $is_online 1 or 0.
	 */
	public static function set_agent_online( $agent_id, $is_online ) {
		self::upsert_agent_status( $agent_id, array( 'is_online' => (int) $is_online ) );
	}

	/* -------------------------------------------------------------------------
	 * Queue
	 * ---------------------------------------------------------------------- */

	/**
	 * Get queue count (waiting).
	 *
	 * @return int
	 */
	public static function get_queue_count() {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_queue';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'waiting'",
				$table
			)
		);
	}

	/**
	 * Get full queue list with customer data.
	 *
	 * @return array
	 */
	public static function get_queue() {
		global $wpdb;
		$qt = $wpdb->prefix . 'smart_chat_queue';
		$ut = $wpdb->prefix . 'smart_chat_users';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT q.*, u.name, u.email, u.phone
				 FROM %i q
				 LEFT JOIN %i u ON u.id = q.customer_id
				 WHERE q.status = 'waiting'
				 ORDER BY q.priority DESC, q.date_added ASC",
				$qt,
				$ut
			)
		);
	}

	/**
	 * Add customer to queue.
	 *
	 * @param int $customer_id Customer ID.
	 * @return int|false Inserted queue ID or false.
	 */
	public static function add_to_queue( $customer_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_queue';

		// Don't add duplicates.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE customer_id = %d AND status = 'waiting'",
				$table,
				$customer_id
			)
		);
		if ( $existing ) {
			return $existing;
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'customer_id'   => $customer_id,
				'department_id' => apply_filters( 'smartchat_queue_department_id', null, $customer_id ),
				'status'        => 'waiting',
				'priority'      => apply_filters( 'smartchat_queue_priority', 0, $customer_id ),
				'date_added'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return $inserted ? $wpdb->insert_id : false;
	}

	/**
	 * Remove customer from queue.
	 *
	 * @param int $customer_id Customer ID.
	 */
	public static function remove_from_queue( $customer_id ) {
		global $wpdb;
		$wpdb->delete(
			$wpdb->prefix . 'smart_chat_queue',
			array( 'customer_id' => $customer_id )
		);
	}

	/**
	 * Get customer position in queue
	 * 
	 * @param int $customer_id Customer ID
	 * @return int Position in queue
	*/
	public static function get_queue_position($customer_id) {
		global $wpdb;
		$qt = $wpdb->prefix . 'smart_chat_queue';

		$position = $wpdb->get_var(
								$wpdb->prepare(
									"SELECT COUNT(*)
									FROM %i q
									INNER JOIN %i me
										ON me.customer_id = %d AND q.status = 'waiting'
									WHERE q.status = 'waiting'
									AND (q.priority > me.priority
											OR (q.priority = me.priority AND q.date_added < me.date_added))",
									$qt,
									$qt,
									$customer_id
								)
							);

		return (int)$position;
	}

	/* -------------------------------------------------------------------------
	 * Customers
	 * ---------------------------------------------------------------------- */

	/**
	 * Create a new chat user.
	 *
	 * @param array $data User data.
	 * @return int|false Inserted user ID or false.
	 */
	public static function create_customer( $data ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_users';

		$insert = array(
			'name'       => sanitize_text_field( $data['name'] ),
			'email'      => sanitize_email( $data['email'] ),
			'phone'      => isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : null,
			'ip_address' => self::get_client_ip(),
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'is_mobile'  => self::is_mobile() ? 1 : 0,
			'status'     => 'waiting',
			'entry_date' => gmdate( 'Y-m-d H:i:s' ),
		);

		// Hook to save extra customer data like geo data.
		$insert = apply_filters( 'smartchat_new_customer_data', $insert );

		$result = $wpdb->insert( $table, $insert );

		if ( $result ) {
			$customer_id = $wpdb->insert_id;
			/**
			 * Fires immediately after a new chat visitor is saved to the database.
			 *
			 * Useful for syncing visitor data to a CRM, email marketing platform,
			 * analytics service, or any third-party integration.
			 *
			 * @param int   $customer_id The newly created customer ID.
			 * @param array $insert      The sanitized data that was inserted:
			 *                           name, email, phone, ip_address, user_agent,
			 *                           is_mobile, status, entry_date, plus any
			 *                           fields added via smartchat_new_customer_data.
			 */
			do_action( 'smartchat_customer_created', $customer_id, $insert );
			return $customer_id;
		}

		return false;
	}

	/**
	 * Get customer by ID.
	 *
	 * @param int $customer_id Customer ID.
	 * @return object|null
	 */
	public static function get_customer( $customer_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_users';
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$table,
				$customer_id
			)
		);
	}

	/**
	 * Update customer status.
	 *
	 * @param int    $customer_id Customer ID.
	 * @param string $status      New status.
	 */
	public static function update_customer_status( $customer_id, $status ) {
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'smart_chat_users',
			array(
				'status'        => $status,
				'last_activity' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $customer_id )
		);
	}

	/**
	 * Update customer last activity.
	 *
	 * @param int $customer_id Customer ID.
	 */
	public static function touch_customer( $customer_id, int $is_typing = -1 ) {
		global $wpdb;
		$data = array( 'last_activity' => gmdate( 'Y-m-d H:i:s' ) );
		if ( $is_typing >= 0 ) {
			$data['is_typing'] = (int) $is_typing;
		}
		$wpdb->update(
			$wpdb->prefix . 'smart_chat_users',
			$data,
			array( 'id' => $customer_id )
		);
	}

	/**
	 * Get the customer's typing state for a chat.
	 *
	 * @param int $chat_id Chat ID.
	 * @return bool
	 */
	public static function get_customer_typing_by_chat( $chat_id ) {
		$chat = self::get_chat( $chat_id );
		if ( ! $chat ) {
			return false;
		}

		$customer = self::get_customer( $chat->customer_id );
		return $customer ? (bool) $customer->is_typing : false;
	}

	/* -------------------------------------------------------------------------
	 * Chat Log
	 * ---------------------------------------------------------------------- */

	/**
	 * Assign next queue customer to agent (transactional).
	 *
	 * @param int $agent_id Agent user ID.
	 * @return object|false Chat log row or false on failure.
	 */
	public static function assign_next_chat( $agent_id ) {
		global $wpdb;
		$qt  = $wpdb->prefix . 'smart_chat_queue';
		$lt  = $wpdb->prefix . 'smart_chat_log';
		$ut  = $wpdb->prefix . 'smart_chat_users';
		$ast = $wpdb->prefix . 'smart_chat_agent_status';

		$wpdb->query( 'START TRANSACTION' );

		// Lock the first waiting row.
		$queue = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status = 'waiting' ORDER BY priority DESC, date_added ASC LIMIT 1 FOR UPDATE",
				$qt
			)
		);

		if ( ! $queue ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		// Mark queue as assigned (agent_id and chat_id set below once chat log exists).
		$wpdb->update( $qt, array( 'status' => 'assigned' ), array( 'id' => $queue->id ) );

		// Create chat log.
		$wpdb->insert(
			$lt,
			array(
				'customer_id'   => $queue->customer_id,
				'agent_id'      => $agent_id,
				'department_id' => $queue->department_id,
				'chat_started'  => gmdate( 'Y-m-d H:i:s' ),
				'status'        => 'active',
			)
		);
		$chat_id = $wpdb->insert_id;

		if ( ! $chat_id ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}

		// Record which agent accepted and which chat was created in the queue row.
		$wpdb->update(
			$qt,
			array(
				'assigned_agent_id' => $agent_id,
				'chat_id'           => $chat_id,
			),
			array( 'id' => $queue->id )
		);

		// Update agent status.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (agent_id, current_chat_id, is_online, is_chatting, last_seen)
				 VALUES (%d, %d, 1, 1, %s)
				 ON DUPLICATE KEY UPDATE current_chat_id = VALUES(current_chat_id), is_chatting = 1, last_seen = VALUES(last_seen)",
				$ast,
				$agent_id,
				$chat_id,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		// Update customer status.
		$wpdb->update( $ut, array( 'status' => 'chatting', 'last_activity' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $queue->customer_id ) );

		$wpdb->query( 'COMMIT' );

		// Flush any pending initial message the customer typed on the form.
		// Done after COMMIT so the message lands in a consistent state.
		$init_msg = get_transient( 'smartchat_init_msg_' . $queue->customer_id );
		if ( $init_msg ) {
			delete_transient( 'smartchat_init_msg_' . $queue->customer_id );
			$wpdb->insert(
				$wpdb->prefix . 'smart_chat_details',
				array(
					'chat_id'    => $chat_id,
					'sender'     => 'client',
					'message'    => wp_kses_post( $init_msg ),
					'created_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			// Keep message counts accurate.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i
					 SET total_client_messages = total_client_messages + 1,
					     first_client_message_at = COALESCE(first_client_message_at, %s)
					 WHERE chat_id = %d",
					$lt,
					gmdate( 'Y-m-d H:i:s' ),
					$chat_id
				)
			);
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE chat_id = %d',
				$lt,
				$chat_id
			)
		);
	}

	/**
	 * Cancel a customer's queue entry (customer chose to stop waiting).
	 * If a chat log already exists (unlikely but possible in a race), closes it
	 * with status 'cancelled'.
	 *
	 * @param int $customer_id Customer ID.
	 */
	public static function cancel_queue( $customer_id ) {
		global $wpdb;

		// Check for an active chat (assigned but not yet chatting).
		$chat = self::get_active_chat_by_customer( $customer_id );
		if ( $chat ) {
			self::end_chat( $chat->chat_id, 'cancelled' );
		} else {
			// Still in queue only — just remove.
			self::remove_from_queue( $customer_id );
			self::update_customer_status( $customer_id, 'cancelled' );
		}

		do_action( 'smartchat_queue_cancelled', $customer_id );
	}

	/**
	 * Get active chat by agent.
	 *
	 * @param int $agent_id Agent user ID.
	 * @return object|null
	 */
	public static function get_active_chat_by_agent( $agent_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_log';
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE agent_id = %d AND status = 'active' ORDER BY chat_started DESC LIMIT 1",
				$table,
				$agent_id
			)
		);
	}

	/**
	 * Get active chat for a customer.
	 *
	 * @param int $customer_id Customer ID.
	 * @return object|null
	 */
	public static function get_active_chat_by_customer( $customer_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_log';
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE customer_id = %d AND status = 'active' ORDER BY chat_started DESC LIMIT 1",
				$table,
				$customer_id
			)
		);
	}

	/**
	 * Get chat log by ID.
	 *
	 * @param int $chat_id Chat ID.
	 * @return object|null
	 */
	public static function get_chat( $chat_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_log';
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE chat_id = %d',
				$table,
				$chat_id
			)
		);
	}

	/**
	 * Save a chat rating.
	 *
	 * @param int $chat_id Chat ID.
	 * @param int $rating  Rating from 1 to 5.
	 */
	public static function save_chat_rating( $chat_id, $rating ) {
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'smart_chat_log',
			array( 'rating' => (int) $rating ),
			array( 'chat_id' => (int) $chat_id )
		);
	}

	/**
	 * End a chat session.
	 *
	 * @param int    $chat_id Chat ID.
	 * @param string $status  Final status: 'closed', 'abandoned', or 'cancelled'.
	 */
	public static function end_chat( $chat_id, $status = 'closed' ) {
		$allowed = array( 'closed', 'abandoned', 'cancelled' );
		if ( ! in_array( $status, $allowed, true ) ) {
			$status = 'closed';
		}
		global $wpdb;
		$lt  = $wpdb->prefix . 'smart_chat_log';
		$ast = $wpdb->prefix . 'smart_chat_agent_status';
		$ut  = $wpdb->prefix . 'smart_chat_users';
		$qt  = $wpdb->prefix . 'smart_chat_queue';

		$chat = self::get_chat( $chat_id );
		if ( ! $chat ) {
			return;
		}

		$now      = gmdate( 'Y-m-d H:i:s' );
		$duration = strtotime( $now ) - strtotime( $chat->chat_started );

		// Close chat log.
		$wpdb->update(
			$lt,
			array(
				'status'           => $status,
				'chat_ended'       => $now,
				'duration_seconds' => max( 0, $duration ),
			),
			array( 'chat_id' => $chat_id )
		);

		// Free agent.
		$wpdb->update(
			$ast,
			array(
				'current_chat_id' => null,
				'is_chatting'     => 0,
				'last_seen'       => $now,
			),
			array( 'agent_id' => $chat->agent_id )
		);

		// Update customer status.
		$wpdb->update( $ut, array( 'status' => 'closed', 'last_activity' => $now ), array( 'id' => $chat->customer_id ) );

		// Remove from queue.
		$wpdb->delete( $qt, array( 'customer_id' => $chat->customer_id ) );

		do_action( 'smartchat_chat_ended', $chat_id, $chat );
	}

	/**
	* Get chat las activity time
	* 
	* @param int $chat_id Chat ID
	*/
	public static function chat_last_activity($chat_id){
		global $wpdb;

		$ut = $wpdb->prefix . 'smart_chat_users';
		return $wpdb->get_var(
					$wpdb->prepare(
						"SELECT u.last_activity
						FROM %i u
						INNER JOIN {$wpdb->prefix}smart_chat_log l ON l.customer_id = u.id
						WHERE l.chat_id = %d",
						$ut,
						$chat_id
					)
				);
	}

	/* -------------------------------------------------------------------------
	 * Chat Messages
	 * ---------------------------------------------------------------------- */

	/**
	 * Save a chat message.
	 *
	 * @param int    $chat_id Chat ID.
	 * @param string $sender  'client' or 'agent'.
	 * @param string $message Message text.
	 * @return int|false Inserted message ID or false.
	 */
	public static function save_message( $chat_id, $sender, $message ) {
		global $wpdb;
		$dt = $wpdb->prefix . 'smart_chat_details';
		$lt = $wpdb->prefix . 'smart_chat_log';

		$now = gmdate( 'Y-m-d H:i:s' );

		$result = $wpdb->insert(
			$dt,
			array(
				'chat_id'    => $chat_id,
				'sender'     => $sender,
				'message'    => wp_kses_post( $message ),
				'created_at' => $now,
			)
		);

		if ( ! $result ) {
			return false;
		}

		// Update counts and first-message timestamps.
		$chat = self::get_chat( $chat_id );
		if ( $chat ) {
			$updates = array();
			if ( 'client' === $sender ) {
				$updates['total_client_messages'] = $chat->total_client_messages + 1;
				if ( empty( $chat->first_client_message_at ) ) {
					$updates['first_client_message_at'] = $now;
				}
			} else {
				$updates['total_agent_messages'] = $chat->total_agent_messages + 1;
				if ( empty( $chat->first_agent_response_at ) ) {
					$updates['first_agent_response_at'] = $now;
				}
			}
			if ( $updates ) {
				$wpdb->update( $lt, $updates, array( 'chat_id' => $chat_id ) );
			}
		}

		return $wpdb->insert_id;
	}

	/**
	 * Get messages for a chat, optionally after a given message ID.
	 *
	 * @param int $chat_id    Chat ID.
	 * @param int $after_id   Only return messages with id > this value.
	 * @return array
	 */
	public static function get_messages( $sender, $chat_id, $after_id = 0 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_details';
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE chat_id = %d AND id > %d AND sender = %s  ORDER BY id ASC',
				$table,
				$chat_id,
				$after_id,
				$sender
			)
		);
	}

	/**
	 * Get full chat transcript.
	 *
	 * @param int $chat_id Chat ID.
	 * @return array
	 */
	public static function get_transcript( $chat_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'smart_chat_details';
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE chat_id = %d ORDER BY id ASC',
				$table,
				$chat_id
			)
		);
	}

	/* -------------------------------------------------------------------------
	 * Emails (offline)
	 * ---------------------------------------------------------------------- */

	/**
	 * Save an offline email to DB.
	 *
	 * @param array $data Email data.
	 * @return int|false
	 */
	public static function save_email( $data ) {
		global $wpdb;
		return $wpdb->insert(
			$wpdb->prefix . 'smart_chat_emails',
			array(
				'customer_id' => (int) $data['customer_id'],
				'subject'     => sanitize_text_field( $data['subject'] ?? '' ),
				'message'     => wp_kses_post( $data['message'] ),
				'status'      => $data['status'] ?? 'sent',
				'email_date'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/* -------------------------------------------------------------------------
	 * Reports
	 * ---------------------------------------------------------------------- */

	/**
	 * Get chats for a given date (YYYY-MM-DD), optionally filtered.
	 *
	 * @param string $date     Date string.
	 * @param array  $filters  Optional filters.
	 * @return array
	 */
	public static function get_chats_by_date( $date, $filters = array() ) {
		global $wpdb;
		$lt = $wpdb->prefix . 'smart_chat_log';
		$ut = $wpdb->prefix . 'smart_chat_users';

		if ( ! empty( $filters['agent_id'] ) ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					'SELECT l.*, u.name AS customer_name, u.email AS customer_email
					 FROM %i l
					 LEFT JOIN %i u ON u.id = l.customer_id
					 WHERE DATE(l.chat_started) = %s AND l.agent_id = %d
					 ORDER BY l.chat_started DESC',
					$lt,
					$ut,
					$date,
					(int) $filters['agent_id']
				)
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.*, u.name AS customer_name, u.email AS customer_email
				 FROM %i l
				 LEFT JOIN %i u ON u.id = l.customer_id
				 WHERE DATE(l.chat_started) = %s
				 UNION
				 SELECT 0 as chat_id, id as customer_id, 0 as agent_id, NULL as department_id, entry_date as chat_started, NULL as chat_ended, NULL as firs_client_message_at, NULL as first_agent_response_at, 0 as total_client_messages, 0 as total_agent_messages, 0 as duration_seconds, status, 0 as rating, name as customer_name, email as customer_email
				 FROM %i
				 WHERE status=\'cancelled\'
				 AND DATE(entry_date) = %s
				 ORDER BY chat_started DESC',
				 $lt,
				 $ut,
				 $date,
				 $ut,
				 $date
			)
		);
	}

	/**
	 * Get chat history with pagination and filters.
	 *
	 * @param array $filters  Filters array.
	 * @param int   $page     Page number.
	 * @param int   $per_page Items per page.
	 * @return array { items, total }
	 */
	public static function get_chat_history( $filters = array(), $page = 1, $per_page = 20 ) {
		global $wpdb;
		$lt     = $wpdb->prefix . 'smart_chat_log';
		$ut     = $wpdb->prefix . 'smart_chat_users';
		$wu     = $wpdb->users;
		$offset = ( $page - 1 ) * $per_page;

		$agent_id  = ! empty( $filters['agent_id'] ) ? absint( $filters['agent_id'] ) : 0;
		$date_from = ! empty( $filters['date_from'] ) ? sanitize_text_field( $filters['date_from'] ) : '1000-01-01';
		$date_to   = ! empty( $filters['date_to'] ) ? sanitize_text_field( $filters['date_to'] ) : '9999-12-31';
		$rating    = ! empty( $filters['rating'] ) ? absint( $filters['rating'] ) : 0;
		$orderby   = ! empty( $filters['orderby'] ) ? sanitize_key( $filters['orderby'] ) : 'chat_started';
		$order     = ! empty( $filters['order'] ) ? strtoupper( sanitize_key( $filters['order'] ) ) : 'DESC';

		if ( ! in_array( $orderby, array( 'chat_started', 'customer_name', 'agent_name' ), true ) ) {
			$orderby = 'chat_started';
		}
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				 FROM %i l
				 LEFT JOIN %i u ON u.id = l.customer_id
				 LEFT JOIN %i wu ON wu.ID = l.agent_id
				 WHERE l.status IN ('closed', 'abandoned')
				   AND (%d = 0 OR l.agent_id = %d)
				   AND DATE(l.chat_started) >= %s
				   AND DATE(l.chat_started) <= %s
				   AND (%d = 0 OR l.rating = %d)",
				$lt,
				$ut,
				$wu,
				$agent_id,
				$agent_id,
				$date_from,
				$date_to,
				$rating,
				$rating
			)
		);

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, u.name AS customer_name, u.email AS customer_email
				 FROM %i l
				 LEFT JOIN %i u ON u.id = l.customer_id
				 LEFT JOIN %i wu ON wu.ID = l.agent_id
				 WHERE l.status IN ('closed', 'abandoned')
				   AND (%d = 0 OR l.agent_id = %d)
				   AND DATE(l.chat_started) >= %s
				   AND DATE(l.chat_started) <= %s
				   AND (%d = 0 OR l.rating = %d)
				 ORDER BY
				   CASE WHEN %s = 'chat_started' AND %s = 'ASC' THEN l.chat_started END ASC,
				   CASE WHEN %s = 'chat_started' AND %s = 'DESC' THEN l.chat_started END DESC,
				   CASE WHEN %s = 'customer_name' AND %s = 'ASC' THEN u.name END ASC,
				   CASE WHEN %s = 'customer_name' AND %s = 'DESC' THEN u.name END DESC,
				   CASE WHEN %s = 'agent_name' AND %s = 'ASC' THEN wu.display_name END ASC,
				   CASE WHEN %s = 'agent_name' AND %s = 'DESC' THEN wu.display_name END DESC,
				   l.chat_started DESC
				 LIMIT %d OFFSET %d",
				$lt,
				$ut,
				$wu,
				$agent_id,
				$agent_id,
				$date_from,
				$date_to,
				$rating,
				$rating,
				$orderby,
				$order,
				$orderby,
				$order,
				$orderby,
				$order,
				$orderby,
				$order,
				$orderby,
				$order,
				$orderby,
				$order,
				$per_page,
				$offset
			)
		);

		return array(
			'items' => $items,
			'total' => $total,
			'pages' => ceil( $total / $per_page ),
		);
	}

	/**
	 * Get per-agent stats for a given date.
	 *
	 * @param string $date Date (YYYY-MM-DD).
	 * @return array
	 */
	public static function get_daily_agent_stats( $date ) {
		global $wpdb;
		$lt = $wpdb->prefix . 'smart_chat_log';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					agent_id,
					COUNT(*) AS total_chats,
					SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_chats,
					AVG(TIMESTAMPDIFF(SECOND, first_client_message_at, first_agent_response_at)) AS avg_first_response_sec,
					AVG(duration_seconds) AS avg_duration_sec,
					SUM(CASE WHEN total_agent_messages = 0 THEN 1 ELSE 0 END) AS abandoned_chats
				FROM %i
				WHERE DATE(chat_started) = %s
				GROUP BY agent_id",
				$lt,
				$date
			)
		);
	}

	/**
	 * Aggregate chat overview stats over a date range.
	 *
	 * @param string $date_from Start date (YYYY-MM-DD).
	 * @param string $date_to   End date   (YYYY-MM-DD).
	 * @return object
	 */
	public static function get_chat_overview_stats( string $date_from, string $date_to ): object {
		global $wpdb;
		$lt = $wpdb->prefix . 'smart_chat_log';
		$ut = $wpdb->prefix . 'smart_chat_users';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total_chats,
					SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS completed_chats,
					SUM(CASE WHEN status = 'abandoned' THEN 1 ELSE 0 END) AS abandoned_chats,
					(SELECT COUNT(*) FROM %i WHERE status='cancelled' AND DATE(entry_date) BETWEEN %s AND %s) AS cancelled_chats,
					ROUND(AVG(duration_seconds)) AS avg_duration_sec,
					ROUND(AVG(TIMESTAMPDIFF(SECOND, first_client_message_at, first_agent_response_at))) AS avg_first_response_sec,
					SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) AS rating_5,
					SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) AS rating_4,
					SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) AS rating_3,
					SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) AS rating_2,
					SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) AS rating_1,
					SUM(CASE WHEN rating > 0 THEN 1 ELSE 0 END) AS rated_chats
				 FROM %i
				 WHERE DATE(chat_started) BETWEEN %s AND %s",
				$ut,
				$date_from,
				$date_to,
				$lt,
				$date_from,
				$date_to
			)
		);
		return $row ?? new stdClass();
	}

	/* -------------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------------- */

	/**
	 * Get client IP address.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$keys = array(
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);
		foreach ( $keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				// Handle comma-separated IPs (X-Forwarded-For).
				$ip = trim( explode( ',', $ip )[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}
		return '0.0.0.0';
	}

	/**
	 * Detect mobile device.
	 *
	 * @return bool
	 */
	public static function is_mobile() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return (bool) preg_match( '/Mobile|Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i', $ua );
	}
}
