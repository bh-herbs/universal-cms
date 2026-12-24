"""The bundled modules, installed from their own zips: python modules.py <site address> [module]... Runs after scenario.py."""
import base64
import glob
import json
import os
import re
import socket
import struct
import sys
import time
import zipfile

from playwright.sync_api import sync_playwright

from common import check, install_zip, module_row, press, report, sign_in, submit, upload, watch

BASE = sys.argv[1].rstrip('/')


def answer_time(browser, address, name):
    """Seconds until the whole answer to a submission is received, not only its headers."""
    context = browser.new_context()
    html = context.request.get(address + '/').text()
    slug, form = re.search(r'/forms/([\w-]+)">(.*?)</form>', html, re.S).groups()
    value = lambda field: re.search(rf'name="{field}" value="([^"]*)"', form).group(1)
    data = {'_token': value('_token'), '_stamp': value('_stamp'), 'website': '', re.search(r'name="(fields\[[^"]+)"', form).group(1): name}
    time.sleep(3.5)
    started = time.time()
    answer = context.request.post(address + '/forms/' + slug, form=data, max_redirects=0)
    seconds = time.time() - started
    context.close()
    return answer.status, seconds


def forms(page):
    """Telegram and the mail server accept a connection and stay silent: the visitor must not notice it."""
    page.goto(BASE + '/admin/mail')
    page.wait_for_load_state('networkidle')
    page.locator('select[id="form.mailer"]').select_option('smtp')
    page.locator('input[id="form.host"]').fill('smtp.silent.test')
    page.locator('input[id="form.from_address"]').fill('site@example.test')
    submit(page)
    page.get_by_text('Settings saved').first.wait_for()

    page.goto(BASE + '/admin/forms/create')
    page.wait_for_load_state('networkidle')
    page.locator('input[id="form.name"]').fill('Contact us')
    page.locator('input[id$=".label"]').first.fill('Your name')
    page.locator('input[id="form.slug"]').fill('contact')
    page.locator('button[role=switch][id$="on_home"]').click()
    page.locator('input[id$="notify_emails"]').fill('owner@example.test')
    page.locator('input[id$="telegram_token"]').fill('123456:test-token')
    page.locator('input[id$="telegram_chat_id"]').fill('42')
    submit(page)
    page.wait_for_url(re.compile(r'/admin/forms/\d+/edit'))

    page.goto(BASE + '/')
    page.locator('.cms-form input[name^="fields["]').fill('Anna')
    page.wait_for_timeout(3500)
    started = time.time()
    page.locator('.cms-form button').click()
    page.get_by_text('Your message has been sent').wait_for()
    seconds = time.time() - started
    check(f'the visitor gets an answer while Telegram and the mail server are silent ({seconds:.1f} s)', seconds < 2, 'too slow')

    for place, address in (('Apache with mod_php', BASE), ('a proxy in front of it', 'http://proxied.test')):
        status, seconds = answer_time(page.context.browser, address, 'Boris')
        check(f'{place}: the whole answer is there before the notifications ({seconds:.1f} s)', status == 302 and seconds < 2, f'{status}, {seconds:.1f} s')

    page.wait_for_timeout(9000)
    page.goto(BASE + '/admin/form-submissions')
    page.locator('tr', has_text='Anna').get_by_text('View').click()
    page.wait_for_url(re.compile(r'/admin/form-submissions/\d+$'))
    text = page.locator('main').inner_text()
    check('the submission is saved, both errors and the next attempt are visible to the owner', all(s in text for s in ('Anna', 'Telegram:', 'Email:', 'Waiting to be sent', 'Next attempt')) and 'test-token' not in text, text)


