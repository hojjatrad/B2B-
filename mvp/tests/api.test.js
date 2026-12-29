// تست یکپارچه‌سازی API: کل جریان واقعی از استعلام تا امانی/اختلاف/امتیاز.
// اجرا با دادهٔ نمایشی seedDemo — بدون هیچ وابستگی خارجی.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createAppServer } from '../server.js';
import { DEMO_PASSWORD } from '../src/store.js';

let server;
let base;
let ctx = {};

before(async () => {
    server = createAppServer(':memory:');
    await new Promise((r) => server.listen(0, '127.0.0.1', r));
    base = `http://127.0.0.1:${server.address().port}`;
});

after(async () => {
    server.close();
    server.store.close();
});

async function req(path, { method = 'GET', token = null, body } = {}) {
    const opts = { method, headers: {} };
    if (token) opts.headers.Authorization = `Bearer ${token}`;
    if (body !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
    }
    const res = await fetch(base + path, opts);
    const data = await res.json().catch(() => ({}));
    return { status: res.status, data };
}

async function login(email) {
    const r = await req('/api/auth/login', { method: 'POST', body: { email, password: DEMO_PASSWORD } });
    assert.equal(r.status, 200, `login ${email}: ${JSON.stringify(r.data)}`);
    return r.data;
}

test('health و رد بدون توکن', async () => {
    assert.equal((await req('/api/health')).status, 200);
    const r = await req('/api/companies');
    assert.equal(r.status, 401);
    const bad = await req('/api/auth/login', { method: 'POST', body: { email: 'broker@demo.ir', password: 'wrong' } });
    assert.equal(bad.status, 401);
});

