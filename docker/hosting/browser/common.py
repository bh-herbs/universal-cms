"""What the scenarios share."""
import re
import struct
import zlib

EMAIL, PASSWORD = 'owner@example.test', 'local-test-password'
failures, problems = [], []


def check(name, passed, detail=''):
    print(('ok    ' if passed else 'FAIL  ') + name + ('' if passed else f'  {detail}'), flush=True)
    if not passed:
        failures.append(name)


def picture(width=640, height=360):
    rows = b''.join(b'\0' + bytes(v for x in range(width) for v in (40, 90 + x % 120, 160)) for _ in range(height))
    chunk = lambda kind, data: struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(rows)) + chunk(b'IEND', b'')


def watch(page):
    page.set_default_timeout(20000)
    page.on('pageerror', lambda e: problems.append(f'script error on {page.url}: {e}'))
    page.on('response', lambda r: problems.append(f'{r.status} {r.request.method} {r.url}') if r.status >= 400 else None)
    page.on('requestfailed', lambda r: problems.append(f'failed {r.url} {r.failure}') if 'ERR_ABORTED' not in str(r.failure) else None)
    return page


def submit(page):
    page.evaluate("document.querySelector('form#form, form[wire\\\\:submit]').requestSubmit()")


def upload(page, name, data, mime, scope=''):
    field = f'{scope} .filepond--root input[type=file]'.strip()
    page.wait_for_selector(field, state='attached')
    page.wait_for_timeout(500)
    page.set_input_files(field, {'name': name, 'mimeType': mime, 'buffer': data})
    page.wait_for_selector(f'{scope} .filepond--item[data-filepond-item-state=processing-complete]'.strip())


def sign_in(page, base):
    page.goto(base + '/admin')
    page.fill('input[type=email]', EMAIL)
    page.fill('input[type=password]', PASSWORD)
    page.click('button[type=submit]')
    page.wait_for_url(base + '/admin')
    page.wait_for_load_state('networkidle')


def module_row(page, base, text):
    page.goto(base + '/admin/modules')
    return page.locator('tr', has_text=text)


def press(page, row, button, message):
    """Press a button of a table row, confirm if asked, wait for the notification."""
    row.get_by_role('button', name=button, exact=True).click()
    page.wait_for_timeout(700)
    confirm = page.locator('.fi-modal button', has_text=re.compile(f'^\\s*(Confirm|{button})\\s*$'))
    if confirm.count() and confirm.last.is_visible():
        confirm.last.click()
    page.get_by_text(message).first.wait_for()


def install_zip(page, base, name, data):
    page.goto(base + '/admin/modules')
    page.get_by_role('button', name='Install from zip').click()
    upload(page, name, data, 'application/zip', '.fi-modal')
    page.locator('.fi-modal button[type=submit]').last.click()
    page.get_by_text('Module installed').wait_for()


def report(base):
    check('no errors in the browser', not problems, '\n        '.join([''] + problems[:15]))
    print(f'{base}: ' + ('all passed' if not failures else f'{len(failures)} failed'))
    return bool(failures)
