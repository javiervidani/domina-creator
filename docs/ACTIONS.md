# Actions list (2026-11-24)

Who: **Owner** = needs you (server, accounts, live tests). **Claude** = code or docs I can do when you say. Tick as you go.

## 1. Server and settings (Owner)
- [ ] Cron `schedule:run` every minute (scheduled syncs, refreshes, purges). The cron is also what keeps **Books runs going in the background** (`flows:advance` every minute) when the page is closed. A queue worker is only needed for jobs the scheduler queues (`accounts:sync-due`, token refresh); buttons on the pages (sync now, publish, AI, transcripts, Books) run right after the response without one.
- [ ] `.env`: `APP_NAME=domina-creator`, `MAIL_*` (password reset, later notification emails), `PG_DUMP_BINARY` and `PG_RESTORE_BINARY` if not on the PATH.
- [ ] Keep a safe copy of `APP_KEY` outside the server (encrypted data and backups cannot be read without it).
- [ ] Rotate the ops token (it was shared in chat). Record the deployed commit so `/ops/health` stops saying `unknown`.
- [ ] Remove the temporary Instagram token form (you said you would). Do not leave it once other creators connect.
- [ ] Backups are paused. When ready: set `BACKUPS_ENABLED=true`, run `creators:backup` once by hand, check a file appears, and copy `storage/app/private/backups` off the server (or use Plesk backup).
- [ ] When the work is merged, switch the Plesk Git branch back to `main`.
- [ ] Run `php artisan test` and Pint on a machine that can install the dev packages and paste the failures (never run so far).
- [ ] Privacy page: review the draft and add your contact email.

- [ ] Run `creators:check` on Plesk once and paste the table here (every creator should show their own schema and role, `ok`).

## 2. Accounts and approvals (Owner)
- [ ] Meta approval so other creators can connect Instagram (today only your account works).
- [ ] Google verification for YouTube so other creators can connect. Until then the sign-in expires about every 7 days (reconnect) and only listed test users can connect.
- [ ] Telegram: keep the test channel. After testing, put the target back to **Review first**.

## 3. Live checks still open (Owner)
- [ ] Telegram **Auto** mode: new Instagram post, Sync now, it is sent without approval (test channel only).
- [ ] Step 3: password reset email (needs `MAIL_*`).
- [ ] Step 5: the scheduled pull and a real `source_changed` (edit a post here, then change it on Instagram).
- [ ] Step 7: autosave after reload, History, Combine with sources, Compare.
- [ ] Step 9: the setup wizard from the start (use a second test account).
- [ ] Step 11: put a collection embed on a site of yours. There is no connector for this: paste the iframe code into any page (a WordPress "custom HTML" block works), and add that site under Allowed sites.
- [ ] Step 13: Settings, Data, Export my data: open the zip in Excel and check Hebrew.
- [ ] Step 14: the kept picture also reaches Telegram (it is uploaded, not linked).
- [ ] Step 17: "In my style" Rewrite with a saved guide, compare with it unticked, and check the panel names what was used. Try a larger OpenAI model (Test key, then pick from the list).

- [ ] Related posts: Settings, AI keys, turn on Similar posts (needs the OpenAI key), then Books, Index now, tick a post and look at the suggestions and Suggest groups. Does the 0.45 threshold feel right for your posts (`related_threshold` in `config/books.php`)?
- [ ] Book memory: run `php artisan creators:migrate` after deploy. Save a chapter, open Book map in the right panel and read the notes. Start a new chapter: a Context step shows what the AI will be told about the earlier chapters. Do the notes read right in Hebrew? Press Make notes for every chapter without for chapters you saved earlier. Then: ask a new chapter to refer back (a blue "→ chapter" mark appears; Print view shows "פרק N"), move a chapter and re-check the number, and with Similar posts on look for the "Passages" part in the Context step. Run `creators:migrate` again for `book_chunks`.

