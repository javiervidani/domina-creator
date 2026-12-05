# Step 18 (idea): a book from the creator's content

**Status: the first flow (post to chapter) is built 2026-11-29, with a background flow runner added the same day, and checked on a local PostgreSQL 16 with a fake AI answer; not yet tried live. Everything else below is still concept.** Speech to text is in the backlog meanwhile.

## Owner guidelines (2026-11-25), they decide the order of the work
1. **Bottom-up.** The creator develops **one post** into a chapter or article: extends it, goes deeper, saves it. After several articles they connect them into a book. So the unit is the article, and the book is built from finished articles.
2. **AI can deepen a post.** If a post is a subject that can be expanded, AI completes it, makes it deeper and adds more words. Suggestion only, as in steps 15 and 17.

### What this means in practice
- **Develop into an article:** a button on a post creates a new draft (kind `article`) with the post as its source, so the original is untouched and the link back is kept (Combine's source parts already do this). The creator writes in it, uses History, tags it, and it appears in the Library under an **Articles** filter.
- **Expand with AI:** a third action next to Rewrite and Shorten, same panel (diff, Apply or Dismiss, History first, daily cap, My style, instruction box). Options: how much longer (about 2x, 3x or a target number of words), and whether to use the transcript or related posts as context. Rules for the prompt: explain, give structure, add questions and examples that follow from the post; **do not invent facts about the creator's life or work**; where a personal story would help, leave a marked placeholder for the creator to fill.
- **Book builder** comes after: choose articles, order them, front and back matter, export.

## Revised phases
1. **Article and Expand:** kind `article`, Develop button, Library filter, Expand action. Usable on its own, no book needed.
2. **Book builder (no AI):** books and ordered items from articles, export (print view, EPUB, DOCX).
3. **AI around the book:** outline from the articles, transitions, introduction and closing; duplicate warnings.
4. **Polish:** table of contents, page numbers, cover.

## The idea
Turn what the creator already wrote and said (posts, YouTube transcripts, collections) into a book they can read, edit and export. The creator stays the author: AI only suggests, nothing is applied without a click (same rules as steps 15 and 17).

## Concept
- **Raw material:** post texts, transcripts of lectures, collections and tags (themes), posts marked "my voice" (the style).
- **Posts are not chapters.** Posts are short, repeat themselves and depend on their day. A book needs an order, one voice, no duplicates, transitions, an opening and an ending.
- **Three kinds of book** (pick one first):
  1. *Compilation*: each post is a page or a short piece, grouped by theme, almost no rewriting (a book of reflections).
  2. *Thematic*: chapters by theme, each chapter merges several posts into flowing text in the creator's style.
  3. *Course or lecture book*: a transcript becomes a chapter, restructured and cleaned (needs the most AI and the best transcripts).
- **Flow:** Collect, Organise (chapters), Outline, Draft each chapter, Edit, Front and back matter, Export.
- **Size check:** a post is about 120 Hebrew words. 25 posts is about 3,000 words, a booklet. A 100 page book is roughly 25,000 words, about 200 posts, or several lecture transcripts (a 30 minute lecture is about 4,000 words). Transcripts are what makes a real book possible.

## Practical design (reuse what exists)
- **Chapter = a Content.** The editor, History, Combine (sources in order), AI Rewrite and Shorten, My style and transcripts all work on it unchanged.
- New tables in the creator schema: `books` (title, subtitle, author, language, direction, status) and `book_items` (book, position, kind: chapter | front | back | divider, content id or own text). Collections already give ordering and can seed a book.
- **Export:** start with what needs no heavy software: a clean print view (browser Save as PDF, with right-to-left support), EPUB (a zip of XHTML we can write ourselves, `dir=rtl`, `lang=he`) and DOCX (publishers and self-publishing sites accept it; check the library's Hebrew right-to-left support before choosing). PDF libraries differ a lot in Hebrew; test before choosing.
- **Pictures:** text first. Kept pictures are 640 px, too small for print. A cover is an uploaded image for now.

## Phases
1. **Manual builder (no AI):** create a book, add chapters from the Library or a collection, reorder, front and back matter, export print view, EPUB and DOCX.
2. **AI helpers (suggestions only):** propose an outline by theme from the selected posts; merge several posts into one chapter draft in My style; write a transition, an introduction or a closing; flag duplicates.
3. **Polish:** table of contents, page numbers, templates, cover, notes on ISBN and self-publishing.

## Risks and rules
- AI can change meaning or invent: keep the post's facts, show a comparison, History first (already how step 15 works).
- Hebrew typography: punctuation at the start or end of right-to-left lines, quotes, numbers and nikud need testing in every export format.
- Rights: the creator's own words only; quotes of other people need their permission. The platform does not check this.
- Cost: AI per chapter is small at today's prices; the daily cap from step 15 applies.
- A book is creator data: it goes with the history at day 60 and is in the CSV export.

## Open questions for the owner
1. Which kind of book first: compilation, thematic or course?
2. For print, an ebook, or a PDF to share?
3. How much should AI write, and how much should stay the creator's own words?
4. Is a first booklet from the 24 marked posts a good test, or wait for transcripts?

## Built (2026-11-29): the first flow, post to chapter
- **Books** tab: one page, three parts (`/books`). Left: the creator's posts (search, My voice first) with Use, prompts (five quick ones plus the saved instructions from Settings, My style), "In my style" and the length (2x, 3x, 5x). Middle: the chat. Right: the book, with the progress bar toward 45 pages (plus 7 front and back pages) and the chapters. On a phone the three parts are three tabs.
- **Flow:** pick a post, send a request, the AI drafts a chapter (gaps for the creator's own stories are written `[[note]]` and shown highlighted), later requests revise that draft (the last 3 earlier drafts are sent back), **Save as chapter** (optionally after Edit text). A saved chapter is a Content with kind `article` and status `draft` (so the editor, History and Rewrite work on it, and the Library has an **Articles** filter), ordered in the book. Move up or down, or take it out of the book (the text stays in the Library). The source post is never touched.
- **Flexible parts:** prompts are text files in `resources/prompts` (`rules.md`, `tasks/expand.md`) assembled in layers by `PromptBuilder` (rules, task, style, instruction); numbers and wording in `config/books.php`; `SourceProfile` and `Flows` choose the flow from the text (a text over 1,500 words is told it is a lecture and the lecture flow is not built); `AiClient::converse()` sends a whole conversation to Claude, OpenAI, Grok or Groq.
- **Code:** `BooksController` (page, `/books/state`), `BookChatController`, `BookChaptersController`, `BookDraftJob`, `ChatContext`, `ChapterSaver`, `BookStats`, `public/js/books.js`, migration `2026_11_26_000001` (`contents.kind`, `books`, `book_chapters`, `book_drafts`).
- **Found while testing:** jobs sent with `afterResponse()` run right after the response inside the web process, not on a queue worker, so none of the AI features need a worker. The server's PHP time limit applies: the jobs ask for 180 seconds, and a draft still pending after 4 minutes is shown as failed. Messages that said a worker was needed were corrected.
- **Not built yet:** export (print view, EPUB, Word), front and back pages, the lecture flow (clean, outline, chapters), speech to text, AI help for the outline and transitions, several books, Develop-further from a saved chapter inside the chat.

## Built (2026-11-29, later): the flow runner (agile control, background)
- **A run** is one pass of the flow over a post: steps **Plan** (AI), **Draft** (AI, follows the plan), **Check** (platform: gaps left, length against the target, foreign-language words; it warns, never changes the text). A request that follows an earlier draft revises it and leaves the plan out. Tables `book_runs`, `book_run_steps` (migration `2026_11_29_000001`), `book_drafts.run_id`.
- **Modes:** the switch in the chat header. **Step by step** (default, remembered) stops after every step and waits for **Continue**; the plan can be edited first, and **Redo this step** and **Skip the plan** are available. **Auto** runs on its own, with optional "pause after: Plan, Draft". **Stop** works at any time and keeps what was done. The AI never saves a chapter: Save as chapter stays the creator's press.
- **Background:** `FlowRunner` moves a run one step at a time under a lock. Three things drive it, and any one is enough: the open page (nudges every 2.5 seconds), `AdvanceRunJob` right after each request, and the scheduled command **`flows:advance` every minute**, which finishes any running run in every workspace with the page closed. It needs only the `schedule:run` cron, no queue worker. A step stuck "running" (a request killed by the time limit) is retried once, then failed.
- **Flows as data:** `Flows::STEPS` and `Flows::FLOWS` list the steps and the flows; a step is a small class in `app/Books/Steps` (`PlanStep`, `DraftStep`, `CheckStep`). Prompt files: `resources/prompts/tasks/plan.md`, `expand.md`. A new step or flow means a class or a file and one entry, not a rewrite.
- **Checked** on a local PostgreSQL 16 with fake AI answers: step mode pauses at each step and the edited plan reaches the draft request; auto runs through; auto with a pause; failure (key masked) then Redo completes; Stop is final and the background command leaves a stopped run alone; a locked run is left alone; a stuck step is retried; the background command finishes a run with no page open; skip the plan. A bug the test found: a new run's status was not loaded, so a run started from the page would not have been pushed (fixed).
- **Daily limit:** 40 AI calls a day (a draft or a plan each counts).
- **Not built:** work on one paragraph (the Refine step), a task picker (Rewrite, Shorten, Continue, Fix grammar), a Mixed mode beyond "pause after", owner-editable flows and prompts, the lecture flow, export.

## Built (2026-11-30): Refine a draft (control on the text)
- In the draft card every **paragraph** has actions: **Expand, Shorten, Rewrite, Add an example, Remove**. Under the draft: **Continue writing** (one or two new paragraphs at the end) and **Fix grammar** (the whole text, nothing else changed). An optional **note** applies to the next AI change ("warmer, with a question").
- The AI only proposes: the suggestion appears under its paragraph (or at the end) with **Apply** and **Discard**. The text changes on Apply, the text from before is kept, and **Undo last change** puts it back. **Remove** needs no AI and is undoable the same way. One change at a time; a saved chapter is not refined (edit it in the editor).
- **Edit text** saves the creator's hand edits on the draft when they press **Done editing**, so the AI works on their version.
- Code: `Refiner` (paragraph split, request, generate, apply, discard, undo), `RefineJob` (right after the response, like the other AI jobs), `BookRefineController`, six prompt files `resources/prompts/tasks/refine_*.md`, `public/js/books-refine.js`, migration `2026_11_30_000001` (`book_refinements`). Counts toward the daily 40 AI calls. A change pending for more than 4 minutes is shown as failed.
- Checked on a local PostgreSQL 16 with fake AI answers and in a real browser: proposal changes nothing until Apply, Apply, Undo, Remove, Continue, a second change refused while one is pending, an AI failure (message, Discard), a saved draft refused, hand edit kept, Save as chapter, no JavaScript errors.
- **Not built:** refining runs in the background with the page closed (this is interactive, it needs the page), selecting part of a paragraph, owner-editable prompts, the lecture flow, export.

## Built (2026-12-01): export and the front and back pages
- **Front and back pages:** the "Front and back pages" box under the chapters: title, subtitle, author, introduction and about the author (blank lines separate paragraphs). Saved on the book (migration `2026_12_01_000001`). Page headings are in the book's language (`config/books.php` labels: Hebrew "תוכן העניינים", "הקדמה", "על המחבר/ת").
- **Export:** three buttons in the top bar. **Print view** opens a clean right-to-left A4 page (one chapter per page start, contents list) to print or save as PDF from the browser. **EPUB** is written by hand (EPUB 3: title page, contents, introduction, chapters, about; `dir="rtl"` and `page-progression-direction="rtl"`). **Word** is written by hand (right-to-left paragraphs and runs, Hebrew font and size, one chapter per page, a plain contents list). All three come from one `BookManuscript`, so they always agree. No package was added.
- **Gaps:** if chapters still hold `[[gaps]]`, the page asks before exporting and the file shows them as written (the print view highlights them and warns); only the creator can fill them.
- **Checked** on a local PostgreSQL 16 in a real browser: details saved and kept after a reload, each button downloads (`book-<date>.epub`, `.docx`) or opens the print view, the gap warning appears. The Word file was converted by LibreOffice and read back (Hebrew right to left, punctuation and English words in place, special characters escaped); the EPUB parts are well-formed XML with the mimetype first and stored; the print view made a 6 page A4 PDF with the right text and order. **Not checked:** Word itself, an e-reader, and the official EPUB validator (epubcheck) were not available here.
- **Not built:** real page numbers and a clickable contents in Word, a cover image, fonts and layouts to choose from, PDF made on the server (use the print view), several books, the lecture flow.

## Built (2026-12-02): Book style and the phone layout (owner feedback)
- **Book style** (Options, on by default, remembered): a post is written to stop the scroll, a chapter is not. Before the AI sees the post, `SocialCleanup` removes hashtags, mentions, emojis and link-in-bio lines. The Plan and Draft prompts add `social_rule` (config/books.php): turn the post's **hook** (the opening line or question) into a natural chapter opening or leave it out, drop calls to action (share, comment, follow, "write to me") and do not speak to "followers". The **Check** step lists anything left from the post (hashtags, emojis, call-to-action phrases). Off: the post is sent as it is and the rule is absent. Column `book_runs.strip_social` (migration `2026_12_02_000001`).
- **Phone layout:** no fixed-height boxes on a phone: the page scrolls, the three tabs stay at the top, the composer is a compact bar at the bottom (a one-line box, Send beside it, chips scroll sideways), the repeated chips are hidden, and picking a post or a tab scrolls to the chat. The paragraph actions are large, always visible rounded buttons (no hover is needed). Checked at iPhone 13 size in a real browser.
- **Checked** on a local PostgreSQL 16 with fake AI answers: both the Plan and the Draft request receive the cleaned source and the rule; Book style off sends the source unchanged without the rule; the Check step reports leftovers.
- **Not built:** a "Remove the hook" action for a paragraph already written (use Remove or Rewrite), and a separate setting for which devices to strip.

## Built (2026-12-03): a refresh keeps everything (owner feedback)
- **A refresh never calls the AI.** Runs, plans and drafts are stored in the database and the page only reads them back. The only things that start AI work are Send, Continue, Redo, Skip and the refine actions.
- **The server reopens the post you last worked on** when the page loads without one (`/books/state`), so the chat and its drafts are there at once. Before this the page forgot which post was selected and looked empty.
- **Typing is saved as it happens** (after a short pause, no AI involved): a hand edit goes to the draft (`PUT /books/drafts/{id}/body`), a plan edit to the run. A refresh in the middle of editing loses nothing.
- **The browser remembers** (localStorage, this browser only, nothing sent anywhere): the tab, "In my style", the length, and an unsent message. Book style and Step by step or Auto were already remembered on the server.
- Checked in a real browser: hand edit without Done editing, a typed message and the 5x choice survived two refreshes; the counts of drafts, runs and refinements in the database stayed the same and no AI-starting request was made.
- **Not remembered:** the scroll position, and the search box text.

## Built (2026-12-03): Use together, several posts into one chapter
- **In the Material panel** every post has a checkbox with the order of ticking (1, 2, 3). With two or more ticked, a bar says "N posts in this order" with **Use together** and **Clear**. **Use** on one post still works as before (the chapters tick-boxes are independent). Up to 10 posts (`books.max_sources`); together they must stay under 1,500 words.
- **One run, one chapter:** the posts are joined in the ticked order into one source (each cleaned by Book style first, separated by lines of `---`) and the flow runs **once**: one Plan and one Draft (2 AI calls, not 2 per post). The prompts get `join_rule` (config/books.php): weave the posts into ONE chapter, find what connects them, merge shared points, write transitions. The chat shows "N posts joined" and an opening line for the join; the plan step shows how they fit together and can be edited.
- **The chapter remembers all its sources** ("from CNT-3 + CNT-1 + CNT-2" in the book panel and in History); its title starts from the first post; the posts are never changed. Same set again revises the draft; a different set starts fresh with its own chat. A refresh reopens the same set.
- **Code:** `SourceSet` (ids, order, text, label, rule), `source_ids` on `book_runs`, `book_drafts`, `book_chapters` (migration `2026_12_03_000001`, rows made before are filled in with their single post), `FlowRunner::start(book, ids, options)`, the steps, `ChatContext`, `ChapterSaver`, `BooksController`, `BookRunsController` (takes `source_ids`), `public/js/books.js`.
- **Checked** on a local PostgreSQL 16 with fake AI answers and in a real browser (desktop and phone): the plan request holds the three posts in ticked order separated by `---`, cleaned, with the join rule; 2 AI calls in total; the draft and the chapter keep `3,1,2`; a different set starts a new plan; the page shows the badges, the bar, the joined chat; one post's chat is separate.
- **Not built:** "One chapter each" (a separate run for each ticked post), reordering the ticked posts after ticking, and joining more than 1,500 words.

## Built (2026-12-04): kinds of book (teaching guide, personal story)
- **Kind of book** (the "Front and back pages" box, with a one-line explanation; default Teaching guide; changeable any time, it affects new requests only): **Teaching guide** (lessons the reader can apply: why it matters, explanation, example, exercise or takeaway) and **Personal story** (first person, a moment, what it meant, what changed; never invented events, gaps for details only the author knows). Chosen for creators and mentors; a novel needs the AI to invent (against our no-invention rule) and a biography needs research, so they are not offered.
- **What the kind changes:** a prompt layer after the task in Plan, Draft and every refine action (`resources/prompts/types/*.md`, `PromptBuilder` layers: rules, task, kind, style, instruction); the quick prompts in the Material panel (five per kind); and extra per-paragraph refine actions that insert a paragraph **after** the chosen one: teaching **Add an exercise**, **Add a takeaway**; story **Add a reflection**, **Add a scene prompt** (a gap for the author's memory, not a written scene).
- **Flexible:** a new kind is a file in `resources/prompts/types`, an entry in `config/books.php` (`types`: label, description, extras, quick prompts) and, for its own actions, a `refine_*.md` task file. Column `books.type` (migration `2026_12_04_000001`).
- **Checked** on a local PostgreSQL 16 with fake AI answers and in a real browser: each kind's Plan and Draft prompt holds its own layer and never the other's; the four extra actions insert right after the chosen paragraph; switching the kind changes the quick prompts and the paragraph buttons and survives a refresh.
- **Not built:** pages around the chapters that depend on the kind (dedication, epilogue, "how to use this book"; the introduction and about boxes serve for now), a Check rule per kind, a kind chosen per chapter.

## Built (2026-12-06): Related posts
- **What it does:** under the Material search, "Similar posts" suggests posts like the ticked ones (with a % and **Tick these**), and **Suggest groups** shows themes with **Tick these N**. Reading it costs nothing: it compares stored numbers, no AI call.
- **Opt in:** Settings, AI keys, "Similar posts" (needs an enabled OpenAI key). Off by default: until it is turned on nothing is sent. The post title and text (without hashtags and emojis, first 2,000 characters) go to OpenAI `text-embedding-3-small` (384 numbers), once per post and again only if the text changes (sha1 of the cleaned text). New posts are indexed after a sync; **Index now** on the Books page does one batch at once and queues the rest.
- **Code:** `App\Ai\Embedder`, `App\Books\{Vectors, PostIndex, Related}`, `App\Jobs\IndexPostsJob`, `BookRelatedController`, `public/js/books-related.js`. Table `post_embeddings` (jsonb, in `CreatorExport::SKIP_TABLES`, rebuilt on demand). Numbers in `config/books.php` (`embedding_*`, `related_threshold` 0.45, `related_pool` 400).
- **pgvector later:** the column is plain jsonb and the comparison is done in PHP, fine for a few hundred posts. If the library grows, swap the column for `vector(384)` (check which schema holds the type: `public` is not in a creator's search path) and move `Vectors::nearest` into SQL.
- **Tests:** `RelatedPostsTest` (off by default, index once, re-index on change, similar and groups, a failed call explained).

## Rebuilt (2026-12-10): one migration for all book tables
The nine `book_*` migrations (create_books, book_runs, refinements, book details, strip_social, source_ids, book type, memory, chunks) were deleted and replaced by `create_book_tables`, which also adds the unused `book_outline` and `book_sections`. On a server that had the old tables, it kept the books and their chapters and dropped runs, drafts, refinements and notes (press "Make notes for every chapter without" in the Book map). `contents.kind` moved into the content tables migration.