def seo(page):
    """robots.txt and a redirect are answered by the CMS, not by files of the web server."""
    page.goto(BASE + '/admin/seo')
    page.wait_for_load_state('networkidle')
    page.locator('textarea[id$="seo_robots"]').fill('User-agent: *\nDisallow: /private')
    submit(page)
    page.get_by_text('Settings saved').first.wait_for()
    check('robots.txt is edited in the admin panel', page.request.get(BASE + '/robots.txt').text() == 'User-agent: *\nDisallow: /private\n')

    page.goto(BASE + '/admin/redirects')
    page.wait_for_load_state('networkidle')
    page.locator('main button', has_text='New').first.click()
    page.locator('.fi-modal input[id$="from"]').fill('/Old/page.html?id=5')
    page.locator('.fi-modal input[id$="to"]').fill('/blog')
    page.locator('.fi-modal button[type=submit]').first.click()
    page.locator('tr', has_text='/old/page.html?id=5').wait_for()
    answer = page.request.get(BASE + '/old/page.html?id=5', max_redirects=0)
    check('an old address answers 301', (answer.status, answer.headers.get('location')) == (301, BASE.partition('.test')[2] + '/blog'), f'{answer.status} {answer.headers}')
    page.reload()
    check('the visit is counted', re.search(r'/blog\s+1\s', page.locator('tr', has_text='/old/page.html?id=5').inner_text()) is not None)
    html = page.request.get(BASE + '/blog').text()
    check('pages have Open Graph and canonical', f'<link rel="canonical" href="{BASE}/blog">' in html and 'property="og:title"' in html)


def search(page):
    """The search box of the theme finds the post made by scenario.py."""
    page.goto(BASE + '/blog')
    title = page.locator('.card h2 a').first.inner_text()
    page.fill('.site-header input[type=search]', title.split()[0].upper())
    page.press('.site-header input[type=search]', 'Enter')
    page.wait_for_url(re.compile(r'/search\?q='))
    check('the search finds a post and marks the word', page.locator('.search-result mark').count() > 0 and title in page.locator('main').inner_text(), page.locator('main').inner_text())


def phone_photo(page):
    """A 12-megapixel photo as a phone saves it: lying on its side, with EXIF. The left half is red."""
    data = page.evaluate("""() => {
        const c = document.createElement('canvas'); c.width = 4000; c.height = 3000;
        const g = c.getContext('2d'); g.fillStyle = 'red'; g.fillRect(0, 0, 2000, 3000); g.fillStyle = 'blue'; g.fillRect(2000, 0, 2000, 3000);
        return c.toDataURL('image/jpeg', .8).split(',')[1];
    }""")
    jpeg = base64.b64decode(data)
    exif = b'Exif\0\0II*\0' + struct.pack('<IHHHIHHI', 8, 1, 0x0112, 3, 1, 6, 0, 0) + b'GPS 41.31 69.24'
    return jpeg[:2] + b'\xff\xe1' + struct.pack('>H', len(exif) + 2) + exif + jpeg[2:]


def gallery(page):
    page.goto(BASE + '/admin/settings')
    page.wait_for_load_state('networkidle')
    page.locator('button[role=switch][id$="gallery_strip_metadata"]').click()
    submit(page)
    page.get_by_text('Settings saved').first.wait_for()

    page.goto(BASE + '/admin/albums/create')
    page.wait_for_load_state('networkidle')
    page.locator('input[id="form.title"]').fill('Summer')
    page.locator('input[id="form.slug"]').fill('summer')
    submit(page)
    page.wait_for_url(re.compile(r'/admin/albums/\d+/edit'))
    page.wait_for_load_state('networkidle')
    page.get_by_role('button', name='Upload photos').click()
    upload(page, 'phone.jpg', phone_photo(page), 'image/jpeg', '.fi-modal')
    page.locator('.fi-modal button[type=submit]').last.click()
    page.get_by_text('Photos added: 1').first.wait_for()

    page.goto(BASE + '/gallery/summer')
    page.locator('.gallery img').first.evaluate('i => i.decode()')
    page.reload()
    image = page.locator('.gallery img').first
    image.evaluate('i => i.decode()')
    size = image.evaluate('i => [i.naturalWidth, i.naturalHeight]')
    source = image.get_attribute('src')
    check('a photo from a phone is turned and made smaller', size == [480, 640] and '/uploads/gallery-previews/' in source, f'{size} {source}')
    preview = page.request.get(source).body()
    check('the preview has no EXIF', b'Exif' not in preview and b'GPS' not in preview)

    page.goto(BASE + '/admin/media')
    source = page.locator('img[src*="/uploads/media/"]').evaluate_all('all => all.map(i => i.src)')
    originals = [page.request.get(address).body() for address in source]
    check('the original has no GPS and keeps the rotation', any(b'Exif' in o for o in originals) and not any(b'GPS' in o for o in originals), source)

    page.goto(BASE + '/gallery/summer')
    page.locator('.gallery a').first.click()
    page.locator('dialog[open] img').evaluate('i => i.decode()')
    size = page.locator('dialog[open] img').evaluate('i => [i.naturalWidth, i.naturalHeight]')
    check('the photo opens on the full screen', size == [1200, 1600], size)
    page.keyboard.press('Escape')
    check('Esc closes it', page.locator('dialog[open]').count() == 0)