## 4. Next features (Claude, when you decide)
- [ ] **Speech to text** (BACKLOG, owner is still thinking about the flow, 2026-11-25). Idea so far: hosted Whisper with the creator's own key; Instagram videos sent by their link (short reels fit about 25 MB); YouTube videos with no captions by a "Transcribe a file" upload (no downloading from YouTube); audio never stored; the result lands in the Transcript card.
- [ ] **Style retrieval** (step 17 part 3): examples picked by topic with pgvector. Only worth it with a large library. Needs the extension check described in `docs/steps/17-my-style.md`.
- [ ] **Email**: send the notification emails (choices already saved) and the day-60 export link. Needs `MAIL_*` first.
- [ ] **Team invites** with roles (Settings, Team says "later").
- [ ] **Keep Telegram copies working when the bot or chat changes** (today the old copy says "not connected any more"; Remove is the way out).
- [ ] Publishing to YouTube (update title or description of your own videos) and other networks.
- [ ] Carousels: all pictures, not only the first.
- [ ] Optional: S3-compatible storage for kept pictures, Google Drive or Box copies of backups.
- [ ] **Books, first flow and the background runner built (2026-11-29): test it live**, in Step by step and in Auto, and once with the page closed (start an Auto run, close the tab, come back after two minutes; needs the cron). Then check the export on your own devices: open the Word file in Word, the EPUB in an e-reader (or run epubcheck), and the print view saved as PDF. After that: the lecture flow. See `docs/steps/18-book-from-content.md`.
- [ ] ~~A book from the creator's content~~ (replaced by the line above) (idea 2026-11-25, see `docs/steps/18-book-from-content.md`, concept only).
- [ ] **Connect to TalkDeck (lesson maker)** (BACKLOG, owner request 2026-12-05, see `docs/steps/19-talkdeck-lessons.md`, concept only): turn a chapter, an article or a transcript into a talking slide lesson.
- [ ] **Automatic book** (BACKLOG, owner idea 2026-12-05, flow in the Book Flow Map artifact): select content, themes from embeddings, one AI call proposes the chapter titles, the creator approves the outline once, then every chapter is made in turn (Context, Plan, Draft, Check, save, digest). Treatments per chapter: keep, restructure, develop. Gaps: bottom-up search of the creator's own sections first, then ask the creator; never invent. Needs a clean rebuild of the `book_*` tables with sections and an outline table (the owner allowed dropping them with their data; do it in one clean migration set, not more migration files), and import of existing articles and lessons.
- [ ] **Automatic book, outline built (2026-12-05): test it live.** Books, Plan the whole book, Propose an outline (needs the queue running and an AI key). Check the titles in Hebrew, edit, move, merge, drop, add an unplaced post, Approve. Then press **Make the next 2 chapters** and read them: check the order, the earlier-chapter references, the gaps marked Needs you, and Stop. The queue or the cron (`flows:advance`) must be running. Next: a review queue page, gap filling (`docs/steps/21-book-outline.md`).
- [ ] **Outline from the whole archive (2026-12-05): test it live.** Settings, AI keys, Similar posts ON; wait until the Books page shows no posts waiting (long posts and transcripts are indexed after the posts; the queue or cron must run; the migration `2026_12_11_000001_create_source_chunks` runs on deploy). Then Books, Plan the whole book, Propose again: the line under the promise should say the AI read all posts. Chapters already made are kept.
- [ ] **Chapters from the whole archive (2026-12-05): test it live** with 2 chapters: open a made chapter, History shows "also drew on CNT-...". Check that nothing is copied word for word and that the cost stays low (Settings, use of your keys).
- [ ] **Choice: by title or by RAG** (BACKLOG, owner 2026-12-05, test on Monday): an option to pick how the outline and the chapters find their material, the earlier way (the chapter's own posts and titles) or by RAG over the whole archive. Today RAG is always used when Similar posts is on.
- [ ] **Chapter opens inside Books** with a "Back to the book" button (today a chapter link opens the Library editor).
- [ ] **External documents and context** (LATER PHASE, keep in mind): ask the creator per book whether outside documents may be used; off by default; they are sources marked external and are cited, never passed off as the creator's own. Open: copyright and permission, citing, whether outside text may fill a gap.
- [ ] **Library UX, next parts** (BACKLOG, owner 2026-12-05, mockup in the Library Two Tabs artifact; the two tabs Posts and Book are built): a goal bar with the next action; stages as the main filter (New, In work, Ready, Used in the book); quick triage of new posts (Keep, Use for the book, Archive); an `archived` flag and Archive view; duplicate check from the embeddings; Filters behind one button; the Book tab later also holds the outline, sections, review queue and external documents.
- [ ] **Edit a saved chapter paragraph by paragraph inside Books** (BACKLOG, owner 2026-12-05): the same paragraph actions as a draft (Expand, Shorten, Rewrite, Apply, Undo) on a saved chapter, before the whole chapter is changed. Best built together with the sections rebuild. Today Rewrite or Shorten with AI in the editor opens the request first (instruction, my style) and changes the whole text only after Apply.
- [ ] Tag removal and a tag filter in the Library (offered earlier, not requested).

## 5. Rules to keep in mind
- Never put tokens, keys or real creator data in the repo, logs or tests.
- Deleting a workspace: export first. After the request the workspace is locked for 60 days, then erased with its pictures and backups.
- AI only suggests. Nothing is applied or published without a click.
