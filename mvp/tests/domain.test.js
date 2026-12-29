// تست‌های واحد منطق خالص دامنه (mvp/src/domain.js) — معادل سرویس‌های PHP.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    MATCH_WEIGHTS,
    sanitizeText,
    generateQuoteNumber,
    generatePublicCode,
    computeMatch,
    landedCost,
    rankByLanded,
    splitEscrow,
    detectContractMismatch,
    rfqQualityWarnings,
    suggestQuoteDraft,
    payloadHash,
} from '../src/domain.js';

test('sanitizeText: تلفن با ارقام فارسی و فاصله پرچم و حذف می‌شود', () => {
    const r = sanitizeText('برای هماهنگی با ۰۹۱۲ ۳۴۵ ۶۷۸۹ تماس بگیرید');
    assert.equal(r.flagged, true);
    assert.ok(!r.clean.includes('0912'));
});

test('sanitizeText: ایمیل و آیدی تلگرام گرفته می‌شوند، متن عادی سالم است', () => {
    assert.equal(sanitizeText('ایمیل seller@example.com است').flagged, true);
    assert.equal(sanitizeText('در تلگرام با @sellerco هستیم').flagged, true);
    assert.equal(sanitizeText('لطفاً زمان تحویل را تأیید کنید.').flagged, false);
});

test('generateQuoteNumber / generatePublicCode: قالب و یکتایی با وجود کال‌بک برخورد', () => {
    let calls = 0;
    const n = generateQuoteNumber(() => { calls += 1; return calls < 3; }, 2026);
    assert.match(n, /^Q-2026-\d{6}$/);
    assert.ok(calls >= 3);
    assert.match(generatePublicCode(() => false), /^SUP-[A-Z0-9]{4}$/);
});

const RFQ = { category_id: 1, hs_code_id: '720810' };
const goodCompany = { verification_status: 'verified', trust_score: 80, country: 'IR', legal_name: 'x', national_id: '1', trade_license_no: '2', tax_id: '3' };
const goodProduct = { category_id: 1, hs_code_id: '720810', title: 'ورق گالوانیزه DX51', description: '', lead_time_days: 21 };

test('computeMatch: تأمین‌کنندهٔ واجدشرط قبول با ۸ عامل دلیل و مجموع وزن ۱۰۰', () => {
    const r = computeMatch(RFQ, goodCompany, {
        product: goodProduct, certCount: 2, capacityFree: 500, requiredQty: 100, specKeys: [], profileFilled: 4,
    });
    assert.equal(r.hardPass, true);
    assert.ok(r.score > 0);
    assert.equal(r.reasons.length, 8);
    assert.equal(r.reasons.reduce((a, x) => a + x.weight, 0), Object.values(MATCH_WEIGHTS).reduce((a, b) => a + b, 0));
    assert.equal(Object.values(MATCH_WEIGHTS).reduce((a, b) => a + b, 0), 100);
});

test('computeMatch: فیلتر سخت — احرازنشده، ظرفیت ناکافی، بلاک‌لیست و دستهٔ اشتباه رد می‌شوند', () => {
    const base = { product: goodProduct, certCount: 0, capacityFree: 500, requiredQty: 100, specKeys: [], profileFilled: 0 };
    assert.equal(computeMatch(RFQ, { ...goodCompany, verification_status: 'pending' }, base).hardPass, false);
    assert.equal(computeMatch(RFQ, goodCompany, { ...base, capacityFree: 10 }).hardPass, false);
    assert.equal(computeMatch(RFQ, goodCompany, { ...base, blocked: true }).hardPass, false);
    assert.equal(computeMatch(RFQ, goodCompany, { ...base, product: { ...goodProduct, category_id: 99 } }).hardPass, false);
    assert.equal(computeMatch(RFQ, goodCompany, { ...base, product: null }).hardPass, false);
});

test('landedCost: محاسبهٔ دقیق بهای تمام‌شده با عوارض روی CIF و ضریب ریسک', () => {
    const r = landedCost({ unit_price: 100, currency: 'USD', quantity: 10 }, {
        freight: 10, insurance: 2, duty_rate: 0.1, clearance: 5, risk_factor: 0.05,
    });
    assert.equal(r.lines.goods, 100);
    assert.equal(r.lines.duty, 11.2); // (100+10+2)*10%
    assert.equal(r.unit_landed, 134.61);
    assert.equal(r.total_landed, 1346.1);
});

test('rankByLanded: مرتب‌سازی بر پایهٔ بهای تمام‌شده + پرچم قیمت غیرعادی پایین', () => {
    const rows = rankByLanded([
        { quote: { unit_price: 200, currency: 'USD', quantity: 1 }, costs: {} },
        { quote: { unit_price: 100, currency: 'USD', quantity: 1 }, costs: {} },
        { quote: { unit_price: 210, currency: 'USD', quantity: 1 }, costs: {} },
    ]);
    assert.deepEqual(rows.map((r) => r.quote.unit_price), [100, 200, 210]);
    assert.equal(rows[0].anomaly_low, true); // 100 بیش از ۳۵٪ زیر میانهٔ ۲۰۰
    assert.equal(rows[1].anomaly_low, false);
});

test('splitEscrow: جمع مراحل دقیقاً برابر مبلغ کل است', () => {
    const parts = splitEscrow(1000001);
    assert.equal(parts.length, 4);
    assert.equal(parts.reduce((a, p) => a + p.amount, 0), 1000001);
    assert.deepEqual(parts.map((p) => p.trigger_event), ['advance', 'ready', 'bl_issued', 'delivered']);
});

test('detectContractMismatch: مغایرت مقدار و فروش زیر خرید هشدار دارد', () => {
    const w = detectContractMismatch(
        { quantity: 100, amount: 1000, currency: 'USD' },
        { quantity: 95, amount: 900, currency: 'USD' },
    );
    assert.equal(w.length, 2);
    assert.deepEqual(detectContractMismatch(
        { quantity: 100, amount: 1000, currency: 'USD' },
        { quantity: 100, amount: 1100, currency: 'USD' },
    ), []);
});

test('rfqQualityWarnings: فیلدهای حیاتی گمشده هشدار می‌دهند', () => {
    const bad = rfqQualityWarnings({}, [{ title: 'ورق', quantity: 0 }]);
    assert.ok(bad.length >= 3);
    const good = rfqQualityWarnings(
        { destination_country: 'IQ', incoterm: 'CIF', currency: 'USD', quote_deadline: '2999-01-01' },
        [{ title: 'ورق', quantity: 10, spec: { grade: 'DX51' } }],
    );
    assert.deepEqual(good, []);
});

test('suggestQuoteDraft و payloadHash پایدار', () => {
    const draft = suggestQuoteDraft({ price_min: 1000, price_max: 1200, lead_time_days: 14, currency: 'USD' }, { id: 7, quantity: 50 });
    assert.equal(draft.unit_price, 1100);
    assert.equal(draft.rfq_item_id, 7);
    assert.equal(payloadHash({ b: 1, a: 2 }), payloadHash({ a: 2, b: 1 }));
});
