# JobScout Workbench

A Laravel workspace for job discovery, application tracking, and tailored cover letters. The starter uses Laravel 13, Inertia 3, Vue 3, TypeScript, and Vite. Sail provides PHP 8.4 and a MySQL 8.4 service with a persistent Docker volume.

## Run locally with Sail

Start Docker Desktop or a Docker engine with Compose, then run these commands from the project directory. Use PHP 8.4 and Composer for the initial dependency install.

```sh
cp .env.example .env
composer install
./vendor/bin/sail up -d --wait
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm ci
./vendor/bin/sail npm run dev
```

On macOS or Linux, you can run the initial Composer install with Docker instead of installing PHP locally. Run this in place of `composer install`.

```sh
docker run --rm --user "$(id -u):$(id -g)" \
  --env COMPOSER_HOME=/tmp/composer \
  --volume "$PWD:/var/www/html" --workdir /var/www/html \
  laravelsail/php84-composer:latest composer install --no-interaction
```

Open [JobScout Workbench](http://localhost:8087) after seeding a test user. Leave Vite running while you edit the frontend for hot reload. To serve compiled assets instead, stop Vite and run `./vendor/bin/sail npm run build`.

Laravel reaches MySQL at `mysql:3306` over the Compose network. MySQL uses a named volume and has no published host port. To change the local app port, update both `APP_PORT` and `APP_URL` in `.env`. Set `VITE_PORT` there if another project is already using 5173. Start or recreate the app container after changing either port.

Sail starts the queue worker with the web app and restarts it if it exits. On a fresh database the worker waits for the migration setup above.

## Run locally with native PHP

With PHP 8.4, Composer, and Node installed, point `.env` at a MySQL database reachable from the host and set `APP_URL=http://localhost:8000`. After installing dependencies, generating the application key, and running migrations, use `npm ci` and `composer dev`. This starts the web app, worker, and Vite together. The worker uses the coding agents installed on your host.

## Seed a test user

Laravel Fortify handles authentication. The sign-in page uses Inertia and Vue, and accounts are provisioned through the database seed.

Set `SEED_TEST_USER=true`, `SEED_TEST_USER_EMAIL`, and `SEED_TEST_USER_PASSWORD` in your local `.env`. You can also set `SEED_TEST_USER_NAME` to change the display name. Then run `./vendor/bin/sail artisan db:seed` and sign in with the email and password you set.

The seed is disabled by default. When enabled, it creates one account in an empty users table. Re-running it preserves any existing account and its password.

## Set up job types

Open **Job types** to name a search. Add a **Search description** if the name needs more context. Use plain text to describe the roles or duties you’re looking for, with examples if helpful.

Enter one location option per line. A vacancy must match at least one option and meet all the conditions on that line. Add one custom exclusion per row. An example rule is “Requires more than three on-site days per week.” Use **Advanced options** to configure website scope.

## Search settings

Open **Settings** to choose a coding agent and set the maximum number of offers per search. Selecting an installed agent automatically loads its model list from the queue worker if there is no cached list. Settings requests each list at most once per visit and reuses it when you switch back. **Agent default** uses the agent’s configured model. A selected model overrides it for new searches and cover letters using the agent’s default profile. Search Details shows the override saved for that run.

Model discovery uses Codex App Server, Hermes ACP, and the OpenCode `models` command. Use agent versions that support those commands if you want to choose a model.

Use **Applicant profile** in Settings to save private notes about your experience and portfolio.

## Run job searches

Select an agent and a maximum number of new offers under **Settings**. Install and sign in to the selected agent in the worker environment. Settings reports worker availability and whether the agent CLI is installed. The agent uses its configured login when a task runs.

In Sail, the `queue` service keeps agent tools and sign-in state in its own home volume. For example, install and sign in to Codex inside that service.

```sh
./vendor/bin/sail exec --user sail queue npm install -g @openai/codex
./vendor/bin/sail exec --user sail queue codex login --device-auth
```

For Hermes or OpenCode, run the agent’s installation and sign-in commands in the same service as the `sail` user. Put the executable in `/home/sail/.local/bin` or set its absolute path in `SEARCH_CODEX_EXECUTABLE`, `SEARCH_HERMES_EXECUTABLE`, or `SEARCH_OPENCODE_EXECUTABLE`. Restart the service after changing its environment. Use a worker account whose default agent configuration contains only the provider and login needed for this task, with no external connectors or plugins.

For a separate deployment, supervise `php artisan queue:work job-searches --timeout=300` alongside the web process. The worker and web app use the same application database. Check availability in Settings before submitting jobs.

Generate, regenerate, copy, and download cover letters from the Offers table. Drafts use the posting language stored as an ISO 639 code. If an offer has no saved language, enter the code on that row once, such as `pl` for Polish or `en` for English. The offer stores its current draft, which you can read from the offer details. PDF export uses the DOCX template uploaded in Settings. Use Hermes with `hermes chat --query-file` support and OpenCode with piped input support.

Use a job board’s filtered listing URL as its starting URL or optional **Search URL**. The worker passes those URLs, the job profile, the offer cap, and the website scope to the selected agent. The agent navigates the sources, handles pagination, evaluates listings, and reports what it found and what it could access. Enabling broader scope instructs the agent to follow listing and application links to other public sites from the configured sources. Laravel saves the results and deduplicates by normalized listing URL.

Offer details show any open-ended questions the agent finds in a public application form. The agent can inspect a form on the listing or open an **Apply** or **Join** control that reveals it. Use **Draft answers** to prepare replies from your saved applicant profile in a separate writing task. To revise a saved draft, enter optional **Revision instructions** next to **Redraft answers**.

The agent needs a public-web tool on its worker. For Codex, install Playwright MCP (`npm install -g @playwright/mcp@0.0.87`) and Chrome, then put `playwright-mcp` on the worker’s `PATH` or set `SEARCH_BROWSER_EXECUTABLE`. Codex runs with `--dangerously-bypass-approvals-and-sandbox`. It opens an isolated browser for each run and uses its native live web tool when Playwright MCP is unavailable. Hermes uses its browser toolset. OpenCode runs with `--auto` and uses `webfetch` through its permission config. Coverage depends on the selected runtime’s ability to open the source.

The app uses `APP_LOCAL_TIMEZONE` for timestamp display and local day boundaries such as **Today**. The default is `Europe/Warsaw`. Database timestamps use UTC. Each run stores its scope, offer cap, source coverage, and finish reason. Open **View details** in the dashboard’s **Last search** column to see the saved offers and the settings used for that run.

## Cover letter template

Save optional **Writing instructions** in **Settings** to guide the cover letter text used for both copying and PDF export.

In **Settings**, upload a DOCX with `${cover_letter}` once where the letter text should appear. Use the DOCX to set the page layout, typography, and any fixed text. **Download PDF preview** inserts sample text so you can check the result. Upload a new DOCX to replace the saved template.

Sail runs Gotenberg for DOCX conversion. Set `GOTENBERG_URL` if Laravel runs outside Sail or uses a separate Gotenberg instance.

## Checks

```sh
./vendor/bin/sail test
./vendor/bin/sail npm run typecheck
./vendor/bin/sail npm run build
```

The Sail database initializes a separate `testing` schema. Run `./vendor/bin/sail down` when you finish to stop the stack and keep the MySQL volume.