PICTURE = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')


def add_field(page, label, kind, inside=None, switches=()):
    """Adds a field to a content type, or to a repeater of the type, and returns its block."""
    before = page.locator('.fi-fo-repeater-item').count()
    # The button of the type is the last one on the page, the button of a repeater is inside its block.
    (inside or page).get_by_role('button', name='Add a field').last.click()
    page.wait_for_function('n => document.querySelectorAll(".fi-fo-repeater-item").length > n', arg=before)
    field = page.locator('.fi-fo-repeater-item').nth(before)
    with page.expect_response(lambda r: '/livewire' in r.url):
        field.locator('select[id$=".type"]').first.select_option(kind)
    field.locator('input[id$=".label"]').first.fill(label)
    for name in switches:
        field.locator(f'button[role=switch][id$=".{name}"]').first.click()
    return field


def choose(page, name, option):
    """Picks an option of a select in the open window and waits until the window is updated."""
    with page.expect_response(lambda r: '/livewire' in r.url):
        page.locator(f'.fi-modal select[id$=".{name}"]').select_option(label=option)


def content(page):
    """A type of content made by the owner without code: the type, its section in the admin panel, the pages on the site."""
    page.goto(BASE + '/admin/content-types/create')
    page.wait_for_load_state('networkidle')
    page.locator('input[id="form.title"]').fill('Apartments')
    page.locator('input[id="form.singular"]').fill('Apartment')
    page.wait_for_function('() => document.getElementById("form.slug").value === "apartments"')
    page.locator('input[id="form.home_count"]').fill('3')
    price = add_field(page, 'Price', 'number', switches=('required', 'filter', 'list'))
    price.locator('input[id$=".unit"]').fill('USD')
    add_field(page, 'About', 'html')
    add_field(page, 'Photo', 'image', switches=('list',))
    rooms = add_field(page, 'Rooms', 'repeater')
    add_field(page, 'Room', 'text', inside=rooms)
    add_field(page, 'Area', 'number', inside=rooms).locator('input[id$=".unit"]').fill('sq m')
    page.screenshot(path='/build/hosting-content-type.png', full_page=True)
    submit(page)
    page.wait_for_url(re.compile(r'/admin/content-types/\d+/edit'))
    page.wait_for_load_state('networkidle')

    page.locator('nav a', has_text='Apartments').first.click()
    page.wait_for_url(BASE + '/admin/entries/apartments')
    check('content: a new type gets its own section in the admin panel', True)
    page.goto(BASE + '/admin/entries/apartments/create')
    page.wait_for_load_state('networkidle')
    page.locator('input[id="form.title"]').fill('Two rooms near the park')
    page.locator('input[id="form.title"]').press('Tab')
    page.wait_for_function('() => document.getElementById("form.slug").value === "two-rooms-near-the-park"')
    page.locator('input[id="form.data.price"]').fill('52000')
    page.locator('.tiptap').first.click()
    page.keyboard.type('A bright kitchen')
    page.get_by_role('button', name='Add to rooms').click()
    page.locator('input[id$=".room"]').fill('Kitchen')
    page.locator('input[id$=".area"]').fill('14')
    page.get_by_role('button', name='Upload').click()
    upload(page, 'yard.png', PICTURE, 'image/png', '.fi-modal')
    page.locator('.fi-modal button[type=submit]').last.click()
    page.locator('.fi-fo-select', has_text='yard.png').wait_for()
    page.screenshot(path='/build/hosting-content-entry.png', full_page=True)
    page.locator('select[id="form.status"]').select_option('published')
    submit(page)
    page.wait_for_url(re.compile(r'/admin/entries/apartments/\d+/edit'))

    page.goto(BASE + '/apartments')
    page.locator('.card a', has_text='Two rooms near the park').click()
    text = page.locator('main').inner_text()
    check('content: the list and the entry open on the site', page.url == BASE + '/apartments/two-rooms-near-the-park' and all(part in text for part in ('52,000\u00a0USD', 'A bright kitchen', 'Kitchen', '14\u00a0sq m')), text)
    check('content: the uploaded picture is shown', page.locator('main .entry-images img').evaluate('i => i.complete && i.naturalWidth > 0'))
    page.screenshot(path='/build/hosting-content-site.png', full_page=True)

    for address in ('/apartments', '/'):
        page.goto(BASE + address)
        card = page.locator('.card', has_text='Two rooms near the park')
        check(f'content: the card with a price and a picture on {address}', '52,000\u00a0USD' in card.inner_text() and card.locator('img').count() == 1, card.inner_text())
    page.screenshot(path='/build/hosting-content-home.png', full_page=True)
    check('content: the entry is in the sitemap', '/apartments/two-rooms-near-the-park' in page.request.get(BASE + '/sitemap.xml').text())

    # The kind of a field is changed: the value stays.
    page.goto(BASE + '/admin/content-types')
    page.locator('tbody a', has_text='Apartments').first.click()
    page.wait_for_url(re.compile(r'/admin/content-types/\d+/edit'))
    page.wait_for_load_state('networkidle')
    page.get_by_role('button', name='Fields and data').click()
    page.locator('.fi-dropdown-list-item', has_text='Change the kind of a field').click()
    choose(page, 'field', 'Price')
    choose(page, 'kind', 'Text')
    page.get_by_text('Filled values: 1, will be converted: 1.').wait_for()
    page.screenshot(path='/build/hosting-content-convert.png')
    page.locator('.fi-modal button[type=submit]').last.click()
    page.get_by_text('The type is changed').first.wait_for()
    page.wait_for_load_state('networkidle')
    text = page.request.get(BASE + '/apartments/two-rooms-near-the-park').text()
    check('content: a number is turned into a text and keeps its value', '52000' in text and 'USD' not in text, text[-1500:])

    # The type is saved to a file and read back.
    page.get_by_role('button', name='Fields and data').click()
    with page.expect_download() as download:
        page.locator('.fi-dropdown-list-item', has_text='Export to a file').click()
    with open(download.value.path(), 'rb') as saved:
        data = json.loads(saved.read())
    check('content: the type is exported', data['key'] == 'apartments' and [f['key'] for f in data['fields']] == ['price', 'about', 'photo', 'rooms'], data)
    data.update(key='houses', slug='houses', title='Houses', singular='House')
    page.goto(BASE + '/admin/content-types')
    page.wait_for_load_state('networkidle')
    page.get_by_role('button', name='Import').click()
    upload(page, 'houses.json', json.dumps(data).encode(), 'application/json', '.fi-modal')
    page.get_by_text('A new type “Houses” with the address /houses.').wait_for()
    page.screenshot(path='/build/hosting-content-import.png')
    page.locator('.fi-modal button[type=submit]').last.click()
    page.wait_for_url(re.compile(r'/admin/content-types/\d+/edit'))
    check('content: a type is imported from a file', page.request.get(BASE + '/houses').status == 200)


