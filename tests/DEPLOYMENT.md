# Root redirect regression checks

Use an isolated Apache 2.4 virtual host with AllowOverride All and mod_rewrite.
Install the repository under /alcatel/ (do not use production credentials).

- GET /alcatel/ and /alcatel/index.php: HTTP 302 to /alcatel/public/.
- GET /alcatel/public/: application response, not a redirect loop.
- GET /alcatel/public/assets/app.js: HTTP 200.
- GET /alcatel/config.php, /alcatel/app/bootstrap.php,
  /alcatel/var/settings.json, /alcatel/.git/config: HTTP 403/404.
- Repeat with the project mounted at /.

When DocumentRoot already points to public/, no root redirect is needed.
PHP's built-in server does not process .htaccess. For a local preview use
`php -S 127.0.0.1:8080 -t public`.

These checks require Apache and are not implied by PHP syntax checks.
