<?php
/**
 * Front-end output for Smart Chat.
 *
 * @package SmartChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartChat_Frontend
 */
class SmartChat_Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_agent_bar_scripts' ) );
		add_action( 'wp_footer', array( $this, 'render_chat_box' ) );
	}

	/**
	 * Enqueue the agent admin-bar script/styles on the front end.
	 *
	 * SmartChat_Admin (wp-admin only) enqueues these same assets for the
	 * in-dashboard admin bar; SmartChat_Admin_Bar's nodes render on the
	 * front end too (admin_bar_menu fires everywhere), so this mirrors that
	 * enqueue here rather than gating it behind should_show_on_current_page(),
	 * which only controls the customer-facing widget below.
	 */
	public function enqueue_agent_bar_scripts() {
		if ( ! is_admin_bar_showing() || ! SmartChat_Roles::current_user_is_agent() ) {
			return;
		}

		wp_enqueue_style( 'smartchat-admin', SMARTCHAT_PLUGIN_URL . 'admin/css/smartchat-admin.css', array(), SMARTCHAT_VERSION );
		wp_enqueue_script(
			'smartchat-agent',
			SMARTCHAT_PLUGIN_URL . 'admin/js/smartchat-agent-backend.js',
			array(),
			SMARTCHAT_VERSION,
			true
		);
		wp_localize_script( 'smartchat-agent', 'SmartChatAgent', SmartChat_Admin::get_agent_js_data() );
	}

	/**
	 * Enqueue front-end scripts and styles.
	 */
	public function enqueue_scripts() {
		if ( ! SmartChat_Settings::should_show_on_current_page() ) {
			return;
		}

		wp_enqueue_style(
			'smartchat-frontend',
			SMARTCHAT_PLUGIN_URL . 'public/css/smartchat-frontend.css',
			array(),
			SMARTCHAT_VERSION
		);

		// Inject the admin-configured colors as inline CSS variable overrides.
		$primary_color = apply_filters(
			'smartchat_widget_primary_color',
			SmartChat_Settings::get( 'primary_color', '#2563eb' )
		);
		$button_color = apply_filters( 'smartchat_widget_button_color', $primary_color );
		$accent_color = apply_filters( 'smartchat_widget_accent_color', '#1d4ed8' );
		$text_color   = apply_filters( 'smartchat_widget_text_color', '#ffffff' );

		if (
			'#2563eb' !== $primary_color
			|| '#2563eb' !== $button_color
			|| '#1d4ed8' !== $accent_color
			|| '#ffffff' !== $text_color
		) {
			wp_add_inline_style(
				'smartchat-frontend',
				':root { --smartchat-primary-color: ' . esc_attr( $primary_color ) . '; --smartchat-button-color: ' . esc_attr( $button_color ) . '; --smartchat-accent-color: ' . esc_attr( $accent_color ) . '; --smartchat-text-color: ' . esc_attr( $text_color ) . '; --sc-primary: ' . esc_attr( $primary_color ) . '; --sc-primary-dark: ' . esc_attr( $accent_color ) . '; }'
			);
		}

		wp_enqueue_script(
			'smartchat-frontend',
			SMARTCHAT_PLUGIN_URL . 'public/js/smartchat-frontend.js',
			array(),
			SMARTCHAT_VERSION,
			true
		);

		$settings = SmartChat_Settings::get_all();

		wp_localize_script(
			'smartchat-frontend',
			'SmartChat',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'smartchat_frontend_nonce' ),
				// Lightweight HMAC-authenticated polling action through admin-ajax.php.
				'pollUrl'        => admin_url( 'admin-ajax.php' ),
				'position'       => $settings['position'],
				'offlineMessage' => $settings['offline_message'],
				'i18n'           => array(
					'yourName'       => __( 'Your Name', 'smartcode-live-chat' ),
					'yourEmail'      => __( 'Your Email', 'smartcode-live-chat' ),
					'yourPhone'      => __( 'Phone (optional)', 'smartcode-live-chat' ),
					'yourMessage'    => __( 'How can we help you?', 'smartcode-live-chat' ),
					'startChat'      => __( 'Start Chat', 'smartcode-live-chat' ),
					'sendMessage'    => __( 'Send', 'smartcode-live-chat' ),
					'endChat'        => __( 'End Chat', 'smartcode-live-chat' ),
					'typeMessage'    => __( 'Type a message...', 'smartcode-live-chat' ),
					'connecting'     => __( 'Connecting...', 'smartcode-live-chat' ),
					'waiting'        => __( 'Waiting for an agent...', 'smartcode-live-chat' ),
					'chatEnded'      => __( 'Chat has ended. Thank you!', 'smartcode-live-chat' ),
					'sending'        => __( 'Sending...', 'smartcode-live-chat' ),
					'sendEmail'      => __( 'Send Message', 'smartcode-live-chat' ),
					'emailSubject'   => __( 'Subject', 'smartcode-live-chat' ),
					'emailSent'      => __( 'Message sent! We will get back to you soon.', 'smartcode-live-chat' ),
					'requiredFields' => __( 'Please fill in all required fields.', 'smartcode-live-chat' ),
					'you'            => __( 'You', 'smartcode-live-chat' ),
					'agent'          => __( 'Agent', 'smartcode-live-chat' ),
					'offlineTitle'   => __( 'Leave a Message', 'smartcode-live-chat' ),
					'chatTitle'      => __( 'Live Chat', 'smartcode-live-chat' ),
					'minimizeTitle'       => __( 'Minimize', 'smartcode-live-chat' ),
					'sendTranscript'      => __( 'Send me the transcript', 'smartcode-live-chat' ),
					'transcriptSent'      => __( 'Transcript sent to your email.', 'smartcode-live-chat' ),
					'transcriptError'     => __( 'Could not send transcript. Please try again.', 'smartcode-live-chat' ),
					'queueNext'           => __( 'You are next in queue!', 'smartcode-live-chat' ),
					/* translators: %d is number of chats */
					'queuePosition'       => __( 'Chats before you: %d', 'smartcode-live-chat' ),
					'rateChat'            => __( 'Please rate this chat', 'smartcode-live-chat' ),
					'ratingThanks'        => __( 'Thank you for your feedback!', 'smartcode-live-chat' ),
					'cancelQueue'         => __( 'Are you sure you want to cancel?', 'smartcode-live-chat' ),
					'isTyping'            => __( 'is typing…', 'smartcode-live-chat' ),
					'cancelledMsg'        => __( 'You have left the queue.', 'smartcode-live-chat' ),
					'agentLeft'           => __( 'The agent has left the chat.', 'smartcode-live-chat' ),
				),
				'inactiveTimeout' => apply_filters( 'smartchat_inactive_timeout', 600 ), // 10 minutes
			)
		);
	}

	/**
	 * Render the chat box HTML in the footer.
	 */
	public function render_chat_box() {
		if ( ! SmartChat_Settings::should_show_on_current_page() ) {
			return;
		}

		$settings = SmartChat_Settings::get_all();
		$position = $settings['position'];
		$show_credit = (bool) apply_filters( 'smartchat_widget_show_credit', false );
		?>
		<div id="smartchat-widget" class="smartchat-widget smartchat-<?php echo esc_attr( $position ); ?> smartchat-minimized">
			<!-- Bubble / toggle button -->
			<button id="smartchat-bubble" class="smartchat-bubble" aria-label="<?php esc_attr_e( 'Open chat', 'smartcode-live-chat' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
					<path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.77 9.77 0 01-4-.838L3 20l1.07-3.737C3.396 15.16 3 13.62 3 12 3 7.582 7.03 4 12 4s9 3.582 9 8z"/>
				</svg>
				<span id="smartchat-notif-badge" class="smartchat-badge" style="display:none;"></span>
			</button>

			<!-- Chat panel -->
			<div id="smartchat-panel" class="smartchat-panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Chat', 'smartcode-live-chat' ); ?>">

				<!-- Header -->
				<div class="smartchat-header">
					<span id="smartchat-header-title"><?php esc_html_e( 'Live Chat', 'smartcode-live-chat' ); ?></span>
					<div class="smartchat-header-actions">
						<button id="smartchat-end-btn" class="smartchat-icon-btn smartchat-end-icon-btn" style="display:none;" title="<?php esc_attr_e( 'End Chat', 'smartcode-live-chat' ); ?>" aria-label="<?php esc_attr_e( 'End Chat', 'smartcode-live-chat' ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
								<path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z"/>
							</svg>
						</button>
						<button id="smartchat-minimize" class="smartchat-icon-btn" title="<?php esc_attr_e( 'Minimize', 'smartcode-live-chat' ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
								<path d="M4 8a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7A.5.5 0 0 1 4 8z"/>
							</svg>
						</button>
					</div>
				</div>

				<!-- Body -->
				<div id="smartchat-body" class="smartchat-body">

					<!-- Loading screen shown first, while checking agent availability -->
					<div id="sc-screen-welcome" class="sc-screen">
						<div class="sc-spinner"></div>
					</div>

					<!-- Start chat form -->
					<div id="sc-screen-form" class="sc-screen" style="display:none;">
						<div class="sc-form-inner">
							<p class="sc-label"><?php esc_html_e( 'Start a conversation', 'smartcode-live-chat' ); ?></p>
							<input type="text" id="sc-name" class="sc-input" placeholder="<?php esc_attr_e( 'Your Name *', 'smartcode-live-chat' ); ?>" maxlength="150" required>
							<input type="email" id="sc-email" class="sc-input" placeholder="<?php esc_attr_e( 'Your Email *', 'smartcode-live-chat' ); ?>" maxlength="190" required>
							<input type="tel" id="sc-phone" class="sc-input" placeholder="<?php esc_attr_e( 'Phone (optional)', 'smartcode-live-chat' ); ?>" maxlength="30">
							<textarea id="sc-init-message" class="sc-textarea" placeholder="<?php echo esc_attr( $settings['welcome_message'] ); ?>" rows="3" maxlength="2000"></textarea>
							<button id="sc-submit-btn" class="sc-btn sc-btn-primary"><?php esc_html_e( 'Start Chat', 'smartcode-live-chat' ); ?></button>
							<p id="sc-form-error" class="sc-error" style="display:none;"></p>
						</div>
					</div>

					<!-- Waiting screen -->
					<div id="sc-screen-waiting" class="sc-screen" style="display:none;">
						<div class="sc-waiting">
							<div class="sc-spinner"></div>
							<p><?php esc_html_e( 'Waiting for an agent...', 'smartcode-live-chat' ); ?></p>
							<p id="sc-queue-position" class="sc-queue-pos"></p>
							<button id="sc-cancel-btn" class="sc-btn sc-btn-ghost"><?php esc_html_e( 'Cancel', 'smartcode-live-chat' ); ?></button>
						</div>
					</div>

					<!-- Chat messages -->
					<div id="sc-screen-chat" class="sc-screen" style="display:none;">
						<div id="sc-messages" class="sc-messages"></div>
						<div id="sc-typing-indicator" class="sc-typing-indicator" style="opacity:0;">
							<span class="sc-typing-dots"><span></span><span></span><span></span></span>
							<span id="sc-typing-label" class="sc-typing-label"></span>
						</div>
					</div>

					<!-- Chat ended -->
					<div id="sc-screen-ended" class="sc-screen" style="display:none;">
						<div class="sc-ended">
							<p id="sc-ended-msg"><?php esc_html_e( 'Chat has ended. Thank you!', 'smartcode-live-chat' ); ?></p>
							<div id="sc-rating-box" class="sc-rating-box">
								<p class="sc-rating-label"><?php esc_html_e( 'Please rate this chat', 'smartcode-live-chat' ); ?></p>
								<div class="sc-stars" role="group" aria-label="<?php esc_attr_e( 'Rating', 'smartcode-live-chat' ); ?>">
									<?php
									for ( $i = 1; $i <= 5; $i++ ) :
										/* translators: %d is rating value. */
										$stars = sprintf( __( '%d star', 'smartcode-live-chat' ), $i );
									?>
									<button class="sc-star" data-value="<?php echo esc_attr( $i ); ?>" aria-label="<?php echo esc_attr( $stars ); ?>" title="<?php echo esc_attr( $i ); ?>">&#9733;</button>
									<?php endfor; ?>
								</div>
								<?php do_action( 'smartchat_rating_fields' ); ?>
								<p id="sc-rating-feedback" class="sc-feedback" style="display:none;"></p>
							</div>
							<button id="sc-transcript-btn" class="sc-btn sc-btn-secondary"><?php esc_html_e( 'Send me the transcript', 'smartcode-live-chat' ); ?></button>
							<p id="sc-transcript-feedback" class="sc-feedback" style="display:none;"></p>
							<button id="sc-new-chat-btn" class="sc-btn sc-btn-primary"><?php esc_html_e( 'Start New Chat', 'smartcode-live-chat' ); ?></button>
						</div>
					</div>

					<!-- Offline email form -->
					<div id="sc-screen-offline" class="sc-screen" style="display:none;">
						<div class="sc-form-inner">
							<p class="sc-label" id="sc-offline-msg"></p>
							<input type="text" id="sc-off-name" class="sc-input" placeholder="<?php esc_attr_e( 'Your Name *', 'smartcode-live-chat' ); ?>" maxlength="150">
							<input type="email" id="sc-off-email" class="sc-input" placeholder="<?php esc_attr_e( 'Your Email *', 'smartcode-live-chat' ); ?>" maxlength="190">
							<input type="text" id="sc-off-subject" class="sc-input" placeholder="<?php esc_attr_e( 'Subject', 'smartcode-live-chat' ); ?>" maxlength="190">
							<textarea id="sc-off-message" class="sc-textarea" placeholder="<?php esc_attr_e( 'Your message *', 'smartcode-live-chat' ); ?>" rows="4" maxlength="3000"></textarea>
							<button id="sc-off-submit" class="sc-btn sc-btn-primary"><?php esc_html_e( 'Send Message', 'smartcode-live-chat' ); ?></button>
							<p id="sc-off-feedback" class="sc-feedback" style="display:none;"></p>
						</div>
					</div>

				</div><!-- /.smartchat-body -->

				<!-- Input footer -->
				<div id="sc-input-area" class="sc-input-area" style="display:none;">
					<textarea id="sc-msg-input" class="sc-msg-textarea" placeholder="<?php esc_attr_e( 'Type a message...', 'smartcode-live-chat' ); ?>" rows="1" maxlength="3000"></textarea>
					<button id="sc-send-btn" class="sc-btn sc-btn-send">
						<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16">
							<path d="M15.964.686a.5.5 0 0 0-.65-.65L.767 5.855H.766l-.452.18a.5.5 0 0 0-.082.887l.41.26.001.002 4.995 3.178 3.178 4.995.002.002.26.41a.5.5 0 0 0 .886-.083zm-1.833 1.89L6.637 10.07l-.215-.338L14.13 2.576z"/>
						</svg>
					</button>
				</div>

				<?php if ( true === $show_credit ) : ?>
					<div class="smartchat-powered-by">
						<?php esc_html_e( 'Powered by Smart Chat', 'smartcode-live-chat' ); ?>
					</div>
				<?php endif; ?>

			</div><!-- /.smartchat-panel -->
		</div><!-- /#smartchat-widget -->
		<?php
	}
}
