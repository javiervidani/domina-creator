# Step 21: the automatic book: outline, then the chapter loop

**Status: outline built 2026-12-05; chapter loop built 2026-12-05. Both checked locally (PHPUnit on PostgreSQL 16, the screen with Playwright against fake data). Not tried live.**
Mockup: the Book Outline Approval artifact. Flow: the Book Flow Map artifact.

## What it does
The creator opens **Books, Plan the whole book**. One AI call reads the posts and proposes a book promise and 4 to 12 chapters. Each chapter has a title, a one-line brief, the posts it is made from, and a treatment (Keep, Develop, Restructure). The creator edits everything, then presses **Approve the outline**. Nothing is written as a chapter.

## The chapter loop (built)
After approval the creator chooses **Make the next N chapters** (N is the cost cap; start with two or three). `Builder` takes the planned chapters in order. Each one is an ordinary auto run (Context, Plan, Draft, Check) started with the title, the brief and the treatment as the request (`Builder::TREATMENT`, plain wording). The finished draft is saved as a chapter with `ChapterSaver`, then the chapter's notes are made at once, so the next chapter reads them.
- A chapter with no posts, or posts too long together, is marked **Needs you** and does not use up one of the N.
- **Needs you** also marks a made chapter with gaps for the creator's own story, repeated phrases, social-post leftovers or foreign words (from the Check step). The row links to the chapter.
- A failure stops the whole build with the reason; **Try again** puts the chapter back to planned. **Stop** ends it at once; nothing half-made is saved.
- Made chapters are locked in the outline. A new proposal or a save keeps them and only changes the others; the outline cannot be changed while the book is being made.
- Driven by `BuildOutlineJob` (right after a request from the open page, which pings every 4 seconds) and by `flows:advance` every minute, so it goes on with the page closed. The daily AI limit (`daily_drafts`) still applies.
- State in the `outline_build` setting; `book_outline.status`: planned, running, saving, done, needs_you, failed.

## Not built (next parts, in this order)
1. A review queue page across the book (today the outline screen shows each chapter's state).
2. Gap filling: bottom-up search of the creator's own sections, then ask the creator, never invent.
3. Import of existing articles and lessons.
4. Sections (`book_sections`, not used yet).

## Code
- `app/Books/Outline/Outliner.php`: picks the posts (my voice first, newest, `outline_pool` 150), sends id, title, first 160 characters and length, parses the JSON answer (unknown ids dropped, a post in one chapter only, bad treatment becomes develop), replaces the outline.
- `app/Jobs/ProposeOutlineJob.php`: the call runs in the queue; the state (`proposing`, `ready`, `failed`, `approved`) is in the `outline_state` setting, the promise in `outline_promise`. A job that never reports back counts as failed after 10 minutes.
- `app/Http/Controllers/BookOutlineController.php`: page, data, propose, save (whole outline, validated), approve. An edit after approval asks for approval again.
- `resources/prompts/tasks/outline.md`, `public/js/books-outline.js`, `resources/views/books/outline.blade.php`, table `book_outline`.
- Config: `outline_pool`, `outline_max_chapters` (20), `outline_max_posts` (30 per chapter).
- Posts leave the platform only to the creator's own AI provider, as for a chapter.
- Tests: `tests/Feature/BookOutlineTest.php` (6: parsing, propose, saving, the builder with its cap and gaps, stop and locked chapters, the guards).
