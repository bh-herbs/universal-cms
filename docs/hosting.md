# Shared hosting

Universal CMS is made for ordinary PHP hosting: upload a zip, open the site, fill in one form. This page lists what the hosting must provide, what has been tested and what to watch out for.

## Requirements

- Apache or LiteSpeed with `mod_rewrite` and `.htaccess` files allowed (`AllowOverride All`). cPanel, ISPmanager, DirectAdmin and Plesk accounts usually have both. `mod_headers` is recommended.
- PHP 8.4.1+ with pdo, pdo_mysql or pdo_sqlite, mbstring, openssl, tokenizer, xml, ctype, json, fileinfo, zip and intl. `gd` is optional.
- MySQL 8+ or MariaDB 10.6+, or SQLite for a small site.
- `memory_limit` of 128 MB and `max_execution_time` of 30 seconds are enough.
- The folders `storage`, `bootstrap/cache`, `modules`, `themes`, `public` and the file `.env` must be writable. On most hosting they already are.

SSH, Composer, Node.js, Redis and a queue worker are not needed; [cron](#cron) is optional. Functions such as `exec`, `shell_exec`, `proc_open` and `symlink` may be disabled.

## Installation

1. Upload `universal-cms-<version>.zip` and extract it with the file manager.
2. Choose one of the three layouts below.
3. Create a database in the control panel.
4. Open the site. The installer checks the hosting and asks for the database and your account.

| Layout | The domain points to | Address |
|---|---|---|
| Public folder (best) | `universal-cms/public` | `https://example.com` |
| CMS folder | `universal-cms` | `https://example.com` |
| Subfolder | the folder above, with the CMS in `cms` | `https://example.com/cms` |

In the second and third layouts the `.htaccess` file in the CMS folder sends every request to `public/`. Choose the first layout if the control panel lets you: then the code and `.env` are outside the web folder altogether.

## Cron

Cron is optional. It publishes drafts at the chosen time and repeats notifications that did not go out (**Forms** module); without it the site does both when somebody opens it, at most once a minute. If your control panel has **Cron Jobs**, add one job for the whole CMS, every minute or as often as the hosting allows:

```
* * * * * cd /home/USER/universal-cms && php artisan schedule:run > /dev/null 2>&1
```

On some hosting plans `php` in cron is an old version. Use the full path from the panel, for example `/usr/local/bin/ea-php84`. The job works with `proc_open` disabled.

## Space and the number of files

The CMS itself is about 125 MB in 19 000 files, most of them small. Many hosting plans limit not only the space but also the number of files; control panels call it **inodes** or **files**. During an [update](updating.md) the hosting holds two copies of the CMS, and the previous one stays until you delete it, so there should be room for:

| | Files | Space |
|---|---|---|
| The CMS | 19 000 | 125 MB |
| An update, and afterwards until you press **Delete the copy** | 20 000 more | 150 MB more, and the size of the database |
| Ready pages for guests, if they are on | up to 5000 | up to 250 MB |

PHP cannot ask the hosting how many files are left. So the update creates all of them, and 500 more, before it closes the site. If the limit is reached, the page says so and the site keeps working as it is.

## Ready pages

**Settings → Keep ready pages for guests** is off after installation. When it is on, a page is put together once and the next guests get the ready file. This helps on slow hosting and when many visitors come at once.

- Signed-in users always get a fresh page. So do pages with forms and search.
- Any change in the admin panel updates the pages at once. After changing files over FTP, press **Clear the ready pages** or wait an hour.
- The files are in `storage/framework/page-cache`, up to 5000 pages.
- A ready page sets no cookies. Once a minute one visitor is served in the usual way: without cron this visit publishes scheduled drafts and repeats notifications.

## Cloudflare and other proxies

Behind a proxy every request comes from the address of the proxy. The CMS then counts all visitors as one, and the limits that protect forms and the sign-in page block everybody at once. By default the CMS trusts no proxy, because anybody can send a header with a forged address. Set it up in **Site → Settings → Proxy**:

- **The site is behind Cloudflare**: the header is accepted only from the address ranges of Cloudflare. They are stored in the code (`App\Cms\TrustedProxies`), the site makes no requests for them.
- **Own proxies**: addresses or ranges, one per line. Use `127.0.0.1` if nginx on the same server stands in front of Apache and Apache does not restore the address itself (`mod_remoteip`, `mod_rpaf`).

Both can be on: visitor → Cloudflare → nginx → Apache. The section shows your own address as the site sees it. Compare it with what any "what is my IP" service says: if they match, the settings are right.

Only `X-Forwarded-For` and `X-Forwarded-Proto` are read. The host name from `X-Forwarded-Host` is ignored, because Cloudflare passes on whatever the visitor sent. `X-Forwarded-Proto` also makes links start with `https://` when only the proxy has the certificate.

## Work after the answer

Notifications are sent after the visitor has received the page. PHP-FPM and LiteSpeed can close the connection themselves. Apache with PHP as a module cannot, so the CMS sends the exact length of the answer and `Connection: close`. A module gets the same for free by calling Laravel's `defer()`.

The PHP process itself stays busy until the mail server and Telegram answer or their time runs out: up to 8 and 5 seconds. A hosting plan with very few simultaneous processes may feel it if there are many submissions at that moment.

## What has been tested

`scripts/test-hosting.sh` builds a copy of a cheap hosting account in Docker and goes through the whole path in a real browser, in all three layouts:

- Apache 2.4 with PHP 8.4 as a module, MySQL 8 on another server;
- `memory_limit` 128M, `max_execution_time` 30, uploads up to 2 MB (the PHP default), `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `symlink` and `link` disabled;
- the zip is extracted, everything else is done in the browser: the installer, signing in, a post with a cover, a picture in the media library, a module from a zip that is then enabled and disabled, menu links, `sitemap.xml`;
- `.env`, `storage`, `vendor`, `config`, `composer.json`, module sources, logs and sessions cannot be downloaded, also with tricks like `/public/%2e%2e/.env`;
- PHP files placed in `public/uploads` do not run, whatever their extension;
- a form whose mail server and Telegram accept the connection and stay silent: the visitor gets the whole answer in a fraction of a second, also behind a proxy, and `schedule:run` repeats the notifications;
- a site behind a proxy: with the proxy in the settings the CMS sees the address of the visitor, without it a forged header changes nothing;
- drafts, preview, history and restore; a second language with its own addresses and the switcher; the REST API; ready pages without cookies and tokens; a content type with a number, HTML, a picture and repeating rows, its export and import;
- updates from the admin panel on MySQL in a subfolder and on SQLite: a successful one, a migration that damages the data and fails, PHP stopped in the middle of a migration, a browser closed halfway;
- without `mod_rewrite` the site does not open, but its files stay closed too.

The heaviest admin pages take up to 60 MB of memory without OPcache; making a large preview of a photo takes 72 MB. Repeated requests with OPcache need much less.

To repeat the test:

```bash
scripts/build-release.sh
scripts/test-hosting.sh
```

The detailed logs are in `build/hosting-*.log`. Stop the containers with `docker compose -f docker/hosting/compose.yml stop`.

## Known limitations

- **nginx without Apache ignores `.htaccess`.** The CMS has not been tested there. The domain must point to `public/`, every request without a real file must go to `public/index.php`, and the server itself must refuse to run PHP in `public/uploads`. Never point nginx to the CMS folder: `.env` would be open to everyone. nginx in front of Apache, the usual setup on hosting, is fine.
- **Apache with `AllowOverride None` or without `mod_rewrite`** does not work. Ask the hosting support to turn them on.
- **PHP-FPM, CGI and LiteSpeed** have not been tested separately; the test uses the Apache module.
- **Links inside texts.** In a subfolder, menu links get the folder automatically, but a link typed into an article as `/about` leads to the root of the domain. Write the full address or `/cms/about`.
- **Upload size** depends on `upload_max_filesize` and `post_max_size` of the hosting. The admin panel shows the current limit. The CMS itself accepts files up to 12 MB.
- **Moving to another address.** Set `APP_URL` in `.env`, and `SESSION_PATH` if the subfolder changes. Pictures already inserted into texts keep the old address.
- **robots.txt in a subfolder** is not read by search engines: they only look at the root of the domain.
