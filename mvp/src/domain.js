// منطق خالص دامنهٔ تجارت — بدون I/O، کاملاً تست‌پذیر.
// این توابع معادل سرویس‌های PHP در app/Trade/Services هستند و باید رفتاری یکسان داشته باشند:
//   AnonymityService, MatchingService, LandedCostService, EscrowService, ContractService
import { createHash, randomInt } from 'node:crypto';

export const MATCH_WEIGHTS = {
    category_hs: 25,       // تطابق دسته و کد HS
    spec: 20,              // تطابق مشخصات فنی و استاندارد
    certificates: 12,      // گواهینامه‌های مورد نیاز مقصد
    performance: 12,       // سابقهٔ عملکرد
    capacity_leadtime: 10, // ظرفیت آزاد و زمان تحویل
    logistics: 8,          // نزدیکی لجستیکی (بندر/مرز)
    price_history: 8,      // سطح قیمت تاریخی نسبت به میانهٔ دسته
    profile_quality: 5,    // کیفیت و کامل بودن پروفایل و مدارک
};

export const MIN_QUOTES_TO_SHOW = 3;

export const DEFAULT_ESCROW_MILESTONES = [
    { name: 'پیش‌پرداخت', trigger_event: 'advance', percent: 30 },
    { name: 'آمادهٔ حمل', trigger_event: 'ready', percent: 40 },
    { name: 'ارائهٔ بارنامه', trigger_event: 'bl_issued', percent: 20 },
    { name: 'تأیید تحویل', trigger_event: 'delivered', percent: 10 },
];

const round2 = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100;

// ---------------------------------------------------------------- بینامی

/** شمارهٔ عمومی پیشنهاد: تصادفی و مستقل از ترتیب ثبت (جلوگیری از همبستگی). */
export function generateQuoteNumber(exists = () => false, year = new Date().getFullYear()) {
    let number;
    do {
        number = `Q-${year}-${String(randomInt(100000, 1000000)).padStart(6, '0')}`;
    } while (exists(number));
    return number;
}

/** کد عمومی تأمین‌کننده در یک استعلام (SUP-8F31). */
export function generatePublicCode(exists = () => false) {
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let code;
    do {
        code = 'SUP-' + Array.from({ length: 4 }, () => alphabet[randomInt(alphabet.length)]).join('');
    } while (exists(code));
    return code;
}

function normalizeDigits(text) {
    const fa = '۰۱۲۳۴۵۶۷۸۹';
    const ar = '٠١٢٣٤٥٦٧٨٩';
    return String(text).replace(/[۰-۹]/g, (d) => String(fa.indexOf(d))).replace(/[٠-٩]/g, (d) => String(ar.indexOf(d)));
}

/**
 * فیلتر تماس مستقیم در متن پیام/سند: ایمیل، تلفن (با ارقام فارسی و فاصله‌گذاری)،
 * لینک، آیدی شبکه‌های اجتماعی و نام پیام‌رسان‌ها.
 */
export function sanitizeText(text) {
    let clean = normalizeDigits(text);
    let flagged = false;
    const patterns = [
        /[\w.+-]+@[\w-]+\.[\w.]+/,                    // ایمیل
        /(https?:\/\/|www\.)[^\s]+/,                   // لینک
        /(\+?\d[\d\s\-()]{7,}\d)/,                     // تلفن با فاصله/خط تیره
        /(^|\s)@[\w]{4,}/,                             // آیدی شبکهٔ اجتماعی
        /\b(telegram|whatsapp|wa\.me|t\.me)\b/i,       // نام پیام‌رسان‌ها
    ];
    for (const pattern of patterns) {
        if (pattern.test(clean)) flagged = true;
        clean = clean.replace(pattern, '[حذف شد]');
    }
    return { clean, flagged };
}

// ---------------------------------------------------------------- تطبیق

/** نسبت پوشش کلیدهای مشخصات استعلام در متن محصول (MVP ساده؛ معنایی در فاز ۲). */
export function specHitRatio(specKeys, haystack) {
    const keys = [...new Set(specKeys || [])];
    if (!keys.length) return null;
    const text = String(haystack || '').toLowerCase();
    const hit = keys.filter((k) => text.includes(String(k).toLowerCase())).length;
    return hit / keys.length;
}

/**
 * تطبیق یک شرکت با یک استعلام.
 * enrich: { product, certCount, capacityFree, blocked, requiredQty, specKeys, profileFilled }
 * خروجی: { hardPass, hardReasons[], score, reasons[{factor,weight,points,note}] }
 */
