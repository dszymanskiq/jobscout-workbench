# JobScout Workbench

JobScout Workbench **finds relevant job openings and prepares drafts for your applications**. It searches the job boards and careers pages you choose for roles that match your search description, location preferences, and exclusions. For matching openings, it looks for written questions in public application forms.

The drafts are based on what you tell JobScout about yourself. Describe your experience, skills, projects, and results in **Applicant profile** to get answers tailored to the employer’s questions. In **Writing instructions**, include the background and preferences you want reflected in your cover letters.

> **You review the drafts and send the application.** After applying on the employer’s site, record the submission in JobScout.

## Quick start with Docker

You’ll need Docker with Compose. Run these commands from the repository root. Start with a fresh `.env` or keep your existing local configuration.

```bash
test -f .env || cp .env.example .env
composer install
```

The Composer install requires PHP 8.4. On macOS or Linux, you can run it in Docker instead.

```bash
docker run --rm --user "$(id -u):$(id -g)" \
  --env COMPOSER_HOME=/tmp/composer \
  --volume "$PWD:/var/www/html" --workdir /var/www/html \
  laravelsail/php84-composer:latest composer install --no-interaction
```

For a new database, enable the test account in your local `.env` with `SEED_TEST_USER=true`. Set `SEED_TEST_USER_EMAIL` and `SEED_TEST_USER_PASSWORD` to credentials you choose. `SEED_TEST_USER_NAME` is optional. The seeder creates an account only when the users table is empty.

On first setup, build the image, start the services, initialize Laravel, and build the frontend.

```bash
./vendor/bin/sail build laravel.test
./vendor/bin/sail up -d --wait
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

Generate the application key once, when `APP_KEY` is empty. Open [JobScout on localhost](http://localhost:8087) and sign in with the test account. To edit the frontend with hot reload, run `./vendor/bin/sail npm run dev` and leave Vite running.

Sail starts PHP 8.4, MySQL 8.4, the Laravel queue worker, and Gotenberg for PDF export. The worker waits for the database migrations. MySQL is available to Laravel at `mysql:3306` on the Docker network. To change the web port, update both `APP_PORT` and `APP_URL` in `.env`. Use `VITE_PORT` for the development server and recreate the app container after changing either port.

Run `./vendor/bin/sail down` to stop the stack and keep the database and agent sign-ins in Docker volumes.

## From search to application

1. **Add sources.** In **Job sources**, enable the job boards or careers pages you want to share across searches. Use a filtered listings page as the source URL or put it in **Search URL**.
2. **Set up a job type.** In **Job types**, give your search a name and describe the roles or duties you want. Enter one acceptable location per line, such as “Fully remote from Poland” or “Hybrid in Warsaw, at most 2 office days per week.” An offer must meet every condition on at least one line. Add one exclusion per row. In **Advanced options**, you can add sources for that job type and allow the agent to follow listing and application links to other public websites.
3. **Run the search.** In **Settings**, choose an agent, optionally pick a model, and set the maximum number of new offers per run. On the dashboard, select **Run search** for your job type. Open **View details** under **Last search** to see saved offers, source coverage, the settings used, and why the run finished. With Codex, offers appear as Workbench saves them. If a run reaches the limit, the next run skips those saved offers and can continue through the remaining listings and sources.
4. **Review and apply.** In **Offers**, open a listing to review the role, why it matched, what to confirm, and any available application link. Use the offer’s review status to organize your shortlist. After submitting on the employer’s site, choose **Apply** in JobScout and **Confirm sent**. You can record a proposed rate and notes in the application history.

### Application questions and answers

**Questions are collected during the job search.** For matching offers, the agent looks for open-ended questions on the listing or in a public form within the allowed website scope. **Apply**, **Join**, and **Start your application** are examples of labels a form-opening control can use. The search leaves the form blank and stops at sign-in or data-entry gates.

**Answers are drafted on demand.** Save your experience, skills, and portfolio links in **Settings → Applicant profile**. Then open an offer and select **Draft answers** in **Application questions**. A separate queued task uses the saved questions and your applicant profile to draft each reply in the question’s language. The profile is stored as plain text in the application database. If it lacks a fact needed for an answer, the offer asks for more profile detail.

After the first draft, use **Revision instructions** next to **Redraft answers** to ask for a targeted change, such as “Shorten answer 2 and keep the others as written.” With instructions, the worker receives the previous answers. Leave the field blank for a fresh draft from your profile.

### Cover letters and PDF export

**Settings → Writing instructions** supplies the preferences and candidate facts for cover letters. Upload a DOCX template containing `${cover_letter}` exactly once where the letter should go. The template controls the layout and fixed text. Use **Download PDF preview** to check it with sample content.

Generate or regenerate a letter from the **Offers** table. Choose **Polish** or **English** under **Letter language**. JobScout uses the posting language as the default when it is available in the selector and remembers your choice for that offer. Copy the result, download it as a PDF, or read the current draft from the offer details.

## Configure an AI agent

JobScout supports **Codex**, **Hermes**, and **OpenCode**. Install and sign in to your chosen agent where the queue worker runs. Under Sail, use the `queue` service as the `sail` user. Its home volume retains installed tools and login state.

```bash
./vendor/bin/sail exec --user sail queue npm install -g @openai/codex
./vendor/bin/sail exec --user sail queue codex login --device-auth
```

| Agent | Public-web search | Model discovery |
| --- | --- | --- |
| Codex | Playwright MCP with Chrome, or Codex live web search when Playwright MCP is absent | Codex App Server |
| Hermes | Hermes browser toolset | Hermes ACP |
| OpenCode | OpenCode `webfetch` | `opencode models` |

For browser navigation with Codex, install Chrome and Playwright MCP (`npm install -g @playwright/mcp@0.0.87`) in the worker environment. Make `playwright-mcp` available on the worker’s `PATH` or set `SEARCH_BROWSER_EXECUTABLE`. Codex search runs with approvals and sandbox checks bypassed and opens an isolated browser when using Playwright MCP. Use a dedicated worker account configured with the provider and login required for JobScout.

Set `SEARCH_BROWSER_CDP_ENDPOINT` to the debugging endpoint of a dedicated Chrome instance to use it for Codex searches. Each run opens its own isolated browser context with up to three tabs for the results, the listing being reviewed, and a separate application page. Keep the debugging endpoint reachable only by the worker.

Codex searches get `check_job_duplicates` to check the owner's saved history and `save_job_offers` to submit up to five verified offers at a time. Both tools are scoped to the active run and its time budget. Workbench checks for duplicates again before saving and counts only saved offers toward the run's limit. The worker connects through `APP_URL` by default. Set `SEARCH_TOOLS_BASE_URL` when the worker reaches the web server at a different address. The Sail queue uses `http://laravel.test` by default.

