/* Install wizard: a loading screen while a step runs (creating tables can
   take a while on shared hosting). The messages are per step and advance on
   a timer; the last one stays until the next page loads. */
(function () {
  var overlay = document.querySelector('[data-install-loading]');
  if (!overlay) return;
  var title = overlay.querySelector('[data-title]');
  var list = overlay.querySelector('[data-steps]');
  var timer = null;

  function show(messages, opts) {
    opts = opts || {};
    clearInterval(timer);
    list.innerHTML = '';
    messages.forEach(function (text) {
      var li = document.createElement('li');
      li.innerHTML = '<span class="tick" aria-hidden="true"></span><span></span>';
      li.lastChild.textContent = text;
      list.appendChild(li);
    });
    var items = list.children, i = 0;
    function go(n) {
      for (var k = 0; k < items.length; k++) {
        items[k].className = k < n ? 'done' : (k === n ? 'now' : '');
      }
      title.classList.remove('in');
      void title.offsetWidth; // restart the text animation
      title.textContent = messages[n] + '…';
      title.classList.add('in');
    }
    go(0);
    overlay.hidden = false;
    document.body.classList.add('is-loading');
    timer = setInterval(function () {
      if (i < messages.length - 1) { go(++i); }
      else if (opts.loop) { i = 0; go(0); }
    }, opts.every || 1600);
  }

  function hide() {
    clearInterval(timer);
    overlay.hidden = true;
    document.body.classList.remove('is-loading');
  }

  var messages = JSON.parse(overlay.dataset.messages || '[]');
  document.querySelectorAll('.install-card form').forEach(function (form) {
    form.addEventListener('submit', function () {
      // Runs only for a valid form (the browser checks required fields first).
      setTimeout(function () { show(messages.length ? messages : ['Memproses']); }, 120);
    });
  });
  // Back button from the next step: don't leave the overlay up.
  window.addEventListener('pageshow', function (e) { if (e.persisted) hide(); });

  window.IsiplayInstallLoading = { show: show, hide: hide };
})();
