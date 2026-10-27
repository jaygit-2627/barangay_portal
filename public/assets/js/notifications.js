/**
 * Notification bell: keeps every badge up to date, fills the resident dropdown,
 * and pops a toast when something new arrives while the page is open.
 * Config comes from window.NOTIF (set in includes/footer.php).
 */
(function () {
  if (!window.NOTIF) return;

  var cfg = window.NOTIF;
  var lastSeenId = cfg.latestId || 0;
  var badges = document.querySelectorAll('[data-notif-badge]');
  var lists = document.querySelectorAll('[data-notif-list]');
  var timer = null;

  function setBadges(count) {
    var text = count > 99 ? '99+' : String(count);
    badges.forEach(function (b) {
      b.textContent = text;
      if (count > 0) b.removeAttribute('hidden'); else b.setAttribute('hidden', '');
    });
  }

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  function renderList(items) {
    lists.forEach(function (list) {
      list.innerHTML = '';
      if (!items.length) {
        list.appendChild(el('div', 'notif-empty', 'No notifications yet.'));
        return;
      }
      items.forEach(function (n) {
        var a = el('a', 'notif-row' + (n.read ? '' : ' unread'));
        a.href = n.url;
        var icon = el('span', 'notif-icon ' + n.color);
        icon.appendChild(el('i', 'bi ' + n.icon));
        var body = el('span', 'notif-body');
        body.appendChild(el('span', 'notif-title', n.title));
        body.appendChild(el('span', 'notif-msg', n.message));
        body.appendChild(el('span', 'notif-time', n.ago));
        a.appendChild(icon);
        a.appendChild(body);
        if (!n.read) a.appendChild(el('span', 'notif-dot'));
        list.appendChild(a);
      });
    });
  }

  function toast(n) {
    if (!window.bootstrap) return;
    var wrap = document.getElementById('notifToasts');
    if (!wrap) {
      wrap = el('div', 'toast-container position-fixed bottom-0 end-0 p-3');
      wrap.id = 'notifToasts';
      wrap.style.zIndex = 2000;
      document.body.appendChild(wrap);
    }
    var t = el('div', 'toast notif-toast');
    t.setAttribute('role', 'alert');
    t.setAttribute('aria-live', 'assertive');
    var head = el('div', 'toast-header');
    var ic = el('span', 'notif-icon notif-icon-sm ' + n.color);
    ic.appendChild(el('i', 'bi ' + n.icon));
    head.appendChild(ic);
    head.appendChild(el('strong', 'me-auto', n.title));
    head.appendChild(el('small', 'text-muted', n.ago));
    var close = el('button', 'btn-close');
    close.type = 'button';
    close.setAttribute('data-bs-dismiss', 'toast');
    close.setAttribute('aria-label', 'Close');
    head.appendChild(close);
    var body = el('div', 'toast-body');
    var link = el('a', 'notif-toast-link', n.message);
    link.href = n.url;
    body.appendChild(link);
    t.appendChild(head);
    t.appendChild(body);
    wrap.appendChild(t);
    t.addEventListener('hidden.bs.toast', function () { t.remove(); });
    new bootstrap.Toast(t, { delay: 9000 }).show();
  }

  function refresh() {
    return fetch(cfg.feed, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !data.items) return;
        setBadges(data.unread);
        renderList(data.items);

        // Toast anything newer than what this page has already shown (max 3 at once).
        var fresh = data.items.filter(function (n) { return n.id > lastSeenId && !n.read; }).reverse().slice(-3);
        fresh.forEach(toast);
        data.items.forEach(function (n) { if (n.id > lastSeenId) lastSeenId = n.id; });
      })
      .catch(function () { /* offline / server hiccup: try again next tick */ });
  }

  function start() {
    if (timer) return;
    timer = setInterval(refresh, cfg.interval || 30000);
  }
  function stop() {
    clearInterval(timer);
    timer = null;
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { stop(); } else { refresh(); start(); }
  });

  // Every bell on the page: show fresh content whenever it opens.
  document.querySelectorAll('[data-notif-toggle]').forEach(function (t) {
    t.addEventListener('show.bs.dropdown', refresh);
  });

  // "Mark all as read"
  document.querySelectorAll('[data-notif-markall]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var body = new URLSearchParams();
      body.set('action', 'mark_all');
      body.set('csrf_token', cfg.csrf || '');
      fetch(cfg.feed, { method: 'POST', credentials: 'same-origin', body: body })
        .then(function () { return refresh(); });
    });
  });

  refresh();
  start();
})();
