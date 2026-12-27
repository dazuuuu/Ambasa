# Ambasa Liner

## Hostinger deployment

This is a PHP application; it does not need Node.js or npm to run. The `package.json`
is metadata only and intentionally has no Node.js build or start scripts.

Locally, this repo keeps the conventional layout: `app/`, `config/`, `bootstrap/`,
and `public/` side by side. **On the server the layout is different and must stay
that way:**

```
~/domains/ambasaliners.com/
├── app/                 <- outside the web root
├── bootstrap/
├── config/
├── composer.json, package.json, README.md, .gitignore, .env.example
└── public_html/         <- the web root; this IS this repo's public/ directory
    ├── index.php        <- public/index.php, unchanged
    ├── .htaccess         <- public/.htaccess, unchanged
    └── assets/
```

`public/index.php` reaches the framework with `require __DIR__ . '/../bootstrap/app.php'`,
which is exactly `bootstrap/` one level above `public_html` — so no code changes are
needed between the local and server layouts, only the file locations.

### Deploying changes

Two separate channels, because they go to two different places:

1. **`public/` changes** (pages, assets, front controller) — deploy normally via the
   Hostinger API/MCP `hosting_deploy`, pointing at this repo's `public/` directory.
   This writes straight into `public_html` and is safe to repeat any time.
2. **Framework changes** (`app/`, `config/`, `bootstrap/`, `composer.json`, etc.) —
   these must go to `~/domains/ambasaliners.com/` (one level above `public_html`),
   which the Hostinger deploy API cannot reach. Push these over SFTP/SSH instead.

**Do not** run `hosting_deploy` with this repo's root as the path — it overwrites the
entire document root and would dump `app/`, `config/`, `bootstrap/` back inside
`public_html`, breaking the separation above.

Keep production secrets in the server's `.env` (outside the web root), not in Git.
The local `.env` file is ignored; `.env.example` documents the required variable
names without real values.

## Ambasa AI dashboard assistant

Ambasa AI is available on authenticated staff dashboards. Its PHP endpoint is
`POST /admin/ai/chat`; the browser supplies the existing CSRF token. Conversation
history and pending confirmations are session-owned and expire after 24 hours of
inactivity and five minutes respectively.

Configure the private application environment using the variables in
`.env.example`:

- `AMBASA_AI_ENABLED` enables the dashboard widget.
- `AMBASA_AI_API_KEY` is the OpenAI API key. Keep the actual value out of Git.
- `AMBASA_AI_ENDPOINT` and `AMBASA_AI_MODEL` select the OpenAI Responses endpoint and model.
- `AMBASA_AI_REASONING_EFFORT` controls reasoning depth (default: low).

With no provider key, the widget identifies itself as local mode and supports
predefined operational queries, guidance and confirmed actions using the same
account-scoped database tools. With a key configured, conversational requests
use GPT-6.2 Sol and strict function calling through the OpenAI Responses API.
The model selects an authorized workflow or tool; the PHP services provide
verified navigation, numerical results and confirmation details. Booking and parcel confirmation forms submit
personal details directly to PHP.

Run the AI integration test using an isolated MySQL test database:

```bash
TEST_MYSQL_DSN='mysql:host=127.0.0.1;dbname=ambasa_test' \
TEST_MYSQL_USER=your_test_user TEST_MYSQL_PASSWORD=your_test_password \
php tests/Integration/AmbasaAI.php
```

The test creates connection-local fixtures, checks scope and confirmed actions,
and verifies the provider tool-call protocol using an injected test transport.
An actual OpenAI request requires a configured API key and API access.
