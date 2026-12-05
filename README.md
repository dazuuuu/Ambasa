# Ambasa

## Hostinger deployment

This is a PHP application; it does not need Node.js or npm to run. The `package.json`
is metadata only and intentionally has no Node.js build or start scripts. Configure
the Hostinger website to use PHP.

The public web root is `public/`. If Hostinger lets you set the document root, point
it to this repository's `public/` directory. Keep `app/`, `config/`, `storage/`, and
the other application files outside the document root.

If Git deployment checks the repository out directly into `public_html` and you
cannot change the document root, the root `.htaccess` forwards web requests into
`public/`; `public/.htaccess` sends application routes to `public/index.php`.
Do not configure the site as a Node.js app just because this repository contains a
`package.json`.

Keep production secrets in Hostinger's environment/configuration, not in Git. The
`.env` file is ignored; `.env.example` is safe for documenting required variable
names without real values.
