# Step 20 (idea): book memory, so a later chapter can refer back to an earlier one

**Status: architecture only, written 2026-12-03 (owner question). Nothing decided, nothing built.**

## The problem
Chapter 1 introduces a concept, a story or a promise. Chapter 8 should link back to it ("as we saw in chapter 1…"), use the same words for it, not explain it again, and pick up what chapter 1 left open. Today every chapter is written on its own: the AI sees only the posts of that chapter.

## Core idea: the book has a memory that is built from the chapters, owned by the creator, and handed to the AI in small pieces
Not "give the AI the whole book" (too long, too costly, and it copies). Instead:

1. **Digest** each chapter once it is saved: a 2 to 3 line summary, the key points, and the concepts, terms, stories, metaphors and open threads it introduces.
2. **Spine**: the list of chapter titles with their one-line summaries, plus the promise of the book and who it is for. Small, so it can travel with every request.
3. **Concept index**: each concept once, with a short definition, the chapter that introduced it and where it is used.
4. **Threads**: things promised or left open ("we will come back to this").
5. **Context step** before the Plan: the platform picks, and the creator approves, which earlier concepts and threads this chapter should connect to.
6. **Plan and Draft get an "Earlier in the book" block**: the spine plus only the chosen concepts and threads, with the instruction to refer to them naturally, use the same terms, and not explain them again.
7. **Check** looks back: terms used differently from the index, a point that repeats an earlier chapter, an open thread nobody picked up.
8. **References are links, not typed numbers.** A reference is stored as a token pointing at a chapter (for example `{{ch:12}}`); the export turns it into "chapter 3" or the chapter title. Reordering chapters never breaks "as we saw in chapter 1".

## Flow
```
 post(s) -> Context -> Plan -> Draft -> Check -> Refine -> Save as chapter -> Digest -> Book memory
              ^                                                                  |
              +---------- spine + chosen concepts and threads <------------------+
```
A change to a saved chapter marks its digest stale; it is refreshed before it is next used.

## Data (creator schema, sketch)
- `book_chapter_digests`: chapter, summary, key points, stale flag.
- `book_concepts`: book, label, kind (concept, term, story, metaphor, thread, exercise), definition, first chapter, status (introduced, open, resolved).
- `book_concept_uses`: concept, chapter, role (introduces, refers to, resolves).
- A token syntax for references inside chapter text, resolved at export (print view, EPUB, Word).

## Where it plugs into what exists
- A new step `context` in `Flows::STEPS`, first in the flow once the book has a chapter; platform step plus an AI suggestion that the creator approves.
- A new prompt task `digest` and a layer "Earlier in the book" in `PromptBuilder`, placed after the stable start (rules, kind, style) so caching still works.
- The right panel gets a **Book map** (chapters with summaries, the concept index with "used in", the open threads).
- Retrieval of relevant concepts can start as the AI's suggestion plus the creator's ticks, and later reuse the embeddings planned for Related posts.

## Rules
- The creator edits and approves the memory. The AI only suggests; no invented facts (same rules as the rest).
- The memory is creator data: erased with the history, in the export as plain tables.
- Budget: the spine always, concepts at most about eight per request, within a token limit.

## Phases
1. Digest and spine (summary and key points per chapter, the Book map).
2. Context step and the "Earlier in the book" block in Plan and Draft.
3. Concepts and threads, with where they are used.
4. Reference tokens and their resolution in the exports.
5. Check rules: terms, repetition, open threads.
6. Retrieval with embeddings (shared with Related posts).

## Alternative for a small book
Put all earlier chapters into the request. It works up to a point (a 45 to 100 page book is roughly 15,000 to 30,000 words), the beginning can be cached, but every call carries the whole book, the AI tends to copy, and nothing is stored that the creator can edit. The memory design is better for a real book.

## Open questions for the owner
1. Should the creator see and edit the memory (Book map), or should it be hidden and automatic?
2. Should the Context step stop for approval every time, or only suggest?
3. Cross references: automatic wording ("as we saw in chapter 1") or only a link marker the creator words?
4. Start with phases 1 and 2 only?

## Owner's data idea (2026-12-03): one table, one row per chapter
"A table with text columns (chapter, book name, and so on), a json column for the metadata (memory, comments), and two embedding columns."

