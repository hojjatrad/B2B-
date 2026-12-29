// آزمایش سرتاسری دستی: کل جریان را روی سرور واقعی (حافظه‌ای) قدم‌به‌قدم اجرا و چاپ می‌کند.
// اجرا: npm run smoke
import { createAppServer } from '../server.js';
import { DEMO_PASSWORD } from '../src/store.js';

const server = createAppServer(':memory:');
await new Promise((r) => server.listen(0, '127.0.0.1', r));
const base = `http://127.0.0.1:${server.address().port}`;

async function req(path, { method = 'GET', token = null, body } = {}) {
    const opts = { method, headers: {} };
    if (token) opts.headers.Authorization = `Bearer ${token}`;
    if (body !== undefined) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    const res = await fetch(base + path, opts);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(`${method} ${path} -> ${res.status}: ${data.error || ''}`);
    return data;
}
const login = async (email) => (await req('/api/auth/login', { method: 'POST', body: { email, password: DEMO_PASSWORD } })).token;
const step = (msg) => console.log(`✓ ${msg}`);

try {
    const broker = await login('broker@demo.ir');
    const buyer = await login('buyer@demo.ir');
    const finance = await login('finance@demo.ir');
    const brokerMe = await req('/api/auth/me', { token: broker });
    step('ورود نقش‌ها (کارگزار/خریدار/مالی)');

    const rfqs = (await req('/api/rfqs', { token: broker })).rfqs;
    const rfq = rfqs.find((r) => r.status === 'published');
    const detail = await req(`/api/rfqs/${rfq.id}`, { token: broker });
    const itemId = detail.items[0].id;
    step(`استعلام آماده: «${rfq.title}»`);

    const matching = await req(`/api/rfqs/${rfq.id}/matching/run`, { method: 'POST', token: broker, body: {} });
    step(`تطبیق: ${matching.candidate_count} کاندید واجدشرط (رتبه ۱: ${matching.matches[0].supplier_name} با امتیاز ${matching.matches[0].score})`);
    for (const m of matching.matches.slice(0, 3)) {
        await req(`/api/matches/${m.id}/invite`, { method: 'POST', token: broker, body: {} });
    }
    step('دعوت ۳ تأمین‌کننده ارسال شد');

    const suppliers = [
        ['supplier@demo.ir', 1220],
        ['supplier3@demo.ir', 1290],
        ['supplier4@demo.ir', 1180],
    ];
    const quotes = [];
    for (const [email, price] of suppliers) {
        const token = await login(email);
        const me = await req('/api/auth/me', { token });
        const q = await req('/api/quotes', {
            method: 'POST', token,
            body: {
                rfq_id: rfq.id, company_id: me.companies[0].id, unit_price: price,
                incoterm: 'CIF', lead_time_days: 21,
                items: [{ rfq_item_id: itemId, unit_price: price, quantity: 100 }],
            },
        });
        await req(`/api/quotes/${q.quote.id}/approve`, { method: 'POST', token: broker, body: {} });
        quotes.push({ ...q.quote, token, companyId: me.companies[0].id });
    }
    step('۳ پیشنهاد ثبت و توسط کارگزار تأیید شد');

    const listing = await req(`/api/rfqs/${rfq.id}/quotes/buyer`, { token: buyer });
    step(`نمای بی‌نام خریدار: revealed=${listing.revealed}، تعداد=${listing.quotes.length}، کدها=${listing.quotes.map((q) => q.supplier_code).join(', ')}`);
    if (JSON.stringify(listing).includes('فولاد')) throw new Error('نشت هویت در نمای خریدار!');

    const compare = await req(`/api/rfqs/${rfq.id}/compare`, { method: 'POST', token: buyer, body: {} });
    step(`بهای تمام‌شده: ارزان‌ترین ${compare.rows[0].landed.unit_landed} ${compare.rows[0].landed.currency} (قیمت خام ${compare.rows[0].unit_price})`);

    const winning = quotes.find((q) => q.unit_price === 1180);
    const deal = (await req('/api/deals', { method: 'POST', token: broker, body: { rfq_id: rfq.id, quote_id: winning.id } })).deal;
    step(`معامله ساخته شد: خرید ${deal.buy_price}، فروش ${deal.sell_price}، حاشیه ${deal.margin}`);

    const built = await req(`/api/deals/${deal.id}/contracts/build`, { method: 'POST', token: broker, body: {} });
    step(`قرارداد پشت‌به‌پشت: تأمین=${built.supply.contract_number}، فروش=${built.sale.contract_number}، هشدار مغایرت=${built.warnings.length}`);

    const buyerCompanyId = (await req('/api/auth/me', { token: buyer })).companies[0].id;
    await req(`/api/contracts/${built.sale.id}/sign`, { method: 'POST', token: buyer, body: { company_id: buyerCompanyId, otp_code: '123456' } });
    await req(`/api/contracts/${built.supply.id}/sign`, { method: 'POST', token: winning.token, body: { company_id: winning.companyId, otp_code: '123456' } });
    step('هر دو قرارداد امضا شدند');

    const escrow = (await req(`/api/deals/${deal.id}/escrow/open`, { method: 'POST', token: finance, body: { amount_minor: 1000000, currency: 'IRT' } })).escrow;
    await req(`/api/escrows/${escrow.id}/fund`, { method: 'POST', token: finance, body: { amount_minor: 1000000, idempotency_key: 'smoke-fund-1', reference: 'REF-SMOKE' } });
    const state = await req(`/api/deals/${deal.id}/escrow`, { token: finance });
    const m1 = state.milestones[0];
    const rel = await req(`/api/escrow-milestones/${m1.id}/release`, {
        method: 'POST', token: finance,
        body: { trigger_event: m1.trigger_event, second_approver_id: brokerMe.user.id },
    });
    step(`امانی: واریز ۱٬۰۰۰٬۰۰۰ ثبت شد و مرحلهٔ «${m1.name}» با تأیید دوم آزاد شد (تراکنش #${rel.transaction.id})`);

    console.log('\nSMOKE OK — کل جریان از استعلام تا آزادسازی امانی با موفقیت اجرا شد.');
} finally {
    server.close();
    server.store.close();
}
