from pathlib import Path
from playwright.sync_api import sync_playwright
import os

html = (Path(__file__).resolve().parents[1] / 'codex-handoff-v1' / 'index.html').read_text(encoding='utf-8')
with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.environ.get('NABEEH_CHROMIUM'))
    for width in (320, 390, 1440):
        page = browser.new_page(viewport={'width': width, 'height': 850})
        errors, external = [], []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.route('http**', lambda route: (external.append(route.request.url), route.abort()))
        page.set_content(html)
        q = page.locator
        def go(name):
            q(f'[data-page="{name}"]').click()
            assert q(f'#page-{name}').is_visible()
            assert page.evaluate('document.activeElement.id') == f'{name}-heading'
        assert page.locator('html').get_attribute('dir') == 'rtl'
        for name in ('overview','inbox','knowledge','integrations','settings'):
            go(name)
            assert page.evaluate('document.documentElement.scrollWidth === innerWidth'), (width, name)
        go('integrations')
        assert q('#connect-button').is_disabled()
        q('#integration-consent').check()
        q('#connect-button').click()
        go('inbox')
        q('#messages .bubble').first.evaluate('(node) => { node.dataset.original = "yes"; }')
        q('#suggestions button').first.click()
        assert q('#messages .bubble').first.get_attribute('data-original') == 'yes'
        assert q('#messages .source').last.inner_text().startswith('قاعدة معرفة روز المدينة')
        q('#chat-question').fill('<b>اختبار نص</b>')
        q('#chat-send').click()
        assert q('#messages .user').last.inner_text() == '<b>اختبار نص</b>'
        assert q('#messages .user b').count() == 0
        q('#chat-question').fill('مسودة تخص متجر الورد')
        q('#store-select').select_option('cake')
        assert 'اختبار نص' not in q('#messages').inner_text()
        assert q('#chat-question').input_value() == ''
        q('#store-select').select_option('rose')
        go('knowledge')
        q('#product-price').fill('123.50')
        q('#product-stock').fill('42')
        q('#knowledge-form button[type=submit]').click()
        q('#store-select').select_option('cake')
        assert q('#product-stock').input_value() != '42'
        q('#store-select').select_option('rose')
        assert q('#product-stock').input_value() == '42'
        go('settings')
        q('#enable-handoff').uncheck()
        q('#settings-form button[type=submit]').click()
        go('inbox')
        assert q('#handoff-button').is_disabled()
        q('#chat-question').fill('سؤال غير معروف')
        q('#chat-send').click()
        assert q('#messages .source').last.inner_text() == 'المصدر غير متاح'
        assert q('#metric-handoffs').text_content() == '1'
        go('integrations')
        q('#disconnect-button').click()
        q('#store-select').select_option('salon')
        assert q('#connect-button').is_disabled()
        go('inbox')
        assert q('#chat-send').is_disabled()
        assert not errors and not external, (errors, external)
        print(f'{width}px RTL: all five pages no viewport overflow; connect, revoke, paused, catalog isolation, text rendering passed. Draft isolation, handoff metric and focus passed.')
        page.close()
    browser.close()
