"""Browser and API checks for the synthetic merchant registration pilot."""
import base64
import os
import sys
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

url = urlsplit(sys.argv[1])
if url.scheme != "http" or url.hostname != "127.0.0.1" or not url.port:
    raise SystemExit("Use the loopback URL printed by npm run pilot")
root = url.geturl().rstrip("/")
png = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD1sAAAAASUVORK5CYII=")

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ.get("NABEEH_CHROMIUM"))
    page = browser.new_page(viewport={"width": 390, "height": 850})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
    page.goto(root + "/onboarding")
    state = page.locator("#application-status")
    expect(state).to_contain_text("لم يُرسل طلب")
    page.locator("#source").select_option("external")
    expect(page.locator("#submit-application")).to_be_disabled()
    headers = {"Origin": root, "X-Nabeeh-Pilot": "1"}

    def token(role, store):
        return page.request.post(root + "/pilot/" + role + "/" + store, headers=headers).json()["token"]

    def access(role, store):
        return {**headers, "Authorization": "Bearer " + token(role, store)}

    rose = root + "/pilot/applications/store-rose"
    owner = access("session", "store-rose")
    other = access("session", "store-cake")
    assert page.request.post(rose, headers=owner, data={"source": "external"}).status == 400
    assert page.request.get(rose, headers=other).status == 403
    assert page.request.post(rose, headers=owner, data={
        "source": "external", "fileName": "invalid.pdf", "content": "aW52YWxpZA==",
    }).status == 400

    def attach(name):
        page.locator("#document").set_input_files({"name": name, "mimeType": "image/png", "buffer": png})
        page.locator("#submit-application").click()
        expect(state).to_have_text("قيد المراجعة")
        expect(page.locator("#current-file")).to_contain_text(name)

    attach("sample.png")
    reference = page.locator("#application-id").inner_text()
    staff = access("staff", "store-rose")
    assert page.request.get(rose + "/document/1", headers=owner).status == 403
    assert page.request.get(rose + "/document/1", headers=access("staff", "store-cake")).status == 403
    document = page.request.get(rose + "/document/1", headers=staff)
    assert document.body() == png
    assert document.headers["content-disposition"] == 'attachment; filename="nabeeh-document.png"'
    assert document.headers["x-content-type-options"] == "nosniff"
    assert document.headers["cache-control"] == "no-store"
    with page.expect_download() as attachment:
        page.locator("#download-document").click()
    assert attachment.value.suggested_filename == "nabeeh-document.png"
    assert attachment.value.path().read_bytes() == png
    expect(page.locator("#note")).to_be_enabled()
    assert page.request.post(rose + "/review", headers=owner, data={"revision": 1, "decision": "approved"}).status == 403
    page.locator("#note").fill("يرجى إرفاق نسخة أوضح.")
    page.locator("#changes").click()
    expect(state).to_have_text("يحتاج تعديلًا")
    expect(page.locator("#review-note")).to_contain_text("نسخة أوضح")
    expect(page.locator("#submit-application")).to_be_disabled()
    attach("replacement.png")
    expect(page.locator("#application-id")).to_have_text(reference)
    assert page.request.get(rose + "/document/1", headers=staff).status == 404
    assert page.request.get(rose + "/document/3", headers=staff).body() == png
    assert page.request.post(rose + "/review", headers=access("staff", "store-rose"), data={
        "revision": 1, "decision": "approved",
    }).status == 409
    page.locator("#approve").click()
    expect(state).to_have_text("تم قبول الطلب")
    assert page.request.get(rose + "/document/3", headers=staff).status == 404
    page.reload()
    expect(state).to_have_text("تم قبول الطلب")
    expect(page.locator("#current-file")).to_contain_text("replacement.png")
    page.locator("#merchant").select_option("store-cake")
    expect(state).to_contain_text("لم يُرسل طلب")
    expect(page.locator("#documents")).to_be_hidden()
    page.locator("#submit-application").click()
    expect(state).to_have_text("قيد المراجعة")
    assert page.evaluate("document.documentElement.scrollWidth === innerWidth")
    assert not errors, errors
    browser.close()
print("Onboarding passed: required files, invalid uploads, tenant and review isolation, replacement, approval, and Laylaty path.")
