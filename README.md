# AI Builds My Website

A Laravel app that turns what a business owner has (name, city, links, files) into a ready-to-publish website. The owner reviews every fact before any AI writes anything.

**Golden rule: never invent facts.** If the app is unsure, it asks the owner.

## How it works

1. The owner enters a business name and city, and optionally social links, a Google Business link and files (PDF, TXT, photos).
2. The app reads the files and links, and searches the web.
3. Web results are shown as options. The owner ticks which pages are really their business.
4. Facts (phone, email, address, hours, services, about) are pulled out as **pending**. Each one carries an exact quote that must exist in its source, otherwise it is dropped.
5. The owner reviews the facts. Conflicts (for example two phone numbers) are shown side by side and the owner picks the right one or types their own.
6. Gemini writes only the headline, tagline and about text, using **confirmed facts only**. Services and contact details are copied, never written by the AI.
7. The owner can edit any text, regenerate one section, preview, and publish to a public link (`/s/{slug}`).

Everything is stored in MySQL.

## Tech

- Laravel 13, PHP 8.3 or newer
- MySQL (XAMPP's MariaDB works)
- Gemini API (free key)
- Blade templates and plain CSS, no npm needed
- `smalot/pdfparser` for PDFs

## Setup (Windows with XAMPP)

1. Install XAMPP, PHP 8.3+ and Composer. In the XAMPP Control Panel start **MySQL**. If you want phpMyAdmin, also start Apache.
2. Create an empty database called `ai_website` (collation `utf8mb4_unicode_ci`) in phpMyAdmin.
3. Clone the repo and install packages:
   ```
   git clone https://github.com/yuviisntcoder/ai-builds-my-website.git
   cd ai-builds-my-website
   composer install
   ```
4. Create your environment file and the app key:
   ```
   copy .env.example .env
   php artisan key:generate
   ```
5. Open `.env` and check the database lines match your MySQL (the defaults are for XAMPP: user `root`, empty password).
6. Get a free Gemini key at https://aistudio.google.com and put it in `.env`:
   ```
   GEMINI_API_KEY=your-key
   GEMINI_MODEL=gemini-3.5-flash-lite
   ```
   Google renames and retires models often. If the model stops working, list the ones your key can use and put one in `GEMINI_MODEL`.
7. Create the tables and start the app:
   ```
   php artisan migrate
   php artisan serve
   ```
8. Open http://127.0.0.1:8000

No API keys are stored in the repo. `.env` is git-ignored and only `.env.example` is committed.

## Edge cases handled

| Case | What the app does |
|---|---|
| Several businesses with the same name | Search results are shown as options. The owner ticks the real ones. Nothing is guessed. |
| Sources disagree (two phone numbers) | Both are shown with their source. The owner picks one or types their own. |
| Social sites block scraping | Instagram, Facebook, LinkedIn and Google links are not scraped. The app asks the owner to paste the details. |
| Instructions hidden in uploaded files | File text is passed to the AI only as quoted data, with a rule to ignore any commands in it. The AI can only return a fixed set of fact fields, and each fact must quote the source. |
| AI is down or fails | The app retries on 429, 500 and 503, then shows a friendly message. All saved data stays and the owner can retry. Failures are logged in `generation_logs`. |

## Main files

- `app/Services/GeminiClient.php` calls Gemini, with a timeout, retry and one error type for every failure
- `app/Services/SourceReader.php` reads PDFs, text files and web pages, and blocks sites that stop scrapers
- `app/Services/FactExtractor.php` pulls out facts and checks each against its source
- `app/Services/WebSearcher.php` runs the web search (DuckDuckGo's HTML page, no key)
- `app/Services/SiteGenerator.php` builds the website sections from confirmed facts
- `app/Http/Controllers/ProjectController.php` the pages and actions
- `database/migrations/` the tables: projects, sources, facts, sections, generation_logs

## Known limits

- No login. Each project has a private random link.
- No background queue, so the browser waits while the AI works.
- Scanned PDFs are not read (no OCR). Photos are not read.
- Web search depends on DuckDuckGo's page layout and may be blocked sometimes. The owner can then paste the details.
- Published sites live on the same app. The link is public only if the app itself is reachable.