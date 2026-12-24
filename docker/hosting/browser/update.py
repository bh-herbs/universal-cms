"""Updates of the CMS from the admin panel, with archives made from the release zip.

python update.py <site address> <part>
  failing    a migration changes the data and throws an error: everything comes back
  killed     the server stops PHP in the middle of a migration: everything comes back (installs the site first)
  left       the owner starts an update and closes the browser
  abandoned  16 minutes later a visitor opens the site: the previous version comes back
  success    the owner closes the page of the update, comes back, and the update finishes
"""
import os
import re
import sys
import time
import zipfile

from playwright.sync_api import sync_playwright

from common import EMAIL, PASSWORD, check, report, sign_in, watch

BASE, PART = sys.argv[1].rstrip('/'), sys.argv[2]
NAME = re.sub(r'\W+', '-', BASE.split('//')[1])
RELEASE = max((f'/build/{name}' for name in os.listdir('/build') if re.fullmatch(r'universal-cms-[\d.]+\.zip', name)), key=os.path.getmtime)
VERSIONS = {'failing': '0.1.90', 'killed': '0.1.91', 'left': '0.1.92', 'success': '0.1.93'}
MIGRATION = """<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_probe', fn (Blueprint $table) => $table->id());
        %s
    }
};
"""
DAMAGE = "DB::table('blog_posts')->delete(); Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('body')); "
ENDS = {'failing': DAMAGE + "throw new RuntimeException('the migration is broken');", 'killed': DAMAGE + 'exit;', 'left': '', 'success': "DB::table('pages')->where('slug', 'about')->update(['title' => 'Changed by the update']);"}


def archive(part):
    """The release with another version, one more migration and a mark in the theme."""
    path, version = f'/tmp/{NAME}-{part}.zip', VERSIONS[part]
    with zipfile.ZipFile(RELEASE) as old, zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED, compresslevel=1) as new:
        for item in old.infolist():
            data = old.read(item)
            if item.filename == 'universal-cms/config/cms.php':
                data = re.sub(rb"'version' => '[^']+'", f"'version' => '{version}'".encode(), data, count=1)
            if item.filename == 'universal-cms/themes/default/views/layouts/app.blade.php':
                data = data.replace(b'</body>', f'<!-- release {version} --></body>'.encode())
            new.writestr(item, data)
        new.writestr('universal-cms/database/migrations/2030_01_01_000000_update_probe.php', MIGRATION % ENDS[part])
    return path


def guest(browser, path='/'):
    context = browser.new_context()
    answer = context.request.get(BASE + path)
    result = answer.status, answer.text(), answer.headers
    context.close()
    return result


def upload(page, part):
    started = time.time()
    page.goto(BASE + '/admin/update')
    page.wait_for_load_state('networkidle')
    page.set_input_files('#cms-update-file', archive(part))
    page.get_by_text('is ready to install').wait_for(timeout=120000)
    text = page.locator('.fi-main').inner_text()
    check(f'{part}: the archive is uploaded in parts and unpacked ({time.time() - started:.0f} s)', VERSIONS[part] in text)
    check(f'{part}: the page shows the version, SHA-256 and the warning', re.search(r'\b[0-9a-f]{64}\b', text) and 'only from the Releases page' in text and f'→ {VERSIONS[part]}' in text, text[:600])
    changed = 'were changed on the site' in text
    check(f'{part}: files of the CMS that nobody changed are not listed', not changed, text[-900:])
    check(f'{part}: the site is open all this time', guest(browser)[0] == 200)


def start(page):
    page.get_by_role('button', name='Install the update').click()
    page.locator('.fi-modal-window').get_by_role('button', name='Confirm').click()
    page.wait_for_url(re.compile('cms-update=1'))


def result(page, part, old_about):
    """The previous version is back."""
    page.wait_for_url(re.compile('/admin/update'), timeout=90000)
    page.wait_for_load_state('networkidle')
    page.get_by_text('is not installed').first.wait_for()
    check(f'{part}: the owner sees that the update is not installed', VERSIONS[part] in page.locator('.fi-main').inner_text())
    page.screenshot(path=f'/build/hosting-update-{NAME}-{part}.png', full_page=True)
    old_site(part, old_about)


def old_site(part, old_about):
    status, text, _ = guest(browser)
    check(f'{part}: the previous version is back', status == 200 and 'release 0.1.9' not in text, f'{status}')
    check(f'{part}: the data is back', guest(browser, "/about")[1].count(old_about) > 0 and guest(browser, '/blog/first-news')[0] in ((200,) if 'folder' in NAME else (404,)))


