# Plugin sources

Source for the plugins this repo changes. osTicket loads them as `.phar`
files, so edit the source here and rebuild:

```sh
php -d phar.readonly=0 plugins/src/build.php auth-2fa
```

This writes `plugins/auth-2fa.phar`. To use it, copy it into
`osTicket/upload/include/plugins/` and rebuild the image
(`docker compose up -d --build`).

Don't copy these directories into `include/plugins/`. osTicket would load
them next to the phar and see the same plugin twice.

## auth-2fa

Based on the official osTicket Two Factor Authenticator plugin 0.3.

Local changes:

- The enrolment QR code is rendered on the server and returned as a
  `data:image/png` URI (`Auth2FABackend::getQRCode()` in `class.auth2fa.php`).
  The original plugin built the image with `api.qrserver.com`, which sent
  each staff member's TOTP secret to that service. `GoogleQrUrl` is still
  bundled as part of the Sonata library, but nothing calls it.
- Adds `lib/chillerlan/QRCode` (chillerlan/php-qrcode 5.0.5, MIT / Apache-2.0)
  and `lib/chillerlan/Settings` (chillerlan/php-settings-container 3.3.0, MIT).
  These are copied from each package's `src/`. osTicket autoloads a plugin's
  `lib/` by namespace, so the plugin needs no autoloader of its own.

## auth-oauth2

Based on the official osTicket OAuth2 Client plugin 0.6.

Local changes:

- A failed sign-in used to end silently on the home page. Every failure
  (state/session lost, token or userinfo call failed, identity provider
  error, missing User Identifier attribute, no matching agent or user,
  login refused, agent restricted to another Authentication Backend) is now written to the System Logs and the person is sent
  back to the correct login page (`scp/login.php` for agents, `login.php` for
  end users) with a short message. Details such as the claim name or the
  exception stay in the log, not on the page.
- The sign-in button is one real link with an inline key icon and an
  accessible label (`renderExternalLink()` in `oauth2.php`).
- `login.php` (end users) shows the message left by a failed sign-in.

Rebuild with `php -d phar.readonly=0 plugins/src/build.php auth-oauth2`.

## turnstile

A small demo plugin written for this repo (not based on an official one):
Cloudflare Turnstile as a challenge on the agent sign-in, the customer sign-in
and the status page subscribe form.

It uses the two signals those pages send: `login.challenge.render` (draw the
widget) and `login.challenge.verify` (refuse the attempt with an error before
any password is tried). The React agent sign-in re-runs the widget's scripts and
calls `window.stTurnstileReset()` after a failed attempt.

The config form defaults to Cloudflare's public test keys (the check always
passes). Type the test secret in by hand: a password field cannot show a
default. Use the keys of your own widget for real. Build with
`php -d phar.readonly=0 plugins/src/build.php turnstile`, then install it
through Admin Panel > Manage > Plugins and add an instance.
