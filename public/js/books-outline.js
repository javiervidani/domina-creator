// The outline of the automatic book: the AI proposes chapter titles from the posts, the creator edits them and approves.
// Edits are saved as you type; nothing is written as a chapter here (that is the next step).
(function () {
  var root = document.getElementById('ol'); if (!root) return;
  var urls = JSON.parse(root.dataset.urls), token = root.dataset.token, body = document.getElementById('ol-body'), D = null, timer = null, note = '', pollT = null, more = 30;
  var LABEL = { keep: 'Keep (light edit only)', develop: 'Develop', restructure: 'Restructure' };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function api(method, url, data) {
    return fetch(url, { method: method, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: data ? JSON.stringify(data) : undefined })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { j.ok = r.ok; if (!r.ok && !j.error) j.error = j.message || 'Not saved.'; return j; }); });
  }
  function post(id) { return D.posts.filter(function (p) { return p.id === id; })[0] || { id: id, cid: 'CNT-' + id, title: '', words: 0 }; }
  function used() { var u = {}; D.chapters.forEach(function (c) { c.posts.forEach(function (i) { u[i] = 1; }); }); return u; }
  function load() {
    return fetch(urls.data, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
      D = d; draw(true); clearTimeout(pollT);
      if (d.status === 'proposing') pollT = setTimeout(load, 3000);
      else if (d.build.status === 'building') pollT = setTimeout(function () { api('POST', urls.advance).then(load); }, 4000); // the push also keeps the work going
    });
  }
  function save() { // the whole outline is small, so one request saves it all
    clearTimeout(timer);
    timer = setTimeout(function () {
      api('PUT', urls.save, { promise: D.promise, chapters: D.chapters }).then(function (r) { note = r.ok ? 'Saved.' : r.error; if (D.status === 'approved' && r.ok) D.status = 'ready'; if (r.ok) D.chapters.forEach(function (c) { if (!c.locked) { c.status = 'planned'; c.error = null; } }); draw(true); });
    }, 600);
  }
  var ST = { running: ['warn', 'Making…'], saving: ['warn', 'Saving…'], done: ['good', 'Made'], needs_you: ['warn', 'Needs you'], failed: ['bad', 'Failed'] };
  function chapter(c, i) {
    var gap = !c.posts.length, last = i === D.chapters.length - 1, dis = c.locked ? ' disabled' : '', st = ST[c.status];
    return '<div class="ol-ch card p-3 mb-2"><div class="d-flex gap-2 align-items-center"><span class="pill blue">' + (i + 1) + '</span>' +
      '<input class="form-control fw-semibold" dir="auto" data-f="title" data-i="' + i + '" value="' + esc(c.title) + '"' + dis + ' aria-label="Chapter ' + (i + 1) + ' title"></div>' +
      '<textarea class="form-control form-control-sm mt-2" rows="2" dir="auto" data-f="brief" data-i="' + i + '"' + dis + ' aria-label="What chapter ' + (i + 1) + ' does">' + esc(c.brief) + '</textarea>' +
      '<div class="d-flex gap-2 flex-wrap align-items-center mt-2">' + (gap ? '<span class="pill warn">No source: it will ask for your own story</span>' : c.posts.map(function (id) {
        return '<span class="pill blue" title="' + esc(post(id).title) + '">' + esc(post(id).cid) + (c.locked ? '' : ' <button type="button" class="ol-x" data-a="unplace" data-i="' + i + '" data-p="' + id + '" aria-label="Take ' + esc(post(id).cid) + ' out">&times;</button>') + '</span>';
      }).join('')) + '<select class="form-select form-select-sm w-auto" data-f="treatment" data-i="' + i + '"' + dis + ' aria-label="Treatment">' +
      D.treatments.map(function (t) { return '<option value="' + t + '"' + (t === c.treatment ? ' selected' : '') + '>' + LABEL[t] + '</option>'; }).join('') + '</select>' +
      (st ? '<span class="pill ' + st[0] + '">' + st[1] + '</span>' : '') + (c.edit ? '<a class="small" href="' + esc(c.edit) + '">Open the chapter</a>' : '') + '</div>' +
      (c.error ? '<div class="small mt-1 ' + (c.status === 'failed' ? 'text-danger' : 'muted') + '" dir="auto">' + esc(c.error) + '</div>' : '') +
      (c.locked ? '' : '<div class="d-flex gap-1 flex-wrap mt-2">' + [['up', 'Move up', !i], ['down', 'Move down', last], ['merge', 'Merge with next', last || D.chapters[i + 1].locked], ['drop', 'Drop', false]].map(function (b) {
        return '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-a="' + b[0] + '" data-i="' + i + '"' + (b[2] ? ' disabled' : '') + '>' + b[1] + '</button>'; }).join('') +
        (c.id && (c.status === 'failed' || c.status === 'needs_you') ? '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill" data-a="retry" data-id="' + c.id + '">Try again</button>' : '') + '</div>') + '</div>';
  }
  // Making the chapters: how many to make now is the cost cap. Stop ends it at once; chapters already made stay.
  function build() {
    var b = D.build, todo = D.chapters.filter(function (c) { return c.status === 'planned' && c.posts.length; }).length, made = D.chapters.filter(function (c) { return c.locked; }).length;
    if (D.status !== 'approved' && !made && b.status !== 'building') return '';
    if (b.status === 'building') return '<div class="card p-3 mb-3"><div class="d-flex gap-2 align-items-center flex-wrap"><span class="flex-grow-1">Making the book: ' + made + ' chapter(s) made, ' + b.left + ' more asked for. You can close this page.</span><button type="button" class="btn btn-outline-danger rounded-pill" data-a="stop">Stop</button></div></div>';
    return '<div class="card p-3 mb-3"><div class="d-flex gap-2 align-items-center flex-wrap"><label for="ol-n" class="mb-0">Make the next</label><input id="ol-n" type="number" min="1" max="20" class="form-control form-control-sm w-auto" style="width:5rem !important" value="' + Math.min(3, Math.max(1, todo)) + '"><span>chapters</span>' +
      '<button type="button" class="btn btn-primary rounded-pill" data-a="build"' + (D.status === 'approved' && todo ? '' : ' disabled') + '>Make them</button></div>' +
      '<div class="small muted mt-1">' + (D.status !== 'approved' ? 'Approve the outline first.' : todo + ' chapter(s) wait. Each takes about a minute and one AI call per step. Start with two or three and read them before making more.') + '</div>' +
      (b.status === 'stopped' && b.error ? '<div class="small text-danger mt-1">' + esc(b.error) + '</div>' : b.status === 'finished' ? '<div class="small mt-1">Finished. Read the chapters marked Needs you.</div>' : '') + '</div>';
  }
  // How much of the archive the AI was shown, so nothing is missed silently.
  function coverage() {
    var c = D.coverage; if (!c || c.mode === 'none') return '';
    var t = c.mode === 'archive' ? (c.seen >= c.total ? 'The AI read all ' + c.total + ' posts' : 'The AI read ' + c.seen + ' of ' + c.total + ' posts (the rest are under Not placed)') + ', grouped by meaning, with video transcripts and long texts counted in. ' + c.placed + ' are in chapters.'
      : 'The AI read only the newest ' + c.seen + ' of ' + c.total + ' posts. Turn on Similar posts in Settings, AI keys, so it can read all of them.';
    return '<div class="small mt-2 ' + (c.seen < c.total ? 'text-danger' : 'muted') + '">' + esc(t) + (c.waiting ? ' ' + c.waiting + ' item(s) are still being indexed; propose again when they are done.' : '') + '</div>';
  }
  function unused() {
    var u = used(), rest = D.posts.filter(function (p) { return !u[p.id]; });
    if (!rest.length) return '<div class="muted">Every post is placed.</div>';
    return rest.slice(0, more).map(function (p) {
      return '<div class="d-flex gap-2 align-items-center flex-wrap border-top py-2"><div class="flex-grow-1" style="min-width:12rem"><span dir="auto"><b>' + esc(p.cid) + '</b> ' + esc(p.title) + '</span> <span class="muted">' + p.words + ' words</span></div>' +
        (D.chapters.length ? '<select class="form-select form-select-sm w-auto" data-a="add" data-p="' + p.id + '" aria-label="Add ' + esc(p.cid) + ' to a chapter"><option value="">Add to chapter…</option>' +
          D.chapters.map(function (c, i) { return '<option value="' + i + '">' + (i + 1) + '. ' + esc(c.title.slice(0, 40)) + '</option>'; }).join('') + '</select>' : '') +
        '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill" data-a="new" data-p="' + p.id + '">New chapter</button></div>';
    }).join('') + (rest.length > more ? '<div class="border-top pt-2"><button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-a="more">Show 30 more (' + (rest.length - more) + ' not shown)</button></div>' : '');
  }
  function draw(keepFocus) {
    if (!D) return;
    if (keepFocus && body.contains(document.activeElement) && /INPUT|TEXTAREA/.test(document.activeElement.tagName)) { var n = document.getElementById('ol-note'); if (n) n.textContent = note; return; }
    var has = D.chapters.length, words = 0, gaps = D.chapters.filter(function (c) { return !c.posts.length; }).length;
    D.chapters.forEach(function (c) { c.posts.forEach(function (id) { words += post(id).words; }); });
    var h = '';
    if (D.status === 'proposing') h += '<div class="card p-3 mb-3">The AI is reading your posts and planning the chapters. This takes up to a minute.</div>';
    if (D.status === 'failed' || note && note !== 'Saved.') h += '<div class="alert alert-danger py-2">' + esc(D.status === 'failed' ? D.error : note) + '</div>';
    if (!has && D.status !== 'proposing') {
      h += '<div class="card p-3 mb-3"><p class="mb-2">The AI reads your posts and proposes the chapters of a book. You change them, then approve. Nothing is written until you approve.</p>' +
        (D.ai_ready ? '' : '<p class="text-danger">Add an AI key first: Settings, AI keys.</p>') + '<div><button type="button" class="btn btn-primary rounded-pill" data-a="propose"' + (D.ai_ready && D.posts.length ? '' : ' disabled') + '>Propose an outline</button></div></div>';
    }
    if (has) {
      h += build() + '<div class="card p-3 mb-3"><label class="small muted" for="ol-promise">Book promise</label><input id="ol-promise" class="form-control fw-semibold" dir="auto" data-f="promise" value="' + esc(D.promise) + '">' +
        '<div class="d-flex gap-3 flex-wrap muted mt-2"><span><b>' + has + '</b> chapters</span><span>about <b>' + words.toLocaleString() + '</b> words of your posts</span><span><b>' + gaps + '</b> without a source</span><span>' + esc(D.type === 'story' ? 'Personal story' : 'Teaching guide') + '</span>' +
        (D.status === 'approved' ? '<span class="pill good">Approved</span>' : '') + '</div>' + coverage() + '</div>' + D.chapters.map(chapter).join('') +
        '<h2 class="h6 mt-3">Not placed yet</h2><div class="card px-3 py-1 mb-3">' + unused() + '</div>' +
        '<div class="d-flex gap-2 flex-wrap align-items-center position-sticky bottom-0 bg-white border-top py-2"><span class="muted flex-grow-1" id="ol-note">' + esc(note) + '</span>' +
        '<button type="button" class="btn btn-outline-primary rounded-pill" data-a="propose"' + (D.status === 'proposing' || !D.ai_ready ? ' disabled' : '') + '>Propose again</button>' +
        '<button type="button" class="btn btn-primary rounded-pill" data-a="approve"' + (D.status === 'approved' ? ' disabled' : '') + '>Approve the outline</button></div>' +
        (D.status === 'approved' ? '<div class="small muted mt-2">Approved. Choose how many chapters to make at the top of the page.</div>' : '');
    }
    body.innerHTML = h;
  }
  body.addEventListener('input', function (e) {
    var t = e.target, f = t.dataset.f; if (!f) return;
    if (f === 'promise') D.promise = t.value; else D.chapters[+t.dataset.i][f] = t.value;
    save();
  });
  body.addEventListener('change', function (e) {
    var t = e.target, f = t.dataset.f, a = t.dataset.a;
    if (f === 'treatment') { D.chapters[+t.dataset.i].treatment = t.value; save(); }
    else if (a === 'add' && t.value !== '') { D.chapters[+t.value].posts.push(+t.dataset.p); note = ''; draw(); save(); }
  });
  body.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b || !b.dataset.a) return;
    var a = b.dataset.a, i = +b.dataset.i, C = D.chapters;
    if (a === 'propose') {
      if (C.length && !window.confirm('The AI proposes a new outline. Your changes to this one are replaced. Continue?')) return;
      api('POST', urls.propose).then(function (r) { if (!r.ok) { note = r.error; draw(); } else { note = ''; D.status = 'proposing'; D.chapters = []; draw(); load(); } });
      return;
    }
    if (a === 'approve') { clearTimeout(timer); api('PUT', urls.save, { promise: D.promise, chapters: C }).then(function (s) { if (!s.ok) { note = s.error; return draw(); } api('POST', urls.approve).then(function (r) { note = r.ok ? '' : r.error; if (r.ok) D.status = 'approved'; draw(); }); }); return; }
    if (a === 'build') { api('POST', urls.build, { count: +document.getElementById('ol-n').value }).then(function (r) { note = r.ok ? '' : r.error; return load(); }); return; }
    if (a === 'more') { more += 30; draw(); return; }
    if (a === 'stop') { api('POST', urls.stop).then(load); return; }
    if (a === 'retry') { api('POST', urls.rows + '/' + b.dataset.id + '/retry').then(load); return; }
    if (a === 'up') C.splice(i - 1, 0, C.splice(i, 1)[0]);
    else if (a === 'down') C.splice(i + 1, 0, C.splice(i, 1)[0]);
    else if (a === 'drop') C.splice(i, 1);
    else if (a === 'merge') { C[i].posts = C[i].posts.concat(C[i + 1].posts); C[i].title += ' / ' + C[i + 1].title; C.splice(i + 1, 1); note = 'Merged. Rename the chapter if you like.'; }
    else if (a === 'unplace') C[i].posts = C[i].posts.filter(function (p) { return p !== +b.dataset.p; });
    else if (a === 'new') C.push({ title: post(+b.dataset.p).title.slice(0, 80) || 'New chapter', brief: '', posts: [+b.dataset.p], treatment: 'keep' });
    draw(); save();
  });
  load();
})();
