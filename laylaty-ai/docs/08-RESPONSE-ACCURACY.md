# Laylaty AI — Response accuracy is a release blocker

## Non-negotiable contract
- Separate **requested guest count** from **package maximum capacity**.
- State requested quantity in customized replies. If the package is priced for a fixed capacity,
  distinguish fixed package price from a per-guest price; NEVER imply a discount automatically.
- Do not fabricate price, discounts, taxes, availability, booking confirmation, deposit receipt,
  cancellation policies, inventory, or execution status.
- Prices and booking availability must come from an approved, up-to-date source (and from the
  authoritative Laylaty API for live bookings), not merely a model-generated text answer.
- Exact numbers, package IDs, date/time/timezone, taxes, requested quantities and quote totals
  are validated by deterministic business logic before customer-facing output.
- If a required value is absent, stale or inconsistent, **abstain and escalate** rather than guess.
- Synthetic fixture data must be clearly marked TEST / SIMULATED in output.

## Test case
Package Gold: maximum 350 guests, fixed synthetic package price 18,500 SAR.
Client wants 300 guests and coffee add-on 2,000 SAR.
Correct custom answer: "الباقة الذهبية تشمل تجهيزات وخدمات المناسبة لـ300 ضيف حسب طلبك، ضمن الحد الأقصى للباقة وهو 350 ضيفًا. سعر الباقة التجريبي الثابت 18,500 ريال، وركن القهوة 2,000 ريال، والإجمالي 20,500 ريال. هذه بيانات محاكاة وليست عرض سعر أو توفرًا مؤكدًا."
Avoid: "بوفيه لـ350 ضيفًا" if this implies customer requested or will receive catering
for 350. Do not invent per-person prices or scaled reductions.

## Architecture
1. Retrieve tenant-approved, scoped facts with source/version/timestamp.
2. Normalize customer intent and parameters.
3. Validate capacity, package applicability, extras, and quote freshness in a deterministic service.
4. Produce a structured quote DTO from verified source facts; no free-form model calculations.
5. Generate concise natural-language response **from that DTO**.
6. Validate response numbers and claims against DTO; if failed, do not send.
7. Record source and quote version for audit; human handoff on ambiguity.

This repository currently contains an **isolated pure guard and test**, not an
end-to-end LLM response validator or a production booking/quotation engine.
