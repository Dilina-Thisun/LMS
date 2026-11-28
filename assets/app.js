(function () {
  var root = document.documentElement;
  var themeBtn = document.getElementById('themeBtn');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    var next = root.dataset.theme === 'dark' ? 'light' : 'dark';
    root.dataset.theme = next;
    try { localStorage.setItem('lms-theme', next); } catch (e) {}
  });
  var menuBtn = document.getElementById('menuBtn'), side = document.getElementById('side');
  if (menuBtn && side) menuBtn.addEventListener('click', function () { side.classList.toggle('open'); });

  // live colour preview in Settings → Appearance
  document.querySelectorAll('input[type=color][data-live]').forEach(function (inp) {
    inp.addEventListener('input', function () {
      root.style.setProperty(inp.dataset.live, inp.value);
      var code = inp.parentNode.querySelector('code'); if (code) code.textContent = inp.value;
    });
  });

  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) { if (!confirm(f.dataset.confirm)) ev.preventDefault(); });
  });

  // copy-to-clipboard buttons (announcements)
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var txt = b.getAttribute('data-copy');
      var done = function () { var o = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = o; }, 1400); };
      if (navigator.clipboard) navigator.clipboard.writeText(txt).then(done);
      else { var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); done(); }
    });
  });
})();
