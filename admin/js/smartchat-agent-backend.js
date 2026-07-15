/**
 * Smart Chat - Agent Admin JS (Vanilla JS)
 * BACKEND / OPENER PAGE
 *
 * Runs on normal wp-admin pages. Responsible for: admin bar + dashboard UI,
 * online/offline toggle, starting a chat, and a lightweight idle heartbeat
 * (queue count). It deliberately knows NOTHING about chat message polling,
 * sending, or rendering — that all lives in smartchat-agent-popup.js and
 * runs inside the popup window's own script realm.
 *
 * Why the split: wp-admin is not a SPA. Every admin page navigation destroys
 * and recreates this script's entire closure (state, timers, functions).
 * The popup window itself survives navigation, but under the old
 * single-file design its buttons/polling were closures over THIS script,
 * so they died the moment the agent clicked to another admin page. Moving
 * all popup behavior into a self-contained script loaded via <script src>
 * inside the popup document means the popup keeps working regardless of
 * what happens here.
 *
 * Routing strategy:
 *   admin-ajax.php HMAC actions — high-frequency polls (every 3-5 s).
 *     Token is issued server-side and embedded in cfg.pollToken.
 *   admin-ajax.php WP nonce actions — all mutating actions (toggle, start).
 *
 * @package SmartChat
 */

