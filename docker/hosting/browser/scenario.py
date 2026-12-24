"""One site, start to finish, the way its owner does it: only a browser.

python scenario.py <site address> <database name>
"""
import io
import re
import sys
import time
import zipfile

from playwright.sync_api import sync_playwright

from common import EMAIL, PASSWORD, check, install_zip, module_row, picture, press, report, sign_in, submit, upload, watch

BASE, DATABASE = sys.argv[1].rstrip('/'), sys.argv[2]


def module_zip():
    data = io.BytesIO()
    with zipfile.ZipFile(data, 'w') as z:
        z.writestr('hello/module.json', '{"name": "hello", "title": "Hello", "description": "A greeting page.", "version": "1.0.0", '
                   '"requires": {"cms": "^0.1"}, "provider": "Modules\\\\Hello\\\\HelloServiceProvider"}')
        z.writestr('hello/src/HelloServiceProvider.php', '<?php\n\nnamespace Modules\\Hello;\n\nclass HelloServiceProvider extends \\App\\Cms\\Modules\\ModuleServiceProvider {}\n')
        z.writestr('hello/routes/web.php', "<?php\n\nIlluminate\\Support\\Facades\\Route::get('hello', fn () => 'Hello from a module');\n")
    return data.getvalue()


with sync_playwright() as p:
    browser = p.chromium.launch()
    context = browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US')
    page = watch(context.new_page())
    try:
        # Installer
        page.goto(BASE + '/')
        check('a new site opens the installer', page.url.startswith(BASE + '/install'), page.url)
        check('all hosting requirements are met', page.locator('.fail').count() == 0, page.locator('.fail').all_inner_texts())
        for field, value in {'db_host': 'mysql', 'db_database': DATABASE, 'db_username': DATABASE, 'db_password': 'secret', 'site_name': 'Hosting test',
                             'admin_name': 'Owner', 'admin_email': EMAIL, 'admin_password': PASSWORD, 'admin_password_confirmation': PASSWORD}.items():
            page.fill('#' + field, value)
        started = time.time()
        page.click('button[type=submit]')
        page.wait_for_url(BASE + '/admin', timeout=60000)
        check(f'the installer finishes ({time.time() - started:.1f} s)', True)

        # A new visitor signs in
        page = watch(browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US').new_page())
        sign_in(page, BASE)
        check('the owner signs in', page.get_by_text('Welcome').count() > 0)

        # A post with a cover
        page.goto(BASE + '/admin/posts/create')
        page.wait_for_selector('.tiptap')
        page.locator('input[type=text]').first.fill('First news')
        page.locator('.tiptap').first.click()
        page.keyboard.type('Text of the news')
        page.locator('input[id$=slug]').fill('first-news')
        upload(page, 'cover.png', picture(), 'image/png')
        status = page.locator('select[id$=status]')
        status.select_option('published') if status.count() else (page.locator('[id$=status]').first.click(), page.get_by_role('option', name='Published').click())
        submit(page)
        page.wait_for_url(re.compile(r'/admin/posts/\d+/edit'))
        response = page.goto(BASE + '/blog/first-news')
        cover = page.locator('img.cover')
        check('the post is on the site', response.status == 200 and page.get_by_text('Text of the news').count() == 1)
        check('its cover is visible', cover.count() == 1 and cover.evaluate('async e => { await e.decode().catch(() => 0); return e.naturalWidth }') == 640)

        # Media library
        page.goto(BASE + '/admin/media/create')
        upload(page, 'photo.png', picture(320, 200), 'image/png')
        submit(page)
        page.wait_for_url(re.compile(r'/admin/media(/\d+/edit)?$'))
        page.goto(BASE + '/admin/media')
        link = page.locator('table a[target=_blank]').first.get_attribute('href')
        photo = page.request.get(link)
        check('a picture is uploaded to the media library', link.startswith(BASE + '/uploads/') and photo.status == 200 and photo.headers['content-type'] == 'image/png', f'{link} {photo.status}')

        page.goto(BASE + '/admin/media/create')
        page.wait_for_selector('.filepond--root input[type=file]', state='attached')
        page.wait_for_timeout(500)
        page.set_input_files('.filepond--root input[type=file]', {'name': 'big.png', 'mimeType': 'image/png', 'buffer': picture(64, 64) + bytes(3 * 1024 * 1024)})
        page.wait_for_timeout(1500)
        text = page.locator('.filepond--root').inner_text()
        check('a file over the hosting limit is refused with a reason', 'too large' in text and page.get_by_text('Up to 2 MB').count() == 1, text)

        # A module from a zip
        install_zip(page, BASE, 'hello.zip', module_zip())
        press(page, module_row(page, BASE, 'A greeting page'), 'Enable', 'Module enabled')
        check('a module from a zip works', page.request.get(BASE + '/hello').text() == 'Hello from a module')
        press(page, module_row(page, BASE, 'A greeting page'), 'Disable', 'Module disabled')
        check('a disabled module stops answering', page.request.get(BASE + '/hello').status == 404)

        # The site itself
        response = page.goto(BASE + '/')
        check('the home page has the theme styles', response.status == 200 and page.evaluate("getComputedStyle(document.querySelector('.site-header')).borderBottomStyle") == 'solid')
        page.locator('.main-menu a', has_text='Blog').click()
        page.wait_for_load_state()
        check('menu links stay inside the site', page.url == BASE + '/blog' and page.locator('h1').inner_text() == 'Blog', page.url)
        page.goto(BASE + '/')
        page.locator('.main-menu a', has_text='Home').click()
        page.wait_for_load_state()
        check('the home link opens the home page', page.url.rstrip('/') == BASE, page.url)
        # History and drafts
        page.goto(BASE + '/admin/pages')
        page.locator('tr', has_text='About').get_by_role('link', name='Edit').click()
        page.wait_for_load_state('networkidle')
        title = page.locator('input[id$=title]').first
        old = title.input_value()
        title.fill('About us, a draft')
        page.get_by_role('button', name='Save as a draft').click()
        page.wait_for_url(re.compile(r'draft=1'))
        check('visitors do not see a draft', page.request.get(BASE + '/about').text().count('About us, a draft') == 0)
        with page.context.expect_page() as opened:
            page.get_by_role('link', name='Preview').click()
        preview = opened.value
        preview.wait_for_load_state()
        check('the preview shows it in the theme', preview.locator('h1').inner_text() == 'About us, a draft', preview.url)
        address = preview.url
        preview.close()
        guest = browser.new_context()
        check('a guest cannot open the preview', '/admin/login' in guest.request.get(address).url)
        guest.close()
        page.get_by_role('button', name='Publish', exact=True).click()
        page.locator('.fi-modal-window').get_by_role('button', name='Confirm').click()
        page.wait_for_url(re.compile(r'/edit$'))
        check('the draft is published', 'About us, a draft' in page.request.get(BASE + '/about').text())
        page.get_by_role('link', name='History').click()
        page.wait_for_load_state('networkidle')
        page.get_by_role('button', name='Show changes').first.click()
        page.locator('.cms-diff ins').first.wait_for()
        check('the history shows what was added', 'draft' in ' '.join(page.locator('.cms-diff ins').all_inner_texts()))
        page.screenshot(path=f'/build/hosting-{DATABASE}-history.png', full_page=True)
        page.get_by_role('button', name='Restore this version').first.click()
        page.locator('.fi-modal-window').get_by_role('button', name='Confirm').click()
        page.get_by_text('The version is restored').first.wait_for()
        check('an earlier version is restored', f'<h1>{old}</h1>' in page.request.get(BASE + '/about').text())

        # A second language
        page.goto(BASE + '/admin/settings')
        page.wait_for_load_state('networkidle')
        page.get_by_label('O‘zbekcha', exact=True).check()
        submit(page)
        page.get_by_text('Settings saved').first.wait_for()
        page.goto(BASE + '/admin/pages')
        page.locator('tr', has_text='About').get_by_role('link', name='Edit').click()
        page.get_by_role('button', name='Translations').click()
        page.locator('.fi-dropdown-list-item', has_text='O‘zbekcha').click()
        page.wait_for_url(re.compile(r'/translate/uz$'))
        page.locator('input[id$=title]').first.fill('Biz haqimizda')
        page.locator('select[id$=status]').select_option('published')
        submit(page)
        page.get_by_text('The translation is saved').first.wait_for()
        response = page.goto(BASE + '/uz/biz-haqimizda')
        check('a translated page opens at its own address', response.status == 200 and page.locator('h1').inner_text() == 'Biz haqimizda' and page.locator('html').get_attribute('lang') == 'uz')
        check('its menu stays in the language', page.locator('.main-menu a', has_text='Blog').get_attribute('href').endswith('/uz/blog'))
        page.screenshot(path=f'/build/hosting-{DATABASE}-language.png')
        page.locator('.languages a[lang=en]').click()
        page.wait_for_load_state()
        check('the switcher opens the same page in the main language', page.url == BASE + '/about', page.url)
        page.locator('.languages a[lang=uz]').click()
        page.wait_for_load_state()
        check('and back', page.url == BASE + '/uz/biz-haqimizda', page.url)
        blog = page.request.get(BASE + '/uz/blog/first-news', max_redirects=0)
        check('a post without a translation leads to the main language', blog.status == 302 and blog.headers['location'] == BASE + '/blog/first-news', blog.headers.get('location'))
        check('/en redirects to the address without a prefix', page.request.get(BASE + '/en/blog').url == BASE + '/blog')

        # REST API
        check('the API is off after installation', page.request.get(BASE + '/api/v1/pages').status == 404)
        page.goto(BASE + '/admin/settings')
        page.wait_for_load_state('networkidle')
        page.get_by_label('Let other programs read the site').click()
        submit(page)
        page.get_by_text('Settings saved').first.wait_for()
        answer = page.request.get(BASE + '/api/v1/pages')
        check('the API lists pages', answer.status == 200 and answer.json()['data'][0]['url'] == BASE + '/about', answer.text()[:300])
        check('it sets no cookies', 'set-cookie' not in answer.headers)
        check('and knows languages', page.request.get(BASE + '/api/v1/pages/biz-haqimizda?lang=uz').json()['data']['title'] == 'Biz haqimizda')
        check('it is read-only', page.request.delete(BASE + '/api/v1/pages/about').status == 405)

        # Ready pages for guests
        page.goto(BASE + '/admin/settings')
        page.wait_for_load_state('networkidle')
        page.get_by_label('Keep ready pages for guests').click()
        submit(page)
        page.get_by_text('Settings saved').first.wait_for()

        def guest_page(path, **options):
            # Новый посетитель каждый раз: без cookie прежних.
            visitor = browser.new_context()
            answer = visitor.request.get(BASE + path, **options)
            result = (answer.status, answer.headers, answer.text(), visitor.cookies())
            visitor.close()
            return result

        # Раз в минуту посетитель проходит мимо кэша, поэтому посетителей трое.
        visits = [guest_page('/about') for _ in range(3)]
        hit = visits[-1]
        check('the third guest gets a ready page', hit[1].get('x-page-cache') == 'hit', str(hit[1]))
        check('it sets no cookies and has no token', hit[3] == [] and 'set-cookie' not in hit[1] and '_token' not in hit[2] and 'csrf' not in hit[2].lower())
        check('the editor does not get ready pages', 'x-page-cache' not in page.request.get(BASE + '/about').headers)
        page.goto(BASE + '/admin/pages')
        page.locator('tr', has_text='About').get_by_role('link', name='Edit').click()
        page.wait_for_load_state('networkidle')
        title = page.locator('input[id$=title]').first
        old = title.input_value()
        title.fill('Changed for guests')
        submit(page)
        page.get_by_text('Saved').first.wait_for()
        check('a change shows at once', '<h1>Changed for guests</h1>' in guest_page('/about')[2])
        page.locator('input[id$=title]').first.fill(old)
        submit(page)
        page.wait_for_timeout(1500)
        check('and so does the next one', f'<h1>{old}</h1>' in guest_page('/about')[2])

        check('sitemap.xml has the site addresses', all(f'<loc>{BASE}{path}</loc>' in page.request.get(BASE + '/sitemap.xml').text() for path in ('/blog/first-news', '/uz/biz-haqimizda')))
        for address, target in {'/blog/': '/blog', '/blog/?page=2': '/blog?page=2', '/%D0%BE/': '/%D0%BE'}.items():
            slash = page.request.get(BASE + address, max_redirects=0)
            check(f'{address} redirects to {target}', slash.status == 301 and slash.headers['location'] == BASE + target, slash.headers.get('location'))
    except Exception as e:
        page.screenshot(path=f'/build/hosting-{DATABASE}.png')
        check('the scenario runs to the end', False, f'{page.url}: {str(e)[:500]}')
    status = report(BASE)
    browser.close()

sys.exit(status)
