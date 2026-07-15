<?php
/**
 * AJAX handler for Smart Chat.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Ajax
 */
class SmartChat_Ajax {

	/**
	 * Constructor - register all AJAX hooks.
	 */
	public function __construct() {
		// Front-end (no-priv = guest customers).
		$nopriv = array(
			'smartchat_check_agents',
			'smartchat_start_chat',
			'smartchat_poll_customer',
			'smartchat_send_message_customer',
			'smartchat_end_chat_customer',
			'smartchat_send_offline_email',
			'smartchat_recover_chat',
			'smartchat_send_transcript',
			'smartchat_save_rating',
			'smartchat_cancel_queue',
			'smartchat_get_frontend_agent_data',
		);
		foreach ( $nopriv as $action ) {
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, $action ) );
			add_action( 'wp_ajax_' . $action, array( $this, $action ) );
		}
		add_action( 'wp_ajax_nopriv_sc_customer_poll', array( $this, 'sc_customer_poll' ) );
		add_action( 'wp_ajax_sc_customer_poll', array( $this, 'sc_customer_poll' ) );

		// Agent / back-end actions.
		$agent_actions = array(
			'smartchat_agent_toggle_online',
			'smartchat_agent_heartbeat',
			'smartchat_agent_start_chat',
			'smartchat_agent_send_message',
			'smartchat_agent_end_chat',
			'smartchat_agent_poll',
			// Issues a poll token for high-frequency polling.
			'smartchat_get_poll_token',
		);

		// Guest customers can also request a poll token (after start_chat gives them an ID).
		add_action( 'wp_ajax_nopriv_smartchat_get_poll_token', array( $this, 'smartchat_get_poll_token' ) );
		foreach ( $agent_actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( $this, $action ) );
		}
		add_action( 'wp_ajax_sc_agent_poll', array( $this, 'sc_agent_poll' ) );
	}

	/* =========================================================================
	 * Front-end / Customer actions
	 * ====================================================================== */

	/**
	 * Check if any agent is online.
	 */
	public function smartchat_check_agents() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );
		$count = SmartChat_DB::get_online_agent_count();
		wp_send_json_success( array( 'agents_online' => $count > 0, 'count' => $count ) );
	}

	/**
	 * Customer submits initial chat form.
	 */
	public function smartchat_start_chat() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$name    = sanitize_text_field( wp_unslash($_POST['name']) );
		$email   = sanitize_email( wp_unslash($_POST['email']) );
		$phone   = sanitize_text_field( wp_unslash($_POST['phone']) );
		$message = sanitize_textarea_field( wp_unslash($_POST['message']) );

		if ( ! $name || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Name and a valid email are required.', 'smartcode-live-chat' ) ) );
		}

		// Create customer record.
		$customer_id = SmartChat_DB::create_customer(
			array(
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
			)
		);

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Could not create session. Please try again.', 'smartcode-live-chat' ) ) );
		}

		// Add to queue.
		SmartChat_DB::add_to_queue( $customer_id );

		// If they sent an initial message, save it for later (once chat is assigned).
		if ( $message ) {
			set_transient( 'smartchat_init_msg_' . $customer_id, $message, HOUR_IN_SECONDS );
		}

		do_action( 'smartchat_customer_queued', $customer_id );

		wp_send_json_success(
			array(
				'customer_id' => $customer_id,
				'status'      => 'waiting',
				'message'     => __( 'You are in the queue. An agent will be with you shortly.', 'smartcode-live-chat' ),
			)
		);
	}

	/**
	 * Customer poll - called every 5 sec while waiting, every 3 sec while chatting.
	 */
	public function smartchat_poll_customer() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST['customer_id']) );
		$last_msg_id = absint( wp_unslash($_POST['last_msg_id']) );
		$chat_id     = absint( wp_unslash($_POST['chat_id']) );
		$is_typing   = absint( wp_unslash($_POST['is_typing']) );

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => 'Invalid session.' ) );
		}

		SmartChat_DB::touch_customer( $customer_id, $is_typing );

		$customer = SmartChat_DB::get_customer( $customer_id );
		if ( ! $customer ) {
			wp_send_json_error( array( 'message' => 'Session not found.' ) );
		}

		$response = array( 'status' => $customer->status );

		if ( 'chatting' === $customer->status ) {
			// Get or find chat.
			if ( ! $chat_id ) {
				$chat = SmartChat_DB::get_active_chat_by_customer( $customer_id );
				$chat_id = $chat ? $chat->chat_id : 0;
			}

			if ( $chat_id ) {
				$chat = SmartChat_DB::get_chat( $chat_id );
				if ( $chat && 'closed' === $chat->status ) {
					$response['status'] = 'closed';
				} else {
					$get_agent_name = 'yes' === sanitize_text_field( wp_unslash($_POST['get_agent_name']) );
					$messages             = SmartChat_DB::get_messages( 'agent', $chat_id, $last_msg_id );
					$response['chat_id']  = $chat_id;
					$response['messages'] = $this->format_messages( $messages );
					// Return agent's typing state so the customer widget can show the indicator.
					$response['peer_typing'] = SmartChat_DB::get_agent_typing_by_chat( $chat_id );
					if ( $get_agent_name ) {
						$agent = get_userdata( $chat->agent_id );
						$response['agent_name'] = $agent ? $agent->display_name : __( 'Agent', 'smartcode-live-chat' );
						$response['agent']      = $agent ? $this->get_frontend_agent_data( $agent ) : array(
							'id'    => 0,
							'name'  => __( 'Agent', 'smartcode-live-chat' ),
							'title' => '',
							'photo' => '',
						);
					}
				}
			}
		} elseif ( 'closed' === $customer->status ) {
			$response['status'] = 'closed';
		}

		wp_send_json_success( $response );
	}

	/**
	 * Customer poll through admin-ajax.php using the lightweight HMAC poll token.
	 */
	public function sc_customer_poll() {
		$nonce       = sanitize_text_field( wp_unslash($_POST['nonce']) );
		$customer_id = absint( wp_unslash($_POST['customer_id']) );

		if ( ! $nonce || ! $customer_id || ! SmartChat_Poll_Token::verify( 'customer', $customer_id, $nonce ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		$chat_id        = absint( wp_unslash($_POST['chat_id']) );
		$last_msg_id    = absint( wp_unslash($_POST['last_msg_id']) );
		$get_agent_name = 'yes' === sanitize_text_field( wp_unslash($_POST['get_agent_name']) );
		$is_typing      = absint( wp_unslash($_POST['is_typing']) );

		SmartChat_DB::touch_customer( $customer_id, $is_typing);

		$customer = SmartChat_DB::get_customer($customer_id);

		if ( ! $customer || 'closed' === $customer->status ) {
			wp_send_json_success( array( 'status' => 'closed' ) );
		}

		$response = array( 'status' => $customer->status );

		if ( 'waiting' === $customer->status ) {
			$response['queue_position'] = SmartChat_DB::get_queue_position($customer_id);
		}

		if ( 'chatting' === $customer->status || 'assigned' === $customer->status ) {
			if(!$chat_id){
				$chat = SmartChat_DB::get_active_chat_by_customer( $customer_id );
				if($chat){
					$chat_id = (int)$chat->chat_id;
				}else{
					$chat_id = 0;
				}
			}else{
				$chat = SmartChat_DB::get_chat( $chat_id );
			}

			if ( $chat_id ) {
				if ( ! $chat || 'closed' === $chat->status || 'abandoned' === $chat->status ) {
					wp_send_json_success( array( 'status' => 'closed' ) );
				}

				$agent_status = SmartChat_DB::get_agent_status( $chat->agent_id );

				// Detect an agent who has stopped polling (browser closed, popup blocked,
				// connection lost, etc.) and gracefully end the chat, mirroring the
				// customer-idle check in sc_agent_poll().
				$abandon_timeout = defined( 'SMARTCHAT_ABANDON_TIMEOUT' )
					? (int) SMARTCHAT_ABANDON_TIMEOUT
					: 25;

				if ( $agent_status && $agent_status->last_seen ) {
					$agent_idle_seconds = (int) gmdate( 'U' ) - strtotime( $agent_status->last_seen );

					if ( $agent_idle_seconds >= $abandon_timeout ) {
						SmartChat_DB::end_chat( $chat_id, 'abandoned' );

						wp_send_json_success(
							array(
								'status'  => 'abandoned',
								'message' => __( 'The agent has left the chat.', 'smartcode-live-chat' ),
							)
						);
					}
				}

				$response['chat_id'] = $chat_id;

				$messages = SmartChat_DB::get_messages( 'agent', $chat_id, $last_msg_id );

				$response['peer_typing'] = $agent_status ? (bool) $agent_status->is_typing : false;

				$response['messages']    = $this->format_messages( $messages );

				if ( $get_agent_name ) {
					$agent = get_userdata( $chat->agent_id );
					$response['agent_name'] = $agent ? $agent->display_name : __( 'Agent', 'smartcode-live-chat' );
					$response['agent']      = $agent ? $this->get_frontend_agent_data( $agent ) : array(
						'id'    => 0,
						'name'  => __( 'Agent', 'smartcode-live-chat' ),
						'title' => '',
						'photo' => '',
					);
				}
				
			}
		}

		wp_send_json_success( $response );
	}

	/**
	 * Returns assigned agent profile data for the public widget.
	 */
	public function smartchat_get_frontend_agent_data() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST['customer_id']) );
		$chat_id     = absint( wp_unslash($_POST['chat_id']) );

		if ( ! $customer_id || ! $chat_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'smartcode-live-chat' ) ) );
		}

		$chat = SmartChat_DB::get_chat( $chat_id );
		if ( ! $chat || (int) $chat->customer_id !== $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Chat not found.', 'smartcode-live-chat' ) ) );
		}

		$agent = get_userdata( $chat->agent_id );
		if ( ! $agent ) {
			wp_send_json_error( array( 'message' => __( 'Agent not found.', 'smartcode-live-chat' ) ) );
		}

		wp_send_json_success( array( 'agent' => $this->get_frontend_agent_data( $agent ) ) );
	}

	/**
	 * Customer sends a message.
	 */
	public function smartchat_send_message_customer() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST['customer_id']) );
		$chat_id     = absint( wp_unslash($_POST['chat_id']) );
		$message     = sanitize_textarea_field( wp_unslash($_POST['message']) );

		if ( ! $customer_id || ! $chat_id || ! $message ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		$chat = SmartChat_DB::get_chat( $chat_id );
		if ( ! $chat || (int) $chat->customer_id !== $customer_id || 'closed' === $chat->status ) {
			wp_send_json_error( array( 'message' => 'Chat session not found or already closed.' ) );
		}

		$msg_id = SmartChat_DB::save_message( $chat_id, 'client', $message );
		SmartChat_DB::touch_customer( $customer_id );

		wp_send_json_success( array( 'msg_id' => $msg_id ) );
	}

	/**
	 * Customer ends the chat.
	 */
	public function smartchat_end_chat_customer() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST['customer_id']) );
		$chat_id     = absint( wp_unslash($_POST['chat_id']) );

		if ( $chat_id ) {
			SmartChat_DB::end_chat( $chat_id, 'closed' );
		} elseif ( $customer_id ) {
			// Still in queue — treat as cancellation.
			SmartChat_DB::cancel_queue( $customer_id );
		}

		wp_send_json_success( array( 'message' => __( 'Chat ended.', 'smartcode-live-chat' ) ) );
	}

	/**
	 * Customer sends offline email.
	 */
	public function smartchat_send_offline_email() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$name    = sanitize_text_field( wp_unslash($_POST['name']) );
		$email   = sanitize_email( wp_unslash($_POST['email']) );
		$subject = isset($_POST['subject']) ? sanitize_text_field( wp_unslash($_POST['subject']) ) : __( 'Chat Message', 'smartcode-live-chat' );
		$message = sanitize_textarea_field( wp_unslash($_POST['message']) );

		if ( ! $name || ! is_email( $email ) || ! $message ) {
			wp_send_json_error( array( 'message' => __( 'Please fill in all required fields.', 'smartcode-live-chat' ) ) );
		}

		// Create minimal customer record.
		$customer_id = SmartChat_DB::create_customer( array( 'name' => $name, 'email' => $email ) );

		$recipients = SmartChat_Settings::get_email_recipients();
		if ( empty( $recipients ) ) {
			$recipients = array( get_option( 'admin_email' ) );
		}

		$body = sprintf(
			/* translators: 1: name, 2: email, 3: message */
			__( "Name: %1\$s\nEmail: %2\$s\n\nMessage:\n%3\$s", 'smartcode-live-chat' ),
			$name,
			$email,
			$message
		);

		$sent = wp_mail( $recipients, '[Smart Chat] ' . $subject, $body );

		SmartChat_DB::save_email(
			array(
				'customer_id' => $customer_id ?: 0,
				'subject'     => $subject,
				'message'     => $message,
				'status'      => $sent ? 'sent' : 'failed',
			)
		);

		do_action( 'smartchat_offline_email_sent', $customer_id, $sent );

		if ( $sent ) {
			wp_send_json_success( array( 'message' => __( 'Your message has been sent. We will get back to you soon.', 'smartcode-live-chat' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not send email. Please try again later.', 'smartcode-live-chat' ) ) );
		}
	}

	/**
	 * Recover an existing chat from localStorage chat_id.
	 */
	public function smartchat_recover_chat() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST['customer_id']) );
		$chat_id     = absint( wp_unslash($_POST['chat_id']) );

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => 'No session.' ) );
		}

		$customer = SmartChat_DB::get_customer( $customer_id );
		if ( ! $customer || 'closed' === $customer->status ) {
			wp_send_json_error( array( 'message' => 'Session expired.' ) );
		}

		$response = array(
			'status'      => $customer->status,
			'customer_id' => $customer_id,
		);

		if ( $chat_id ) {
			$chat = SmartChat_DB::get_chat( $chat_id );
			if ( $chat && 'active' === $chat->status && (int) $chat->customer_id === $customer_id ) {
				$response['chat_id']  = $chat_id;
				$response['messages'] = $this->format_messages( SmartChat_DB::get_transcript( $chat_id ) );
			}
		}

		wp_send_json_success( $response );
	}

	/* =========================================================================
	 * Agent / Back-end actions
	 * ====================================================================== */

	/**
	 * Agent toggles online/offline status.
	 */
	public function smartchat_agent_toggle_online() {
		$this->verify_nonce( 'smartchat_agent_nonce' );
		if ( ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
		}

		$agent_id  = get_current_user_id();
		$is_online = absint( wp_unslash($_POST['is_online']) );
		SmartChat_DB::set_agent_online( $agent_id, $is_online );

		wp_send_json_success(
			array(
				'is_online'    => $is_online,
				'queue_count'  => SmartChat_DB::get_queue_count(),
			)
		);
	}

	/**
	 * Agent heartbeat - keep last_seen fresh while on admin.
	 */
	public function smartchat_agent_heartbeat() {
		$this->verify_nonce( 'smartchat_agent_nonce' );
		if ( ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error();
		}

		$agent_id = get_current_user_id();
		$status   = SmartChat_DB::get_agent_status( $agent_id );

		SmartChat_DB::upsert_agent_status(
			$agent_id,
			array( 'is_online' => $status ? (int) $status->is_online : 0 )
		);

		wp_send_json_success(
			array(
				'queue_count'  => SmartChat_DB::get_queue_count(),
				'is_online'    => $status ? (int) $status->is_online : 0,
				'is_chatting'  => $status ? (int) $status->is_chatting : 0,
			)
		);
	}

	/**
	 * Agent starts a chat with next customer in queue.
	 */
	public function smartchat_agent_start_chat() {
		$this->verify_nonce( 'smartchat_agent_nonce' );
		if ( ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
		}

		$agent_id = get_current_user_id();
		$status   = SmartChat_DB::get_agent_status( $agent_id );

		if ( $status && $status->is_chatting ) {
			wp_send_json_error( array( 'message' => __( 'You are already in a chat.', 'smartcode-live-chat' ) ) );
		}

		$chat = SmartChat_DB::assign_next_chat( $agent_id );
		if ( ! $chat ) {
			wp_send_json_error( array( 'message' => __( 'No customers in queue.', 'smartcode-live-chat' ) ) );
		}

		$customer = SmartChat_DB::get_customer( $chat->customer_id );

		wp_send_json_success(
			array(
				'chat_id'       => $chat->chat_id,
				'customer'      => array(
					'id'    => $customer->id,
					'name'  => $customer->name,
					'email' => $customer->email,
					'phone' => $customer->phone,
				),
				'chat_started'  => $chat->chat_started,
			)
		);
	}

	/**
	 * Agent sends a message.
	 */
	public function smartchat_agent_send_message() {
		$this->verify_nonce( 'smartchat_agent_nonce' );
		if ( ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
		}

		$agent_id = get_current_user_id();
		$chat_id  = absint( wp_unslash($_POST['chat_id']) );
		$message  = sanitize_textarea_field( wp_unslash($_POST['message']) );

		if ( ! $chat_id || ! $message ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		$chat = SmartChat_DB::get_chat( $chat_id );
		if ( ! $chat || (int) $chat->agent_id !== $agent_id || 'closed' === $chat->status ) {
			wp_send_json_error( array( 'message' => 'Chat not found or already closed.' ) );
		}

		// Transition customer status to chatting on first agent message.
		SmartChat_DB::update_customer_status( $chat->customer_id, 'chatting' );

		$msg_id = SmartChat_DB::save_message( $chat_id, 'agent', $message );

		wp_send_json_success( array( 'msg_id' => $msg_id ) );
	}

	/**
	 * Agent ends the chat.
	 */
	public function smartchat_agent_end_chat() {
		$this->verify_nonce( 'smartchat_agent_nonce' );
		if ( ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
		}

		$chat_id = absint( wp_unslash($_POST['chat_id']) );
		if ( ! $chat_id ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		$chat = SmartChat_DB::get_chat( $chat_id );
		if ( ! $chat || (int) $chat->agent_id !== get_current_user_id() ) {
			wp_send_json_error( array( 'message' => 'Chat not found.' ) );
		}

		if ( 'closed' === $chat->status ) {
			wp_send_json_success( array( 'message' => __( 'Chat ended.', 'smartcode-live-chat' ) ) );
		}

		SmartChat_DB::end_chat( $chat_id );

		wp_send_json_success( array( 'message' => __( 'Chat ended.', 'smartcode-live-chat' ) ) );
	}

	/**
	 * Agent poll - check for new messages in active chat.
	 */
	public function smartchat_agent_poll() {
		$this->verify_nonce( 'smartchat_agent_nonce' );
		if ( ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error();
		}

		$agent_id    = get_current_user_id();
		$chat_id     = absint( wp_unslash($_POST['chat_id']) );
		$last_msg_id = absint( wp_unslash($_POST['last_msg_id']) );
		$is_typing   = absint( wp_unslash($_POST['is_typing']) );

		// Update heartbeat including typing state.
		SmartChat_DB::upsert_agent_status( $agent_id, array( 'is_typing' => $is_typing ) );

		if ( ! $chat_id ) {
			wp_send_json_success(
				array(
					'status'      => 'idle',
					'queue_count' => SmartChat_DB::get_queue_count(),
				)
			);
		}

		$chat = SmartChat_DB::get_chat( $chat_id );
		if ( ! $chat || 'closed' === $chat->status ) {
			wp_send_json_success( array( 'status' => 'closed' ) );
		}

		$messages = SmartChat_DB::get_messages( 'client', $chat_id, $last_msg_id );

		wp_send_json_success(
			array(
				'status'      => 'active',
				'peer_typing' => SmartChat_DB::get_customer_typing_by_chat( $chat_id ),
				'messages'    => $this->format_messages( $messages ),
			)
		);
	}

	/**
	 * Agent poll through admin-ajax.php using the lightweight HMAC poll token.
	 */
	public function sc_agent_poll() {
		$nonce    = sanitize_text_field( wp_unslash($_POST['nonce']) );
		$agent_id = absint( wp_unslash($_POST['agent_id']) );

		if ( ! $nonce || ! $agent_id || ! SmartChat_Poll_Token::verify( 'agent', $agent_id, $nonce ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		if ( get_current_user_id() !== $agent_id || ! SmartChat_Roles::current_user_is_agent() ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}

		$chat_id     = absint( wp_unslash($_POST['chat_id']) );
		$last_msg_id = absint( wp_unslash($_POST['last_msg_id']) );
		$is_typing   = absint( wp_unslash($_POST['is_typing']) );

		$agent = SmartChat_DB::get_agent_status( $agent_id );
		$current_online = (int) $agent->is_online;

		SmartChat_DB::add_agent_status( $agent_id, $current_online, $is_typing );

		if ( ! $chat_id ) {
			wp_send_json_success(
				array(
					'status'      => 'idle',
					'queue_count' => SmartChat_DB::get_queue_count(),
				)
			);
		}

		$chat = SmartChat_DB::get_chat( $chat_id );

		if ( ! $chat || 'closed' === $chat->status ) {
			wp_send_json_success( array( 'status' => 'closed' ) );
		}

		$abandon_timeout = defined( 'SMARTCHAT_ABANDON_TIMEOUT' )
			? (int) SMARTCHAT_ABANDON_TIMEOUT
			: 25;

		$last_activity = SmartChat_DB::chat_last_activity($chat_id);

		if ( $last_activity ) {
			$idle_seconds = (int) gmdate( 'U' ) - strtotime( $last_activity );

			if ( $idle_seconds >= $abandon_timeout ) {
				SmartChat_DB::end_chat( $chat_id, 'abandoned' );

				wp_send_json_success(
					array(
						'status'  => 'abandoned',
						'message' => 'User has abandoned the chat.',
					)
				);
			}
		}

		$messages = SmartChat_DB::get_messages( 'client', $chat_id, $last_msg_id );

		$customer = SmartChat_DB::get_customer( $chat->customer_id );

		wp_send_json_success(
			array(
				'status'      => 'active',
				'peer_typing' => (bool) $customer->is_typing,
				'messages'    => $this->format_messages( $messages ),
			)
		);
	}

	/* =========================================================================
	 * Helpers
	 * ====================================================================== */

	/**
	 * Builds frontend-safe agent data.
	 *
	 * @param WP_User $agent_user Agent user.
	 * @return array
	 */
	private function get_frontend_agent_data( $agent_user ) {
		$agent_data = array(
			'id'    => (int) $agent_user->ID,
			'name'  => sanitize_text_field( $agent_user->display_name ),
			'title' => '',
			'photo' => '',
		);

		return apply_filters( 'smartchat_frontend_agent_data', $agent_data, $agent_user );
	}

	/**
	 * Format messages for JSON output.
	 *
	 * @param array $messages Raw DB rows.
	 * @return array
	 */
	private function format_messages( $messages ) {
		$formatted = array();
		foreach ( $messages as $msg ) {
			$formatted[] = array(
				'id'         => (int) $msg->id,
				'sender'     => $msg->sender,
				'message'    => $msg->message,
				'created_at' => $msg->created_at,
			);
		}
		return $formatted;
	}

	/* =========================================================================
	 * Poll token — issued here under full WordPress for polling actions.
	 * ====================================================================== */

	/**
	 * Issue a poll token for HMAC-authenticated polling.
	 *
	 * Customer flow: called right after smartchat_start_chat succeeds.
	 * Agent flow   : called on page load via wp_localize_script data.
	 *
	 * The token encodes the caller's scope (customer/agent) and subject ID,
	 * signed with HMAC-SHA256 using the site auth salt. It is valid for 12 h.
	 */
	public function smartchat_get_poll_token() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$scope      = sanitize_key( wp_unslash($_POST[ 'scope' ]) );
		$subject_id = absint( wp_unslash($_POST[ 'subject_id' ]) );

		if ( ! in_array( $scope, array( 'customer', 'agent' ), true ) || ! $subject_id ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		// Agents must be logged in; customers are guests so we trust the subject_id
		// they provide (the HMAC then ties that ID to this specific browser session).
		if ( 'agent' === $scope && get_current_user_id() !== $subject_id ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}

		$token = SmartChat_Poll_Token::issue( $scope, $subject_id );

		wp_send_json_success( array( 'poll_token' => $token ) );
	}


	/* =========================================================================
	 * Transcript email
	 * ====================================================================== */

	/**
	 * Email the chat transcript to the customer.
	 */
	public function smartchat_send_transcript() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST[ 'customer_id' ]) );
		$chat_id     = absint( wp_unslash($_POST[ 'chat_id' ]) );

		if ( ! $customer_id || ! $chat_id ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		$chat     = SmartChat_DB::get_chat( $chat_id );
		$customer = SmartChat_DB::get_customer( $customer_id );

		if ( ! $chat || (int) $chat->customer_id !== $customer_id ) {
			wp_send_json_error( array( 'message' => 'Chat not found.' ) );
		}

		$messages = SmartChat_DB::get_transcript( $chat_id );
		$agent    = get_userdata( $chat->agent_id );

		$lines = array();
		foreach ( $messages as $msg ) {
			$who     = ( 'agent' === $msg->sender )
				? ( $agent ? $agent->display_name : __( 'Agent', 'smartcode-live-chat' ) )
				: $customer->name;
			$lines[] = '[' . $msg->created_at . ']<b> ' . $who . ':</b> ' . $msg->message . '<br>';
		}

		$body = wp_kses_post(implode( "\n", $lines ));
		$subject = sprintf(
			/* translators: %s: site name */
			__( 'Your chat transcript — %s', 'smartcode-live-chat' ),
			get_bloginfo( 'name' )
		);

		$site_url = ( isset($_SERVER['HTTP_HOST']) ? wp_unslash($_SERVER['HTTP_HOST']) : gethostname() );
    	$domain = preg_replace('/^www\./', '', $site_url);
		$from = 'From: '. get_bloginfo('name') .' <no-reply@' . $domain .'>';
		
		// Apply a filter to allow modification of the From email header
		$from = apply_filters( 'smartchat_transcript_from', $from, $customer_id, $chat_id );

		$headers[] = $from;
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
		$sent = wp_mail( $customer->email, $subject, $body, $headers);

		do_action( 'smartchat_transcript_sent', $chat_id, $customer_id, $sent );

		if ( $sent ) {
			wp_send_json_success( array( 'message' => __( 'Transcript sent to your email.', 'smartcode-live-chat' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Could not send email. Please try again.', 'smartcode-live-chat' ) ) );
		}
	}


	/**
	 * Save a customer's star rating for a completed chat.
	 */
	public function smartchat_save_rating() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$chat_id = absint( wp_unslash($_POST[ 'chat_id' ]) );
		$rating  = absint( wp_unslash($_POST[ 'rating' ]) );

		if ( ! $chat_id || $rating < 1 || $rating > 5 ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		SmartChat_DB::save_chat_rating( $chat_id, $rating );

		do_action( 'smartchat_rating_saved', $chat_id, $rating );

		$response = array( 'message' => __( 'Thank you for your feedback!', 'smartcode-live-chat' ) );
		/**
		 * Filter the rating save response.
		 * Hooks can add e.g. 'show_comment_box' => true to prompt for a comment.
		 *
		 * @param array $response  Response data sent to the browser.
		 * @param int   $chat_id   Chat ID.
		 * @param int   $rating    Star rating 1-5.
		 */
		$response = apply_filters( 'smartchat_rating_response', $response, $chat_id, $rating );

		wp_send_json_success( $response );
	}


	/**
	 * Customer cancels their queue entry (chose not to wait).
	 */
	public function smartchat_cancel_queue() {
		$this->verify_nonce( 'smartchat_frontend_nonce' );

		$customer_id = absint( wp_unslash($_POST['customer_id']) );

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => 'Invalid request.' ) );
		}

		SmartChat_DB::cancel_queue( $customer_id );

		wp_send_json_success( array( 'message' => __( 'You have left the queue.', 'smartcode-live-chat' ) ) );
	}

	/**
	 * Verify nonce or die.
	 *
	 * @param string $action Nonce action.
	 */
	private function verify_nonce( $action ) {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			wp_send_json_error( array( 'message' => 'Security check failed.' ), 403 );
		}
	}
}
