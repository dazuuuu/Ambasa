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