test('جریان سرتاسری: RFQ ← تطبیق ← پیشنهاد بی‌نام ← قرارداد ← امانی ← اختلاف ← امتیاز', async (t) => {
    // ورود نقش‌ها
    const broker = await login('broker@demo.ir');
    const buyer = await login('buyer@demo.ir');
    const finance = await login('finance@demo.ir');
    const arbitrator = await login('arbitrator@demo.ir');
    const compliance = await login('compliance@demo.ir');
    const logistics = await login('logistics@demo.ir');
    ctx = { broker, buyer, finance, arbitrator, compliance, logistics };

    const buyerMe = await req('/api/auth/me', { token: buyer.token });
    const buyerCompanyId = buyerMe.data.companies[0].id;
    const cats = await req('/api/categories', { token: broker.token });
    const steel = cats.data.categories.find((c) => c.slug === 'steel');
    assert.ok(steel, 'دسته فولاد باید باشد');

    // ۱) ساخت و انتشار استعلام توسط خریدار
    const rfqRes = await req('/api/rfqs', {
        method: 'POST', token: buyer.token,
        body: {
            title: 'ورق گالوانیزه 100 تن برای بصره', buyer_company_id: buyerCompanyId,
            category_id: steel.id, hs_code_id: '720810', destination_country: 'IQ', destination_port: 'بصره',
            currency: 'USD', incoterm: 'CIF', payment_terms: '30% advance',
            items: [{ title: 'ورق گالوانیزه DX51', quantity: 100, unit: 'ton', spec: { grade: 'DX51', thickness: '0.5' } }],
        },
    });
    assert.equal(rfqRes.status, 201, JSON.stringify(rfqRes.data));
    const rfq = rfqRes.data.rfq;
    ctx.rfqId = rfq.id;
    ctx.itemId = rfq.items[0].id;

    const pub = await req(`/api/rfqs/${rfq.id}/publish`, { method: 'POST', token: buyer.token, body: {} });
    assert.equal(pub.status, 200, JSON.stringify(pub.data));
    assert.equal(pub.data.rfq.status, 'published');

    // ۲) تطبیق: تأمین‌کننده اجازه ندارد؛ کارگزار اجرا می‌کند
    const sup1 = await login('supplier@demo.ir');
    const sup1Me = await req('/api/auth/me', { token: sup1.token });
    ctx.sup1 = { ...sup1, companyId: sup1Me.data.companies[0].id };
    const forbidden = await req(`/api/rfqs/${rfq.id}/matching/run`, { method: 'POST', token: sup1.token, body: {} });
    assert.equal(forbidden.status, 403);

    const matching = await req(`/api/rfqs/${rfq.id}/matching/run`, { method: 'POST', token: broker.token, body: {} });
    assert.equal(matching.status, 200, JSON.stringify(matching.data));
    assert.ok(matching.data.candidate_count >= 3, `کاندیدها: ${matching.data.candidate_count}`);
    assert.ok(matching.data.matches.every((m) => Array.isArray(m.reasons) && m.reasons.length === 8));
    assert.ok(matching.data.rejected.some((r) => r.company_name.includes('تازه‌ثبت')), 'تأمین‌کنندهٔ احرازنشده باید در rejects باشد');
    const top3 = matching.data.matches.slice(0, 3);
    for (const m of top3) {
        const inv = await req(`/api/matches/${m.id}/invite`, { method: 'POST', token: broker.token, body: {} });
        assert.equal(inv.status, 201, JSON.stringify(inv.data));
    }

    // ۳) پیشنهادها: تأمین‌کنندهٔ دعوت‌نشده رد می‌شود
    const sup2 = await login('supplier2@demo.ir');
    const sup2Me = await req('/api/auth/me', { token: sup2.token });
    const notInvited = await req('/api/quotes', {
        method: 'POST', token: sup2.token,
        body: { rfq_id: rfq.id, company_id: sup2Me.data.companies[0].id, unit_price: 100, items: [] },
    });
    assert.equal(notInvited.status, 403);

    async function submitQuote(email, unitPrice) {
        const s = await login(email);
        const me = await req('/api/auth/me', { token: s.token });
        const r = await req('/api/quotes', {
            method: 'POST', token: s.token,
            body: {
                rfq_id: rfq.id, company_id: me.data.companies[0].id, unit_price: unitPrice,
                incoterm: 'CIF', lead_time_days: 21,
                items: [{ rfq_item_id: ctx.itemId, unit_price: unitPrice, quantity: 100 }],
            },
        });
        assert.equal(r.status, 201, JSON.stringify(r.data));
        return { ...s, quote: r.data.quote, companyId: me.data.companies[0].id };
    }

    const q1 = await submitQuote('supplier@demo.ir', 1220);
    const q3 = await submitQuote('supplier3@demo.ir', 1290);
    const q4 = await submitQuote('supplier4@demo.ir', 1180);
    ctx.quotes = [q1, q3, q4];

    // خریدار نمی‌تواند پیشنهاد را تأیید کند
    assert.equal((await req(`/api/quotes/${q1.quote.id}/approve`, { method: 'POST', token: buyer.token, body: {} })).status, 403);

    async function approve(quote) {
        const r = await req(`/api/quotes/${quote.id}/approve`, { method: 'POST', token: broker.token, body: {} });
        assert.equal(r.status, 200, JSON.stringify(r.data));
    }
    await approve(q1.quote);

    // قاعدهٔ حداقل ۳ پیشنهاد: هنوز چیزی به خریدار نشان داده نمی‌شود
    let listing = await req(`/api/rfqs/${rfq.id}/quotes/buyer`, { token: buyer.token });
    assert.equal(listing.data.revealed, false);
    assert.deepEqual(listing.data.quotes, []);

    await approve(q3.quote);
    await approve(q4.quote);

    listing = await req(`/api/rfqs/${rfq.id}/quotes/buyer`, { token: buyer.token });
    assert.equal(listing.data.revealed, true);
    assert.equal(listing.data.quotes.length, 3);
    const listingJson = JSON.stringify(listing.data);
    assert.ok(!listingJson.includes('فولاد گستر'), 'نام تأمین‌کننده نباید در نمای خریدار باشد');
    assert.ok(!listingJson.includes('تک‌فولاد'));
    assert.ok(!listingJson.includes('"company_id"'));
    assert.ok(listing.data.quotes.every((q) => /^SUP-/.test(q.supplier_code)));

    // ۴) مقایسهٔ بهای تمام‌شده
    const compare = await req(`/api/rfqs/${rfq.id}/compare`, { method: 'POST', token: buyer.token, body: {} });
    assert.equal(compare.status, 200, JSON.stringify(compare.data));
    assert.equal(compare.data.revealed, true);
    assert.equal(compare.data.rows.length, 3);
    assert.equal(compare.data.rows[0].unit_price, 1180); // ارزان‌ترین بهای تمام‌شده اول است
    const landedAsc = compare.data.rows.map((r) => r.landed.unit_landed);
    assert.deepEqual(landedAsc, [...landedAsc].sort((a, b) => a - b));

    // ۵) معامله از پیشنهاد برنده (۱۱۸۰)
    const winning = ctx.quotes.find((q) => q.quote.unit_price === 1180);
    const dealRes = await req('/api/deals', {
        method: 'POST', token: broker.token,
        body: { rfq_id: rfq.id, quote_id: winning.quote.id },
    });
    assert.equal(dealRes.status, 201, JSON.stringify(dealRes.data));
    const deal = dealRes.data.deal;
    ctx.deal = deal;
    ctx.winningSupplier = winning;
    assert.equal(deal.buy_price, 118000);
    assert.equal(deal.sell_price, 126260); // ۱۱۸۰۰۰ × ۱.۰۷
    assert.equal(deal.margin, 8260);

    // حفظ حاشیه: خریدار قیمت خرید را نمی‌بیند و تأمین‌کننده قیمت فروش را
    const dealAsBuyer = await req(`/api/deals/${deal.id}`, { token: buyer.token });
    assert.equal(dealAsBuyer.data.deal.buy_price, undefined);
    assert.equal(dealAsBuyer.data.deal.sell_price, 126260);
    const dealAsSupplier = await req(`/api/deals/${deal.id}`, { token: winning.token });
    assert.equal(dealAsSupplier.data.deal.sell_price, undefined);
    assert.equal(dealAsSupplier.data.deal.buy_price, 118000);

    // ۶) قرارداد پشت‌به‌پشت و امضا
    const built = await req(`/api/deals/${deal.id}/contracts/build`, { method: 'POST', token: broker.token, body: {} });
    assert.equal(built.status, 200, JSON.stringify(built.data));
    const { supply, sale } = built.data;
    assert.deepEqual(built.data.warnings, []);
    ctx.supplyId = supply.id;
    ctx.saleId = sale.id;

    const suppliers = await req('/api/companies', { token: broker.token });
    const winningCompanyName = suppliers.data.companies.find((c) => c.id === winning.companyId).name;

    const saleAsBuyer = await req(`/api/contracts/${sale.id}`, { token: buyer.token });
    assert.equal(saleAsBuyer.status, 200);
    const salePayload = saleAsBuyer.data.versions[0].payload;
    assert.equal(salePayload.buyer_company_id, buyerCompanyId);
    assert.equal(salePayload.supplier_company_id, undefined);
    assert.ok(!JSON.stringify(saleAsBuyer.data).includes(winningCompanyName));

    const wrongOtp = await req(`/api/contracts/${sale.id}/sign`, {
        method: 'POST', token: buyer.token,
        body: { company_id: buyerCompanyId, otp_code: '000000' },
    });
    assert.equal(wrongOtp.status, 401);
    const signSale = await req(`/api/contracts/${sale.id}/sign`, {
        method: 'POST', token: buyer.token,
        body: { company_id: buyerCompanyId, otp_code: '123456' },
    });
    assert.equal(signSale.status, 201, JSON.stringify(signSale.data));
    const signSupply = await req(`/api/contracts/${supply.id}/sign`, {
        method: 'POST', token: winning.token,
        body: { company_id: winning.companyId, otp_code: '123456' },
    });
    assert.equal(signSupply.status, 201, JSON.stringify(signSupply.data));
    const dealAfterSign = await req(`/api/deals/${deal.id}`, { token: broker.token });
    assert.equal(dealAfterSign.data.deal.status, 'signed');

    // ۷) امانی: واریز با کلید یکتا + آزادسازی دومرحله‌ای با تأیید دوم
    const escOpen = await req(`/api/deals/${deal.id}/escrow/open`, {
        method: 'POST', token: finance.token, body: { amount_minor: 1000000, currency: 'IRT' },
    });
    assert.equal(escOpen.status, 200, JSON.stringify(escOpen.data));
    const escrowId = escOpen.data.escrow.id;
    ctx.escrowId = escrowId;

    const fund1 = await req(`/api/escrows/${escrowId}/fund`, {
        method: 'POST', token: finance.token,
        body: { amount_minor: 1000000, idempotency_key: 'fund-e2e-1', reference: 'REF-1' },
    });
    assert.equal(fund1.status, 201);
    const fund2 = await req(`/api/escrows/${escrowId}/fund`, {
        method: 'POST', token: finance.token,
        body: { amount_minor: 1000000, idempotency_key: 'fund-e2e-1', reference: 'REF-1' },
    });
    assert.equal(fund2.data.idempotent, true);
    assert.equal(fund2.data.transaction.id, fund1.data.transaction.id);

    const escrowState = await req(`/api/deals/${deal.id}/escrow`, { token: finance.token });
    assert.equal(escrowState.data.escrow.held_amount, 1000000);
    assert.equal(escrowState.data.milestones.reduce((a, m) => a + m.amount, 0), 1000000);
    const m1 = escrowState.data.milestones[0];

    const noSecond = await req(`/api/escrow-milestones/${m1.id}/release`, {
        method: 'POST', token: finance.token, body: { trigger_event: m1.trigger_event },
    });
    assert.equal(noSecond.status, 422);
    const sameSecond = await req(`/api/escrow-milestones/${m1.id}/release`, {
        method: 'POST', token: finance.token,
        body: { trigger_event: m1.trigger_event, second_approver_id: finance.user.id },
    });
    assert.equal(sameSecond.status, 422);
    const wrongTrigger = await req(`/api/escrow-milestones/${m1.id}/release`, {
        method: 'POST', token: finance.token,
        body: { trigger_event: 'delivered', second_approver_id: broker.user.id },
    });
    assert.equal(wrongTrigger.status, 422);
    const released = await req(`/api/escrow-milestones/${m1.id}/release`, {
        method: 'POST', token: finance.token,
        body: { trigger_event: m1.trigger_event, second_approver_id: broker.user.id },
    });
    assert.equal(released.status, 200, JSON.stringify(released.data));
    assert.equal(released.data.transaction.direction, 'debit');
    const again = await req(`/api/escrow-milestones/${m1.id}/release`, {
        method: 'POST', token: finance.token,
        body: { trigger_event: m1.trigger_event, second_approver_id: broker.user.id },
    });
    assert.equal(again.status, 409);
    ctx.milestones = (await req(`/api/deals/${deal.id}/escrow`, { token: finance.token })).data.milestones;

    // ۸) اختلاف، توقف آزادسازی و حل توسط داور
    const dispute = await req('/api/disputes', {
        method: 'POST', token: buyer.token,
        body: { deal_id: deal.id, reason: 'تأخیر در حمل', amount: 5000 },
    });
    assert.equal(dispute.status, 201, JSON.stringify(dispute.data));
    const m2 = ctx.milestones.find((m) => m.status === 'pending');
    const blockedRelease = await req(`/api/escrow-milestones/${m2.id}/release`, {
        method: 'POST', token: finance.token,
        body: { trigger_event: m2.trigger_event, second_approver_id: broker.user.id },
    });
    assert.equal(blockedRelease.status, 409);
    const resolved = await req(`/api/disputes/${dispute.data.dispute.id}/resolve`, {
        method: 'POST', token: arbitrator.token, body: { resolution: 'تحویل با تأخیر پذیرفته شد' },
    });
    assert.equal(resolved.status, 200);

    // ۹) حمل و رویداد تحویل
    const shipment = await req('/api/shipments', {
        method: 'POST', token: logistics.token,
        body: { deal_id: deal.id, mode: 'sea', origin: 'بندرعباس', destination: 'بصره', incoterm: 'CIF' },
    });
    assert.equal(shipment.status, 201, JSON.stringify(shipment.data));
    const ev = await req(`/api/shipments/${shipment.data.shipment.id}/events`, {
        method: 'POST', token: logistics.token, body: { event: 'delivered', location: 'بصره' },
    });
    assert.equal(ev.status, 201);
    const shipDetail = await req(`/api/shipments/${shipment.data.shipment.id}`, { token: logistics.token });
    assert.equal(shipDetail.data.shipment.status, 'delivered');

    // ۱۰) اتاق معامله + فیلتر تماس (تلفن با ارقام فارسی)
    const thread = await req('/api/threads', {
        method: 'POST', token: broker.token, body: { deal_id: deal.id, party_role: 'buyer' },
    });
    assert.equal(thread.status, 201);
    const flagged = await req(`/api/threads/${thread.data.thread.id}/messages`, {
        method: 'POST', token: buyer.token,
        body: { body: 'برای هماهنگی با ۰۹۱۲ ۳۴۵ ۶۷۸۹ تماس بگیرید' },
    });
    assert.equal(flagged.status, 422);
    assert.equal(flagged.data.flagged, true);
    const okMsg = await req(`/api/threads/${thread.data.thread.id}/messages`, {
        method: 'POST', token: buyer.token, body: { body: 'زمان تحویل را تأیید کنید.' },
    });
    assert.equal(okMsg.status, 201);

    // ۱۱) افشای هویت: دلیل + دو نفر متفاوت + لاگ
    const mapRow = server.store.get('SELECT id FROM anonymity_map WHERE quote_id=?', winning.quote.id);
    const noReason = await req(`/api/anonymity/${mapRow.id}/reveal`, {
        method: 'POST', token: broker.token, body: { reason: '', second_approver_id: finance.user.id },
    });
    assert.equal(noReason.status, 422);
    const samePerson = await req(`/api/anonymity/${mapRow.id}/reveal`, {
        method: 'POST', token: broker.token, body: { reason: 'رسیدگی', second_approver_id: broker.user.id },
    });
    assert.equal(samePerson.status, 422);
    const reveal = await req(`/api/anonymity/${mapRow.id}/reveal`, {
        method: 'POST', token: broker.token,
        body: { reason: 'رسیدگی به اختلاف', second_approver_id: finance.user.id },
    });
    assert.equal(reveal.status, 200, JSON.stringify(reveal.data));
    assert.equal(reveal.data.company.id, winning.companyId);
    const logs = await req(`/api/anonymity/${mapRow.id}/access-logs`, { token: broker.token });
    assert.equal(logs.data.logs.length, 2);

    // ۱۲) امتیاز عملکرد
    const rating = await req('/api/ratings', {
        method: 'POST', token: buyer.token,
        body: { deal_id: deal.id, ratee_company_id: winning.companyId, score: 5, comment: 'تحویل عالی' },
    });
    assert.equal(rating.status, 201, JSON.stringify(rating.data));
    const companiesAfter = await req('/api/companies', { token: broker.token });
    assert.equal(companiesAfter.data.companies.find((c) => c.id === winning.companyId).trust_score, 100);

    // ۱۳) KYB: ثبت مدرک و تأیید توسط انطباق
    const sup5 = await login('supplier5@demo.ir');
    const sup5Me = await req('/api/auth/me', { token: sup5.token });
    const pendingCompany = sup5Me.data.companies[0];
    assert.equal(pendingCompany.verification_status, 'pending');
    const doc = await req(`/api/companies/${pendingCompany.id}/documents`, {
        method: 'POST', token: sup5.token, body: { type: 'trade_license', file_name: 'license.pdf' },
    });
    assert.equal(doc.status, 201);
    const verified = await req(`/api/companies/${pendingCompany.id}/verify`, {
        method: 'POST', token: compliance.token, body: { decision: 'verify' },
    });
    assert.equal(verified.status, 200);
    assert.equal(verified.data.company.verification_status, 'verified');

    // اعلان‌های خریدار ساخته شده‌اند
    const notifs = await req('/api/notifications', { token: buyer.token });
    assert.ok(notifs.data.notifications.length >= 1);
});

test('توکن از مسیرهای جایگزین (پارامتر URL، بدنه و کوکی) هم پذیرفته می‌شود', async () => {
    // شبیه‌سازی محیط پیش‌نمایش که هدر Authorization را حذف می‌کند:
    // درخواست باید با token در query (GET) یا body (POST) یا کوکی هم احراز شود.
    const { token } = await login('broker@demo.ir');

    const byQuery = await req(`/api/auth/me?token=${encodeURIComponent(token)}`);
    assert.equal(byQuery.status, 200, JSON.stringify(byQuery.data));

    const byBody = await req('/api/auth/logout', { method: 'POST', body: { token } });
    assert.equal(byBody.status, 200, JSON.stringify(byBody.data));

    const byCookieRes = await fetch(`${base}/api/auth/me`, { headers: { Cookie: `mvp_token=${token}` } });
    assert.equal(byCookieRes.status, 200);

    const byHeader = await req('/api/auth/me', { token });
    assert.equal(byHeader.status, 200);

    const noToken = await req('/api/auth/me');
    assert.equal(noToken.status, 401);
    assert.match(noToken.data.error, /وارد شوید/);
});
