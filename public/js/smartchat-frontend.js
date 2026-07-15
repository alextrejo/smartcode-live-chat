/**
 * Smart Chat - Frontend (Vanilla JS)
 *
 * Routing strategy:
 *   admin-ajax.php HMAC actions — high-frequency polls (every 3-5 s).
 *     Requires a poll token issued by the normal WP boot.
 *   admin-ajax.php WP nonce actions — all mutating actions (start, send, end, recover, email).
 *     Uses the standard WP nonce.
 *
 * @package SmartChat
 */

(function () {
	'use strict';

	/* =========================================================================
	 * State
	 * ====================================================================== */
	var state = {
		customerId:    null,
		chatId:        null,
		pollToken:     null,
		agentName:     null,
		status:        'idle',
		lastMsgId:     0,
		pollTimer:     null,
		inactiveTimer: null,
		lastActivity:  Date.now(),
		isTyping:      false,   // true while customer has text in the input
		peerTypingTimer: null,  // clears the indicator if no poll confirms it
	};

	var POLL_WAITING  = 5000;
	var POLL_CHATTING = 3000;
	var INACTIVE_MS   = (SmartChat.inactiveTimeout || 600) * 1000;

	/* =========================================================================
	 * DOM refs
	 * ====================================================================== */
	var widget        = document.getElementById('smartchat-widget');
	var bubble        = document.getElementById('smartchat-bubble');
	var panel         = document.getElementById('smartchat-panel');
	var minimizeBtn   = document.getElementById('smartchat-minimize');
	var endBtn        = document.getElementById('smartchat-end-btn');
	var sendBtn       = document.getElementById('sc-send-btn');
	var msgInput      = document.getElementById('sc-msg-input');
	var msgContainer  = document.getElementById('sc-messages');
	var inputArea     = document.getElementById('sc-input-area');
	var headerTitle   = document.getElementById('smartchat-header-title');
	var newChatBtn    = document.getElementById('sc-new-chat-btn');
	var transcriptBtn = document.getElementById('sc-transcript-btn');
	var transcriptFb  = document.getElementById('sc-transcript-feedback');
	var queuePos      = document.getElementById('sc-queue-position');
	var submitBtn     = document.getElementById('sc-submit-btn');
	var cancelBtn     = document.getElementById('sc-cancel-btn');
	var typingIndicator = document.getElementById('sc-typing-indicator');
	var typingLabel     = document.getElementById('sc-typing-label');
	var offSubmitBtn    = document.getElementById('sc-off-submit');

	/* =========================================================================
	 * Local storage helpers
	 * ====================================================================== */
	function saveSession() {
		try {
			sessionStorage.setItem('sc_customer_id', state.customerId || '');
			sessionStorage.setItem('sc_chat_id',     state.chatId     || '');
			sessionStorage.setItem('sc_poll_token',  state.pollToken  || '');
			sessionStorage.setItem('sc_agent_name',  state.agentName  || '');
			sessionStorage.setItem('sc_status',      state.status     || '');
			sessionStorage.setItem('sc_last_msg_id', state.lastMsgId  || 0);
		} catch(e) {}
	}

	function loadSession() {
		try {
			state.customerId = parseInt(sessionStorage.getItem('sc_customer_id'), 10) || null;
			state.chatId     = parseInt(sessionStorage.getItem('sc_chat_id'),     10) || null;
			state.pollToken  = sessionStorage.getItem('sc_poll_token') || null;
			state.agentName  = sessionStorage.getItem('sc_agent_name') || null;
			state.status     = sessionStorage.getItem('sc_status')     || 'idle';
			state.lastMsgId  = parseInt(sessionStorage.getItem('sc_last_msg_id'), 10) || 0;
		} catch(e) {}
	}

	function clearSession() {
		try {
			sessionStorage.removeItem('sc_customer_id');
			sessionStorage.removeItem('sc_chat_id');
			sessionStorage.removeItem('sc_poll_token');
			sessionStorage.removeItem('sc_agent_name');
			sessionStorage.removeItem('sc_status');
			sessionStorage.removeItem('sc_last_msg_id');
		} catch(e) {}
		state.customerId = null;
		state.chatId     = null;
		state.pollToken  = null;
		state.agentName  = null;
		state.lastMsgId  = 0;
		state.status     = 'idle';
	}

	/* =========================================================================
	 * Transport helpers
	 * ====================================================================== */
	function ajax(action, data, callback) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce',  SmartChat.nonce);
		for (var k in data) {
			if (Object.prototype.hasOwnProperty.call(data, k)) {
				fd.append(k, data[k]);
			}
		}
		post(SmartChat.ajaxUrl, fd, callback);
	}

	function pollAjax(action, data, callback) {
		if (!state.pollToken) {
			var wpAction = (action === 'sc_customer_poll')
				? 'smartchat_poll_customer'
				: 'smartchat_agent_poll';
			ajax(wpAction, data, callback);
			return;
		}
		var fd = new FormData();
		fd.append('action',     action);
		fd.append('nonce', state.pollToken);
		for (var k in data) {
			if (Object.prototype.hasOwnProperty.call(data, k)) {
				fd.append(k, data[k]);
			}
		}
		post(SmartChat.pollUrl, fd, callback);
	}

	function post(url, fd, callback) {
		var xhr = new XMLHttpRequest();
		xhr.open('POST', url, true);
		xhr.onload = function () {
			try   { callback(null, JSON.parse(xhr.responseText)); }
			catch (e) { callback(e, null); }
		};
		xhr.onerror = function () { callback(new Error('Network error'), null); };
		xhr.send(fd);
	}

	/* =========================================================================
	 * Poll token
	 * ====================================================================== */
	function fetchPollToken(customerId, done) {
		ajax('smartchat_get_poll_token', { scope: 'customer', subject_id: customerId },
			function (err, res) {
				if (!err && res && res.success) {
					state.pollToken = res.data.poll_token;
					saveSession();
				}
				if (done) done();
			}
		);
	}

	/* =========================================================================
	 * Screens
	 * ====================================================================== */
	function showScreen(id) {
		panel.querySelectorAll('.sc-screen').forEach(function (s) {
			s.style.display = 'none';
		});
		var el = document.getElementById(id);
		if (el) el.style.display = 'flex';
	}

	function setInputArea(visible) {
		inputArea.style.display = visible ? 'flex' : 'none';
	}

	/* =========================================================================
	 * Open / close widget
	 * ====================================================================== */
	function openWidget() {
		widget.classList.remove('smartchat-minimized');

		if (state.customerId) {
			ajax('smartchat_recover_chat', {
				customer_id: state.customerId,
				chat_id:     state.chatId || 0,
			}, function (err, res) {
				if (!err && res && res.success) {
					handleRecovery(res.data);
				} else {
					clearSession();
					checkAgentsAndShow();
				}
			});
		} else {
			checkAgentsAndShow();
		}
	}

	function closeWidget() {
		widget.classList.add('smartchat-minimized');
	}

	/* =========================================================================
	 * Agent check & initial routing
	 * ====================================================================== */
	function checkAgentsAndShow() {
		ajax('smartchat_check_agents', {}, function (err, res) {
			if (!err && res && res.success && res.data.agents_online) {
				showChatForm();
			} else {
				showOfflineForm();
			}
		});
	}

	function showChatForm() {
		showScreen('sc-screen-form');
		setInputArea(false);
	}

	function showOfflineForm() {
		headerTitle.textContent = SmartChat.i18n.offlineTitle;
		var el = document.getElementById('sc-offline-msg');
		if (el) el.textContent = SmartChat.offlineMessage;
		showScreen('sc-screen-offline');
		setInputArea(false);
	}

	/* =========================================================================
	 * Queue position display
	 * ====================================================================== */
	function updateQueuePosition(position) {
		if (!queuePos) return;
		if (position === null || position === undefined) {
			queuePos.textContent = '';
			return;
		}
		if (position === 0) {
			queuePos.textContent = SmartChat.i18n.queueNext;
		} else {
			// sprintf-style: replace %d with the number
			queuePos.textContent = SmartChat.i18n.queuePosition.replace('%d', position);
		}
	}

	/* =========================================================================
	 * Start chat
	 * ====================================================================== */
	function startChat() {
		var name    = document.getElementById('sc-name').value.trim();
		var email   = document.getElementById('sc-email').value.trim();
		var phone   = document.getElementById('sc-phone').value.trim();
		var message = document.getElementById('sc-init-message').value.trim();
		var errEl   = document.getElementById('sc-form-error');

		if (!name || !email) {
			errEl.textContent   = SmartChat.i18n.requiredFields;
			errEl.style.display = 'block';
			return;
		}
		errEl.style.display = 'none';

		submitBtn.disabled    = true;
		submitBtn.textContent = SmartChat.i18n.connecting;

		appendMessage({
			sender:     'client',
			message:    message,
			created_at: new Date().toISOString().replace('T', ' ').substring(0, 19),
			id: 0,
		});

		ajax('smartchat_start_chat', { name: name, email: email, phone: phone, message: message },
			function (err, res) {
				submitBtn.disabled    = false;
				submitBtn.textContent = SmartChat.i18n.startChat;

				if (err || !res || !res.success) {
					errEl.textContent   = (res && res.data && res.data.message) || 'Error. Please try again.';
					errEl.style.display = 'block';
					return;
				}

				state.customerId = res.data.customer_id;
				state.status     = 'waiting';
				saveSession();

				showScreen('sc-screen-waiting');
				setInputArea(false);
				headerTitle.textContent = SmartChat.i18n.chatTitle;

				fetchPollToken(state.customerId);
				startPolling();
			}
		);
	}

	/* =========================================================================
	 * Session recovery
	 * ====================================================================== */
	function handleRecovery(data) {
		state.status = data.status;

		if ('closed' === data.status) {
			state.customerId = data.customer_id || state.customerId;
			state.chatId     = data.chat_id     || state.chatId;
			showEndedScreen();
			return;
		}

		if (data.chat_id) {
			state.chatId = data.chat_id;
			saveSession();
		}

		if (!state.pollToken && state.customerId) {
			fetchPollToken(state.customerId);
		}

		if ('chatting' === data.status && data.chat_id) {
			if (data.agent_name) state.agentName = data.agent_name;
			setAgentHeader();
			emitAgentAssigned();
			showScreen('sc-screen-chat');
			setInputArea(true);
			if (endBtn) endBtn.style.display = 'inline-flex';

			if (data.messages) {
				data.messages.forEach(function (m) {
					appendMessage(m);
					state.lastMsgId = Math.max(state.lastMsgId, m.id);
				});
				scrollMessages();
			}
			resetInactiveTimer();
			startPolling();
		} else if ('waiting' === data.status || 'assigned' === data.status) {
			showScreen('sc-screen-waiting');
			setInputArea(false);
			startPolling();
		} else {
			checkAgentsAndShow();
		}
	}

	/* =========================================================================
	 * Polling
	 * ====================================================================== */
	function startPolling() {
		stopPolling();
		poll();
	}

	function stopPolling() {
		if (state.pollTimer) {
			clearTimeout(state.pollTimer);
			state.pollTimer = null;
		}
	}

	function schedulePoll() {
		var interval = ('chatting' === state.status) ? POLL_CHATTING : POLL_WAITING;
		state.pollTimer = setTimeout(poll, interval);
	}

	function poll() {
		if (!state.customerId) return;

		var needAgentName = (!state.agentName && !!state.chatId) ? 'yes' : 'no';

		pollAjax('sc_customer_poll', {
			customer_id:    state.customerId,
			chat_id:        state.chatId   || 0,
			last_msg_id:    state.lastMsgId,
			get_agent_name: needAgentName,
			is_typing:      state.isTyping ? 1 : 0,
		}, function (err, res) {
			if (err || !res || !res.success) {
				schedulePoll();
				return;
			}

			var data = res.data;

			if ('closed' === data.status || 'abandoned' === data.status) {
				var endMsg = ('abandoned' === data.status)
					? (data.message || SmartChat.i18n.agentLeft)
					: null;
				onChatEndedByAgent(endMsg);
				return;
			}

			// Update queue position while waiting.
			if ('waiting' === data.status && data.queue_position !== undefined) {
				updateQueuePosition(data.queue_position);
			}

			// Show / refresh agent typing indicator.
			if ('chatting' === data.status && data.peer_typing !== undefined) {
				setPeerTyping( data.peer_typing );
			}

			if (('chatting' === data.status || 'assigned' === data.status) && data.chat_id) {
				if (!state.chatId) {
					state.chatId = data.chat_id;
					state.status = 'chatting';
					saveSession();
					// Clear queue position when chat starts.
					updateQueuePosition(null);
					showScreen('sc-screen-chat');
					setInputArea(true);
					if (endBtn) endBtn.style.display = 'inline-flex';
					resetInactiveTimer();
				}

				if (data.agent_name && !state.agentName) {
					state.agentName = data.agent_name;
					saveSession();
					setAgentHeader();
				}
				emitAgentAssigned();

				if (data.messages && data.messages.length > 0) {
					setPeerTyping( false );
					data.messages.forEach(function (m) {
						appendMessage(m);
						state.lastMsgId = Math.max(state.lastMsgId, m.id);
					});
					saveSession();
					scrollMessages();
					resetInactiveTimer();
				}
			}

			schedulePoll();
		});
	}

	/* =========================================================================
	 * Agent header
	 * ====================================================================== */
	function setAgentHeader() {
		if (
			window.SmartcodeChat
			&& window.SmartcodeChat.agentHeaderSet
		) {
			return;
		}

		headerTitle.textContent = state.agentName
			? state.agentName
			: SmartChat.i18n.chatTitle;
	}

	function emitAgentAssigned() {
		if (!state.customerId || !state.chatId) return;

		document.dispatchEvent(new CustomEvent('smartchat:agent-assigned', {
			detail: getPublicState()
		}));
	}

	function getPublicState() {
		return {
			customerId: state.customerId,
			chatId: state.chatId,
			agentName: state.agentName,
			status: state.status
		};
	}

	window.SmartChatFrontend = {
		getState: getPublicState,
		setAgentHeaderContent: function(node) {
			headerTitle.textContent = '';
			if (node) headerTitle.appendChild(node);
		},
		setAgentHeaderText: function(text) {
			headerTitle.textContent = text || SmartChat.i18n.chatTitle;
		},
		getHeaderElement: function() {
			return headerTitle;
		}
	};

	/* =========================================================================
	 * Messages
	 * ====================================================================== */
	function appendMessage(msg) {
		var wrapper = document.createElement('div');
		wrapper.className = 'sc-msg sc-msg-' + msg.sender;

		var bbl = document.createElement('div');
		bbl.className   = 'sc-msg-bubble';
		bbl.textContent = msg.message;

		var senderLabel = (msg.sender === 'agent')
			? (state.agentName || SmartChat.i18n.agent)
			: SmartChat.i18n.you;

		var meta = document.createElement('div');
		meta.className   = 'sc-msg-meta';
		meta.textContent = senderLabel + ' · ' + formatTime(msg.created_at);

		wrapper.appendChild(bbl);
		wrapper.appendChild(meta);
		msgContainer.appendChild(wrapper);
	}

	function scrollMessages() {
		msgContainer.scrollTop = msgContainer.scrollHeight;
	}

	function formatTime(dtStr) {
		try {
			return new Date(dtStr.replace(' ', 'T') + 'Z')
				.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
		} catch(e) {
			return dtStr;
		}
	}

	/* =========================================================================
	 * Send message
	 * ====================================================================== */
	function sendMessage() {
		var text = msgInput.value.trim();
		if (!text || !state.chatId) return;

		appendMessage({
			sender:     'client',
			message:    text,
			created_at: new Date().toISOString().replace('T', ' ').substring(0, 19),
			id: 0,
		});
		scrollMessages();
		msgInput.value = '';
		autoResizeTextarea(msgInput);
		state.isTyping = false; // message sent — no longer typing
		resetInactiveTimer();

		ajax('smartchat_send_message_customer', {
			customer_id: state.customerId,
			chat_id:     state.chatId,
			message:     text,
		}, function (err, res) {
			if (res && res.success && res.data.msg_id) {
				state.lastMsgId = Math.max(state.lastMsgId, res.data.msg_id);
				saveSession();
			}
		});
	}

	/* =========================================================================
	 * Star rating
	 * ====================================================================== */
	function initRating() {
		var ratingBox = document.getElementById('sc-rating-box');
		var ratingFb  = document.getElementById('sc-rating-feedback');
		if (!ratingBox) return;

		var stars = ratingBox.querySelectorAll('.sc-star');

		// Highlight stars up to the hovered one.
		stars.forEach(function (star) {
			star.addEventListener('mouseenter', function () {
				if (ratingBox.classList.contains('sc-rated')) return;
				var val = parseInt(this.dataset.value, 10);
				stars.forEach(function (s) {
					var sv = parseInt(s.dataset.value, 10);
					s.classList.toggle('sc-star-hover', sv <= val);
				});
			});
			star.addEventListener('mouseleave', function () {
				stars.forEach(function (s) { s.classList.remove('sc-star-hover'); });
			});
			star.addEventListener('click', function () {
				if (ratingBox.classList.contains('sc-rated')) return;
				var rating = parseInt(this.dataset.value, 10);

				// Visually lock the selection.
				stars.forEach(function (s) {
					var sv = parseInt(s.dataset.value, 10);
					s.classList.toggle('sc-star-selected', sv <= rating);
				});
				ratingBox.classList.add('sc-rated');

				if (!state.chatId) return;

				ajax('smartchat_save_rating', {
					chat_id: state.chatId,
					rating:  rating,
				}, function (err, res) {
					if (ratingFb) {
						ratingFb.style.display = 'block';
						ratingFb.className     = 'sc-feedback success';
						ratingFb.textContent   = (res && res.success && res.data.message)
							? res.data.message
							: SmartChat.i18n.ratingThanks;
					}
				});
			});
		});
	}

	/* =========================================================================
	 * End chat
	 * ====================================================================== */
	function showEndedScreen(message) {
		stopPolling();
		clearInactiveTimer();
		state.status = 'closed';
		setInputArea(false);
		if (endBtn) endBtn.style.display = 'none';
		headerTitle.textContent = SmartChat.i18n.chatTitle;
		var endedMsgEl = document.getElementById('sc-ended-msg');
		if (endedMsgEl) {
			endedMsgEl.textContent = message || SmartChat.i18n.chatEnded;
		}
		if (transcriptFb) {
			transcriptFb.style.display = 'none';
			transcriptFb.textContent   = '';
		}
		// Reset rating box for a fresh state each time it appears.
		var ratingBox = document.getElementById('sc-rating-box');
		var ratingFb  = document.getElementById('sc-rating-feedback');
		if (ratingBox) {
			ratingBox.classList.remove('sc-rated');
			ratingBox.querySelectorAll('.sc-star').forEach(function (s) {
				s.classList.remove('sc-star-selected', 'sc-star-hover');
			});
		}
		if (ratingFb) { ratingFb.style.display = 'none'; ratingFb.textContent = ''; }

		showScreen('sc-screen-ended');
	}

	function onChatEndedByAgent(message) {
		var savedCustomerId = state.customerId;
		var savedChatId     = state.chatId;
		clearSession();
		state.customerId = savedCustomerId;
		state.chatId     = savedChatId;
		state.status     = 'closed';
		showEndedScreen(message);
	}

	function endChatByCustomer() {
		ajax('smartchat_end_chat_customer', {
			customer_id: state.customerId || 0,
			chat_id:     state.chatId     || 0,
		}, function () {
			var savedCustomerId = state.customerId;
			var savedChatId     = state.chatId;
			clearSession();
			state.customerId = savedCustomerId;
			state.chatId     = savedChatId;
			state.status     = 'closed';
			showEndedScreen();
		});
	}

	/* =========================================================================
	 * Send transcript
	 * ====================================================================== */
	function sendTranscript() {
		if (!state.customerId || !state.chatId) {
			if (transcriptFb) {
				transcriptFb.className    = 'sc-feedback error';
				transcriptFb.textContent  = SmartChat.i18n.transcriptError;
				transcriptFb.style.display = 'block';
			}
			return;
		}
		if (transcriptBtn) transcriptBtn.disabled = true;
		ajax('smartchat_send_transcript', {
			customer_id: state.customerId,
			chat_id:     state.chatId,
		}, function (err, res) {
			if (transcriptBtn) transcriptBtn.disabled = false;
			if (transcriptFb) {
				transcriptFb.style.display = 'block';
				if (!err && res && res.success) {
					transcriptFb.className   = 'sc-feedback success';
					transcriptFb.textContent = SmartChat.i18n.transcriptSent;
				} else {
					transcriptFb.className   = 'sc-feedback error';
					transcriptFb.textContent = (res && res.data && res.data.message)
						|| SmartChat.i18n.transcriptError;
				}
			}
		});
	}

	/* =========================================================================
	 * Start new chat
	 * ====================================================================== */
	function startNewChat() {
		clearSession();
		msgContainer.innerHTML = '';
		state.lastMsgId = 0;
		var initMsg = document.getElementById('sc-init-message');
		if (initMsg) initMsg.value = '';
		checkAgentsAndShow();
	}

	/* =========================================================================
	 * Inactivity timer
	 * ====================================================================== */
	function resetInactiveTimer() {
		clearInactiveTimer();
		state.lastActivity = Date.now();
		if ('chatting' === state.status) {
			state.inactiveTimer = setTimeout(endChatByCustomer, INACTIVE_MS);
		}
	}

	function clearInactiveTimer() {
		if (state.inactiveTimer) {
			clearTimeout(state.inactiveTimer);
			state.inactiveTimer = null;
		}
	}

	/* =========================================================================
	 * Cancel queue
	 * ====================================================================== */
	function cancelQueue() {
		if (!state.customerId) return;
		if (!confirm(SmartChat.i18n.cancelQueue)) return;

		ajax('smartchat_cancel_queue', { customer_id: state.customerId },
			function () {
				clearSession();
				// Go back to the form / offline screen.
				updateQueuePosition(null);
				checkAgentsAndShow();
			}
		);
	}

	/* =========================================================================
	 * Offline email
	 * ====================================================================== */
	function sendOfflineEmail() {
		var name    = document.getElementById('sc-off-name').value.trim();
		var email   = document.getElementById('sc-off-email').value.trim();
		var subject = document.getElementById('sc-off-subject').value.trim();
		var message = document.getElementById('sc-off-message').value.trim();
		var fb      = document.getElementById('sc-off-feedback');

		if (!name || !email || !message) {
			fb.className     = 'sc-feedback error';
			fb.textContent   = SmartChat.i18n.requiredFields;
			fb.style.display = 'block';
			return;
		}
		offSubmitBtn.disabled = true;
		ajax('smartchat_send_offline_email',
			{ name: name, email: email, subject: subject, message: message },
			function (err, res) {
				offSubmitBtn.disabled = false;
				fb.style.display      = 'block';
				if (!err && res && res.success) {
					fb.className   = 'sc-feedback success';
					fb.textContent = SmartChat.i18n.emailSent;
					document.getElementById('sc-off-name').value    = '';
					document.getElementById('sc-off-email').value   = '';
					document.getElementById('sc-off-subject').value = '';
					document.getElementById('sc-off-message').value = '';
				} else {
					fb.className   = 'sc-feedback error';
					fb.textContent = (res && res.data && res.data.message) || 'Error. Please try again.';
				}
			}
		);
	}

	/* =========================================================================
	 * Textarea auto-resize
	 * ====================================================================== */
	function autoResizeTextarea(el) {
		el.style.height = 'auto';
		el.style.height = Math.min(el.scrollHeight, 100) + 'px';
	}

	/* =========================================================================
	 * Typing indicator
	 * ====================================================================== */
	function updateTypingState() {
		// Called on every input event — sets isTyping true if field has text.
		state.isTyping = !!msgInput.value.trim();
	}

	function setPeerTyping( isTyping ) {
		// Clear any previous auto-hide timer.
		if (state.peerTypingTimer) {
			clearTimeout(state.peerTypingTimer);
			state.peerTypingTimer = null;
		}
		if (isTyping) {
			if (typingLabel) {
				typingLabel.textContent = (state.agentName || SmartChat.i18n.agent)
					+ ' ' + SmartChat.i18n.isTyping;
			}
			if (typingIndicator) typingIndicator.style.opacity = 1;
			// Auto-hide after 5 s — handles the case where the other side
			// clears the field between polls without sending a message.
			state.peerTypingTimer = setTimeout(function () {
				if (typingIndicator) typingIndicator.style.opacity = 0;
			}, 5000);
		} else {
			if (typingIndicator) typingIndicator.style.opacity = 0;
		}
	}

	/* =========================================================================
	 * Event listeners
	 * ====================================================================== */
	bubble.addEventListener('click', openWidget);
	minimizeBtn.addEventListener('click', closeWidget);
	submitBtn.addEventListener('click', startChat);
	sendBtn.addEventListener('click', sendMessage);

	msgInput.addEventListener('keydown', function (e) {
		if (e.key === 'Enter' && !e.shiftKey) {
			e.preventDefault();
			sendMessage();
		}
	});
	msgInput.addEventListener('input', function () {
		autoResizeTextarea(this);
		updateTypingState();
	});

	if (endBtn) endBtn.addEventListener('click', function () {
		if (confirm(SmartChat.i18n.endChat + '?')) {
			endChatByCustomer();
		}
	});

	if (cancelBtn)     cancelBtn.addEventListener('click', cancelQueue);
	if (transcriptBtn) transcriptBtn.addEventListener('click', sendTranscript);
	if (newChatBtn)    newChatBtn.addEventListener('click', startNewChat);
	if (offSubmitBtn)  offSubmitBtn.addEventListener('click', sendOfflineEmail);

	// Wire up star rating interactivity.
	initRating();

	/* =========================================================================
	 * Init — auto-open if a chat was in progress when the page loaded
	 * ====================================================================== */
	loadSession();

	if (state.customerId && (state.status === 'chatting' || state.status === 'waiting')) {
		openWidget();
	}

})();
