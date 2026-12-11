# Plugin sources

Source for the plugins this repo changes. osTicket loads them as `.phar`
files, so edit the source here and rebuild:

```sh
php -d phar.readonly=0 plugins/src/build.php auth-2fa
```

This writes `plugins/auth-2fa.phar` and
`osTicket/upload/include/plugins/auth-2fa.phar`. The second one is the copy
the Docker image ships. Rebuild the image afterwards (`docker compose up -d --build`).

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
