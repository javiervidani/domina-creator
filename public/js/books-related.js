// Similar posts: under the Material search. Suggestions for the ticked posts, groups of alike posts, and Index now.
// Everything is read from the stored embeddings, so showing it costs nothing; only Index now (and a new post) calls OpenAI.
(function () {
  var Bk = window.Bk, box = document.getElementById('bk-related');
  if (!Bk || !box) return;
  var esc = Bk.esc, api = Bk.api, base = Bk.urls.related, st = null, found = [], groups = null, msg = '', timer = null;

  function item(p) { return '<div class="d-flex gap-2 align-items-baseline"><span class="pill blue">' + p.score + '%</span><span class="small flex-grow-1" dir="auto">' + esc(p.title) + '</span></div>'; }
  function draw() {
    if (!st || !st.key) { box.innerHTML = ''; return; }
    if (!st.on) { box.innerHTML = '<div class="muted">Similar posts are off. Turn them on in Settings, AI keys.</div>'; return; }
    var h = '<div class="d-flex gap-2 align-items-center flex-wrap"><strong class="small">Similar posts</strong><button class="btn btn-sm btn-outline-secondary rounded-pill" data-rel="groups">Suggest groups</button>' +
      (st.waiting ? '<button class="btn btn-sm btn-outline-primary rounded-pill" data-rel="index">Index now (' + st.waiting + ' waiting)</button>' : '') + '</div>';
    if (msg) h += '<div class="small text-danger">' + esc(msg) + '</div>';
    if (found.length) h += '<div class="mt-2">' + found.map(item).join('') + '<button class="btn btn-sm btn-primary rounded-pill mt-1" data-rel="tick" data-ids="' + found.map(function (p) { return p.id; }).join(',') + '">Tick these</button></div>';
    else if (Bk.S.ticked.length) h += '<div class="muted mt-1">Nothing close to the ticked posts' + (st.waiting ? ' yet (some posts are not indexed)' : '') + '.</div>';
    if (groups) h += groups.length ? groups.map(function (g) { return '<div class="mt-2 border-top pt-1">' + g.posts.slice(0, 4).map(item).join('') + (g.posts.length > 4 ? '<div class="muted">and ' + (g.posts.length - 4) + ' more</div>' : '') +
      '<button class="btn btn-sm btn-outline-primary rounded-pill mt-1" data-rel="tick" data-replace="1" data-ids="' + g.posts.map(function (p) { return p.id; }).join(',') + '">Tick these ' + g.posts.length + '</button></div>'; }).join('') : '<div class="muted mt-1">No groups found yet.</div>';
    box.innerHTML = h;
  }
  function status() { return api('GET', base + '/status').then(function (r) { st = r; draw(); }); }
  function suggest() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      if (!st || !st.on || !Bk.S.ticked.length) { found = []; return draw(); }
      api('GET', base + '?ids=' + Bk.S.ticked.join(',')).then(function (r) { found = r.posts || []; draw(); });
    }, 300);
  }
  box.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var w = b.dataset.rel;
    if (w === 'groups') api('GET', base + '/groups').then(function (r) { groups = r.groups || []; draw(); });
    else if (w === 'index') { b.disabled = true; api('POST', base + '/index').then(function (r) { msg = r.ok ? '' : r.error; if (r.ok) st = r; draw(); }); }
    else if (w === 'tick') {
      var ids = b.dataset.ids.split(',').map(Number), cur = b.dataset.replace ? [] : Bk.S.ticked;
      ids.forEach(function (i) { if (cur.indexOf(i) < 0 && cur.length < Bk.S.d.max_sources) cur.push(i); });
      Bk.S.ticked = cur; found = []; Bk.redrawLeft(); suggest();
    }
  });
  // The ticks are handled by books.js (registered first); this runs right after it.
  document.getElementById('bk').addEventListener('change', function (e) { if (e.target.dataset.tick) suggest(); });
  document.getElementById('bk').addEventListener('click', function (e) { var b = e.target.closest('button'); if (b && b.dataset.untick !== undefined) { found = []; draw(); } });
  status();
})();