export function computeMatch(rfq, company, enrich = {}) {
    const hardReasons = [];
    const product = enrich.product || null;

    if (company.verification_status !== 'verified') hardReasons.push('احراز هویت شرکت کامل نیست');
    if (enrich.blocked) hardReasons.push('در فهرست محدودیت/مسدودی (blocklist) است');
    if (!product) {
        hardReasons.push('محصولی در دستهٔ استعلام ندارد');
    } else if (rfq.category_id != null && String(product.category_id) !== String(rfq.category_id)) {
        hardReasons.push('دستهٔ محصول با دستهٔ استعلام یکی نیست');
    }
    if (enrich.capacityFree != null && (enrich.requiredQty || 0) > 0 && enrich.capacityFree < enrich.requiredQty) {
        hardReasons.push('ظرفیت آزاد کافی نیست (' + enrich.capacityFree + ' از ' + enrich.requiredQty + ')');
    }

    if (hardReasons.length) return { hardPass: false, hardReasons, score: 0, reasons: [] };

    const factors = Object.fromEntries(
        Object.entries(MATCH_WEIGHTS).map(([key, weight]) => [key, { weight, ratio: 0, note: '' }]),
    );

    const hsMatch = rfq.hs_code_id != null && String(product.hs_code_id ?? '') === String(rfq.hs_code_id);
    factors.category_hs.ratio = hsMatch ? 1 : 0.7;
    factors.category_hs.note = hsMatch ? 'دسته و کد HS یکسان' : 'دسته یکسان (کد HS متفاوت/نامشخص)';

    const hitRatio = specHitRatio(enrich.specKeys || [], `${product.title || ''} ${product.description || ''}`);
    if (hitRatio == null) {
        factors.spec.ratio = 0.5;
        factors.spec.note = 'استعلام مشخصهٔ ساخت‌یافته ندارد';
    } else {
        factors.spec.ratio = hitRatio;
        factors.spec.note = `پوشش مشخصات: ${Math.round(hitRatio * 100)}٪`;
    }

    const certCount = enrich.certCount || 0;
    factors.certificates.ratio = Math.min(1, certCount / 2);
    factors.certificates.note = certCount > 0 ? `${certCount} گواهینامهٔ ثبت‌شده` : 'گواهینامه‌ای ثبت نشده';

    factors.performance.ratio = Math.min(1, Math.max(0, (company.trust_score || 0) / 100));
    factors.performance.note = `امتیاز اعتماد ${company.trust_score || 0} از ۱۰۰`;

    factors.capacity_leadtime.ratio = product.lead_time_days ? 0.8 : 0.4;
    factors.capacity_leadtime.note = product.lead_time_days
        ? `زمان تحویل اعلامی ${product.lead_time_days} روز`
        : 'زمان تحویل اعلام نشده';

    factors.logistics.ratio = company.country === 'IR' ? 0.6 : 0.4;
    factors.logistics.note = `کشور مبدأ: ${company.country}`;

    factors.price_history.ratio = 0.5;
    factors.price_history.note = 'دادهٔ تاریخی کافی نیست (خنثی)';

    const filled = enrich.profileFilled ?? 0;
    factors.profile_quality.ratio = Math.min(1, filled / 4);
    factors.profile_quality.note = `${filled} از ۴ فیلد هویتی کامل`;

    let total = 0;
    const reasons = [];
    for (const [key, f] of Object.entries(factors)) {
        const points = round2(f.weight * f.ratio);
        total += points;
        reasons.push({ factor: key, weight: f.weight, points, note: f.note });
    }

    return { hardPass: true, hardReasons: [], score: round2(total), reasons };
}

// ---------------------------------------------------------------- بهای تمام‌شده

/**
 * بهای تمام‌شدهٔ در مقصد (بخش ۵.۷): کالا + کرایه + بیمه + عوارض روی CIF
 * + ترخیص/انبار/بازرسی/تأمین مالی + ضریب ریسک — همه با تبدیل ارز (fx_rate).
 */
export function landedCost(quote, costs = {}) {
    const unitPrice = Number(quote.unit_price || 0);
    const quantity = Number(quote.quantity ?? quote.total_quantity ?? 0);
    const fx = Number(costs.fx_rate ?? 1);

    const lines = {
        goods: round2(unitPrice * fx),
        freight: round2(Number(costs.freight || 0) * fx),
        insurance: round2(Number(costs.insurance || 0) * fx),
    };
    lines.duty = round2((lines.goods + lines.freight + lines.insurance) * Number(costs.duty_rate || 0));
    lines.clearance = round2(Number(costs.clearance || 0) * fx);
    lines.warehousing = round2(Number(costs.warehousing || 0) * fx);
    lines.inspection = round2(Number(costs.inspection || 0) * fx);
    lines.financing = round2(Number(costs.financing || 0) * fx);

    const subtotal = Object.values(lines).reduce((a, b) => a + b, 0);
    lines.risk = round2(subtotal * Number(costs.risk_factor || 0));

    const unitLanded = round2(Object.values(lines).reduce((a, b) => a + b, 0));
    return {
        lines,
        unit_landed: unitLanded,
        total_landed: round2(unitLanded * quantity),
        quantity,
        currency: quote.currency,
        fx_rate: fx,
    };
}

