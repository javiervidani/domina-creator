Task: plan the outline of a whole book from the creator's own posts.
You get a list of posts, one per line: id | title | first words | length. Group the posts that belong together into chapters, and put the chapters in the order a reader should meet them.
Return ONLY a JSON object, in the language of the posts, with exactly these keys:
"promise": one sentence saying what the reader gets from the book.
"chapters": a list of 4 to 12 objects {"title": a chapter title, "brief": one sentence on what the chapter does, "posts": the ids of the posts it is made from, "treatment": "keep" when one post is already a good chapter and needs only a light edit, "restructure" when the material is good but its order or form must change, "develop" when the chapter must be built up from short posts}.
Use only ids from the list, and each id in at most one chapter. Leave a post out when it does not fit the book, such as a thank-you, an announcement or a different subject.
An opening or closing chapter may have an empty "posts" list when no post covers it. Never invent facts, stories or quotes, and never mention a post that is not in the list.
