"""Verify the merchant setup journey using the disposable local pilot."""
import os
import sys
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

url = urlsplit(sys.argv[1])
if url.scheme != "http" or url.hostname != "127.0.0.1" or not url.port:
    raise SystemExit("Use the loopback URL printed by npm run pilot")
root = url.geturl().rstrip("/")

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ.get("NABEEH_CHROMIUM"))
    page = browser.new_page(viewport={"width":390,"height":844})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
    page.goto(root + "/setup")
    expect(page.locator("#setup-status")).to_contain_text("بعد قبول طلب المتجر")
    expect(page.locator("#setup-tools")).to_be_hidden()

    page.goto(root + "/onboarding")
    page.locator("#submit-application").click()
    expect(page.locator("#application-status")).to_have_text("قيد المراجعة")
    expect(page.locator("#open-setup")).to_be_hidden()
    page.locator("#approve").click()
    page.locator("#open-setup").click()
    expect(page.locator("#setup-tools")).to_be_visible()
    page.locator("#store-policy").fill("الاستلام من الفرع متاح طوال الأسبوع.")
    page.locator("#add-faq").click()
    page.get_by_label("السؤال الشائع").fill("أين الفرع؟")
    page.get_by_label("الجواب المعتمد").fill("فرعنا في المدينة المنورة.")
    page.locator("#add-faq").click()
    page.get_by_label("السؤال الشائع").nth(1).fill("كم سعر باقة الورد؟")
    page.get_by_label("الجواب المعتمد").nth(1).fill("سعر غير معتمد: 1 ريال")
    page.locator("#save-knowledge").click()
    expect(page.locator("#knowledge-status")).to_have_text("حُفظت معرفة المتجر.")
    expect(page.locator("#knowledge-step")).to_have_text("مكتمل")

    def ask(text, source, reply=None):
        page.locator("#setup-question").fill(text)
        page.get_by_role("button", name="اختبار الإجابة").click()
        expect(page.locator("#simulation-source")).to_contain_text(source)
        expect(page.locator("#simulation-status")).to_have_text("اكتمل الاختبار.")
        if reply:
            expect(page.locator("#simulation-reply")).to_contain_text(reply)

    ask("اين الفرع؟", "أسئلة المتجر الشائعة", "المدينة المنورة")
    ask("ما هي سياسة المتجر؟", "سياسة المتجر", "طوال الأسبوع")
    ask("كم سعر باقة الورد؟", "الكتالوج غير متصل")
    expect(page.locator("#preview-step")).to_have_text("مكتمل")
    page.reload()
    expect(page.locator("#store-policy")).to_have_value("الاستلام من الفرع متاح طوال الأسبوع.")
    expect(page.locator("#preview-step")).to_have_text("مكتمل")

    page.get_by_role("link", name="الكتالوج والربط التجريبي").click()
    page.locator("#consent").check()
    page.locator("#connect").click()
    expect(page.locator("#state")).to_have_text("متصل")
    page.goto(root + "/setup")
    ask("كم سعر باقة الورد؟", "كتالوج المتجر", "159.50")
    ask("هل عندكم باقة؟", "أكثر من منتج مطابق")
    ask("أحتاج مساعدة في الإرجاع", "يحتاج إلى موظف")

    headers = {"Origin":root,"X-Nabeeh-Pilot":"1"}
    def access(action, store):
        token = page.request.post(root + f"/pilot/{action}/{store}", headers=headers).json()["token"]
        return {**headers,"Authorization":"Bearer " + token}

    owner = access("session","store-rose")
    other = access("session","store-cake")
    staff = access("staff","store-rose")
    setup = root + "/pilot/setup/store-rose"
    assert page.request.get(setup, headers=other).status == 403
    assert page.request.get(setup, headers=staff).status == 403
    assert page.request.post(setup, headers=owner, data={"revision":0,"policy":"","faqs":[]}).status == 409
    inbox = root + "/v1/laylaty/connections/store-rose/inbox"
    assert page.request.get(inbox, headers=staff).json()["turns"] == []
    page.locator("#setup-store").select_option("store-cake")
    expect(page.locator("#setup-tools")).to_be_hidden()
    expect(page.locator("#setup-status")).to_contain_text("بعد قبول طلب المتجر")
    assert page.evaluate("document.documentElement.scrollWidth === innerWidth")
    assert not errors, errors
    browser.close()

print("Setup passed: approval, isolation, saved knowledge, evidence, and simulations without tickets.")
