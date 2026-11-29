DECISIONS.md

Project: AI Builds My Website (Laravel + MySQL + Gemini) Author: Yuvraj Singh, 29 Nov 2026

How I worked

I was new to PHP and Laravel, so I built this in small stages and tested each one before moving on: database, form and upload, reading sources, Gemini, review screen, website, edit and publish. I used an AI assistant to guide me step by step. I ran and tested every part myself and I can explain each file.

The main idea

The golden rule is "never invent facts", so the AI is never trusted on its own. Code and the owner check everything:

The AI only extracts facts from the sources, and every fact must carry an exact quote.
My code checks that the quote really exists in the source. If not, the fact is dropped.
The owner confirms every fact before anything is written.
The AI then writes only a short headline, tagline and about text from the confirmed facts. Services, prices and contact details are copied by code, so the AI cannot change them.
Key choices and why
Choice Why Trade-off
Facts first, writing second Keeps the golden rule. The site is never written from raw scraped text. One extra review step for the owner.
Quote check on every fact Catches invented or mixed-in details. It can drop a correct fact if the AI rewords it (for example it dropped an address that had the city added). The owner can type it in.
Number check on AI text The AI text may not contain a number that is not in the confirmed facts. A real number written in words would not be caught.
Code copies services and contact A price or phone number can never be changed by the AI. The AI cannot polish these sections.
Owner picks between options Same-name businesses and conflicting values (two phone numbers) are shown with their source. The app never guesses. More clicks.
Instagram, Facebook, LinkedIn and Google are not scraped They block robots. The source is marked blocked and the owner pastes the details. Needs a manual paste.
File text is data only Text from files and pages goes to the AI inside a fenced block, with a rule to ignore any commands in it. The AI can only return fixed fact fields, and each fact needs a quote. I tested a file that told the AI to invent awards and change the phone number. Nothing happened. A fake number written as plain text in a file still shows up as an option. It is labelled with its source and the owner decides.
One error type for every AI failure GeminiClient retries on 429, 500 and 503, then throws one AiUnavailableException. The user sees a friendly message, saved data stays, and the failure is written to generation_logs. No automatic retry later. The owner presses the button again.
Model name in .env (gemini-3.5-flash-lite) The latest alias hung when I tested it, and the 2.5 models returned 404 for a new key. I tested a few and pinned one that was fast and worked. It can change without touching code. Google may retire this model too.
Search with DuckDuckGo's plain page, no key Free, and no extra account. Gemini's built-in Google Search was not reliably available on the free tier for new models. It depends on DuckDuckGo's page layout. If it fails, the owner pastes details.
No login, private token link Keeps the scope small. Each project has a long random token in its address. Anyone with the link can edit the project.
No background queue One less process to run on XAMPP. A page can take up to a minute while the AI works. The browser waits.
Blade and plain CSS No npm or build step, so less can break. Basic design.
Public link is /s/{slug} on the same app Publish and unpublish work with no hosting cost. The slug has a random ending so other sites cannot be guessed. The link is public only if the app itself is reachable.
Link safety check Links that point to private network addresses are refused. None that matter here.
Uploads stored on disk, path in MySQL Normal way to handle files. Only PDF, TXT, JPG and PNG up to 5 MB. Photos are stored but not read.
How the edge cases are handled
Case What happens
Several businesses with the same name Web results are shown as options. The owner ticks the real pages and the rest are deleted.
Sources disagree Both values are shown with their source. The owner picks one, types their own, or leaves it out.
Social sites block scraping The source is marked blocked and a paste box asks the owner for the details.
Instructions hidden in files File text is treated as data and every fact needs an exact quote. Tested with a file that asked for fake awards.
AI is down or fails Retries, then a friendly message. Saved data stays and the owner can retry. Failures are logged.
What I cut
Login and user accounts (a private token link is used instead)
Themes and templates (one clean layout)
Image generation (uploaded photos are only stored)
Custom domains and real hosting
Background queue
OCR for scanned PDFs, and reading photos
Version history for edits
Automated tests (I tested each stage by hand)
Laravel's AI SDK and any paid search
Known weaknesses
The quote check can remove a correct fact when the AI rewords it.
AI text can drift by a word, for example "freshly baked" when the facts only said "breads". The owner can edit any text and regenerate one section.
Web search can fail or be blocked. The owner can then paste details.
Anyone with a project link can edit that project.
Page text and pasted text are stored in the database as raw_text.
What is next
Deploy to a host so the public link works from anywhere.
User accounts, so only the owner can edit.
A background queue with a progress screen.
OCR and reading photos.
Automated tests for the quote check, the number check and the five edge cases.
More sections, and a theme choice.
