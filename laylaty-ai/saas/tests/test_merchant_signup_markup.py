#!/usr/bin/env python3
"""Static contract checks for the Laylaty demo signup: not browser E2E."""
from html.parser import HTMLParser
from pathlib import Path

page=Path(__file__).resolve().parents[1] / "demo" / "laylaty-merchant-join.html"
html=page.read_text(encoding="utf-8")

class FormParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.services=[]
        self.step_ids=[]
        self.pages=[]
        self.uploads=[]
        self.required=[]
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=="input" and a.get("name")=="services":
            assert a.get("type")=="checkbox"
            self.services.append(a.get("value"))
        if "data-progress" in a:
            self.step_ids.append(a["data-progress"])
        if "data-page" in a:
            self.pages.append(a["data-page"])
        if tag=="input" and a.get("type")=="file":
            self.uploads.append(a)
        if tag in ("input","select") and "required" in a:
            self.required.append(a.get("name"))
p=FormParser()
p.feed(html)
expected=["LAYLATY_MARKETPLACE","LAYLATY_POS","LAYLATY_ACCOUNTING","LAYLATY_HALLS","LAYLATY_AI"]
assert p.services==expected,(p.services,expected)
assert p.step_ids==["0","1","2","3"]
assert p.pages==["0","1","2","3"]
assert {x["name"] for x in p.uploads}=={"registration","identity"}
assert {"business","contact","email","phone","city","activity","registration","identity"}<=set(p.required)
assert all(color in html for color in ("#681B3B","#B58A4C","#FFFFFF"))
assert html.count('class="service-art"')==5
assert "لا يرفع المستندات" in html and "لا ينشئ طلبًا حقيقيًا" in html
assert 'dir="rtl"' in html and 'lang="ar"' in html
assert "FormData(form)" in html and "textContent" in html
print("PASS onboarding: 5 services, illustrations, 4 steps, required documents and brand colors")
