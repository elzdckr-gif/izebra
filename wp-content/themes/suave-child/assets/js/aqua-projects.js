(function() {
  'use strict';

  var root = document.querySelector('.izp');
  if (!root || !window.IZP) return;

  var grid = root.querySelector('.izp-grid');
  var sentinel = root.querySelector('.izp-sentinel');
  var statusEl = root.querySelector('.izp-status');
  var total = parseInt(root.getAttribute('data-total'), 10) || 0;
  var per = parseInt(root.getAttribute('data-per'), 10) || 24;
  var loaded = parseInt(root.getAttribute('data-loaded'), 10) || 0;
  var loading = false;
  var done = loaded >= total;

  function updateStatus() {
    if (!statusEl) return;
    statusEl.textContent = total ? ('Wyświetlono ' + Math.min(loaded, total) + ' z ' + total + ' realizacji') : '';
  }

  function loadMore() {
    if (loading || done) return;
    loading = true;
    root.classList.add('is-loading');
    var url = window.IZP.ajaxUrl + '?action=iz_projects_page&offset=' + encodeURIComponent(loaded);
    fetch(url, { credentials: 'same-origin' })
      .then(function(r) { return r.json(); })
      .then(function(res) {
        if (res && res.success && res.data) {
          var tmp = document.createElement('div');
          tmp.innerHTML = res.data.html;
          while (tmp.firstChild) grid.appendChild(tmp.firstChild);
          loaded += res.data.count;
          total = res.data.total || total;
          done = !res.data.has_more || res.data.count === 0;
        } else {
          done = true;
        }
      })
      .catch(function() { done = true; })
      .then(function() {
        loading = false;
        root.classList.remove('is-loading');
        updateStatus();
        if (!done && sentinel && isNearViewport()) loadMore();
      });
  }

  function isNearViewport() {
    var r = sentinel.getBoundingClientRect();
    return r.top < (window.innerHeight || document.documentElement.clientHeight) + 600;
  }

  updateStatus();

  if ('IntersectionObserver' in window && sentinel) {
    var io = new IntersectionObserver(function(entries) {
      entries.forEach(function(e) { if (e.isIntersecting) loadMore(); });
    }, { rootMargin: '600px 0px' });
    io.observe(sentinel);
  } else {
    window.addEventListener('scroll', function() { if (isNearViewport()) loadMore(); }, { passive: true });
    if (isNearViewport()) loadMore();
  }

  /* ---------------- Lightbox ---------------- */
  var lb = null;
  var lbImg = null;
  var lbCap = null;
  var current = -1;

  function items() {
    return Array.prototype.slice.call(grid.querySelectorAll('.izp-item'));
  }

  function build() {
    lb = document.createElement('div');
    lb.className = 'izp-lb';
    lb.setAttribute('role', 'dialog');
    lb.setAttribute('aria-modal', 'true');
    lb.setAttribute('aria-label', 'Podgląd realizacji');
    lb.hidden = true;
    lb.innerHTML =
      '<button type="button" class="izp-lb__close" aria-label="Zamknij">&times;</button>' +
      '<button type="button" class="izp-lb__nav izp-lb__nav--prev" aria-label="Poprzednie">&larr;</button>' +
      '<figure class="izp-lb__stage"><img class="izp-lb__img" alt=""><figcaption class="izp-lb__cap"></figcaption></figure>' +
      '<button type="button" class="izp-lb__nav izp-lb__nav--next" aria-label="Następne">&rarr;</button>';
    document.body.appendChild(lb);
    lbImg = lb.querySelector('.izp-lb__img');
    lbCap = lb.querySelector('.izp-lb__cap');

    lb.querySelector('.izp-lb__close').addEventListener('click', close);
    lb.querySelector('.izp-lb__nav--prev').addEventListener('click', function(e) { e.stopPropagation(); step(-1); });
    lb.querySelector('.izp-lb__nav--next').addEventListener('click', function(e) { e.stopPropagation(); step(1); });
    lb.addEventListener('click', function(e) {
      if (e.target === lb || e.target.classList.contains('izp-lb__stage')) close();
    });
  }

  function show(idx) {
    var list = items();
    if (!list.length) return;
    current = (idx + list.length) % list.length;
    var el = list[current];
    lbImg.src = el.getAttribute('data-full');
    lbImg.alt = el.getAttribute('data-alt') || '';
    lbCap.textContent = (current + 1) + ' / ' + list.length;
    // Preload neighbours
    [1, -1].forEach(function(d) {
      var n = list[(current + d + list.length) % list.length];
      if (n) { var im = new Image(); im.src = n.getAttribute('data-full'); }
    });
    // Make sure more thumbnails exist when approaching the end
    if (!done && current >= list.length - 4) loadMore();
  }

  function open(idx) {
    if (!lb) build();
    lb.hidden = false;
    document.documentElement.classList.add('izp-lb-open');
    show(idx);
  }

  function close() {
    if (!lb) return;
    lb.hidden = true;
    lbImg.removeAttribute('src');
    document.documentElement.classList.remove('izp-lb-open');
  }

  function step(d) { show(current + d); }

  grid.addEventListener('click', function(e) {
    var a = e.target.closest('.izp-item');
    if (!a) return;
    e.preventDefault();
    open(items().indexOf(a));
  });

  document.addEventListener('keydown', function(e) {
    if (!lb || lb.hidden) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') step(1);
    else if (e.key === 'ArrowLeft') step(-1);
  });

  // Touch swipe
  var tx = null;
  document.addEventListener('touchstart', function(e) {
    if (lb && !lb.hidden && e.touches.length === 1) tx = e.touches[0].clientX;
  }, { passive: true });
  document.addEventListener('touchend', function(e) {
    if (tx === null || !lb || lb.hidden) return;
    var dx = e.changedTouches[0].clientX - tx;
    tx = null;
    if (Math.abs(dx) > 50) step(dx < 0 ? 1 : -1);
  }, { passive: true });
})();