SCENARIOS = {'forms': forms, 'seo': seo, 'search': search, 'gallery': gallery, 'content': content}

with sync_playwright() as p:
    browser = p.chromium.launch()
    page = watch(browser.new_context(viewport={'width': 1280, 'height': 900}, locale='en-US').new_page())
    sign_in(page, BASE)

    for path in sorted(glob.glob('/build/modules/*.zip')):
        with zipfile.ZipFile(path) as z:
            manifest = json.loads(z.read(next(n for n in z.namelist() if n.count('/') == 1 and n.endswith('/module.json'))))
        name, text = manifest['name'], manifest['description']
        if name in ('pages', 'blog') or (sys.argv[2:] and name not in sys.argv[2:]):
            continue
        try:
            if module_row(page, BASE, text).get_by_role('button', name='Disable', exact=True).count():
                press(page, module_row(page, BASE, text), 'Disable', 'Module disabled')
            press(page, module_row(page, BASE, text), 'Delete', 'Module deleted')
            check(f'{name}: the bundled copy is removed', module_row(page, BASE, text).count() == 0)
            with open(path, 'rb') as f:
                install_zip(page, BASE, os.path.basename(path), f.read())
            press(page, module_row(page, BASE, text), 'Enable', 'Module enabled')
            check(f'{name}: installed from a zip and enabled', True)
            if name in SCENARIOS:
                SCENARIOS[name](page)
            press(page, module_row(page, BASE, text), 'Disable', 'Module disabled')
            check(f'{name}: disabled, the site works', page.request.get(BASE + '/').status == 200)
        except Exception as e:
            page.screenshot(path=f'/build/hosting-module-{name}.png')
            check(f'{name}: the scenario runs to the end', False, f'{page.url}: {str(e)[:400]}')

    for theme in ('landing', 'corporate', 'default'):
        page.goto(BASE + '/admin/settings')
        page.wait_for_load_state('networkidle')
        page.locator('select[id="form.theme"]').select_option(theme)
        submit(page)
        page.get_by_text('Settings saved').first.wait_for()
        page.goto(BASE + '/')
        loaded = page.evaluate("[...document.styleSheets].some(s => s.href.includes('/theme-assets/%s/') && s.cssRules.length > 20)" % theme)
        check(f'theme {theme}: chosen in the settings, the home page is styled', loaded and page.locator('h1').count() == 1)

    def seen_address(address, headers=None):
        """The address of the visitor, as the settings page shows it."""
        context = browser.new_context(locale='en-US', extra_http_headers=headers or {})
        tab = context.new_page()
        sign_in(tab, address)
        tab.goto(address + '/admin/settings')
        found = re.search(r'as the site sees it: (\S+)\. The connection came from (\S+)\.', tab.locator('main').inner_text())
        context.close()
        return found.groups() if found else None

    me = socket.gethostbyname(socket.gethostname())
    forged = {'X-Forwarded-For': '203.0.113.7'}
    seen = seen_address('http://proxied.test', forged)
    check('an unknown proxy is not trusted', seen == ('127.0.0.1', '127.0.0.1'), seen)

    def trust(addresses):
        page.goto(BASE + '/admin/settings')
        page.wait_for_load_state('networkidle')
        page.locator('textarea[id="form.proxy_addresses"]').fill(addresses)
        submit(page)
        page.get_by_text('Settings saved').first.wait_for()

    trust('127.0.0.1')
    seen = seen_address('http://proxied.test', forged)
    check('behind a known proxy the real address is seen, not the forged one', seen == (me, '127.0.0.1'), f'{seen}, expected {me}')
    seen = seen_address(BASE, forged)
    check('without a proxy the forged address is ignored', seen == (me, me), f'{seen}, expected {me}')
    # Left in place, the setting would make the first check fail in the next run on the same stand.
    trust('')

    status = report(BASE)
    browser.close()

sys.exit(status)
