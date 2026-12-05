# Step 21: the outline of the automatic book (first part)

**Status: built 2026-12-05, checked locally (PHPUnit on PostgreSQL 16, and the screen with Playwright against fake data). Not tried live.**
Mockup: the Book Outline Approval artifact. Flow: the Book Flow Map artifact.

## What it does
The creator opens **Books, Plan the whole book**. One AI call reads the posts and proposes a book promise and 4 to 12 chapters. Each chapter has a title, a one-line brief, the posts it is made from, and a treatment (Keep, Develop, Restructure). The creator edits everything, then presses **Approve the outline**. Nothing is written as a chapter.

## Not built (next parts, in this order)
1. The unattended chapter loop (each approved chapter runs Context, Plan, Draft, Check, save, digest), with a cost cap, a stop button and a review queue.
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
- Tests: `tests/Feature/BookOutlineTest.php` (3).