def about(browser):
    return re.search(r'<h1[^>]*>.*?</h1>', guest(browser, '/about')[1], re.S).group(0)


with sync_playwright() as p:
    browser = p.chromium.launch()
    context = browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US')
    page = context.new_page()
    # A closed site answers 503, so only the pages before and after an update must be free of errors.
    page.set_default_timeout(20000)
    try:
        PART == 'abandoned' or page.goto(BASE + '/')
        if page.url.startswith(BASE + '/install'):
            page.locator('[name=db_connection]').select_option('sqlite')
            for field, value in {'site_name': 'Small site', 'admin_name': 'Owner', 'admin_email': EMAIL, 'admin_password': PASSWORD, 'admin_password_confirmation': PASSWORD}.items():
                page.fill('#' + field, value)
            page.click('button[type=submit]')
            page.wait_for_url(BASE + '/admin', timeout=60000)
        elif PART != 'abandoned':
            sign_in(page, BASE)

        if PART in ('failing', 'killed'):
            before = about(browser)
            upload(page, PART)
            start(page)
            check(f'{PART}: visitors get 503 meanwhile', guest(browser)[0] == 503)
            result(page, PART, before)
            reason = page.locator('.cms-update-problems').first.inner_text()
            check(f'{PART}: the reason is shown', ('the migration is broken' if PART == 'failing' else 'stopped the work halfway') in reason, reason)

        if PART == 'left':
            upload(page, PART)
            start(page)
            page.close()
            for path in ('/', '/admin/login', '/api/v1/pages'):
                status, text, headers = guest(browser, path)
                check(f'left: {path} answers 503 to a visitor', status == 503 and headers.get('retry-after') == '60' and 'being updated' in text, f'{status} {text[:200]}')
            # The last request of the owner is still working on the server.
            time.sleep(5)

        if PART == 'abandoned':
            check('abandoned: the first visitor waits a little longer', guest(browser)[0] == 503)
            for _ in range(3):
                if guest(browser)[0] == 200:
                    break
                time.sleep(1)
            status, text, _ = guest(browser)
            check('abandoned: a visitor brought the previous version back', status == 200 and 'release 0.1.9' not in text, status)
            sign_in(page, BASE)
            page.goto(BASE + '/admin/update')
            reason = page.locator('.cms-update-problems').first.inner_text()
            check('abandoned: the owner sees why', '15 minutes' in reason, reason)

        if PART == 'success':
            upload(page, PART)
            started = time.time()
            start(page)
            page.wait_for_function("document.querySelector('#bar').value > 10", timeout=40000)
            page.screenshot(path=f'/build/hosting-update-{NAME}-progress.png')
            page.close()
            check('success: visitors get 503 meanwhile', guest(browser)[0] == 503)
            page = watch(context.new_page())
            try:
                page.goto(BASE + '/')
            except Exception as e:
                print(e)
            page.wait_for_url(re.compile('/admin/update'), timeout=90000)
            page.get_by_text('is updated to version').first.wait_for()
            page.wait_for_load_state('networkidle')
            check(f'success: the update finishes after the page was closed and opened again ({time.time() - started:.0f} s)', VERSIONS[PART] in page.locator('.fi-main').inner_text())
            page.screenshot(path=f'/build/hosting-update-{NAME}-done.png', full_page=True)
            status, text, _ = guest(browser)
            check('success: the new version works', status == 200 and f'release {VERSIONS[PART]}' in text, status)
            check('success: the migration has run', 'Changed by the update' in guest(browser, '/about')[1])
            if 'folder' in NAME:
                check('success: the content is in its place', 'Text of the news' in guest(browser, '/blog/first-news')[1])
                cover = re.search(r'<img[^>]+class="cover"[^>]*>', guest(browser, '/blog/first-news')[1])
                source = re.search(r'src="([^"]+)"', cover.group(0)).group(1) if cover else ''
                check('success: uploaded files are in their place', cover and page.request.get(source).status == 200, source)
            page.get_by_role('button', name='Delete the copy').click()
            page.locator('.fi-modal-window').get_by_role('button', name='Confirm').click()
            page.get_by_label('Archive universal-cms').or_(page.locator('#cms-update-file')).first.wait_for(timeout=60000)
            check('success: the copy of the previous version is deleted', True)
            check('success: another update is possible', page.get_by_text('The site runs version ' + VERSIONS[PART]).count() == 1)
    except Exception as e:
        page.is_closed() or page.screenshot(path=f'/build/hosting-update-{NAME}.png')
        check(f'{PART}: the scenario runs to the end', False, f'{page.url}: {str(e)[:700]}')
    status = report(f'{BASE} {PART}')
    browser.close()

sys.exit(status)