```
book_memory   (one row per chapter; unique book_id + content_id)
  id
  book_id, content_id            -> which book and which chapter (a Content)
  position                       -> chapter number at the time (the order table stays the truth)
  book_title, chapter_title      -> text, copied for fast reading
  summary                        -> text: the digest, 2 to 3 lines
  key_points                     -> text: a short list, one per line
  meta        jsonb              -> concepts, terms, stories, threads, links to other chapters, the creator's comments, digest version
  text_hash                      -> hash of the chapter text the digest and vectors were made from (stale check, no useless re-embedding)
  stale       boolean            -> the chapter changed after the digest
  emb_summary vector or float[]  -> embedding of summary + key points + concept labels (find ideas)
  emb_text    vector or float[]  -> embedding of the chapter text (find similar chapters and passages)
  created_at, updated_at
```
`meta` example:
```
{ "concepts": [ {"label": "...", "kind": "concept|term|story|metaphor|thread", "definition": "...", "status": "introduced|open|resolved"} ],
  "refers_to": [ {"chapter": 12, "concept": "..."} ],
  "comments":  [ {"text": "link this in chapter 8", "at": "2026-12-03"} ],
  "digest": {"version": 1, "model": "..."} }
```
- Good: one place per chapter, flexible, easy to read into the prompt, easy to export.
- Watch: a concept's "used in" is awkward inside a JSON blob (query by concept). It is fine while a book has tens of chapters (read all rows, the spine is small); if it grows, add a small `book_concepts` table later without changing this one.
- Embedding type: `vector(1536)` needs pgvector and its operators qualified in our schema-per-creator setup (check first); a float array in jsonb or `float8[]` with cosine in PHP works for tens or hundreds of chapters. Decide after checking pgvector on the server.


## Built (2026-12-06): phases 1 and 2
- **Phase 1, the memory:** table `book_memory`, one row per chapter (`chapter_id` unique, cascade). Columns: `status` (pending, ready, failed), `error`, `summary`, `meta` jsonb, `text_hash`, `emb_summary`, `emb_text`. `meta` holds `posts` (the ids of the posts the chapter came from, e.g. `[12,15]`), `concepts` (term and note, at most 6), `threads` (left open, at most 3), `comments` (the creator's own notes) and `digest` (model, time). After **Save as chapter** `DigestChapterJob` calls `Digester`: one AI call (prompt task `digest`, JSON answer), stored on the row; a failure is stored too, never thrown at the page. Making the notes again keeps the creator's comments. A chapter edited after its notes were made shows "Out of date" (text hash differs). The two embeddings are filled only when Similar posts is on.
- **Phase 2, the context:** `Memory\Context` builds the "Earlier in the book" block with no AI call: the spine (every chapter in a line), the ideas of the 3 chapters most like the new source (by summary embedding when there is one, else the newest), what earlier chapters left open, the author's notes, and the last 120 words of the last chapter. When the book has notes, a new run starts with a platform step **Context** (before Plan); its text can be edited while the run waits. Plan and Draft receive it in the user message inside `<earlier>` tags (after the cached part of the prompt), and `rules.md` tells the AI to use it only to stay consistent and to point back.
- **Book map:** in the right panel ("Book map: what the book remembers"): per chapter the summary, ideas, open threads and the creator's notes, editable, with **Save notes**, **Make again**, and **Make notes for every chapter without** (chapters saved before this existed).
- **Not built yet:** references as link tokens (phase 4), checks (phase 5), chunks and vector search (phase 6). A revision of an existing draft does not get the context step (the first draft already followed it).
- **Code:** `app/Books/Memory/{Digester,Context}`, `Steps/ContextStep`, `DigestChapterJob`, `BookMemoryController`, `public/js/books-memory.js`, `resources/prompts/tasks/digest.md`. **Tests:** `BookMemoryTest`.

## Built (2026-12-07): phases 3 to 6, the book memory is complete
- **Phase 3 (concepts, threads):** done in phase 1 as `meta.concepts` and `meta.threads`, shown and editable in the Book map. A separate "used in" table was not needed.
- **Phase 4, references as links:** the Context block gives each chapter a token (`{{ch:<chapter id>}}`) and tells the AI to point back with it and never type a number (also a line in `rules.md`). `Memory\ChapterRefs` turns each token into "chapter N" (`פרק N` in Hebrew, `books.labels.*.chapter`) in the print view, EPUB and Word, using the order at export time, so moving chapters never breaks a reference. A token for a chapter that is gone is dropped. On screen a token shows as a blue "→ chapter" mark.
- **Phase 5, checks (plain code, no AI):** `Memory\Checks`, part of the Check step when the book has notes. It warns when 20% or more of the draft's 5-word phrases are already in an earlier chapter ("repeats chapter N"), and when a token points at no chapter. It also counts the threads still open (data only, not shown yet).
- **Phase 6, retrieval:** table `book_chunks` (chapter paragraphs with embeddings, not exported), filled by the Digester when Similar posts is on (`Memory\Chunks`). The Context block adds "Passages from earlier chapters that may connect": the 3 paragraphs nearest to the new source, if they are close enough (`books.chunk_threshold`, 0.3).
- **Tests:** `BookMemoryTest` (tokens and export, repeated phrases, passages by meaning).
