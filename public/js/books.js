// Books page. One state object comes from /books/state; every part of the page is drawn from it.
// A run (plan, draft, check) works in the background. While one is running the page nudges it every few seconds and redraws;
// with the page closed the server's scheduler keeps it going.
(function () {
  var root = document.getElementById('bk');
  if (!root) return;
  var urls = JSON.parse(root.dataset.urls), token = root.dataset.token;
  var $ = function (id) { return document.getElementById(id); };
  // What the page remembers across a refresh (only in this browser, never sent anywhere): the post, the tab, the options, an unsent message.
  var KEY = 'bk-page', mem = {};
  try { mem = JSON.parse(window.localStorage.getItem(KEY) || '{}') || {}; } catch (e) { mem = {}; }
  function remember(k, v) { mem[k] = v; try { window.localStorage.setItem(KEY, JSON.stringify(mem)); } catch (e) { /* private window: the page still works */ } }
  var S = { sources: mem.sources || (mem.source ? [mem.source] : []), ticked: [], style: mem.style !== false, times: mem.times || 3, q: '', d: null, tab: mem.tab || 'mid', edit: {}, plan: {}, timer: null, mode: null, pauses: [], strip: null };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function num(n) { return Number(n).toLocaleString('en-US'); }
  function api(method, url, body) {
    return fetch(url, { method: method, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: body ? JSON.stringify(body) : undefined })
      .then(function (r) { return r.json().then(function (j) { j.ok = r.ok; return j; }); });
  }
  // The AI marks gaps for the creator's own stories as [[note]]; they are highlighted so none is missed.
  function marked(t) { return esc(t).replace(/\[\[(.+?)\]\]/gs, '<mark>[$1]</mark>').replace(/\{\{ch:\d+\}\}/g, '<span class="pill blue">→ chapter</span>'); }
  window.Bk = { S: S, api: api, esc: esc, num: num, marked: marked, urls: urls, load: function () { return load(); }, redrawLeft: function () { drawLeft(S.d); } };
  function runUrl(id, what) { return urls.runs + '/' + id + '/' + what; }

  function load() {
    clearTimeout(S.timer);
    var q = '?source=' + S.sources.join(',') + '&q=' + encodeURIComponent(S.q);
    return fetch(urls.state + q, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
      S.d = d; if (S.mode === null) { S.mode = d.mode; S.strip = d.strip_social; fillDetails(d.book, d.types); if (mem.msg) $('bk-msg').value = mem.msg; }
      if (d.source) { S.sources = d.source.ids; remember('sources', S.sources); } else if (S.sources.length) { S.sources = []; remember('sources', []); }
      draw();
      var going = d.runs.filter(function (r) { return r.status === 'running'; });
      var refining = d.runs.some(function (r) { return r.draft && r.draft.refinement && r.draft.refinement.status === 'pending'; });
      if (going.length || refining) { going.forEach(function (r) { api('POST', runUrl(r.id, 'advance')); }); S.timer = setTimeout(load, 2500); }
    });
  }

  function fillDetails(b, types) {
    ['title', 'subtitle', 'author', 'intro', 'about'].forEach(function (k) { $('bk-d-' + k).value = b[k] || ''; });
    $('bk-d-type').innerHTML = Object.keys(types).map(function (k) { return '<option value="' + k + '"' + (k === b.type ? ' selected' : '') + '>' + esc(types[k].label) + '</option>'; }).join('');
    typeNote(types);
  }
  function typeNote(types) { var k = $('bk-d-type').value; $('bk-d-typenote').textContent = types[k] ? types[k].description + ' New requests follow this kind; drafts you already have stay as they are.' : ''; }
  $('bk-d-type').addEventListener('change', function () { typeNote(S.d.types); });
  $('bk-d-save').addEventListener('click', function () {
    var body = { type: $('bk-d-type').value }; ['title', 'subtitle', 'author', 'intro', 'about'].forEach(function (k) { body[k] = $('bk-d-' + k).value; });
    api('PUT', urls.details, body).then(function (r) { $('bk-d-note').textContent = r.ok ? 'Saved.' : (r.message || 'Not saved.'); if (r.ok) load(); });
  });
  function drawProgress(p) {
    $('bk-prog').innerHTML = '<div class="top"><strong>Minimum ' + p.min + ' pages</strong><span><b>' + Math.round(p.pages) + '</b> of ' + p.min + '</span></div>' +
      '<div class="bk-track" role="progressbar" aria-label="Pages toward the minimum" aria-valuemin="0" aria-valuemax="' + p.min + '" aria-valuenow="' + Math.round(Math.min(p.pages, p.min)) + '"><div class="bk-fill' + (p.done ? ' done' : '') + '" style="width:' + p.percent + '%"></div></div>' +
      '<div class="muted">' + (p.done ? 'Minimum reached' + (p.pages > p.min ? ', ' + Math.round(p.pages - p.min) + ' pages beyond it' : '') : 'About ' + num(p.words_to_go) + ' more words to go') + '. Plus ' + p.front_back + ' front and back pages, about ' + Math.round(p.pages + p.front_back) + ' in all.</div>';
  }
  function drawLeft(d) {
    var h = '<div class="bk-sec" style="margin-top:2px">Posts</div>';
    // Tick two or more posts (the order of ticking is the order in the chapter), then Use together: one chapter from all of them.
    if (S.ticked.length >= 2) h += '<div class="bk-join"><b>' + S.ticked.length + ' posts</b> in this order <button class="btn btn-primary btn-sm rounded-pill" data-join>Use together</button><button class="btn btn-sm btn-link p-0" data-untick>Clear</button></div>';
    h += d.materials.length ? d.materials.map(function (m) {
      var on = S.sources.indexOf(m.id) >= 0, n = S.ticked.indexOf(m.id) + 1;
      return '<div class="bk-item' + (on ? ' on' : '') + '"><div class="d-flex gap-2"><label class="bk-tick" title="Tick to use together with other posts"><input type="checkbox" data-tick="' + m.id + '"' + (n ? ' checked' : '') + ' aria-label="Select"><span>' + (n || '') + '</span></label><div style="min-width:0"><div class="t" dir="auto">' + esc(m.title) + '</div><div class="muted"><span class="cid">' + esc(m.cid) + '</span> ' + num(m.words) + ' words ' + (m.my_voice ? '<span class="pill good">My voice</span>' : '') + '</div></div></div>' +
        '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-use="' + m.id + '">' + (on && S.sources.length === 1 ? 'Using' : 'Use') + '</button></div>';
    }).join('') : '<div class="muted py-3">No posts found.</div>';
    h += '<div class="bk-sec">Prompts</div>' + d.quick_prompts.concat(d.saved_prompts.map(function (p) { return p.text; })).map(function (p) { return '<button class="bk-prompt" data-prompt="' + esc(p) + '">' + esc(p) + '</button>'; }).join('');
    h += '<div class="bk-sec">Options</div><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="bk-strip" ' + (S.strip ? 'checked' : '') + '><label class="form-check-label" for="bk-strip">Book style<div class="muted">Drop the post\'s hook, hashtags, emojis and calls to action.</div></label></div><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="bk-style" ' + (S.style && d.style_available ? 'checked' : '') + (d.style_available ? '' : ' disabled') + '><label class="form-check-label" for="bk-style">In my style' +
      (d.style_available ? '' : '<div class="muted">Mark posts as my voice first (Settings, My style).</div>') + '</label></div>' +
      '<div class="d-flex align-items-center gap-2"><span class="small">Length</span>' + d.lengths.map(function (n) { return '<button class="btn btn-sm rounded-pill ' + (n === S.times ? 'btn-primary' : 'btn-outline-secondary') + '" data-times="' + n + '">' + n + 'x</button>'; }).join('') + '<span class="muted">longer</span></div>';
    $('bk-leftbody').innerHTML = h;
  }
  // Step by step (stops after every step) or Auto (runs on its own); in Auto the creator can still ask for a pause after a step.
  function drawMode(d) {
    $('bk-mode').innerHTML = [['step', 'Step by step'], ['auto', 'Auto']].map(function (m) {
      return '<label class="d-flex gap-1 align-items-center"><input type="radio" name="bk-mode" value="' + m[0] + '"' + (S.mode === m[0] ? ' checked' : '') + '> ' + m[1] + '</label>'; }).join('') +
      (S.mode === 'auto' ? '<span class="muted">pause after:</span>' + ['plan', 'draft'].map(function (k) { return '<label class="d-flex gap-1 align-items-center"><input type="checkbox" data-pause="' + k + '"' + (S.pauses.indexOf(k) >= 0 ? ' checked' : '') + '> ' + d.flow_steps[k].label + '</label>'; }).join('') : '');
  }
  function draftCard(m) {
    var open = S.edit[m.id] != null;
    var head = '<div class="d-flex gap-2 align-items-center flex-wrap"><strong class="flex-grow-1" dir="auto">' + esc(m.title) + '</strong><span class="muted">' + num(m.words) + ' words</span>' + (m.gaps ? '<span class="pill warn">' + m.gaps + ' gap' + (m.gaps > 1 ? 's' : '') + ' for you</span>' : '') + '</div>';
    var body = open ? '<textarea class="form-control my-2" rows="12" dir="auto" data-body="' + m.id + '">' + esc(S.edit[m.id]) + '</textarea>' : (m.saved ? '<div class="body" dir="auto">' + marked(m.body) + '</div>' : window.Bk.refine.body(m));
    var foot = m.saved ? '<span class="pill good">Saved as a chapter</span>' :
      '<div class="d-flex gap-2 flex-wrap align-items-center"><button class="btn btn-primary btn-sm rounded-pill" data-save="' + m.id + '">Save as chapter</button><button class="btn btn-sm btn-outline-secondary rounded-pill" data-edit="' + m.id + '">' + (open ? 'Done editing' : 'Edit text') + '</button><span class="muted">Ask for changes below to revise it.</span></div>' + (open ? '' : window.Bk.refine.footer(m));
    return '<div class="bk-draft">' + head + body + foot + (m.style_note ? '<div class="muted mt-1">In my style: ' + esc(m.style_note) + '.</div>' : '') + '</div>';
  }
  var ICON = { done: '✓', running: '…', pending: '○', skipped: '–', failed: '✕' };
  function checkLine(c) {
    if (!c) return '';
    var warn = [];
    if (c.gaps) warn.push(c.gaps + ' gap' + (c.gaps > 1 ? 's' : '') + ' to fill');
    if (c.target && (c.words < c.target * 0.75 || c.words > c.target * 1.25)) warn.push(num(c.words) + ' words, the target was about ' + num(c.target));
    if (c.foreign && c.foreign.length) warn.push('foreign words: ' + c.foreign.join(', '));
    if (c.social && c.social.length) warn.push('left from the post: ' + c.social.join(' '));
    if (window.Bk.memory) warn = warn.concat(window.Bk.memory.warn(c));
    return warn.length ? '<div class="small text-warning-emphasis">Check: ' + esc(warn.join(' · ')) + '</div>' : '<div class="small text-success">Check: length fits, no gaps, no foreign words.</div>';
  }
  function runCard(r) {
    var steps = r.steps.map(function (s) {
      return '<span class="bk-step ' + s.status + '" title="' + esc(s.who === 'ai' ? 'AI step' : 'Platform step') + '"><b>' + ICON[s.status] + '</b> ' + esc(s.label) + '</span>';
    }).join('');
    var h = '<div class="bk-run"><div class="bk-steps">' + steps + (r.status === 'running' || r.status === 'waiting' ? '<button class="btn btn-sm btn-link text-danger p-0 ms-auto" data-run="stop" data-id="' + r.id + '">Stop</button>' : '') + '</div>';
    h += window.Bk.memory ? window.Bk.memory.contextBox(r) : '';
    var plan = r.steps.filter(function (s) { return s.key === 'plan' && s.status === 'done'; })[0], draftPending = r.steps.some(function (s) { return s.key === 'draft' && s.status === 'pending'; });
    if (plan && draftPending) {
      h += '<div class="small muted mt-2">Plan: edit it if you like, the draft will follow it.</div><textarea class="form-control form-control-sm" rows="6" dir="auto" data-plan="' + r.id + '">' + esc(S.plan[r.id] != null ? S.plan[r.id] : plan.plan) + '</textarea>';
    }
    if (r.status === 'running') h += '<div class="small muted mt-2">Working in the background' + (r.steps.filter(function (s) { return s.status === 'running'; })[0] ? ' on ' + esc(r.steps.filter(function (s) { return s.status === 'running'; })[0].label) : '') + '. You can leave this page; it keeps going.</div>';
    if (r.status === 'waiting') h += '<div class="d-flex gap-2 mt-2"><button class="btn btn-primary btn-sm rounded-pill" data-run="continue" data-id="' + r.id + '">Continue</button><button class="btn btn-sm btn-outline-secondary rounded-pill" data-run="redo" data-id="' + r.id + '">Redo this step</button>' +
      (r.steps.some(function (s) { return s.status === 'pending' && s.skippable; }) ? '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-run="skip" data-id="' + r.id + '">Skip the plan</button>' : '') + '</div>';
    if (r.status === 'failed') h += '<div class="mt-2"><span class="text-danger small">' + esc(r.error) + '</span> <button class="btn btn-sm btn-outline-secondary rounded-pill" data-run="redo" data-id="' + r.id + '">Try again</button></div>';
    if (r.status === 'stopped') h += '<div class="small muted mt-2">Stopped. What was done is kept.</div>';
    var check = r.steps.filter(function (s) { return s.key === 'check' && s.status === 'done'; })[0];
    return h + (check ? checkLine(check.check) : '') + '</div>' + (r.draft && r.draft.status === 'ready' ? draftCard(r.draft) : '');
  }
  function drawChat(d) {
    var s = d.source;
    $('bk-ctx').innerHTML = s ? '<span class="bk-chip" dir="auto">Working on: ' + esc(s.title) + '</span>' + (s.count > 1 ? '<span class="bk-chip">' + s.count + ' posts joined</span>' : '') + '<span class="bk-chip">' + (S.mode === 'auto' ? 'Auto' : 'Step by step') + '</span><span class="bk-chip">' + (S.style && d.style_available ? 'My style on' : 'My style off') + '</span><span class="bk-chip">Length ' + S.times + 'x</span>' : '';
    var h = !s ? '<div class="bk-sys">Pick a post on the left to start.</div>' : '<div class="bk-sys">' + esc(s.opening) + '</div>';
    if (!d.ai_ready) h += '<div class="bk-sys">Add an AI key in Settings to use the chat.</div>';
    d.runs.forEach(function (r) { h += '<div class="bk-me" dir="auto">' + esc(r.prompt) + '<div class="muted">about ' + r.times + 'x longer</div></div>' + runCard(r); });
    var keep = $('bk-chat').scrollTop, atEnd = $('bk-chat').scrollHeight - keep - $('bk-chat').clientHeight < 80;
    $('bk-chat').innerHTML = h; $('bk-chat').scrollTop = atEnd ? $('bk-chat').scrollHeight : keep;
    $('bk-send').disabled = !s || !d.ai_ready || s.flow.key !== 'short' || d.runs.some(function (r) { return r.status === 'running' || r.status === 'waiting'; });
  }
  // Export: the same chapters as a print view (save as PDF), an EPUB and a Word file. Unfilled gaps are warned about first.
  function drawExport(d) {
    var gaps = d.chapters.reduce(function (n, c) { return n + c.gaps; }, 0), off = d.chapters.length ? '' : ' disabled';
    $('bk-export').innerHTML = [['print', 'Print view'], ['epub', 'EPUB'], ['docx', 'Word']].map(function (f) {
      return '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-export="' + f[0] + '" data-gaps="' + gaps + '"' + off + '>' + f[1] + '</button>'; }).join('');
  }
  function drawRight(d) {
    $('bk-count').textContent = d.chapters.length + (d.chapters.length === 1 ? ' chapter' : ' chapters');
    $('bk-rightbody').innerHTML = d.chapters.length ? d.chapters.map(function (c, i) {
      return '<div class="bk-chap"><span class="idx">' + (i + 1) + '</span><div style="min-width:0"><a href="' + esc(c.edit) + '" dir="auto" style="font-weight:500">' + esc(c.title) + '</a><div class="muted">' + num(c.words) + ' words' + (c.source ? ' · from ' + esc(c.source) : '') + (c.gaps ? ' · <span class="pill warn">' + c.gaps + (c.gaps === 1 ? ' gap' : ' gaps') + '</span>' : '') + '</div></div>' +
        '<span class="d-flex gap-1 align-items-center"><span class="bk-mv"><button data-move="up" data-id="' + c.id + '" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>▲</button><button data-move="down" data-id="' + c.id + '" aria-label="Move down"' + (i === d.chapters.length - 1 ? ' disabled' : '') + '>▼</button></span>' +
        '<button class="btn btn-sm btn-link text-danger p-0" data-remove="' + c.id + '" aria-label="Take out of the book" title="Take out of the book (the text stays in the Library)">✕</button></span></div>';
    }).join('') : '<div class="text-center text-muted py-4 small">No chapters yet. Save a draft from the chat and it appears here.</div>';
  }
  function draw() {
    var d = S.d; drawExport(d); drawProgress(d.progress); drawLeft(d); drawMode(d); drawChat(d); drawRight(d);
    $('bk-quick').innerHTML = ['Go deeper', 'Shorter', 'Add an example'].map(function (q) { return '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-prompt="' + q + '">' + q + '</button>'; }).join('');
    ['left', 'mid', 'right'].forEach(function (k) { $('bk-' + k).classList.toggle('show', k === S.tab); });
    Array.prototype.forEach.call($('bk-tabs').children, function (b) { b.setAttribute('aria-pressed', b.dataset.tab === S.tab); });
  }

  // On a phone only one part shows at a time, so bring it to the top of the screen (below the sticky tabs).
  function toPanel() { if (window.innerWidth <= 980) setTimeout(function () { $('bk-' + S.tab).scrollIntoView({ block: 'start', behavior: 'smooth' }); }, 50); }
  function send(text) {
    if (!text.trim() || !S.sources.length) return;
    api('POST', urls.chat, { source_ids: S.sources, text: text, times: S.times, style: S.style, strip_social: S.strip, mode: S.mode, pauses: S.pauses }).then(function (r) {
      if (!r.ok) { window.alert(r.error || r.message || 'Could not send.'); return; }
      $('bk-msg').value = ''; remember('msg', ''); load();
    });
  }
  function runAction(what, id) {
    var ta = document.querySelector('[data-plan="' + id + '"]'), edited = what === 'continue' && ta && S.d.runs.some(function (r) { return r.id === id; });
    var go = function () { return api('POST', runUrl(id, what)).then(function () { delete S.plan[id]; load(); }); };
    return edited ? api('PUT', runUrl(id, 'plan'), { text: ta.value }).then(go) : go();
  }
  root.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var d = b.dataset;
    if (d.tab) { S.tab = d.tab; remember('tab', S.tab); draw(); toPanel(); }
    else if (d.use) { S.sources = [+d.use]; S.ticked = []; S.tab = 'mid'; load().then(toPanel); }
    else if (d.join !== undefined) { S.sources = S.ticked.slice(); S.ticked = []; S.tab = 'mid'; load().then(toPanel); }
    else if (d.untick !== undefined) { S.ticked = []; drawLeft(S.d); }
    else if (d.prompt !== undefined) { $('bk-msg').value = d.prompt; if (S.tab !== 'mid') { S.tab = 'mid'; draw(); } $('bk-msg').focus(); }
    else if (d.times) { S.times = +d.times; remember('times', S.times); draw(); }
    else if (d.run) { runAction(d.run, +d.id); }
    else if (d.edit) { var id = +d.edit, m = S.d.runs.map(function (r) { return r.draft; }).filter(function (x) { return x && x.id === id; })[0]; if (S.edit[id] != null) { var ta0 = document.querySelector('[data-body="' + id + '"]'); var txt = ta0 ? ta0.value : S.edit[id]; delete S.edit[id]; api('PUT', urls.draft + '/' + id + '/body', { body: txt }).then(load); } else { S.edit[id] = m.body; drawChat(S.d); } }
    else if (d.save) { var id2 = +d.save, ta = document.querySelector('[data-body="' + id2 + '"]'), m2 = S.d.runs.map(function (r) { return r.draft; }).filter(function (x) { return x && x.id === id2; })[0];
      api('POST', urls.draft + '/' + id2 + '/save', { title: m2.title, body: ta ? ta.value : undefined }).then(function () { delete S.edit[id2]; load(); }); }
    else if (d.export) { if (+d.gaps && !window.confirm(d.gaps + ' gap(s) for your own stories are still in the chapters and will appear in the file as [[like this]]. Export anyway?')) return; window.open(urls.exports + '/' + d.export, d.export === 'print' ? '_blank' : '_self'); }
    else if (d.move) { api('POST', urls.chapters + '/' + d.id + '/move', { direction: d.move }).then(load); }
    else if (d.remove) { if (window.confirm('Take this chapter out of the book? Its text stays in the Library.')) api('DELETE', urls.chapters + '/' + d.remove).then(load); }
  });
  root.addEventListener('change', function (e) {
    var t = e.target;
    if (t.id === 'bk-style') { S.style = t.checked; remember('style', S.style); drawChat(S.d); }
    else if (t.id === 'bk-strip') { S.strip = t.checked; }
    else if (t.dataset.tick) { var id = +t.dataset.tick, at = S.ticked.indexOf(id); if (t.checked && at < 0 && S.ticked.length < S.d.max_sources) S.ticked.push(id); if (!t.checked && at >= 0) S.ticked.splice(at, 1); drawLeft(S.d); }
    else if (t.name === 'bk-mode') { S.mode = t.value; drawMode(S.d); drawChat(S.d); }
    else if (t.dataset.pause) { var i = S.pauses.indexOf(t.dataset.pause); if (t.checked && i < 0) S.pauses.push(t.dataset.pause); if (!t.checked && i >= 0) S.pauses.splice(i, 1); }
  });
  // Typing is saved as it happens, so a refresh loses nothing and no AI is called: hand edits go to the draft, plan edits to the run.
  var timers = {};
  function later(key, fn) { clearTimeout(timers[key]); timers[key] = setTimeout(fn, 700); }
  root.addEventListener('input', function (e) {
    var t = e.target;
    if (t.dataset.plan) { S.plan[t.dataset.plan] = t.value; later('plan' + t.dataset.plan, function () { api('PUT', runUrl(t.dataset.plan, 'plan'), { text: t.value }); }); }
    else if (t.dataset.body) { S.edit[t.dataset.body] = t.value; later('body' + t.dataset.body, function () { api('PUT', urls.draft + '/' + t.dataset.body + '/body', { body: t.value }); }); }
    else if (t.id === 'bk-msg') { remember('msg', t.value); }
  });
  $('bk-send').addEventListener('click', function () { send($('bk-msg').value); });
  $('bk-msg').addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send($('bk-msg').value); } });
  var qt; $('bk-q').addEventListener('input', function (e) { clearTimeout(qt); qt = setTimeout(function () { S.q = e.target.value; load(); }, 300); });
  load();
})();
