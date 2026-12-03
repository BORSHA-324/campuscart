/*
 * Messages page: loads, sends and refreshes chat messages with fetch().
 *
 * Security: message text is always inserted with textContent, never as HTML,
 * so a message like "<img onerror=...>" is shown as plain text.
 * The conversation list HTML comes from PHP, where every value is escaped.
 */
(function () {
  'use strict';

  const { api, toast } = window.CampusCart;
  const POLL_MS = 4000; // new messages in the open chat
  const LIST_POLL_MS = 15000; // conversation list and unread badges

  const list = document.getElementById('conversationList');
  const box = document.getElementById('chatMessages');
  const form = document.getElementById('chatForm');
  const input = document.getElementById('chatInput');

  /* ---------- Navbar unread badge ---------- */
  function setUnread(count) {
    document.querySelectorAll('[data-unread-badge]').forEach((badge) => {
      badge.hidden = count < 1;
      badge.textContent = count > 99 ? '99+' : String(count);
    });
  }

  /* ---------- Conversation list (refreshed so new chats appear) ---------- */
  let listBusy = false;
  async function refreshList() {
    if (!list || listBusy || document.hidden) return;
    listBusy = true;
    try {
      const active = list.dataset.active || '';
      const data = await api(`api/conversations.php?active=${encodeURIComponent(active)}`);
      list.innerHTML = data.html; // rendered and escaped by PHP
      setUnread(data.unread);
    } catch {
      // A missed refresh is harmless; the next one will try again.
    } finally {
      listBusy = false;
    }
  }
  if (list) setInterval(refreshList, LIST_POLL_MS);

  if (!box) return;

  /* ---------- Open chat ---------- */
  const conversationId = Number(box.dataset.conversationId);
  const shownIds = new Set();
  let lastId = 0;
  let lastDay = null;
  let loading = false;
  let stopped = false;

  function nearBottom() {
    return box.scrollHeight - box.scrollTop - box.clientHeight < 120;
  }
  function scrollToBottom() {
    box.scrollTop = box.scrollHeight;
  }

  function emptyNote() {
    const note = document.createElement('div');
    note.className = 'chat-empty text-muted small';
    note.id = 'chatEmpty';
    note.textContent = 'No messages yet. Say hello and ask anything about the item.';
    return note;
  }

  function renderMessage(msg) {
    if (shownIds.has(msg.id)) return;
    shownIds.add(msg.id);
    lastId = Math.max(lastId, msg.id);
    document.getElementById('chatEmpty')?.remove();

    if (msg.day !== lastDay) {
      lastDay = msg.day;
      const sep = document.createElement('div');
      sep.className = 'chat-day';
      const label = document.createElement('span');
      label.textContent = msg.day;
      sep.append(label);
      box.append(sep);
    }

    const row = document.createElement('div');
    row.className = `chat-msg${msg.mine ? ' is-mine' : ''}`;
    row.dataset.messageId = String(msg.id);
    row.dataset.testid = 'chat-message';

    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble';
    bubble.textContent = msg.body; // plain text only

    const meta = document.createElement('div');
    meta.className = 'chat-meta';
    const who = document.createElement('span');
    who.className = 'chat-sender';
    who.textContent = msg.sender;
    const time = document.createElement('time');
    time.dateTime = msg.datetime;
    time.title = `${msg.day}, ${msg.time}`;
    time.textContent = msg.time;
    meta.append(who, document.createTextNode(' · '), time);

    row.append(bubble, meta);
    box.append(row);
  }

  function pauseReplies() {
    if (!form) return;
    const notice = document.createElement('div');
    notice.className = 'notice notice-warning m-3';
    notice.setAttribute('role', 'status');
    notice.textContent =
      'This listing is under review by an administrator, so messages are paused.';
    form.replaceWith(notice);
    document.querySelector('.chat-hint')?.remove();
  }

  async function load() {
    if (loading || stopped) return;
    loading = true;
    const first = lastId === 0 && shownIds.size === 0;
    try {
      const data = await api(
        `api/messages.php?conversation_id=${conversationId}${lastId ? `&after=${lastId}` : ''}`,
      );
      const stick = first || nearBottom();
      document.getElementById('chatLoading')?.remove();
      data.messages.forEach(renderMessage);
      // Polls repeat while the chat is still empty: show the note only once.
      if (first && data.messages.length === 0 && !document.getElementById('chatEmpty')) {
        box.append(emptyNote());
      }
      if (stick) scrollToBottom();
      setUnread(data.unread);
      if (!data.can_reply) pauseReplies();
    } catch (err) {
      if (err.status === 404 || err.status === 401) {
        stopped = true; // conversation removed (listing deleted) or logged out
        toast(
          err.status === 401 ? err.message : 'This conversation is no longer available.',
          'error',
        );
      }
    } finally {
      loading = false;
    }
  }

  load();
  setInterval(() => {
    if (!document.hidden) load();
  }, POLL_MS);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      load();
      refreshList();
    }
  });

  /* ---------- Sending ---------- */
  if (!form) return;
  const sendButton = form.querySelector('[type="submit"]');

  function autoResize() {
    input.style.height = 'auto';
    input.style.height = `${Math.min(input.scrollHeight, 160)}px`;
  }
  input.addEventListener('input', autoResize);

  input.addEventListener('keydown', (event) => {
    // Enter sends, Shift+Enter adds a new line (not while typing with an IME).
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault();
      form.requestSubmit();
    }
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const body = input.value.trim();
    if (body === '' || sendButton.disabled) {
      input.focus();
      return;
    }
    sendButton.disabled = true;
    try {
      const data = await api('api/messages.php', {
        method: 'POST',
        data: { conversation_id: conversationId, body },
      });
      renderMessage(data.message);
      scrollToBottom();
      input.value = '';
      autoResize();
      refreshList();
    } catch (err) {
      toast(err.message, 'error'); // the text stays in the box so nothing is lost
      if (err.status === 422 && err.data?.errors?.body?.includes('paused')) pauseReplies();
    } finally {
      sendButton.disabled = false;
      input.focus();
    }
  });

  // Don't pop up the on-screen keyboard on phones as soon as the chat opens.
  if (window.matchMedia('(min-width: 768px)').matches) input.focus();
})();
