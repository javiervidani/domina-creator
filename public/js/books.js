// Books page. One state object comes from /books/state; every part of the page is drawn from it.
// The AI answers in the background, so while a draft is pending the page asks again every few seconds.
(function () {
  var root = document.getElementById('bk');
  if (!root) return;
  var urls = JSON.parse(root.dataset.urls), token = root.dataset.token;
  var $ = function (id) { return document.getElementById(id); };
  var S = { source: null, style: true, times: 3, q: '', d: null, tab: 'mid', edit: {}, timer: null };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function num(n) { return Number(n).toLocaleString('en-US'); }
  function api(method, url, body) {
    return fetch(url, { method: method, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : undefined })
      .then(function (r) { return r.json().then(function (j) { j.ok = r.ok; return j; }); });
  }
  // The AI marks gaps for the creator's own stories as [[note]]; they are highlighted so none is missed.
  function marked(t) { return esc(t).replace(/\[\[(.+?)\]\]/gs, '<mark>[$1]</mark>'); }

  function load() {
    clearTimeout(S.timer);
    var q = '?source=' + (S.source || '') + '&q=' + encodeURIComponent(S.q);
    return fetch(urls.state + q, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
      S.d = d; draw();
      if (d.messages.some(function (m) { return m.status === 'pending'; })) S.timer = setTimeout(load, 2500);
    });
  }

  function drawProgress(p) {
    $('bk-prog').innerHTML = '<div class="top"><strong>Minimum ' + p.min + ' pages</strong><span><b>' + Math.round(p.pages) + '</b> of ' + p.min + '</span></div>' +
      '<div class="bk-track" role="progressbar" aria-label="Pages toward the minimum" aria-valuemin="0" aria-valuemax="' + p.min + '" aria-valuenow="' + Math.round(Math.min(p.pages, p.min)) + '"><div class="bk-fill' + (p.done ? ' done' : '') + '" style="width:' + p.percent + '%"></div></div>' +
      '<div class="muted">' + (p.done ? 'Minimum reached' + (p.pages > p.min ? ', ' + Math.round(p.pages - p.min) + ' pages beyond it' : '') : 'About ' + num(p.words_to_go) + ' more words to go') + '. Plus ' + p.front_back + ' front and back pages, about ' + Math.round(p.pages + p.front_back) + ' in all.</div>';
  }
  function drawLeft(d) {
    var h = '<div class="bk-sec" style="margin-top:2px">Posts</div>';
    h += d.materials.length ? d.materials.map(function (m) {
      var on = S.source === m.id;
      return '<div class="bk-item' + (on ? ' on' : '') + '"><div><div class="t" dir="auto">' + esc(m.title) + '</div><div class="muted"><span class="cid">' + esc(m.cid) + '</span> ' + num(m.words) + ' words ' + (m.my_voice ? '<span class="pill good">My voice</span>' : '') + '</div></div>' +
        '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-use="' + m.id + '">' + (on ? 'Using' : 'Use') + '</button></div>';
    }).join('') : '<div class="muted py-3">No posts found.</div>';
    h += '<div class="bk-sec">Prompts</div>' + d.quick_prompts.concat(d.saved_prompts.map(function (p) { return p.text; })).map(function (p) { return '<button class="bk-prompt" data-prompt="' + esc(p) + '">' + esc(p) + '</button>'; }).join('');
    h += '<div class="bk-sec">Options</div><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="bk-style" ' + (S.style && d.style_available ? 'checked' : '') + (d.style_available ? '' : ' disabled') + '><label class="form-check-label" for="bk-style">In my style' +
      (d.style_available ? '' : '<div class="muted">Mark posts as my voice first (Settings, My style).</div>') + '</label></div>' +
      '<div class="d-flex align-items-center gap-2"><span class="small">Length</span>' + d.lengths.map(function (n) { return '<button class="btn btn-sm rounded-pill ' + (n === S.times ? 'btn-primary' : 'btn-outline-secondary') + '" data-times="' + n + '">' + n + 'x</button>'; }).join('') + '<span class="muted">longer</span></div>';
    $('bk-leftbody').innerHTML = h;
  }
  function draftCard(m) {
    var open = S.edit[m.id] != null;
    var head = '<div class="d-flex gap-2 align-items-center flex-wrap"><strong class="flex-grow-1" dir="auto">' + esc(m.title) + '</strong><span class="muted">' + num(m.words) + ' words</span>' + (m.gaps ? '<span class="pill warn">' + m.gaps + ' gap' + (m.gaps > 1 ? 's' : '') + ' for you</span>' : '') + '</div>';
    var body = open ? '<textarea class="form-control my-2" rows="12" dir="auto" data-body="' + m.id + '">' + esc(S.edit[m.id]) + '</textarea>' : '<div class="body" dir="auto">' + marked(m.body) + '</div>';
    var foot = m.saved ? '<span class="pill good">Saved as a chapter</span>' :
      '<div class="d-flex gap-2 flex-wrap align-items-center"><button class="btn btn-primary btn-sm rounded-pill" data-save="' + m.id + '">Save as chapter</button><button class="btn btn-sm btn-outline-secondary rounded-pill" data-edit="' + m.id + '">' + (open ? 'Done editing' : 'Edit text') + '</button><span class="muted">Ask for changes below to revise it.</span></div>';
    return '<div class="bk-draft">' + head + body + foot + (m.style_note ? '<div class="muted mt-1">In my style: ' + esc(m.style_note) + '.</div>' : '') + '</div>';
  }
  function drawChat(d) {
    var s = d.source;
    $('bk-ctx').innerHTML = s ? '<span class="bk-chip" dir="auto">Working on: ' + esc(s.title) + '</span><span class="bk-chip">' + (S.style && d.style_available ? 'My style on' : 'My style off') + '</span><span class="bk-chip">Length ' + S.times + 'x</span>' : '';
    var h = !s ? '<div class="bk-sys">Pick a post on the left to start.</div>' : '<div class="bk-sys">' + esc(s.opening) + '</div>';
    if (!d.ai_ready) h += '<div class="bk-sys">Add an AI key in Settings to use the chat.</div>';
    d.messages.forEach(function (m) {
      h += '<div class="bk-me" dir="auto">' + esc(m.prompt) + '<div class="muted">about ' + m.times + 'x longer</div></div>';
      if (m.status === 'pending') h += '<div class="bk-sys">The AI is writing… this updates by itself.</div>';
      else if (m.status === 'failed') h += '<div class="bk-draft"><span class="text-danger">' + esc(m.error) + '</span> <button class="btn btn-sm btn-outline-secondary rounded-pill" data-retry="' + m.id + '">Try again</button></div>';
      else h += draftCard(m);
    });
    $('bk-chat').innerHTML = h; $('bk-chat').scrollTop = $('bk-chat').scrollHeight;
    $('bk-send').disabled = !s || !d.ai_ready || s.flow.key !== 'short';
  }
  function drawRight(d) {
    $('bk-count').textContent = d.chapters.length + (d.chapters.length === 1 ? ' chapter' : ' chapters');
    $('bk-rightbody').innerHTML = d.chapters.length ? d.chapters.map(function (c, i) {
      return '<div class="bk-chap"><span class="idx">' + (i + 1) + '</span><div style="min-width:0"><a href="' + esc(c.edit) + '" dir="auto" style="font-weight:500">' + esc(c.title) + '</a><div class="muted">' + num(c.words) + ' words' + (c.source ? ' · from ' + esc(c.source) : '') + (c.gaps ? ' · <span class="pill warn">' + c.gaps + ' gaps</span>' : '') + '</div></div>' +
        '<span class="d-flex gap-1 align-items-center"><span class="bk-mv"><button data-move="up" data-id="' + c.id + '" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>▲</button><button data-move="down" data-id="' + c.id + '" aria-label="Move down"' + (i === d.chapters.length - 1 ? ' disabled' : '') + '>▼</button></span>' +
        '<button class="btn btn-sm btn-link text-danger p-0" data-remove="' + c.id + '" aria-label="Take out of the book" title="Take out of the book (the text stays in the Library)">✕</button></span></div>';
    }).join('') : '<div class="text-center text-muted py-4 small">No chapters yet. Save a draft from the chat and it appears here.</div>';
  }
  function draw() {
    var d = S.d; drawProgress(d.progress); drawLeft(d); drawChat(d); drawRight(d);
    $('bk-quick').innerHTML = ['Go deeper', 'Shorter', 'Add an example'].map(function (q) { return '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-prompt="' + q + '">' + q + '</button>'; }).join('');
    ['left', 'mid', 'right'].forEach(function (k) { $('bk-' + k).classList.toggle('show', k === S.tab); });
    Array.prototype.forEach.call($('bk-tabs').children, function (b) { b.setAttribute('aria-pressed', b.dataset.tab === S.tab); });
  }

  function send(text) {
    if (!text.trim() || !S.source) return;
    api('POST', urls.chat, { source_id: S.source, text: text, times: S.times, style: S.style }).then(function (r) {
      if (!r.ok) { alert(r.error || (r.message || 'Could not send.')); return; }
      $('bk-msg').value = ''; load();
    });
  }
  root.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var d = b.dataset;
    if (d.tab) { S.tab = d.tab; draw(); }
    else if (d.use) { S.source = +d.use; S.tab = 'mid'; load(); }
    else if (d.prompt !== undefined) { $('bk-msg').value = d.prompt; if (S.tab !== 'mid') { S.tab = 'mid'; draw(); } $('bk-msg').focus(); }
    else if (d.times) { S.times = +d.times; draw(); }
    else if (d.edit) { var id = +d.edit, m = S.d.messages.filter(function (x) { return x.id === id; })[0]; if (S.edit[id] != null) { delete S.edit[id]; } else { S.edit[id] = m.body; } drawChat(S.d); }
    else if (d.save) { var id2 = +d.save, ta = document.querySelector('[data-body="' + id2 + '"]'), m2 = S.d.messages.filter(function (x) { return x.id === id2; })[0];
      api('POST', urls.draft + '/' + id2 + '/save', { title: m2.title, body: ta ? ta.value : undefined }).then(function () { delete S.edit[id2]; load(); }); }
    else if (d.retry) { var m3 = S.d.messages.filter(function (x) { return x.id === +d.retry; })[0]; send(m3.prompt); }
    else if (d.move) { api('POST', urls.chapters + '/' + d.id + '/move', { direction: d.move }).then(load); }
    else if (d.remove) { if (window.confirm('Take this chapter out of the book? Its text stays in the Library.')) api('DELETE', urls.chapters + '/' + d.remove).then(load); }
  });
  root.addEventListener('change', function (e) { if (e.target.id === 'bk-style') { S.style = e.target.checked; drawChat(S.d); } });
  $('bk-send').addEventListener('click', function () { send($('bk-msg').value); });
  $('bk-msg').addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send($('bk-msg').value); } });
  var qt; $('bk-q').addEventListener('input', function (e) { clearTimeout(qt); qt = setTimeout(function () { S.q = e.target.value; load(); }, 300); });
  load();
})();
