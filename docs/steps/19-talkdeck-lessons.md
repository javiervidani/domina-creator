# Step 19 (backlog): connect to TalkDeck, the lesson maker

**Status: backlog, concept only. Added 2026-12-05 (owner request). Nothing decided, nothing built.**

## The idea
Send content from this platform (a book chapter, an article, a post, a YouTube transcript) to the owner's TalkDeck app and get back a **talking slide lesson**: slides, a voice reading each slide, and a player. The creator turns what they already wrote and said into a lesson, with one button.

## What TalkDeck offers (from the tools Claude was given for it; verify against TalkDeck itself)
- A lesson is slides plus a voice per slide plus a player. Slides can be added one by one, or a whole lesson can be created from text or imported from a written plan. A lesson is built in the background (a job to poll), can be previewed with a link, narrated, given a quiz, tagged, published, and exported to Markdown or PDF.
- It has a list of voices and a language setting. Hebrew support and the voices for it must be checked.

## Open questions (the owner decides before anything is built)
1. **How do the two apps connect?** TalkDeck's own API with a key per creator, or a shared service account of the owner. Where is the key stored (encrypted, like the AI keys)?
2. **What is sent?** A chapter, a collection of chapters (a whole book as a course), a transcript. One lesson per chapter, or one lesson for a selection.
3. **Who writes the slides?** TalkDeck from the text (`lesson_from_text`), or this platform with its own AI step (a Slides step: split a chapter into slide points, keep the creator's words, no invented facts), then sent as a plan.
4. **Voice and language:** which voice by default, and Hebrew narration quality. Narration costs money on TalkDeck's side: who pays, and a confirmation before anything paid.
5. **What comes back:** the lesson link shown in the chapter, status of the build, a preview. Is the lesson stored only at TalkDeck?

## Rules (carried over from the rest of the platform)
- Nothing is sent without the creator's click, and nothing paid runs without their yes.
- The creator's text goes to TalkDeck only when they press the button; the privacy page must say so.
- Keys and tokens are encrypted, never in the repo, never exported.
- A lesson made from a chapter links back to it; the chapter is never changed by the lesson.

## Rough shape if built (not a plan yet)
A "Make a lesson" action on a chapter in Books and on a post, a small settings card for the connection, a queued job that sends, polls the build and stores the lesson link, and the link and status shown next to the chapter.

## Related
`docs/steps/18-book-from-content.md` (chapters), `docs/steps/16-youtube-and-transcripts.md` (transcripts), `docs/steps/15-ai-suggestions.md`.