/** رتبه‌بندی بر پایهٔ بهای تمام‌شده با پرچم «قیمت غیرعادی پایین» (>۳۵٪ زیر میانه). */
export function rankByLanded(entries) {
    const rows = entries.map((e) => ({
        ...e,
        landed: landedCost(e.quote, e.costs || {}),
        anomaly_low: false,
    }));
    rows.sort((a, b) => a.landed.unit_landed - b.landed.unit_landed);

    if (rows.length >= 3) {
        const values = rows.map((r) => r.landed.unit_landed).sort((a, b) => a - b);
        const median = values[Math.floor(values.length / 2)];
        for (const row of rows) {
            row.anomaly_low = median > 0 && row.landed.unit_landed < median * 0.65;
        }
    }
    return rows;
}

// ---------------------------------------------------------------- امانی

/** تقسیم مبلغ امانی بین مراحل آزادسازی — جمع دقیقاً برابر مبلغ کل می‌شود. */
export function splitEscrow(amountMinor, templates = DEFAULT_ESCROW_MILESTONES) {
    const total = Math.trunc(Number(amountMinor));
    let allocated = 0;
    return templates.map((tpl, i) => {
        const amount = i === templates.length - 1
            ? total - allocated
            : Math.round((total * Number(tpl.percent)) / 100);
        allocated += amount;
        return { name: tpl.name, trigger_event: tpl.trigger_event, amount };
    });
}

// ---------------------------------------------------------------- قرارداد

function stableStringify(value) {
    if (value === null || typeof value !== 'object') return JSON.stringify(value);
    if (Array.isArray(value)) return '[' + value.map(stableStringify).join(',') + ']';
    const keys = Object.keys(value).sort();
    return '{' + keys.map((k) => JSON.stringify(k) + ':' + stableStringify(value[k])).join(',') + '}';
}

export function payloadHash(payload) {
    return createHash('sha256').update(stableStringify(payload), 'utf8').digest('hex');
}

export function signatureHash(versionHash, companyId, timestampSec) {
    return createHash('sha256').update(`${versionHash}|${companyId}|${timestampSec}`, 'utf8').digest('hex');
}

/** هشدار مغایرت دو قرارداد پشت‌به‌پشت (مقدار/ارز متفاوت یا فروش زیر خرید). */
export function detectContractMismatch(supplyPayload = {}, salePayload = {}) {
    const warnings = [];
    if (supplyPayload.quantity != null && salePayload.quantity != null
        && Number(supplyPayload.quantity) !== Number(salePayload.quantity)) {
        warnings.push(`مقدار دو قرارداد متفاوت است: تأمین ${supplyPayload.quantity} در برابر فروش ${salePayload.quantity}`);
    }
    if (supplyPayload.currency && salePayload.currency && supplyPayload.currency !== salePayload.currency) {
        warnings.push('ارز دو قرارداد متفاوت است — نرخ تبدیل در قرارداد ثبت شود.');
    }
    if (Number(salePayload.amount || 0) < Number(supplyPayload.amount || 0)) {
        warnings.push('قیمت فروش از قیمت خرید کمتر است — معامله زیان‌ده می‌شود.');
    }
    return warnings;
}

// ---------------------------------------------------------------- کیفیت استعلام / پیش‌نویس پیشنهاد (فاز ۲ سبک، قاعده‌ای)

export function rfqQualityWarnings(rfq, items = []) {
    const warnings = [];
    if (!items.length) warnings.push('استعلام هیچ قلمی ندارد.');
    if (!rfq.destination_country) warnings.push('کشور مقصد مشخص نیست — قیمت حمل و مدارک قابل محاسبه نیست.');
    if (!rfq.incoterm) warnings.push('اینکوترم مشخص نیست (FOB/CIF/DAP…).');
    if (!rfq.currency) warnings.push('ارز استعلام مشخص نیست.');
    if (rfq.quote_deadline && new Date(rfq.quote_deadline) < new Date()) warnings.push('مهلت دریافت پیشنهاد گذشته است.');
    for (const item of items) {
        if (!(Number(item.quantity) > 0)) warnings.push(`مقدار قلم «${item.title}» معتبر نیست.`);
        const specKeys = item.spec ? Object.keys(typeof item.spec === 'string' ? JSON.parse(item.spec || '{}') : item.spec) : [];
        if (!specKeys.length) warnings.push(`قلم «${item.title}» مشخصهٔ فنی ساخت‌یافته ندارد — قیمت‌ها دقیق نخواهند بود.`);
    }
    return warnings;
}

/** پیش‌نویس خودکار پیشنهاد از کاتالوگ تأمین‌کننده (تأیید انسانی الزامی است). */
export function suggestQuoteDraft(product, rfqItem) {
    if (!product) return null;
    const min = product.price_min != null ? Number(product.price_min) : null;
    const max = product.price_max != null ? Number(product.price_max) : null;
    const unitPrice = min != null && max != null ? round2((min + max) / 2) : (min ?? max);
    return {
        unit_price: unitPrice,
        lead_time_days: product.lead_time_days ?? null,
        currency: product.currency || 'USD',
        note: 'پیش‌نویس خودکار از کاتالوگ — پیش از ارسال بازبینی کنید.',
        rfq_item_id: rfqItem?.id ?? null,
        quantity: rfqItem?.quantity ?? null,
    };
}
