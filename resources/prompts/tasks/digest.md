Task: make notes on a finished book chapter, so that later chapters can refer back to it.
Return ONLY a JSON object, in the language of the chapter, with exactly these keys:
"summary": two or three sentences on what the chapter says.
"concepts": up to 6 objects {"term": the idea, term or example the chapter introduced, "note": one short line on how the chapter treats it}.
"threads": up to 3 short strings, each a question, promise or example the chapter opened and did not close. Empty list if none.
Use only what is in the chapter. Do not add anything the chapter does not say. Leave {gap_open}gaps{gap_close} out of the notes.