Sail adds `/home/sail/.local/bin` to the worker’s `PATH`. To point directly to an executable, use `SEARCH_CODEX_EXECUTABLE`, `SEARCH_HERMES_EXECUTABLE`, or `SEARCH_OPENCODE_EXECUTABLE` in `.env`, then restart the worker. Use a Hermes version with `chat --query-file` support or an OpenCode version that accepts piped prompts.

**Settings** shows whether the worker can find the selected agent. **Agent default** uses the agent’s configured model. A selected model applies to new searches and drafts. Search details show the model override saved for that run.

### Run without Docker

Use PHP 8.4, Composer, Node.js 22.12 or later, and a MySQL database reachable from the host. Copy `.env.example` to `.env` if needed. Set the database connection, `APP_URL=http://localhost:8000`, and the test account settings from the Docker quick start. On first setup, run the commands below. `composer dev` starts the web server, worker, and Vite together.

```bash
composer install
php artisan key:generate
php artisan migrate --seed
npm ci
composer dev
```

The worker uses the coding agents installed and signed in on the host. Set `GOTENBERG_URL` to a reachable Gotenberg instance for PDF export. If running the web and worker processes separately, supervise `php artisan queue:work job-searches --timeout=300` alongside the web app. Both use the same database.

## How it fits together

```mermaid
flowchart LR
    A["Job type and sources"] --> B["Queued job search"]
    B --> C["Saved offers and questions"]
    C --> D["Draft answers"]
    E["Applicant profile"] --> D
    C --> F["Generate cover letter"]
    G["Writing instructions"] --> F
    F --> H["PDF with DOCX template"]
```

Laravel 13 handles authentication, offer storage, and the database queue. Inertia 3 and Vue 3 power the interface with TypeScript and Vite. Gotenberg converts cover letters to PDF. Timestamps are stored in UTC. `APP_LOCAL_TIMEZONE` controls display and the dashboard’s **Today** count, and defaults to `Europe/Warsaw`.

| Path | What to look for |
| --- | --- |
| [routes/web.php](routes/web.php) | Dashboard, offers, and settings routes |
| [resources/js/pages/](resources/js/pages/) | Vue screens for sources, searches, offers, and settings |
| [app/Services/JobSearch/](app/Services/JobSearch/) | Search instructions, source coverage, and offer deduplication |
| [app/Services/CodingAgentRunner.php](app/Services/CodingAgentRunner.php) | How the worker runs Codex, Hermes, and OpenCode |
| [app/Jobs/](app/Jobs/) | Queued searches, model discovery, answer drafts, and cover letters |
| [database/migrations/](database/migrations/) | MySQL schema and data migrations |
| [tests/Feature/](tests/Feature/) | Tests for searches, application answers, tracking, and cover letters |

## Checks

Build the frontend before running the Laravel tests. The feature tests that render Inertia pages need Vite’s asset manifest.

```bash
./vendor/bin/sail npm run build
./vendor/bin/sail test
./vendor/bin/sail pint --test
./vendor/bin/sail npm run typecheck
```

Sail initializes a separate MySQL `testing` database for the Laravel suite.
