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
