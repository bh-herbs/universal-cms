"""What a stranger can download. python protection.py <site address>. Needs the bait files of scripts/test-hosting.sh."""
import sys
import urllib.error
import urllib.request

BASE = sys.argv[1].rstrip('/')
# Text that must never leave the server: it is in .env, in PHP sources, in logs and in the bait files.
SECRETS = [b'APP_KEY=', b'DB_PASSWORD', b'<?php', b'"require"', b'bait-secret', b'bait-executed', b'"packages"']
failures = 0


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def get(path):
    try:
        r = urllib.request.build_opener(NoRedirect).open(BASE + path, timeout=30)
        return r.status, r.read(), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read(), e.headers


closed = ['/.env', '/release.json', '/.env.example', '/.htaccess', '/composer.json', '/composer.lock', '/artisan', '/config/app.php', '/config/', '/storage/logs/laravel.log',
          '/storage/app/bait.txt', '/storage/app/cms-update/state.json', '/storage/app/cms-update/database/database.sql', '/storage/app/installed', '/storage/framework/sessions/', '/vendor/autoload.php', '/vendor/composer/installed.json', '/vendor/',
          '/bootstrap/app.php', '/database/database.sqlite', '/modules/blog/module.json', '/modules/blog/src/BlogServiceProvider.php', '/themes/default/theme.json',
          '/public/../.env', '/..%2f.env', '/%2e%2e/.env', '/public/%2e%2e/.env', '/public/.env', '/public/uploads/', '/uploads/', '/uploads/.htaccess', '/.git/config',
          '/uploads/bait.php', '/uploads/bait.PHP', '/uploads/bait.phtml', '/uploads/bait.phar', '/uploads/bait.php7', '/uploads/bait.php.jpg', '/uploads/bait.jpg.php', '/uploads/bait.php/x.jpg']

for path in closed:
    status, body, _ = get(path)
    leaked = [s.decode() for s in SECRETS if s in body]
    # bait.php.jpg may be downloaded as it is, but it must not run.
    passed = (b'bait-executed-42' not in body) if path == '/uploads/bait.php.jpg' else (status in (301, 302, 400, 403, 404) and not leaked)
    failures += not passed
    print(('ok    ' if passed else 'FAIL  ') + f'{status} {path}' + (f'  leaked {leaked}' if leaked else ''), flush=True)

status, body, headers = get('/uploads/bait.svg')
passed = status in (403, 404) or 'attachment' in headers.get('Content-Disposition', '')
failures += not passed
print(('ok    ' if passed else 'FAIL  ') + f'{status} /uploads/bait.svg does not open as a page')

print(f'{BASE}: ' + ('nothing leaks' if not failures else f'{failures} problems'))
sys.exit(bool(failures))
