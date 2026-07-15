/**
 * Smart Chat - Agent Admin JS
 * POPUP WINDOW SCRIPT
 *
 * Loaded via <script src> inside the chat popup's own document (see
 * smartchat-agent-backend.js -> openChatPopup). Runs entirely inside the
 * popup window's own script realm: builds its own DOM, polls for new
 * messages, sends messages, and ends the chat — all independent of the
 * opener page. If the agent navigates the wp-admin opener to a different
 * page (destroying its script context), this window is completely
 * unaffected because nothing here is a closure over anything in that page.
 *
 * Expects window.SmartChatPopup to already be defined by an inline
 * <script> tag written just before this file is loaded:
 *   {
 *     ajaxUrl, pollUrl, nonce, pollToken, agentId, chatId,
 *     customer: { name, email }, i18n: {...}
 *   }
 *
 * @package SmartChat
 */

(function () {
	'use strict';

	if (!window.SmartChatPopup) return;

	var CFG = window.SmartChatPopup;

	var state = {
		lastMsgId:       0,
		isTyping:        false,
		peerTypingTimer: null,
		pollTimer:       null,
		ended:           false,
	};

	var POLL_CHATTING = 3000;

	/* =========================================================================
	 * Transport helpers (independent copies — this window makes its own
	 * requests directly, it does not call back into the opener).
	 * ====================================================================== */
	function ajax(action, data, callback) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce',  CFG.nonce);
		for (var k in data) {
			if (Object.prototype.hasOwnProperty.call(data, k)) {
				fd.append(k, data[k]);
			}
		}
		post(CFG.ajaxUrl, fd, callback);
	}

	function pollAjax(action, data, callback) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce',  CFG.pollToken || CFG.nonce);
		for (var k in data) {
			if (Object.prototype.hasOwnProperty.call(data, k)) {
				fd.append(k, data[k]);
			}
		}
		post(CFG.pollToken ? CFG.pollUrl : CFG.ajaxUrl, fd, callback);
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
	 * Build the popup's own DOM
	 * ====================================================================== */
	var els = {};

	function buildUI() {
		document.title = CFG.i18n.chatWith + ' ' + CFG.customer.name;

		var style = document.createElement('style');
		style.textContent = popupStyles();
		document.head.appendChild(style);

		var root = document.createElement('div');
		root.className = 'sc-chat-popup';
		root.innerHTML =
			'<div class="sc-popup-header"></div>' +
			'<div id="sc-popup-msgs" class="sc-popup-messages"></div>' +
			'<div id="sc-popup-typing" style="opacity:0">' +
			'<span class="sc-typing-dots"><span></span><span></span><span></span></span>' +
			'<span id="sc-typing-label" class="sc-typing-label"></span>' +
			'</div>' +
			'<div class="sc-popup-input-area">' +
			'<textarea id="sc-popup-input" rows="2"></textarea>' +
			'<button id="sc-popup-send"></button>' +
			'</div>' +
			'<div style="padding:8px 10px;border-top:1px solid #e5e7eb;">' +
			'<button id="sc-popup-end" style="background:#ef4444;color:#fff;border:none;padding:6px 14px;border-radius:6px;cursor:pointer;"></button>' +
			'</div>';
		document.body.appendChild(root);

		// Text content set via textContent/property assignment (not innerHTML)
		// wherever it includes agent/customer-supplied or localized strings.
		root.querySelector('.sc-popup-header').textContent =
			CFG.i18n.chatWith + ' ' + CFG.customer.name + ' <' + CFG.customer.email + '>';
		document.getElementById('sc-typing-label').textContent =
			CFG.customer.name + ' ' + CFG.i18n.isTyping;
		document.getElementById('sc-popup-input').placeholder = CFG.i18n.typeMessage;
		document.getElementById('sc-popup-send').textContent  = CFG.i18n.sendMessage;
		document.getElementById('sc-popup-end').textContent   = CFG.i18n.endChat;

		els.root    = root;
		els.msgs    = document.getElementById('sc-popup-msgs');
		els.typing  = document.getElementById('sc-popup-typing');
		els.input   = document.getElementById('sc-popup-input');
		els.sendBtn = document.getElementById('sc-popup-send');
		els.endBtn  = document.getElementById('sc-popup-end');

		els.sendBtn.addEventListener('click', function () { sendMessage(); });
		els.input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); }
		});
		els.input.addEventListener('input', function () {
			state.isTyping = !!this.value.trim();
		});
		els.endBtn.addEventListener('click', function () {
			if (window.confirm(CFG.i18n.confirmEnd)) { endChat(); }
		});
	}

	/* =========================================================================
	 * Messages
	 * ====================================================================== */
	function appendMessage(msg) {
		if (!els.msgs) return;

		var div = document.createElement('div');
		div.className = 'sc-msg ' + ('agent' === msg.sender ? 'sc-msg-agent' : 'sc-msg-client');

		var body = document.createElement('div');
		body.className = 'sc-msg-body';
		body.textContent = msg.message;

		var meta = document.createElement('div');
		meta.className = 'sc-msg-meta';
		meta.textContent =
			(msg.sender === 'agent' ? CFG.i18n.you : CFG.i18n.customer) +
			' \u2022 ' + formatTime(msg.created_at);

		div.appendChild(body);
		div.appendChild(meta);
		els.msgs.appendChild(div);
		els.msgs.scrollTop = els.msgs.scrollHeight;
	}

	function sendMessage() {
		var text = els.input.value.trim();
		if (!text) return;
		els.input.value = '';
		state.isTyping = false;

		appendMessage({ sender: 'agent', message: text, created_at: nowStr() });

		ajax('smartchat_agent_send_message', { chat_id: CFG.chatId, message: text },
			function (err, res) {
				if (!err && res && res.success && res.data.msg_id) {
					state.lastMsgId = Math.max(state.lastMsgId, res.data.msg_id);
				}
			}
		);
	}

	/* =========================================================================
	 * End chat  (mutation - admin-ajax.php)
	 * ====================================================================== */
	function endChat() {
		ajax('smartchat_agent_end_chat', { chat_id: CFG.chatId }, function () {
			showEnded(CFG.i18n.chatEnded, '#6b7280');
			notifyOpenerAndClose();
		});
	}

	function showEnded(message, color) {
		state.ended = true;
		stopPolling();
		if (els.root) {
			els.root.innerHTML =
				'<div style="padding:40px;text-align:center;color:' + color + ';">' +
				message + '</div>';
		}
	}

	function notifyOpenerAndClose() {
		// Cross-window sync: any other same-origin window/tab (including a
		// freshly reloaded opener) picks this up via the 'storage' event.
		try {
			localStorage.setItem('smartchat_chat_event', JSON.stringify({
				type:   'ended',
				chatId: CFG.chatId,
				ts:     Date.now(),
			}));
		} catch (e) { /* localStorage unavailable — non-fatal */ }

		setTimeout(function () {
			if (!window.closed) window.close();
		}, 2000);
	}

	/* =========================================================================
	 * Polling for new messages / status / peer typing
	 * ====================================================================== */
	function startPolling() {
		stopPolling();
		schedulePoll();
	}

	function stopPolling() {
		if (state.pollTimer) {
			clearTimeout(state.pollTimer);
			state.pollTimer = null;
		}
	}

	function schedulePoll() {
		if (state.ended) return;
		state.pollTimer = setTimeout(doPoll, POLL_CHATTING);
	}

	function doPoll() {
		pollAjax('sc_agent_poll', {
			agent_id:    CFG.agentId,
			chat_id:     CFG.chatId,
			last_msg_id: state.lastMsgId,
			is_typing:   state.isTyping ? 1 : 0,
		}, function (err, res) {
			if (state.ended) return;

			if (!err && res && res.success) {
				var data = res.data;

				if (data.peer_typing !== undefined) {
					setPeerTyping(data.peer_typing);
				}

				if ('closed' === data.status || 'abandoned' === data.status) {
					var endMsg = ('abandoned' === data.status)
						? (data.message || CFG.i18n.abandoned)
						: CFG.i18n.chatEnded;
					var color = ('abandoned' === data.status) ? '#b45309' : '#6b7280';
					showEnded(endMsg, color);
					notifyOpenerAndClose();
					return;
				} else if (data.messages && data.messages.length > 0) {
					setPeerTyping(false);
					data.messages.forEach(function (m) {
						appendMessage(m);
						state.lastMsgId = Math.max(state.lastMsgId, m.id);
					});
				}
			}
			schedulePoll();
		});
	}

	function setPeerTyping(isTyping) {
		if (!els.typing) return;

		if (state.peerTypingTimer) {
			clearTimeout(state.peerTypingTimer);
			state.peerTypingTimer = null;
		}
		if (isTyping) {
			els.typing.style.opacity = 1;
			state.peerTypingTimer = setTimeout(function () {
				els.typing.style.opacity = 0;
			}, 5000);
		} else {
			els.typing.style.opacity = 0;
		}
	}

	/* =========================================================================
	 * End chat when the popup itself is closed (X, Alt+F4, etc.) instead of
	 * via the "End Chat" button. `pagehide` (not `unload`, which is
	 * deprecated and bfcache-unfriendly) fires reliably on window teardown;
	 * `sendBeacon` is used instead of the normal async XHR because the
	 * browser can and does abort in-flight XHRs once teardown starts, while
	 * sendBeacon is guaranteed to be queued. Skipped if the chat already
	 * ended via the button or server-detected close/abandon, to avoid a
	 * redundant call. Deliberately not using `visibilitychange` — it also
	 * fires when the agent merely alt-tabs away, which would wrongly end a
	 * live chat.
	 * ====================================================================== */
	window.addEventListener('pagehide', function () {
		if (state.ended || !navigator.sendBeacon) return;

		var fd = new FormData();
		fd.append('action',  'smartchat_agent_end_chat');
		fd.append('nonce',   CFG.nonce);
		fd.append('chat_id', CFG.chatId);
		navigator.sendBeacon(CFG.ajaxUrl, fd);
	});

	/* =========================================================================
	 * Utilities
	 * ====================================================================== */
	function nowStr() {
		return new Date().toISOString().replace('T', ' ').substring(0, 19);
	}

	function formatTime(dtStr) {
		try {
			return new Date(dtStr.replace(' ', 'T') + 'Z')
				.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
		} catch (e) { return dtStr; }
	}

	function popupStyles() {
		return (
			'*{box-sizing:border-box;margin:0;padding:0}' +
			'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:14px;height:100vh;overflow:hidden}' +
			'.sc-chat-popup{display:flex;flex-direction:column;height:100vh}' +
			'.sc-popup-header{background:#2563eb;color:#fff;padding:12px 16px;font-weight:600;font-size:14px}' +
			'.sc-popup-messages{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:10px}' +
			'.sc-msg{display:flex;flex-direction:column;max-width:78%}' +
			'.sc-msg-agent{align-self:flex-end;align-items:flex-end}' +
			'.sc-msg-client{align-self:flex-start;align-items:flex-start}' +
			'.sc-msg-body{padding:9px 13px;border-radius:12px;font-size:13px;line-height:1.5;white-space:pre-wrap;word-break:break-word}' +
			'.sc-msg-agent .sc-msg-body{background:#2563eb;color:#fff;border-bottom-right-radius:3px}' +
			'.sc-msg-client .sc-msg-body{background:#f3f4f6;color:#111;border-bottom-left-radius:3px}' +
			'.sc-msg-meta{font-size:11px;color:#9ca3af;padding:2px 4px}' +
			'.sc-popup-input-area{display:flex;gap:8px;padding:10px;border-top:1px solid #e5e7eb}' +
			'.sc-popup-input-area textarea{flex:1;resize:none;border:1px solid #d1d5db;border-radius:6px;padding:8px 10px;font-family:inherit;font-size:13px}' +
			'.sc-popup-input-area button{background:#2563eb;color:#fff;border:none;border-radius:6px;padding:8px 16px;cursor:pointer;font-weight:600}' +
			'#sc-popup-typing{display:flex;align-items:center;gap:6px;padding:4px 10px 2px;min-height:22px}' +
			'.sc-typing-label{font-size:11px;color:#9ca3af;font-style:italic}' +
			'.sc-typing-dots{display:inline-flex;align-items:center;gap:3px}' +
			'.sc-typing-dots span{width:5px;height:5px;border-radius:50%;background:#9ca3af;animation:dot-b 1.2s ease-in-out infinite}' +
			'.sc-typing-dots span:nth-child(2){animation-delay:.2s}' +
			'.sc-typing-dots span:nth-child(3){animation-delay:.4s}' +
			'@keyframes dot-b{0%,80%,100%{transform:translateY(0);opacity:.4}40%{transform:translateY(-4px);opacity:1}}'
		);
	}

	/* =========================================================================
	 * Init
	 * ====================================================================== */
	function init() {
		buildUI();
		startPolling();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

})();
