<?php

// Numbers and wording for the Books page. Change them here, not in the code that uses them.
return [
    'min_pages' => 45,          // the minimum the progress bar counts toward (chapters only)
    'front_back_pages' => 7,    // title, copyright, contents, introduction, about the author, closing
    'words_per_page' => 400,    // A4, 12 pt, 1.5 line spacing
    'chapter_overhead_pages' => 0.5, // each chapter starts a new page and ends on a part page
    'lengths' => [2, 3, 5],     // "about N times longer" choices
    'chapter_words' => ['min' => 400, 'max' => 1500],
    'max_sources' => 10,        // posts that can be joined into one chapter
    'max_source_words' => 1500, // longer than this is a lecture or podcast: a different flow, not built yet
    'history_pairs' => 3,       // earlier asks and drafts sent back to the AI so it can revise
    'embedding_model' => 'text-embedding-3-small', // OpenAI; used only to find similar posts
    'embedding_dims' => 384,      // smaller than the default 1536: cheaper to store and to compare, enough for posts
    'related_threshold' => 0.45,  // how alike two posts must be to be suggested together (0 to 1)
    'chunk_threshold' => 0.3,     // how close a paragraph of an earlier chapter must be to be shown to a new chapter
    'related_pool' => 400,        // newest posts looked at when suggesting groups
    'outline_pool' => 150,        // newest posts (my voice first) the AI is shown when it proposes an outline
    'outline_ui_limit' => 3000,   // posts the outline screen can place
    'outline_groups_full' => 60,  // groups the AI sees with two example posts
    'outline_groups_short' => 120, // further groups, one line each
    'outline_loose' => 200,       // single posts, title only
    'piece_words' => 200,         // size of a piece of a long text or transcript
    'piece_max' => 60,            // pieces kept of one source
    'rag_top' => 6,               // passages from the whole archive added to a chapter made from the outline
    'rag_threshold' => 0.35,      // how close a passage must be (0 to 1); below it nothing is added
    'rag_chars' => 500,           // each passage is cut to this (every word is paid for in the plan and the draft)
    'outline_max_chapters' => 20,
    'outline_max_posts' => 30,    // posts joined into one planned chapter
    'daily_drafts' => 40,       // protects the creator's key
    // Headings of the pages the platform adds around the chapters, in the book's language.
    'labels' => [
        'he' => ['chapter' => 'פרק', 'contents' => 'תוכן העניינים', 'intro' => 'הקדמה', 'about' => 'על המחבר/ת'],
        'en' => ['chapter' => 'chapter', 'contents' => 'Contents', 'intro' => 'Introduction', 'about' => 'About the author'],
    ],
    // Added to the Plan and Draft prompts when several posts are joined into one chapter.
    'join_rule' => "The source is {count} separate posts, separated by lines of ---. Weave them into ONE chapter: find what connects them, put the ideas in an order that flows, merge points they share instead of repeating them, and write transitions between the parts. It is one chapter with one voice, not {count} posts one after the other.",
    // Added to the Plan and Draft prompts when "Book style" is on (the default).
    'social_rule' => "The source is a social media post, and a chapter in a book is read in a different way. Do not keep the post's hook (the opening line or question written to stop the scroll) as it is: turn it into a natural opening of the chapter, or leave it out. Do not keep hashtags, emojis, mentions or calls to action (like, share, comment, follow, 'write to me', 'link in bio'), and do not speak to 'followers' or 'the audience': speak to the reader of the book.",
    // Phrases the Check step looks for in a draft, as signs the post's calls to action came through.
    'cta_phrases' => ['link in bio', 'follow me', 'share this', 'in the comments', 'לינק בביו', 'שתפי', 'שתפו', 'כתבי לי בתגובות', 'כתבו לי בתגובות', 'עקבי אחריי', 'עקבו אחריי'],
    // The two kinds of book. A new kind is a file in resources/prompts/types, an entry here and (if it has its own refine actions) a task file.
    'default_type' => 'teaching',
    'types' => [
        'teaching' => ['label' => 'Teaching guide', 'description' => 'Lessons the reader can apply: an explanation, an example, an exercise.',
            'extras' => ['exercise', 'takeaway'],
            'quick_prompts' => ['Add a concrete example', 'Add a short exercise the reader can try', 'Write a stronger opening paragraph', 'Simplify the language', 'End with a key takeaway']],
        'story' => ['label' => 'Personal story', 'description' => 'Your own path: moments, what they meant, what changed.',
            'extras' => ['reflection', 'scene'],
            'quick_prompts' => ['Open with the moment itself', 'Add what this meant to me', 'Slow down on the turning point', 'Keep it simple and honest', 'End with what changed']],
    ],
];
