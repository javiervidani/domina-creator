// The book's memory. Two parts: the "Earlier in the book" notes shown (and editable) before a plan, and the Book map in the right panel
// where each saved chapter's notes can be read, corrected, commented on or made again.
(function () {
  var Bk = window.Bk, map = document.getElementById('bk-map');
  if (!Bk || !map) return;
  var esc = Bk.esc, api = Bk.api, body = document.getElementById('bk-map-body'), ctx = {}, data = null, timer = null, base = Bk.urls.runs.replace(/runs$/, 'memory');
  var LABEL = { none: 'Not remembered yet', pending: 'Making notes…', failed: 'Failed', ready: 'Remembered' };
  var lines = function (t) { return t.split('\n').map(function (x) { return x.trim(); }).filter(Boolean); };

  // Before the plan: the notes on earlier chapters this chapter will be written with. Edited here, saved as you type.
  Bk.memory = { warn: function (c) { // what the Check step found by comparing the draft with the earlier chapters
    return (c.overlap || []).map(function (o) { return 'about ' + o.percent + '% of the phrases are also in chapter ' + o.n; }).concat(c.refs_unknown ? [c.refs_unknown + ' reference(s) to a chapter that is not in the book'] : []);
  }, contextBox: function (r) {
    var s = r.steps.filter(function (x) { return x.key === 'context' && x.status === 'done'; })[0], next = r.steps.some(function (x) { return (x.key === 'plan' || x.key === 'draft') && x.status === 'pending'; });
    if (!s || !next || r.status !== 'waiting' || s.context == null) return '';
    return '<div class="small muted mt-2">Earlier in the book: the notes the AI will write with. Edit or clear them if you like.</div><textarea class="form-control form-control-sm" rows="6" dir="auto" data-ctx="' + r.id + '">' + esc(ctx[r.id] != null ? ctx[r.id] : s.context) + '</textarea>';
  } };
  document.getElementById('bk').addEventListener('input', function (e) {
    var t = e.target; if (!t.dataset.ctx) return; ctx[t.dataset.ctx] = t.value;
    clearTimeout(timer); timer = setTimeout(function () { api('PUT', Bk.urls.runs + '/' + t.dataset.ctx + '/context', { text: t.value }); }, 500);
  });

  function chapter(c) {
    var h = '<details class="mb-2"' + (c.open ? ' open' : '') + ' data-ch="' + c.id + '"><summary class="small"><b>' + c.n + '.</b> <span dir="auto">' + esc(c.title) + '</span> <span class="pill ' + (c.status === 'ready' && !c.stale ? 'good' : c.status === 'failed' ? 'bad' : 'warn') + '">' + (c.stale ? 'Out of date' : LABEL[c.status]) + '</span></summary><div class="mt-2 d-grid gap-2">';
    if (c.status === 'ready') {
      h += '<label class="small">What it says<textarea class="form-control form-control-sm" rows="3" dir="auto" data-f="summary">' + esc(c.summary) + '</textarea></label>' +
        '<label class="small">Ideas it introduced (one per line, idea: note)<textarea class="form-control form-control-sm" rows="3" dir="auto" data-f="concepts">' + esc(c.concepts.map(function (x) { return x.term + (x.note ? ': ' + x.note : ''); }).join('\n')) + '</textarea></label>' +
        '<label class="small">Left open<textarea class="form-control form-control-sm" rows="2" dir="auto" data-f="threads">' + esc(c.threads.join('\n')) + '</textarea></label>' +
        '<label class="small">My notes<textarea class="form-control form-control-sm" rows="2" dir="auto" data-f="comments">' + esc(c.comments.join('\n')) + '</textarea></label>' +
        '<div class="muted">From ' + (c.posts.length ? c.posts.map(function (i) { return 'CNT-' + i; }).join(' + ') : 'no post') + '</div>' +
        '<div class="d-flex gap-2"><button class="btn btn-primary btn-sm rounded-pill" data-m="save">Save notes</button><button class="btn btn-sm btn-outline-secondary rounded-pill" data-m="refresh">Make again</button></div>';
    } else {
      h += (c.error ? '<div class="small text-danger">' + esc(c.error) + '</div>' : '') + (c.status === 'pending' ? '' : '<div><button class="btn btn-sm btn-outline-primary rounded-pill" data-m="refresh">Make notes</button></div>');
    }
    return h + '</div></details>';
  }
  function draw() {
    if (!data) return;
    var some = data.chapters.some(function (c) { return c.status === 'none' || c.status === 'failed'; });
    body.innerHTML = !data.chapters.length ? '<div class="muted">Save a chapter and the book starts to remember it.</div>' : (data.chapters.map(chapter).join('') +
      (some && data.key ? '<button class="btn btn-sm btn-outline-primary rounded-pill" data-m="all">Make notes for every chapter without</button>' : '') + (data.key ? '' : '<div class="muted">Add an AI key to make notes.</div>'));
    clearTimeout(timer);
    if (data.chapters.some(function (c) { return c.status === 'pending'; })) timer = setTimeout(load, 4000);
  }
  function load() { return api('GET', base).then(function (r) { var open = {}; body.querySelectorAll('details[open]').forEach(function (d) { open[d.dataset.ch] = 1; }); r.chapters.forEach(function (c) { c.open = !!open[c.id]; }); data = r; if (!body.contains(document.activeElement) || document.activeElement.tagName !== 'TEXTAREA') draw(); }); }
  map.addEventListener('toggle', function () { if (map.open) load(); });
  body.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var d = b.closest('details[data-ch]'), id = d && d.dataset.ch, q = function (f) { return d.querySelector('[data-f=' + f + ']').value; };
    if (b.dataset.m === 'save') {
      api('PUT', base + '/' + id, { summary: q('summary'), concepts: lines(q('concepts')).map(function (l) { var i = l.indexOf(':'); return i < 0 ? { term: l, note: '' } : { term: l.slice(0, i).trim(), note: l.slice(i + 1).trim() }; }), threads: lines(q('threads')), comments: lines(q('comments')) })
        .then(function (r) { b.textContent = r.ok ? 'Saved' : (r.message || 'Not saved'); });
    } else if (b.dataset.m === 'refresh') { api('POST', base + '/' + id + '/refresh').then(load); }
    else if (b.dataset.m === 'all') { api('POST', base + '/all').then(load); }
  });
  // A new chapter is saved from the chat: open the map's list fresh the next time it is looked at.
  document.getElementById('bk').addEventListener('click', function (e) { var b = e.target.closest('button'); if (b && b.dataset.save && map.open) setTimeout(load, 1500); });
})();
