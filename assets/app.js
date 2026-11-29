/* ThinkOTB Diligence: interface behaviour. Vanilla JS, no build step. */
(function () {
  'use strict';
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var csrfMeta = document.querySelector('meta[name="csrf"]');
  var csrf = csrfMeta ? csrfMeta.content : '';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---------- Count-up numbers ---------- */
  function countUp(el) {
    var target = parseFloat(el.getAttribute('data-count')) || 0;
    var suffix = el.getAttribute('data-suffix') || '';
    if (reduce || target === 0) { el.textContent = Math.round(target) + suffix; return; }
    var start = null, dur = 1300;
    function tick(ts) {
      if (!start) start = ts;
      var p = Math.min(1, (ts - start) / dur);
      var eased = 1 - Math.pow(1 - p, 4);
      el.textContent = Math.round(target * eased) + suffix;
      if (p < 1) requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
  }
  $$('[data-count]').forEach(countUp);

  /* ---------- Animated bars, gauge and donut ---------- */
  requestAnimationFrame(function () {
    setTimeout(function () {
      $$('[data-w]').forEach(function (b) { b.style.width = b.getAttribute('data-w') + '%'; });
      $$('[data-dash]').forEach(function (c) { c.setAttribute('stroke-dasharray', c.getAttribute('data-dash')); });
    }, reduce ? 0 : 250);
  });

  /* ---------- Clickable table rows + live filter ---------- */
  $$('tr[data-href]').forEach(function (tr) {
    tr.addEventListener('click', function (e) { if (e.target.closest('a,button,form,input')) return; location.href = tr.getAttribute('data-href'); });
  });
  var live = $('[data-live-filter]');
  if (live) {
    live.addEventListener('input', function () {
      var q = live.value.trim().toLowerCase();
      $$('tr[data-search]').forEach(function (tr) { tr.style.display = !q || tr.getAttribute('data-search').indexOf(q) !== -1 ? '' : 'none'; });
    });
  }

  /* ---------- Live clock ---------- */
  var clock = $('[data-clock]');
  if (clock) {
    var fmt = function () {
      var d = new Date();
      var days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
      var mons = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
      var p = function (n) { return (n < 10 ? '0' : '') + n; };
      clock.textContent = days[d.getDay()] + ' ' + d.getDate() + ' ' + mons[d.getMonth()] + ' ' + d.getFullYear() + ' · ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
    };
    fmt(); setInterval(fmt, 1000);
  }

  /* ---------- Toasts ---------- */
  function toast(msg, type) {
    var box = $('.toasts');
    if (!box) return;
    var t = document.createElement('div');
    t.className = 'toast toast-' + (type || 'ok');
    t.textContent = msg;
    box.appendChild(t);
    hide(t);
  }
  function hide(t) {
    setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 400); }, 5000);
  }
  $$('.toast[data-autohide]').forEach(hide);

  /* ---------- Live screening ---------- */
  var scanner = $('[data-scanner]');
  var pollTimer = null, started = Date.now(), seen = 0, totalSteps = 9;

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function fmtTs(t) { var d = new Date(t * 1000); return pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()); }

  function renderProgress(data) {
    if (!scanner || !data || !data.progress) return;
    var pr = data.progress;
    var stage = $('[data-stage]', scanner), bar = $('[data-bar]', scanner), pct = $('[data-pct]', scanner), log = $('[data-log]', scanner);
    if (pr.started) started = pr.started * 1000;
    var p;
    if (pr.done) p = 100;
    else if (pr.pct) {
      // Ease from the stage's start towards its end over the expected duration, never quite reaching it.
      var el = Math.max(0, Date.now() / 1000 - pr.pct.since);
      p = Math.round(pr.pct.from + (pr.pct.to - pr.pct.from) * (1 - Math.exp(-el / Math.max(5, pr.pct.expect))) * 0.95);
      p = Math.min(99, Math.max(1, p));
    } else p = Math.min(96, Math.round(((pr.step || 0) / totalSteps) * 100) + 3);
    stage.textContent = pr.label || 'Working';
    bar.style.width = p + '%';
    pct.textContent = p + '%';
    var entries = pr.log || [];
    if (seen === 0 && entries.length) log.innerHTML = '';
    for (var i = seen; i < entries.length; i++) {
      var row = document.createElement('div');
      var msg = entries[i].m;
      row.innerHTML = '<span class="ts">' + fmtTs(entries[i].t) + '</span>';
      var span = document.createElement('span');
      if (msg.indexOf('▸') === 0) span.className = 'st';
      span.textContent = msg;
      row.appendChild(span);
      log.appendChild(row);
    }
    seen = entries.length;
    log.scrollTop = log.scrollHeight;
  }

  function poll(id) {
    fetch('index.php?p=progress&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        renderProgress(d);
        if (d.status && d.status !== 'screening' && d.status !== 'queued') {
          finish(id, d.status !== 'error');
        }
      }).catch(function () {});
  }

  // Completion alert: a short chime (Web Audio, no file needed) and a desktop notification.
  var audioCtx = null;
  function unlockAudio() {
    try {
      if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === 'suspended') audioCtx.resume();
    } catch (e) {}
  }
  document.addEventListener('pointerdown', unlockAudio, { once: true });
  document.addEventListener('keydown', unlockAudio, { once: true });
  function chime(ok) {
    try {
      unlockAudio();
      var notes = ok ? [880, 1174.66, 1567.98] : [440, 349.23];
      notes.forEach(function (f, i) {
        var o = audioCtx.createOscillator(), g = audioCtx.createGain(), t = audioCtx.currentTime + i * 0.16;
        o.type = 'sine'; o.frequency.value = f;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, t + 0.45);
        o.connect(g); g.connect(audioCtx.destination);
        o.start(t); o.stop(t + 0.5);
      });
    } catch (e) {}
  }
  function askNotify() {
    try { if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission(); } catch (e) {}
  }
  // Browsers only allow sound and notifications after a click, so offer a one-click opt-in on the scanner.
  function wireAlertsButton(root) {
    var b = root && $('[data-alerts]', root);
    if (!b) return;
    var need = ('Notification' in window && Notification.permission === 'default');
    b.hidden = !need;
    b.addEventListener('click', function () {
      unlockAudio(); chime(true);
      try { Notification.requestPermission().then(function () { b.hidden = true; }); } catch (e) { b.hidden = true; }
    });
  }

  function alertDone(ok) {
    chime(ok);
    var name = ($('.page-head h1') || {}).textContent || 'Case';
    try {
      if ('Notification' in window && Notification.permission === 'granted') {
        new Notification(ok ? 'Screening complete' : 'Screening needs attention', { body: name, icon: 'assets/icon.svg' });
      }
    } catch (e) {}
    try { sessionStorage.setItem('otb-done', '1'); } catch (e) {}
  }

  function finish(id, ok) {
    if (finish.called) return;
    finish.called = true;
    alertDone(ok !== false);
    clearInterval(pollTimer);
    if (scanner) {
      $('[data-bar]', scanner).style.width = '100%';
      $('[data-pct]', scanner).textContent = '100%';
      $('[data-stage]', scanner).textContent = 'Complete. Loading results';
    }
    setTimeout(function () { location.href = 'index.php?p=case&id=' + encodeURIComponent(id); }, reduce ? 0 : 900);
  }

  function ensureScanner(id) {
    if (scanner) return;
    var head = $('.page-head');
    var s = document.createElement('section');
    s.className = 'card scanner reveal';
    s.setAttribute('data-scanner', id);
    s.innerHTML = '<div class="radar-scope"><span class="blip" style="left:64%;top:30%"></span><span class="blip" style="left:28%;top:62%;animation-delay:.9s"></span><span class="pct" data-pct>0%</span></div>' +
      '<div><div class="scan-head"><h2>Live screening</h2><span class="elapsed" data-elapsed>00:00</span></div><div class="scan-stage" data-stage>Initialising screening</div>' +
      '<div class="progress"><span data-bar></span></div><div class="terminal" data-log><div><span class="ts">--:--:--</span>Awaiting telemetry…</div></div></div>';
    head.parentNode.insertBefore(s, head.nextSibling);
    scanner = s;
    s.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
  }

  // The server runs one stage per request (shared hosting stops long requests),
  // so keep asking for the next stage until the screening is done.
  var driving = false;
  function drive(id, failures) {
    fetch('index.php?p=run&id=' + encodeURIComponent(id), {
      method: 'POST', headers: { 'X-CSRF-Token': csrf }, credentials: 'same-origin'
    }).then(function (r) { return r.json().catch(function () { return { ok: false, retry: true, error: 'Server error (HTTP ' + r.status + ')' }; }); })
      .then(function (res) {
        poll(id);
        if (res.done) {
          if (!res.ok) toast(res.error || 'Screening failed.', 'error');
          finish(id, res.ok);
        } else if (res.retry) {
          // Gateway timeout or similar: the stage may still be running on the server. Try again shortly.
          if (failures >= 8) { toast('The server stopped responding. The screening will finish in the background.', 'error'); return; }
          setTimeout(function () { drive(id, failures + 1); }, 5000);
        } else {
          setTimeout(function () { drive(id, 0); }, res.busy ? 4000 : 200);
        }
      })
      .catch(function () { setTimeout(function () { drive(id, (failures || 0) + 1); }, 5000); });
  }

  function runScreening(id, btn) {
    if (driving) return;
    driving = true;
    askNotify();
    unlockAudio();
    if (btn) { btn.disabled = true; btn.textContent = 'Screening…'; }
    ensureScanner(id);
    started = Date.now();
    if (!pollTimer) pollTimer = setInterval(function () { poll(id); }, 1200);
    drive(id, 0);
  }

  $$('[data-run]').forEach(function (b) {
    b.addEventListener('click', function () { runScreening(b.getAttribute('data-run'), b); });
  });

  if (scanner) {
    wireAlertsButton(scanner);
    var auto = scanner.getAttribute('data-autorun');
    var id = scanner.getAttribute('data-scanner');
    if (auto) {
      history.replaceState(null, '', 'index.php?p=case&id=' + auto);
      runScreening(auto);
    } else {
      poll(id);
      pollTimer = setInterval(function () { poll(id); }, 2000);
      // A screening already in progress (page reloaded): keep driving it from this page.
      if (window.OTB && window.OTB.canEdit && scanner.getAttribute('data-status') === 'screening') runScreening(id);
    }
  }
  setInterval(function () {
    var el = $('[data-elapsed]');
    if (!el) return;
    var s = Math.max(0, Math.floor((Date.now() - started) / 1000));
    el.textContent = 'T+' + pad(Math.floor(s / 60)) + ':' + pad(s % 60);
  }, 500);

  /* ---------- Command palette ---------- */
  var pal = $('.palette');
  if (pal) {
    var input = $('input', pal), list = $('.palette-list', pal), items = [], sel = 0, timer = null;
    var actions = [
      { label: 'Go to command centre', url: 'index.php', icon: '◆' },
      { label: 'Open case register', url: 'index.php?p=cases', icon: '◆' }
    ];
    if (window.OTB && window.OTB.canEdit) {
      actions.unshift(
        { label: 'New company screening', url: 'index.php?p=new&type=company', icon: '+' },
        { label: 'New individual screening', url: 'index.php?p=new&type=individual', icon: '+' },
        { label: 'New website screening', url: 'index.php?p=new&type=website', icon: '+' }
      );
    }
    if (window.OTB && window.OTB.isAdmin) actions.push({ label: 'Audit log', url: 'index.php?p=audit', icon: '◆' });

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function draw(cases) {
      var q = input.value.trim().toLowerCase();
      var acts = actions.filter(function (a) { return !q || a.label.toLowerCase().indexOf(q) !== -1; });
      var html = '';
      items = [];
      if (cases.length) {
        html += '<li class="grp">Cases</li>';
        cases.forEach(function (c) {
          items.push(c.url);
          html += '<li><a href="' + esc(c.url) + '" data-i="' + (items.length - 1) + '"><span><strong>' + esc(c.name) + '</strong><br><span class="ref">' + esc(c.ref) + ' · ' + esc(c.type_label) + '</span></span>' +
            '<span class="pill band-' + esc(c.band) + '">' + (c.trust_score === null ? '—' : esc(c.trust_score) + '%') + '</span></a></li>';
        });
      }
      if (acts.length) {
        html += '<li class="grp">Actions</li>';
        acts.forEach(function (a) {
          items.push(a.url);
          html += '<li><a href="' + esc(a.url) + '" data-i="' + (items.length - 1) + '"><span style="color:var(--red-hi)">' + a.icon + '</span>' + esc(a.label) + '</a></li>';
        });
      }
      if (!items.length) html = '<li class="grp">No matches</li>';
      list.innerHTML = html;
      sel = 0; mark();
    }
    function mark() { $$('a', list).forEach(function (a) { a.classList.toggle('sel', +a.getAttribute('data-i') === sel); }); var s = $('a.sel', list); if (s) s.scrollIntoView({ block: 'nearest' }); }
    function search() {
      fetch('index.php?p=search&q=' + encodeURIComponent(input.value.trim()), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function (d) { draw(d.results || []); }).catch(function () { draw([]); });
    }
    function open() { pal.classList.add('open'); input.value = ''; search(); setTimeout(function () { input.focus(); }, 20); }
    function close() { pal.classList.remove('open'); }
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 140); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { sel = Math.min(items.length - 1, sel + 1); mark(); e.preventDefault(); }
      else if (e.key === 'ArrowUp') { sel = Math.max(0, sel - 1); mark(); e.preventDefault(); }
      else if (e.key === 'Enter' && items[sel]) { location.href = items[sel]; }
    });
    pal.addEventListener('click', function (e) { if (e.target === pal) close(); });
    document.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); pal.classList.contains('open') ? close() : open(); }
      else if (e.key === 'Escape') close();
      else if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName)) { e.preventDefault(); open(); }
    });
    $$('[data-palette]').forEach(function (b) { b.addEventListener('click', open); });
  }

  /* ---------- Card spotlight following the cursor ---------- */
  if (!reduce && window.matchMedia('(pointer: fine)').matches) {
    $$('.tile, .type-card').forEach(function (el) {
      el.addEventListener('mousemove', function (e) {
        var r = el.getBoundingClientRect();
        el.style.backgroundImage = 'radial-gradient(260px circle at ' + (e.clientX - r.left) + 'px ' + (e.clientY - r.top) + 'px, rgba(192,57,43,.16), transparent 70%), linear-gradient(160deg, rgba(34,34,59,.9), rgba(26,26,46,.75))';
      });
      el.addEventListener('mouseleave', function () { el.style.backgroundImage = ''; });
    });
  }

  /* ---------- Login: network canvas + typed headline ---------- */
  var canvas = document.getElementById('net');
  if (canvas && canvas.getContext) {
    var ctx = canvas.getContext('2d'), W, H, pts = [], dpr = Math.min(2, window.devicePixelRatio || 1);
    var size = function () {
      W = canvas.width = innerWidth * dpr; H = canvas.height = innerHeight * dpr;
      canvas.style.width = innerWidth + 'px'; canvas.style.height = innerHeight + 'px';
      var n = Math.min(90, Math.floor(innerWidth * innerHeight / 16000));
      pts = [];
      for (var i = 0; i < n; i++) pts.push({ x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - .5) * .35 * dpr, vy: (Math.random() - .5) * .35 * dpr, r: Math.random() < .12 });
    };
    var draw = function () {
      ctx.clearRect(0, 0, W, H);
      var max = 140 * dpr;
      for (var i = 0; i < pts.length; i++) {
        var a = pts[i];
        if (!reduce) { a.x += a.vx; a.y += a.vy; if (a.x < 0 || a.x > W) a.vx *= -1; if (a.y < 0 || a.y > H) a.vy *= -1; }
        for (var j = i + 1; j < pts.length; j++) {
          var b = pts[j], dx = a.x - b.x, dy = a.y - b.y, d = Math.sqrt(dx * dx + dy * dy);
          if (d < max) { ctx.strokeStyle = 'rgba(160,160,210,' + (0.16 * (1 - d / max)) + ')'; ctx.lineWidth = dpr; ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke(); }
        }
        ctx.fillStyle = a.r ? '#C0392B' : 'rgba(237,237,245,.55)';
        ctx.beginPath(); ctx.arc(a.x, a.y, (a.r ? 2.6 : 1.5) * dpr, 0, Math.PI * 2); ctx.fill();
      }
      if (!reduce) requestAnimationFrame(draw);
    };
    size(); draw(); addEventListener('resize', size);
  }
  var typed = $('[data-typed]');
  if (typed && !reduce) {
    var words = JSON.parse(typed.getAttribute('data-typed')), wi = 0, ch = words[0].length, del = true;
    setTimeout(function step() {
      var w = words[wi];
      if (del) { ch--; if (ch <= 0) { del = false; wi = (wi + 1) % words.length; } }
      else { ch++; if (ch >= words[wi].length) { del = true; typed.textContent = words[wi]; return setTimeout(step, 2200); } }
      typed.textContent = words[wi].slice(0, Math.max(0, ch));
      setTimeout(step, del ? 45 : 85);
    }, 2400);
  }
})();
