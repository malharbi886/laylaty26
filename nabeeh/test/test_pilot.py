"""Browser checks for a fresh npm run pilot session."""
import os
import sys
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

url = urlsplit(sys.argv[1])
if (url.scheme, url.hostname, url.path) != ("http", "127.0.0.1", "") or not url.port:
    raise SystemExit("Use the loopback URL printed by npm run pilot")

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ.get("NABEEH_CHROMIUM"))
    page = browser.new_page(viewport={"width": 390, "height": 850})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
    local = url.geturl()
    page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(local + "/") else route.abort())
    page.goto(local)
    state = page.locator("#state")
    store = page.locator("#store")
    expect(state).to_have_text("غير متصل")
    expect(page.locator("#connect")).to_be_disabled()
    assert page.evaluate("document.documentElement.scrollWidth === innerWidth")

    page.locator("#consent").check()
    with page.expect_response(lambda r: r.url.endswith("/v1/laylaty/connections") and r.request.method == "POST") as result:
        page.locator("#connect").click()
    assert result.value.status == 201
    first = result.value.json()["connectionId"]
    expect(state).to_have_text("متصل")
    page.reload()
    expect(page.locator("#connection-id")).to_have_text(first)

    with page.expect_response(lambda r: r.url.endswith("/pilot/session/store-cake")) as session:
        store.select_option("store-cake")
    token = session.value.json()["token"]
    expect(state).to_have_text("غير متصل")
    rose = local + "/v1/laylaty/connections/store-rose"
    assert page.request.get(rose, headers={"Authorization": "Bearer " + token}).json()["state"] == "NOT_CONNECTED"
    assert page.request.get(rose).status == 401

    page.locator("#consent").check()
    page.locator("#connect").click()
    expect(state).to_have_text("متصل")
    second = page.locator("#connection-id").inner_text()
    assert second and second != first

    store.select_option("store-rose")
    expect(page.locator("#connection-id")).to_have_text(first)
    with page.expect_response(lambda r: r.url == rose and r.request.method == "DELETE") as revoked:
        page.locator("#disconnect").click()
    assert revoked.value.status == 200
    expect(state).to_contain_text("أُلغي الربط")
    page.reload()
    expect(state).to_contain_text("أُلغي الربط")
    store.select_option("store-cake")
    expect(state).to_have_text("متصل")
    expect(page.locator("#connection-id")).to_have_text(second)
    assert not errors, errors
    browser.close()
print("Pilot passed: consent, two isolated tenants, persisted links and revocation, and unauthenticated rejection.")
