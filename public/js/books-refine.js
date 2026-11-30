// Refine a draft before saving it: one paragraph (expand, shorten, rewrite, example, remove) or the whole text (continue, grammar).
// The AI only proposes; the paragraph changes when the creator presses Apply, and the last applied change can be undone.
(function () {
  var Bk = window.Bk, esc = Bk.esc, note = {};
  var LABEL = { expand: 'Expand', shorten: 'Shorten', rewrite: 'Rewrite', example: 'Add an example', remove: 'Remove', continue: 'Continue writing', grammar: 'Fix grammar',
    exercise: 'Add an exercise', takeaway: 'Add a takeaway', reflection: 'Add a reflection', scene: 'Add a scene prompt' };

  function actions(d, i) {
    // The kind of book adds its own actions (teaching: exercise, takeaway; story: reflection, scene).
    return '<div class="bk-act">' + ['expand', 'shorten', 'rewrite', 'example'].concat(Bk.S.d.type.extras, ['remove']).map(function (a) {
      return '<button type="button" data-ref="' + a + '" data-draft="' + d.id + '" data-par="' + i + '">' + LABEL[a] + '</button>'; }).join('') + '</div>';
  }
  function proposal(r, wholeText) {
    if (r.status === 'pending') return '<div class="bk-sug"><span class="muted">The AI is working on it… this updates by itself.</span></div>';
    if (r.status === 'failed') return '<div class="bk-sug"><span class="text-danger small">' + esc(r.error) + '</span> <button class="btn btn-sm btn-outline-secondary rounded-pill" data-refdiscard="' + r.id + '">Close</button></div>';
    return '<div class="bk-sug"><div class="small muted">' + esc(LABEL[r.action]) + ': suggestion</div><div class="body" dir="auto">' + Bk.marked(r.replacement) + '</div>' +
      '<div class="d-flex gap-2"><button class="btn btn-primary btn-sm rounded-pill" data-refapply="' + r.id + '">Apply</button><button class="btn btn-sm btn-outline-secondary rounded-pill" data-refdiscard="' + r.id + '">Discard</button></div></div>';
  }
  function body(d) {
    var r = d.refinement, open = r && (r.status === 'pending' || r.status === 'ready' || r.status === 'failed');
    var h = d.paragraphs.map(function (p, i) {
      var mine = open && r.paragraph === i;
      return '<div class="bk-par' + (mine ? ' on' : '') + '"><div class="body" dir="auto">' + Bk.marked(p) + '</div>' + (mine ? proposal(r) : (open ? '' : actions(d, i))) + '</div>';
    }).join('');
    if (open && r.paragraph === null) h += proposal(r);
    return h;
  }
  function footer(d) {
    var r = d.refinement, busy = r && r.status === 'pending';
    return '<div class="d-flex gap-2 flex-wrap align-items-center mt-2"><button class="btn btn-sm btn-outline-secondary rounded-pill" data-ref="continue" data-draft="' + d.id + '"' + (busy ? ' disabled' : '') + '>Continue writing</button>' +
      '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-ref="grammar" data-draft="' + d.id + '"' + (busy ? ' disabled' : '') + '>Fix grammar</button>' +
      (r && r.status === 'applied' ? '<button class="btn btn-sm btn-outline-secondary rounded-pill" data-refundo="' + d.id + '">Undo last change</button><span class="muted">Applied: ' + esc(LABEL[r.action]) + '.</span>' : '') + '</div>' +
      '<input class="form-control form-control-sm mt-2" dir="auto" data-note="' + d.id + '" placeholder="A note for the next change (optional), for example: warmer, with a question" value="' + esc(note[d.id] || '') + '">';
  }
  Bk.refine = { body: body, footer: footer };

  function done(p) { return p.then(function () { Bk.load(); }); }
  document.getElementById('bk').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return; var d = b.dataset, B = Bk.urls;
    if (d.ref) { done(Bk.api('POST', B.draft + '/' + d.draft + '/refine', { action: d.ref, paragraph: d.par !== undefined ? +d.par : null, instruction: note[d.draft] || null }).then(function (r) { if (!r.ok) window.alert(r.error || r.message || 'Could not do that.'); })); }
    else if (d.refapply) done(Bk.api('POST', B.refinements + '/' + d.refapply + '/apply'));
    else if (d.refdiscard) done(Bk.api('POST', B.refinements + '/' + d.refdiscard + '/discard'));
    else if (d.refundo) done(Bk.api('POST', B.draft + '/' + d.refundo + '/undo'));
  });
  document.getElementById('bk').addEventListener('input', function (e) { if (e.target.dataset.note) note[e.target.dataset.note] = e.target.value; });
})();
