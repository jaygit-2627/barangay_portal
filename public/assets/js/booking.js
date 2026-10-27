/* Facility booking: availability calendar + whole-hour slot picker.
   Reads window.BOOKING_DATA = { schedule: {facilityId: {date: [[startHr, endHr, status]]}}, first, last }. */
(function () {
  var DATA = window.BOOKING_DATA || { schedule: {}, first: 6, last: 22 };
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function parseYmd(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
  }
  function hourLabel(h) { return ((h % 12) || 12) + ' ' + (h >= 12 && h < 24 ? 'PM' : 'AM'); }

  function init(root) {
    var fixedId = root.getAttribute('data-facility-id');
    var selector = root.getAttribute('data-facility-select');
    var facilitySel = selector ? document.querySelector(selector) : null;
    var calEl = root.querySelector('.bk-cal');
    var infoEl = root.querySelector('.bk-info');
    var dateIn = root.querySelector('.bk-date');
    var startSel = root.querySelector('.bk-start');
    var endSel = root.querySelector('.bk-end');

    var today = new Date(); today.setHours(0, 0, 0, 0);
    var minMonth = new Date(today.getFullYear(), today.getMonth(), 1);
    var maxMonth = new Date(today.getFullYear(), today.getMonth() + 12, 1);
    var view = new Date(minMonth);
    var selected = '';

    dateIn.setAttribute('min', ymd(today));
    if (parseYmd(dateIn.value) && parseYmd(dateIn.value) >= today) {
      selected = dateIn.value;
      var sd = parseYmd(selected);
      view = new Date(sd.getFullYear(), sd.getMonth(), 1);
    }

    function facilityId() { return fixedId || (facilitySel ? facilitySel.value : ''); }
    function bookingsOn(date) {
      var f = facilityId();
      return (DATA.schedule[f] && DATA.schedule[f][date]) || [];
    }
    function takenHours(date) {
      var t = {};
      bookingsOn(date).forEach(function (b) { for (var h = b[0]; h < b[1]; h++) t[h] = true; });
      return t;
    }
    function dayState(date) {
      var t = takenHours(date), n = 0;
      for (var h = DATA.first; h < DATA.last; h++) if (t[h]) n++;
      if (!n) return '';
      return n >= DATA.last - DATA.first ? 'full' : 'partial';
    }

    function pick(date) {
      selected = date;
      dateIn.value = date;
      render();
    }

    function renderCal() {
      calEl.innerHTML = '';
      var head = document.createElement('div');
      head.className = 'bk-head';
      var prev = document.createElement('button');
      prev.type = 'button'; prev.className = 'bk-nav'; prev.setAttribute('aria-label', 'Previous month');
      prev.innerHTML = '<i class="bi bi-chevron-left"></i>';
      prev.disabled = view <= minMonth;
      prev.onclick = function () { view = new Date(view.getFullYear(), view.getMonth() - 1, 1); renderCal(); };
      var next = document.createElement('button');
      next.type = 'button'; next.className = 'bk-nav'; next.setAttribute('aria-label', 'Next month');
      next.innerHTML = '<i class="bi bi-chevron-right"></i>';
      next.disabled = view >= maxMonth;
      next.onclick = function () { view = new Date(view.getFullYear(), view.getMonth() + 1, 1); renderCal(); };
      var title = document.createElement('div');
      title.className = 'bk-title';
      title.textContent = MONTHS[view.getMonth()] + ' ' + view.getFullYear();
      head.appendChild(prev); head.appendChild(title); head.appendChild(next);
      calEl.appendChild(head);

      var grid = document.createElement('div');
      grid.className = 'bk-grid';
      DAYS.forEach(function (d) {
        var w = document.createElement('div');
        w.className = 'bk-dow'; w.textContent = d; grid.appendChild(w);
      });
      for (var i = 0; i < view.getDay(); i++) grid.appendChild(document.createElement('div'));
      var count = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
      for (var day = 1; day <= count; day++) {
        var d = new Date(view.getFullYear(), view.getMonth(), day);
        var key = ymd(d);
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'bk-day';
        b.textContent = day;
        var state = d < today ? '' : dayState(key);
        if (d < today) { b.disabled = true; b.classList.add('is-past'); }
        if (+d === +today) b.classList.add('is-today');
        if (state) b.classList.add('has-' + state);
        if (key === selected) b.classList.add('is-selected');
        var label = MONTHS[d.getMonth()] + ' ' + day + ', ' + d.getFullYear();
        if (state === 'full') label += ', fully booked';
        else if (state === 'partial') label += ', has bookings';
        b.setAttribute('aria-label', label);
        (function (k) { b.onclick = function () { pick(k); }; })(key);
        grid.appendChild(b);
      }
      calEl.appendChild(grid);
    }

    function renderInfo() {
      infoEl.innerHTML = '';
      var p = document.createElement('div');
      if (!facilityId()) {
        p.className = 'text-muted';
        p.textContent = 'Choose a facility to see which dates are already booked.';
      } else if (!selected) {
        p.className = 'text-muted';
        p.textContent = 'Tap a date to see its schedule.';
      } else {
        var d = parseYmd(selected);
        var strong = document.createElement('strong');
        strong.textContent = DAYS[d.getDay()] + ', ' + MONTHS[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear();
        p.appendChild(strong);
        var list = bookingsOn(selected);
        if (!list.length) {
          var ok = document.createElement('div');
          ok.className = 'text-success';
          ok.textContent = 'No bookings yet. All hours are open.';
          p.appendChild(ok);
        } else {
          list.forEach(function (b) {
            var row = document.createElement('div');
            row.className = 'bk-slot bk-slot-' + b[2];
            row.textContent = hourLabel(b[0]) + ' – ' + hourLabel(b[1]) + ' · ' + (b[2] === 'approved' ? 'Booked' : 'Pending approval');
            p.appendChild(row);
          });
        }
      }
      infoEl.appendChild(p);
    }

    // Grey out hours that are already taken on the chosen date.
    function updateHours() {
      var t = selected ? takenHours(selected) : {};
      var s = startSel.value ? parseInt(startSel.value, 10) : null;
      Array.prototype.forEach.call(startSel.options, function (o) {
        if (!o.value) return;
        o.disabled = !!t[parseInt(o.value, 10)];
      });
      Array.prototype.forEach.call(endSel.options, function (o) {
        if (!o.value) return;
        var e = parseInt(o.value, 10), bad = false;
        if (s === null) { bad = !!t[e - 1]; }
        else {
          bad = e <= s;
          for (var h = s; h < e && !bad; h++) if (t[h]) bad = true;
        }
        o.disabled = bad;
      });
      [startSel, endSel].forEach(function (sel) {
        if (sel.value && sel.options[sel.selectedIndex].disabled) sel.value = '';
      });
    }

    function render() { renderCal(); renderInfo(); updateHours(); }

    dateIn.addEventListener('change', function () {
      var d = parseYmd(dateIn.value);
      if (d && d >= today) {
        selected = dateIn.value;
        view = new Date(d.getFullYear(), d.getMonth(), 1);
      } else {
        selected = '';
      }
      render();
    });
    startSel.addEventListener('change', updateHours);
    if (facilitySel) facilitySel.addEventListener('change', render);

    render();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.booking-widget').forEach(init);
  });
})();