(function () {
	'use strict';

	if (!window.SmartChatAgent) return;

	var cfg = window.SmartChatAgent;

	// NOTE: requires one new localized field from PHP: cfg.popupScriptUrl
	// — the public URL of smartchat-agent-popup.js, e.g.
	//   wp_localize_script($handle, 'SmartChatAgent', array(
	//       ... existing fields ...
	//       'popupScriptUrl' => plugins_url('assets/js/smartchat-agent-popup.js', SMARTCHAT_PLUGIN_FILE) . '?ver=' . SMARTCHAT_VERSION,
	//   ));
	// This file does not need to be wp_enqueue_script()'d on admin pages —
	// it's only ever loaded by URL inside the dynamically created popup doc.

	var state = {
		// parseInt: wp_localize_script encodes PHP ints as strings ("1" not 1).
		isOnline:    parseInt( cfg.isOnline,    10 ) === 1,
		isChatting:  parseInt( cfg.isChatting,  10 ) === 1,
		currentChat: parseInt( cfg.currentChat, 10 ) || 0,
		pollToken:   cfg.pollToken || null,
		queueCount:  parseInt( cfg.queueCount,  10 ) || 0,
		pollTimer:   null,
		chatWin:     null, // only used to focus() a popup we just opened this page-view
	};

	var POLL_IDLE = 5000;

	/* =========================================================================
	 * Transport helpers
	 * ====================================================================== */
	function ajax(action, data, callback) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce',  cfg.nonce);
		for (var k in data) {
			if (Object.prototype.hasOwnProperty.call(data, k)) {
				fd.append(k, data[k]);
			}
		}
		post(cfg.ajaxUrl, fd, callback);
	}

	function pollAjax(action, data, callback) {
		if (!state.pollToken) {
			var wpAction = (action === 'sc_agent_poll')
				? 'smartchat_agent_poll'
				: 'smartchat_agent_heartbeat';
			ajax(wpAction, data, callback);
			return;
		}
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce',  state.pollToken);
		for (var k in data) {
			if (Object.prototype.hasOwnProperty.call(data, k)) {
				fd.append(k, data[k]);
			}
		}
		post(cfg.pollUrl, fd, callback);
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
	 * Admin bar node refs
	 * ====================================================================== */
	function getToggleBtn() { return document.getElementById('wp-admin-bar-smartchat-toggle'); }
	function getStartBtn()  { return document.getElementById('wp-admin-bar-smartchat-start'); }
	function getStatusDot() { return document.getElementById('smartchat-bar-status'); }
	function getStartSpan() { return document.getElementById('smartchat-bar-start'); }

	/* =========================================================================
	 * Admin bar UI
	 * ====================================================================== */
	function updateAdminBar() {
		updateUI();
	}

	/**
	 * Sync all UI elements — admin bar nodes AND dashboard page buttons — to state.
	 */
	function updateUI() {
		var canStart = state.isOnline && !state.isChatting && state.queueCount > 0;

		// ── Admin bar ─────────────────────────────────────────────────────────
		var dot  = getStatusDot();
		var span = getStartSpan();
		var tBtn = getToggleBtn();

		if (dot) {
			dot.className = 'smartchat-bar-dot ' + (state.isOnline ? 'online' : 'offline');
		}
		if (tBtn) {
			var link = tBtn.querySelector('.ab-item');
			if (link) {
				link.innerHTML = (dot ? dot.outerHTML : '') + ' ' +
					(state.isOnline ? cfg.i18n.online : cfg.i18n.offline) + ': Chat';
			}
		}
		if (span) {
			span.className   = canStart ? 'smartchat-btn-start' : 'smartchat-btn-start disabled';
			span.textContent = cfg.i18n.startChat + ' (' + state.queueCount + ')';
		}

		// ── Dashboard page buttons (#sc-toggle-btn / #sc-start-btn) ──────────
		var dashToggle = document.getElementById('sc-toggle-btn');
		var dashStart  = document.getElementById('sc-start-btn');
		var dashBadge  = document.getElementById('sc-status-label') ||
		                 document.querySelector('.sc-status-label');

		if (dashToggle) {
			dashToggle.textContent = state.isOnline ? cfg.i18n.offline : cfg.i18n.online;
			dashToggle.className   = dashToggle.className
				.replace(/sc-btn-online|sc-btn-offline/g, '')
				.trim() + ' ' + (state.isOnline ? 'sc-btn-online' : 'sc-btn-offline');
		}
		if (dashStart) {
			dashStart.disabled = !canStart;
		}
		if (dashBadge) {
			var badgeClass, badgeText;
			if (state.isChatting) {
				badgeClass = 'sc-badge-chatting';
				badgeText  = cfg.i18n.inChat || 'In Chat';
			} else if (state.isOnline) {
				badgeClass = 'sc-badge-online';
				badgeText  = cfg.i18n.available || cfg.i18n.online;
			} else {
				badgeClass = 'sc-badge-offline';
				badgeText  = cfg.i18n.offline;
			}
			dashBadge.innerHTML = '<span class="sc-badge ' + badgeClass + '">' + badgeText + '</span>';
		}
	}

	/* =========================================================================
	 * Toggle online / offline  (mutation - admin-ajax.php)
	 * ====================================================================== */
	function toggleOnline() {
		var newVal = state.isOnline ? 0 : 1;
		ajax('smartchat_agent_toggle_online', { is_online: newVal }, function (err, res) {
			if (!err && res && res.success) {
				state.isOnline   = parseInt( res.data.is_online,   10 ) === 1;
				state.queueCount = parseInt( res.data.queue_count, 10 ) || 0;
				updateAdminBar();
			}
		});
	}

	/* =========================================================================
	 * Start chat  (mutation - admin-ajax.php)
	 * ====================================================================== */
	function startChat() {
		if (!state.isOnline || state.isChatting || state.queueCount < 1) return;

		ajax('smartchat_agent_start_chat', {}, function (err, res) {
			if (err || !res || !res.success) {
				alert(res && res.data ? res.data.message : 'Error starting chat.');
				return;
			}
			var data = res.data;
			state.currentChat = data.chat_id;
			state.isChatting  = true;
			openChatPopup(data);
			updateAdminBar();
		});
	}

	/* =========================================================================
	 * Chat popup window
	 *
	 * This is intentionally tiny. It opens the window and injects a bootstrap
	 * document containing only: a config object and a <script src> pointing
	 * at smartchat-agent-popup.js. That script builds its own UI and runs
	 * entirely inside the popup's own realm — it has no dependency on this
	 * page staying alive.
	 * ====================================================================== */
	function openChatPopup(data) {
		if (state.chatWin && !state.chatWin.closed) {
			state.chatWin.focus();
			return;
		}

		var w   = 420;
		var h   = 560;
		var top = Math.max(0, (screen.height - h) / 2);
		var lft = Math.max(0, (screen.width  - w) / 2);

		var win = window.open(
			'',
			'smartchat_popup_' + data.chat_id,
			'width=' + w + ',height=' + h + ',top=' + top + ',left=' + lft + ',resizable=yes,scrollbars=no'
		);

		if (!win) {
			alert(cfg.i18n.popupBlocked);
			return;
		}

		state.chatWin = win;

		var popupConfig = {
			ajaxUrl:  cfg.ajaxUrl,
			pollUrl:  cfg.pollUrl,
			nonce:    cfg.nonce,       // for mutating actions: send message, end chat
			pollToken: state.pollToken, // for high-frequency message polling
			agentId:  cfg.agentId,
			chatId:   data.chat_id,
			customer: data.customer,   // { name, email }
			i18n:     cfg.i18n,
		};

		var doc = win.document;
		doc.open();
		doc.write(
			'<!doctype html><html><head><meta charset="utf-8"><title>' +
			'\u2026</title></head><body>' +
			'<script>window.SmartChatPopup = ' + JSON.stringify(popupConfig) + ';<\/script>' +
			'<script src="' + cfg.popupScriptUrl + '"><\/script>' +
			'</body></html>'
		);
		doc.close();
	}

	/* =========================================================================
	 * Cross-window sync
	 *
	 * The popup writes to localStorage when a chat ends (agent clicked "End
	 * Chat", or the popup's own polling detected the chat was closed/
	 * abandoned server-side). localStorage writes fire a 'storage' event on
	 * every OTHER same-origin window/tab — including this one, even if it
	 * was reloaded after the popup opened. This lets the admin bar / badge
	 * reflect the end of a chat immediately, without depending on any
	 * in-memory reference between the two windows.
	 * ====================================================================== */
	window.addEventListener('storage', function (e) {
		if (e.key !== 'smartchat_chat_event' || !e.newValue) return;
		var payload;
		try { payload = JSON.parse(e.newValue); } catch (err) { return; }

		if (payload.type === 'ended' && payload.chatId === state.currentChat) {
			state.isChatting  = false;
			state.currentChat = 0;
			state.chatWin     = null;
			updateAdminBar();
		}
	});

	/* =========================================================================
	 * Idle heartbeat  (queue count only — message polling lives in the popup)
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
		state.pollTimer = setTimeout(doPoll, POLL_IDLE);
	}

	function doPoll() {
		pollAjax('sc_agent_poll', {
			agent_id:    cfg.agentId,
			chat_id:     0,
			last_msg_id: 0,
		}, function (err, res) {
			if (!err && res && res.success) {
				state.queueCount = parseInt( res.data.queue_count, 10 ) || 0;
				updateAdminBar();
			}
			schedulePoll();
		});
	}

	/* =========================================================================
	 * Init - bind admin bar and dashboard buttons
	 * ====================================================================== */
	document.addEventListener('DOMContentLoaded', function () {
		var toggle     = getToggleBtn();
		var start      = getStartBtn();
		var dashToggle = document.getElementById('sc-toggle-btn');
		var dashStart  = document.getElementById('sc-start-btn');

		if (toggle) {
			toggle.addEventListener('click', function (e) {
				e.preventDefault();
				toggleOnline();
			});
		}
		if (start) {
			start.addEventListener('click', function (e) {
				e.preventDefault();
				startChat();
			});
		}
		if (dashToggle) dashToggle.addEventListener('click', toggleOnline);
		if (dashStart)  dashStart.addEventListener('click', startChat);

		updateAdminBar();
		startPolling();
	});

})();
