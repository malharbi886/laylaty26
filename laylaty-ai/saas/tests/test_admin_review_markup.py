#!/usr/bin/env python3
"""Static demo admin page contract checks; does not simulate DOM interactions."""
from pathlib import Path
html=(Path(__file__).resolve().parents[1]/"demo"/"laylaty-admin-merchant-review.html").read_text(encoding="utf-8")
required=[
    'lang="ar"', 'dir="rtl"', '#681B3B', '#B58A4C',
    'PENDING', 'APPROVED', 'REJECTED',
    'LAYLATY_MARKETPLACE','LAYLATY_POS','LAYLATY_ACCOUNTING','LAYLATY_HALLS','LAYLATY_AI',
    'لا تُرسل إلى إدارة ليلتي', 'ولا تُفعّل أي خدمة حقيقية',
    'data-filter="PENDING"', 'data-filter="APPROVED"', 'data-filter="REJECTED"',
    "r.status=status;render();", "r.active.push(code);render();"
]
missing=[item for item in required if item not in html]
if missing:
    raise AssertionError(f"Missing demo admin contract: {missing!r}")
print("PASS demo admin UI has Arabic brand, five services, three review states and synthetic-only disclosure")
