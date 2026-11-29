(function () {
  var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '';

  function runScreening(id, btn) {
    if (btn) { btn.disabled = true; btn.textContent = 'Screening…'; }
    var panel = document.querySelector('.running');
    if (!panel) {
      panel = document.createElement('section');
      panel.className = 'card running';
      panel.innerHTML = '<div class="spinner"></div><div><h2>Screening in progress</h2><p class="muted">Running checks and AI research. This usually takes one to three minutes.</p></div>';
      var head = document.querySelector('.page-head');
      head.parentNode.insertBefore(panel, head.nextSibling);
    }
    fetch('index.php?p=run&id=' + encodeURIComponent(id), {
      method: 'POST', headers: { 'X-CSRF-Token': csrf }, credentials: 'same-origin'
    }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Server error (HTTP ' + r.status + ')' }; }); })
      .then(function (res) {
        if (!res.ok) { alertBox(res.error || 'Screening failed.'); }
        location.href = 'index.php?p=case&id=' + encodeURIComponent(id);
      })
      .catch(function () {
        // Connection dropped (e.g. proxy timeout). The server keeps going; poll by reloading.
        setTimeout(function () { location.reload(); }, 15000);
      });
  }

  function alertBox(msg) {
    var d = document.createElement('div');
    d.className = 'flash flash-error';
    d.textContent = msg;
    document.querySelector('.main').prepend(d);
  }

  document.querySelectorAll('[data-run]').forEach(function (b) {
    b.addEventListener('click', function () { runScreening(b.getAttribute('data-run'), b); });
  });

  var auto = document.querySelector('[data-autorun]');
  if (auto && auto.getAttribute('data-autorun')) {
    history.replaceState(null, '', 'index.php?p=case&id=' + auto.getAttribute('data-autorun'));
    runScreening(auto.getAttribute('data-autorun'));
  } else if (document.querySelector('.running[data-case]')) {
    setTimeout(function () { location.reload(); }, 15000);
  }
})();
