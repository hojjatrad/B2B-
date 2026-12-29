// API دامنهٔ تجارت — معادل کنترلرها/سرویس‌های PHP (app/Http/Controllers/Trade + app/Trade/Services).
// قواعد حساس: بینامی ساختاری، حداقل ۳ پیشنهاد، افشای دو‌نفره با لاگ، پول با کلید یکتا و تأیید دوم،
// قرارداد پشت‌به‌پشت نسخه‌دار، فیلتر تماس در پیام‌ها.
import { randomBytes, randomInt } from 'node:crypto';
import { verifyPassword } from './store.js';
import {
    MIN_QUOTES_TO_SHOW,
    computeMatch,
    generateQuoteNumber,
    generatePublicCode,
    sanitizeText,
    rankByLanded,
    splitEscrow,
    payloadHash,
    signatureHash,
    detectContractMismatch,
    rfqQualityWarnings,
} from './domain.js';

const nowIso = () => new Date().toISOString();
const toObj = (row) => (row ? { ...row } : null);
const parseJson = (s, dflt) => { try { return s ? JSON.parse(s) : dflt; } catch { return dflt; } };

export function createApi(store, opts = {}) {
    const DEMO_OTP = opts.otp || process.env.DEMO_OTP || '123456';

    const ok = (data, status = 200) => ({ status, body: data });
    const fail = (status, error, extra = {}) => ({ status, body: { error, ...extra } });

    function audit(userId, action, entity, entityId, detail = {}) {
        store.run(
            'INSERT INTO audit_logs(user_id,action,entity,entity_id,detail_json,created_at) VALUES(?,?,?,?,?,?)',
            userId || null, action, entity, entityId || null, JSON.stringify(detail), nowIso(),
        );
    }

    function notifyUsers(userIds, type, title, body = '') {
        for (const uid of [...new Set(userIds.filter(Boolean))]) {
            store.run(
                'INSERT INTO notifications(user_id,type,title,body,created_at) VALUES(?,?,?,?,?)',
                uid, type, title, body, nowIso(),
            );
        }
    }

    function notifyCompany(companyId, type, title, body = '') {
        const rows = store.all('SELECT user_id FROM company_members WHERE company_id=?', companyId);
        notifyUsers(rows.map((r) => r.user_id), type, title, body);
    }

    function notifyBrokers(type, title, body = '') {
        const rows = store.all("SELECT id FROM users WHERE role IN ('broker','admin')");
        notifyUsers(rows.map((r) => r.id), type, title, body);
    }

    const isBroker = (u) => !!(u && ['broker', 'admin'].includes(u.role));
    const isFinance = (u) => !!(u && ['finance', 'broker', 'admin'].includes(u.role));
    const companyIdsOf = (userId) =>
        store.all('SELECT company_id FROM company_members WHERE user_id=?', userId).map((r) => Number(r.company_id));
    const isMember = (user, companyId) => companyIdsOf(user.id).includes(Number(companyId));

    function dealParty(dealId, role) {
        return store.get('SELECT * FROM deal_parties WHERE deal_id=? AND role=?', dealId, role);
    }

    function canAccessDeal(user, deal) {
        if (isBroker(user) || isFinance(user)) return true;
        return store.all('SELECT company_id FROM deal_parties WHERE deal_id=?', deal.id)
            .some((p) => isMember(user, p.company_id));
    }

    // نمای معامله متناسب با نقش: خریدار قیمت خرید و حاشیه را نمی‌بیند و تأمین‌کننده قیمت فروش را.
    function dealView(user, deal) {
        const v = { ...deal };
        if (!isBroker(user) && !isFinance(user)) {
            const myRoles = store.all('SELECT role, company_id FROM deal_parties WHERE deal_id=?', deal.id)
                .filter((p) => isMember(user, p.company_id)).map((p) => p.role);
            if (myRoles.includes('buyer') && !myRoles.includes('supplier')) { delete v.buy_price; delete v.margin; }
            if (myRoles.includes('supplier') && !myRoles.includes('buyer')) { delete v.sell_price; delete v.margin; }
        }
        return v;
    }

    function quotePublicView(q) {
        const map = store.get('SELECT * FROM anonymity_map WHERE quote_id=?', q.id);
        const items = store.all(
            `SELECT qi.unit_price, qi.quantity, ri.title FROM quote_items qi
             LEFT JOIN rfq_items ri ON ri.id=qi.rfq_item_id WHERE qi.quote_id=?`, q.id,
        );
        return {
            quote_number: q.quote_number,
            supplier_code: map ? map.public_code : 'SUP-XXXX',
            currency: q.currency,
            unit_price: q.unit_price,
            total_price: q.total_price,
            incoterm: q.incoterm,
            lead_time_days: q.lead_time_days,
            valid_until: q.valid_until,
            payment_terms: q.payment_terms,
            items: items.map((i) => ({ title: i.title, quantity: i.quantity, unit_price: i.unit_price })),
        };
    }

    function approvedQuotes(rfqId) {
        return store.all(
            "SELECT * FROM quotes WHERE rfq_id=? AND status IN ('approved','sent','won') ORDER BY id", rfqId,
        );
    }

    function buyerListing(rfq) {
        const quotes = approvedQuotes(rfq.id);
        if (quotes.length < MIN_QUOTES_TO_SHOW) {
            return {
                revealed: false,
                message: `پیشنهادها پس از دریافت حداقل ${MIN_QUOTES_TO_SHOW} پیشنهاد قابل مقایسه نمایش داده می‌شوند.`,
                quotes: [],
            };
        }
        const withMap = quotes.map((q) => {
            const m = store.get('SELECT display_order FROM anonymity_map WHERE quote_id=?', q.id);
            return { q, order: m ? Number(m.display_order) : 1000000000 };
        });
        withMap.sort((a, b) => a.order - b.order);
        return { revealed: true, quotes: withMap.map(({ q }) => quotePublicView(q)) };
    }

    function reshuffleDisplayOrders(rfqId) {
        const ids = approvedQuotes(rfqId).map((q) => q.id);
        for (let i = ids.length - 1; i > 0; i--) {
            const j = randomInt(i + 1);
            [ids[i], ids[j]] = [ids[j], ids[i]];
        }
        ids.forEach((qid, idx) => {
            store.run('UPDATE anonymity_map SET display_order=? WHERE quote_id=?', idx, qid);
        });
    }

    function contractOfParty(dealId, partyRole) {
        return store.get('SELECT * FROM contracts WHERE deal_id=? AND party_role=?', dealId, partyRole);
    }

    function latestPayload(contractId) {
        const v = store.get('SELECT * FROM contract_versions WHERE contract_id=? ORDER BY version DESC LIMIT 1', contractId);
        return v ? parseJson(v.payload_json, {}) : {};
    }

    const inList = (ids) => ids.map(() => '?').join(',');

    async function handle({ method, path, query = {}, body = {}, user = null }) {
        const seg = path.split('/').filter(Boolean);
        try {
            if (seg[0] !== 'api') return fail(404, 'یافت نشد');

            // --- عمومی ---
            if (method === 'GET' && seg[1] === 'health') return ok({ status: 'ok', app: 'b2b-trade-mvp' });
            if (method === 'POST' && seg[1] === 'auth' && seg[2] === 'login') {
                const u = store.get('SELECT * FROM users WHERE email=?', body.email || '');
                if (!u || !verifyPassword(body.password || '', u.password_hash)) {
                    return fail(401, 'ایمیل یا رمز عبور نادرست است.');
                }
                const token = randomBytes(24).toString('hex');
                store.run('INSERT INTO sessions(token,user_id,created_at) VALUES(?,?,?)', token, u.id, nowIso());
                return ok({ token, user: { id: u.id, name: u.name, email: u.email, role: u.role } });
            }
            if (!user) return fail(401, 'برای این عملیات باید وارد شوید.');
            if (method === 'GET' && seg[1] === 'auth' && seg[2] === 'me') {
                return ok({ user: { id: user.id, name: user.name, email: user.email, role: user.role }, companies: myCompanies(user) });
            }
            if (method === 'POST' && seg[1] === 'auth' && seg[2] === 'logout') return ok({ ok: true });

            const need = (...roles) => (roles.includes(user.role) ? null : fail(403, 'دسترسی کافی ندارید.'));

            // --- دسته‌ها ---
            if (method === 'GET' && seg[1] === 'categories') {
                return ok({ categories: store.all('SELECT * FROM categories ORDER BY id') });
            }

            // --- شرکت‌ها و KYB ---
            if (seg[1] === 'companies') {
                if (method === 'GET' && seg.length === 2) {
                    let rows;
                    if (isBroker(user) || user.role === 'compliance') {
                        rows = store.all('SELECT * FROM companies ORDER BY id');
                    } else {
                        const ids = companyIdsOf(user.id);
                        rows = ids.length ? store.all(`SELECT * FROM companies WHERE id IN (${inList(ids)}) ORDER BY id`, ...ids) : [];
                    }
                    return ok({ companies: rows.map(toObj) });
                }
                if (method === 'POST' && seg.length === 2) {
                    if (!body.name) return fail(422, 'نام شرکت الزامی است.');
                    const id = store.tx(() => {
                        const cid = store.run(
                            `INSERT INTO companies(name,legal_name,country,national_id,trade_license_no,tax_id,verification_status,visibility,created_at)
                             VALUES(?,?,?,?,?,?,?,?,?)`,
                            body.name, body.legal_name || body.name, body.country || 'IR', body.national_id || null,
                            body.trade_license_no || null, body.tax_id || null, 'pending', 'hidden', nowIso(),
                        ).id;
                        store.run('INSERT INTO company_members(company_id,user_id,role) VALUES(?,?,?)', cid, user.id, 'owner');
                        return cid;
                    });
                    audit(user.id, 'company_create', 'company', id, { name: body.name });
                    return ok({ company: toObj(store.get('SELECT * FROM companies WHERE id=?', id)) }, 201);
                }
                const companyId = Number(seg[2]);
                const company = store.get('SELECT * FROM companies WHERE id=?', companyId);
                if (!company) return fail(404, 'شرکت یافت نشد.');
                const privileged = isBroker(user) || user.role === 'compliance';
                if (method === 'GET' && seg.length === 3) {
                    if (!privileged && !isMember(user, companyId) && company.visibility !== 'public') {
                        return fail(403, 'دسترسی به این شرکت مجاز نیست.');
                    }
                    return ok({ company: toObj(company) });
                }
                if (seg[3] === 'documents') {
                    if (method === 'GET') {
                        if (!privileged && !isMember(user, companyId)) return fail(403, 'دسترسی کافی ندارید.');
                        return ok({ documents: store.all('SELECT * FROM company_documents WHERE company_id=? ORDER BY id DESC', companyId) });
                    }
                    if (method === 'POST') {
                        if (!isMember(user, companyId) && !privileged) return fail(403, 'دسترسی کافی ندارید.');
                        const id = store.run(
                            'INSERT INTO company_documents(company_id,type,file_name,status,expires_at,created_at) VALUES(?,?,?,?,?,?)',
                            companyId, body.type || 'other', body.file_name || 'document', 'pending', body.expires_at || null, nowIso(),
                        ).id;
                        return ok({ document: toObj(store.get('SELECT * FROM company_documents WHERE id=?', id)) }, 201);
                    }
                }
                if (method === 'POST' && seg[3] === 'verify') {
                    const denied = need('compliance', 'broker', 'admin');
                    if (denied) return denied;
                    const status = body.decision === 'reject' ? 'rejected' : 'verified';
                    store.run('UPDATE companies SET verification_status=? WHERE id=?', status, companyId);
                    audit(user.id, 'company_verify', 'company', companyId, { status });
                    notifyCompany(companyId, 'company_verified', status === 'verified' ? 'شرکت شما تأیید شد' : 'احراز شرکت رد شد');
                    return ok({ company: toObj(store.get('SELECT * FROM companies WHERE id=?', companyId)) });
                }
            }

            // --- محصولات و ظرفیت ---
            if (seg[1] === 'products') {
                if (method === 'GET') {
                    let rows = store.all('SELECT * FROM products ORDER BY id DESC');
                    rows = rows.filter((p) =>
                        isBroker(user) || isMember(user, p.company_id) || (p.visibility === 'public' && p.status === 'active'));
                    if (query.company_id) rows = rows.filter((p) => Number(p.company_id) === Number(query.company_id));
                    if (query.category_id) rows = rows.filter((p) => Number(p.category_id) === Number(query.category_id));
                    return ok({ products: rows.map(toObj) });
                }
                if (method === 'POST') {
                    if (!isMember(user, body.company_id) && !isBroker(user)) return fail(403, 'شما عضو این شرکت نیستید.');
                    if (!body.title || !body.category_id) return fail(422, 'عنوان و دسته الزامی است.');
                    const id = store.run(
                        `INSERT INTO products(company_id,category_id,hs_code_id,title,description,price_min,price_max,currency,moq,lead_time_days,visibility,status,created_at)
                         VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)`,
                        body.company_id, body.category_id, body.hs_code_id || null, body.title, body.description || null,
                        body.price_min ?? null, body.price_max ?? null, body.currency || 'USD', body.moq ?? null,
                        body.lead_time_days ?? null, body.visibility || 'hidden', body.status || 'active', nowIso(),
                    ).id;
                    return ok({ product: toObj(store.get('SELECT * FROM products WHERE id=?', id)) }, 201);
                }
            }
            if (method === 'POST' && seg[1] === 'capacities') {
                if (!isMember(user, body.company_id) && !isBroker(user)) return fail(403, 'شما عضو این شرکت نیستید.');
                store.run(
                    `INSERT INTO capacities(company_id,category_id,capacity_monthly,used_monthly,unit) VALUES(?,?,?,?,?)
                     ON CONFLICT(company_id,category_id) DO UPDATE SET capacity_monthly=excluded.capacity_monthly, used_monthly=excluded.used_monthly, unit=excluded.unit`,
                    body.company_id, body.category_id, body.capacity_monthly || 0, body.used_monthly || 0, body.unit || 'ton',
                );
                return ok({ ok: true });
            }

            // --- استعلام‌ها ---
            if (seg[1] === 'rfqs') {
                if (method === 'GET' && seg.length === 2) {
                    let rows;
                    if (isBroker(user) || user.role === 'compliance') {
                        rows = store.all('SELECT * FROM rfqs ORDER BY id DESC');
                    } else if (user.role === 'supplier') {
                        const ids = companyIdsOf(user.id);
                        rows = ids.length ? store.all(
                            `SELECT r.* FROM rfqs r JOIN invitations i ON i.rfq_id=r.id AND i.company_id IN (${inList(ids)}) GROUP BY r.id ORDER BY r.id DESC`, ...ids,
                        ) : [];
                    } else {
                        const ids = companyIdsOf(user.id);
                        rows = ids.length
                            ? store.all(`SELECT * FROM rfqs WHERE buyer_company_id IN (${inList(ids)}) ORDER BY id DESC`, ...ids)
                            : [];
                    }
                    return ok({ rfqs: rows.map((r) => ({ ...r, items: rfqItems(r.id) })) });
                }
                if (method === 'POST' && seg.length === 2) {
                    if (!Array.isArray(body.items) || !body.items.length) return fail(422, 'استعلام باید دست‌کم یک قلم داشته باشد.');
                    if (!isMember(user, body.buyer_company_id) && !isBroker(user)) return fail(403, 'شما عضو شرکت خریدار نیستید.');
                    const rfqId = store.tx(() => {
                        const id = store.run(
                            `INSERT INTO rfqs(buyer_company_id,title,category_id,hs_code_id,destination_country,destination_port,currency,incoterm,payment_terms,need_by,quote_deadline,confidentiality,type,status,created_by,created_at)
                             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)`,
                            body.buyer_company_id, body.title || 'استعلام جدید', body.category_id || null, body.hs_code_id || null,
                            body.destination_country || null, body.destination_port || null, body.currency || 'USD',
                            body.incoterm || null, body.payment_terms || null, body.need_by || null, body.quote_deadline || null,
                            body.confidentiality || 'normal', body.type || 'goods', 'draft', user.id, nowIso(),
                        ).id;
                        body.items.forEach((item, idx) => {
                            store.run(
                                'INSERT INTO rfq_items(rfq_id,title,quantity,unit,spec_json,sort) VALUES(?,?,?,?,?,?)',
                                id, item.title, Number(item.quantity || 0), item.unit || 'ton',
                                JSON.stringify(item.spec || {}), idx,
                            );
                        });
                        return id;
                    });
                    audit(user.id, 'rfq_create', 'rfq', rfqId, {});
                    return ok({ rfq: rfqFull(rfqId) }, 201);
                }

                const rfqId = Number(seg[2]);
                const rfq = store.get('SELECT * FROM rfqs WHERE id=?', rfqId);
                if (!rfq) return fail(404, 'استعلام یافت نشد.');
                const isBuyerOwner = isMember(user, rfq.buyer_company_id);
                const invited = companyIdsOf(user.id).some((cid) =>
                    store.get('SELECT id FROM invitations WHERE rfq_id=? AND company_id=?', rfqId, cid));

                if (method === 'GET' && seg.length === 3) {
                    if (!isBroker(user) && !isBuyerOwner && !invited && user.role !== 'compliance') {
                        return fail(403, 'دسترسی به این استعلام مجاز نیست.');
                    }
                    const out = { rfq: toObj(rfq), items: rfqItems(rfqId) };
                    if (isBuyerOwner || isBroker(user)) out.buyerListing = buyerListing(rfq);
                    if (isBroker(user)) out.matches = store.all('SELECT * FROM matches WHERE rfq_id=? ORDER BY rank', rfqId)
                        .map((m) => ({ ...m, reasons: parseJson(m.reasons_json, []) }));
                    return ok(out);
                }
                if (method === 'GET' && seg[3] === 'quality') {
                    if (!isBroker(user) && !isBuyerOwner) return fail(403, 'دسترسی کافی ندارید.');
                    return ok({ warnings: rfqQualityWarnings(rfq, rfqItems(rfqId)) });
                }
                if (method === 'POST' && seg[3] === 'publish') {
                    if (!isBroker(user) && !isBuyerOwner) return fail(403, 'دسترسی کافی ندارید.');
                    if (rfq.status !== 'draft') return fail(409, 'فقط استعلام پیش‌نویس قابل انتشار است.');
                    store.run("UPDATE rfqs SET status='published' WHERE id=?", rfqId);
                    audit(user.id, 'rfq_publish', 'rfq', rfqId, {});
                    return ok({ rfq: rfqFull(rfqId), warnings: rfqQualityWarnings(rfq, rfqItems(rfqId)) });
                }
                if (method === 'POST' && seg[3] === 'matching' && seg[4] === 'run') {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    return ok(runMatching(rfq));
                }
                if (method === 'GET' && seg[3] === 'quotes' && seg[4] === 'buyer') {
                    if (!isBuyerOwner && !isBroker(user)) return fail(403, 'دسترسی کافی ندارید.');
                    return ok(buyerListing(rfq));
                }
                if (method === 'POST' && seg[3] === 'compare') {
                    if (!isBuyerOwner && !isBroker(user)) return fail(403, 'دسترسی کافی ندارید.');
                    const quotes = approvedQuotes(rfqId);
                    if (quotes.length < MIN_QUOTES_TO_SHOW) {
                        return ok({ revealed: false, message: `حداقل ${MIN_QUOTES_TO_SHOW} پیشنهاد لازم است.`, rows: [] });
                    }
                    const cat = rfq.category_id ? store.get('SELECT * FROM categories WHERE id=?', rfq.category_id) : null;
                    const dutyRow = rfq.destination_country && rfq.hs_code_id
                        ? store.get('SELECT rate FROM duty_rates WHERE country=? AND hs_code=?', rfq.destination_country, rfq.hs_code_id)
                        : null;
                    const defaultDuty = dutyRow ? Number(dutyRow.rate) : (cat ? Number(cat.duty_rate || 0) : 0);
                    const costsByQuote = body.costs_by_quote || {};
                    const entries = quotes.map((q) => {
                        const qty = Number(store.get('SELECT COALESCE(SUM(quantity),0) AS s FROM quote_items WHERE quote_id=?', q.id).s || 0);
                        const map = store.get('SELECT public_code FROM anonymity_map WHERE quote_id=?', q.id);
                        return {
                            quote: { ...q, quantity: qty },
                            supplier_code: map ? map.public_code : null,
                            costs: { duty_rate: defaultDuty, ...(costsByQuote[q.id] || {}) },
                        };
                    });
                    const ranked = rankByLanded(entries);
                    return ok({
                        revealed: true,
                        rows: ranked.map((r) => ({
                            quote_number: r.quote.quote_number,
                            supplier_code: r.supplier_code,
                            incoterm: r.quote.incoterm,
                            lead_time_days: r.quote.lead_time_days,
                            unit_price: r.quote.unit_price,
                            currency: r.quote.currency,
                            landed: r.landed,
                            anomaly_low: r.anomaly_low,
                        })),
                    });
                }
            }

            // --- تطبیق: دعوت/نادیده‌گرفتن ---
            if (seg[1] === 'matches' && method === 'POST') {
                const denied = need('broker', 'admin');
                if (denied) return denied;
                const match = store.get('SELECT * FROM matches WHERE id=?', Number(seg[2]));
                if (!match) return fail(404, 'تطبیق یافت نشد.');
                if (seg[3] === 'invite') {
                    const rfq = store.get('SELECT * FROM rfqs WHERE id=?', match.rfq_id);
                    const invId = store.tx(() => {
                        store.run("UPDATE matches SET status='invited', invited_by=?, invited_at=? WHERE id=?", user.id, nowIso(), match.id);
                        return store.run(
                            'INSERT INTO invitations(rfq_id,company_id,invited_by,message,status,expires_at,created_at) VALUES(?,?,?,?,?,?,?)',
                            match.rfq_id, match.company_id, user.id, body.message || null, 'pending',
                            rfq ? rfq.quote_deadline : null, nowIso(),
                        ).id;
                    });
                    notifyCompany(match.company_id, 'invitation', 'دعوت به ارائهٔ پیشنهاد', body.message || '');
                    audit(user.id, 'match_invite', 'match', match.id, { invitation_id: invId });
                    return ok({ invitation: toObj(store.get('SELECT * FROM invitations WHERE id=?', invId)) }, 201);
                }
                if (seg[3] === 'ignore') {
                    if (!body.reason) return fail(422, 'دلیل نادیده‌گرفتن الزامی است.');
                    store.run("UPDATE matches SET status='ignored', ignored_reason=? WHERE id=?", body.reason, match.id);
                    audit(user.id, 'match_ignore', 'match', match.id, { reason: body.reason });
                    return ok({ ok: true });
                }
            }

            // --- دعوت‌ها ---
            if (method === 'GET' && seg[1] === 'invitations') {
                let rows;
                if (isBroker(user)) {
                    rows = store.all('SELECT * FROM invitations ORDER BY id DESC');
                } else {
                    const ids = companyIdsOf(user.id);
                    rows = ids.length ? store.all(`SELECT * FROM invitations WHERE company_id IN (${inList(ids)}) ORDER BY id DESC`, ...ids) : [];
                }
                return ok({ invitations: rows.map(toObj) });
            }

            // --- پیشنهادها ---
            if (seg[1] === 'quotes') {
                if (method === 'POST' && seg.length === 2) {
                    const rfq = store.get('SELECT * FROM rfqs WHERE id=?', Number(body.rfq_id));
                    if (!rfq) return fail(404, 'استعلام یافت نشد.');
                    if (!isMember(user, body.company_id)) return fail(403, 'شما عضو شرکت تأمین‌کننده نیستید.');
                    const invitation = store.get(
                        'SELECT * FROM invitations WHERE rfq_id=? AND company_id=?', rfq.id, body.company_id,
                    );
                    if (!invitation) return fail(403, 'برای این استعلام دعوت نشده‌اید؛ ارسال پیشنهاد فقط با دعوت کارگزار ممکن است.');
                    const items = Array.isArray(body.items) ? body.items : [];
                    const totalQty = items.reduce((a, i) => a + Number(i.quantity || 0), 0);
                    const quoteNumber = generateQuoteNumber((n) => !!store.get('SELECT id FROM quotes WHERE quote_number=?', n));
                    const unitPrice = Number(body.unit_price || 0);
                    const totalPrice = Math.round(unitPrice * (totalQty || 1) * 100) / 100;
                    const quoteId = store.tx(() => {
                        const id = store.run(
                            `INSERT INTO quotes(rfq_id,company_id,quote_number,currency,unit_price,total_price,incoterm,lead_time_days,valid_until,payment_terms,status,submitted_at,created_at)
                             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)`,
                            rfq.id, body.company_id, quoteNumber, body.currency || rfq.currency || 'USD',
                            unitPrice, totalPrice, body.incoterm || null, body.lead_time_days ?? null,
                            body.valid_until || null, body.payment_terms || null, 'pending_approval', nowIso(), nowIso(),
                        ).id;
                        for (const item of items) {
                            store.run('INSERT INTO quote_items(quote_id,rfq_item_id,unit_price,quantity) VALUES(?,?,?,?)',
                                id, item.rfq_item_id || null, Number(item.unit_price || 0), Number(item.quantity || 0));
                        }
                        const code = generatePublicCode((c) => !!store.get('SELECT id FROM anonymity_map WHERE public_code=?', c));
                        store.run('INSERT INTO anonymity_map(quote_id,company_id,public_code,display_order,created_at) VALUES(?,?,?,?,?)',
                            id, body.company_id, code, randomInt(0, 1000000000), nowIso());
                        store.run("UPDATE invitations SET status='quoted' WHERE id=?", invitation.id);
                        return id;
                    });
                    audit(user.id, 'quote_submit', 'quote', quoteId, { rfq_id: rfq.id });
                    notifyBrokers('quote_new', 'پیشنهاد جدید ثبت شد', quoteNumber);
                    return ok({ quote: toObj(store.get('SELECT * FROM quotes WHERE id=?', quoteId)) }, 201);
                }
                if (method === 'GET' && seg.length === 2) {
                    let rows;
                    if (isBroker(user)) {
                        rows = store.all('SELECT * FROM quotes ORDER BY id DESC');
                    } else {
                        const ids = companyIdsOf(user.id);
                        rows = ids.length ? store.all(`SELECT * FROM quotes WHERE company_id IN (${inList(ids)}) ORDER BY id DESC`, ...ids) : [];
                    }
                    return ok({ quotes: rows.map(toObj) });
                }
                if (method === 'POST' && seg[3] === 'approve') {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    const quote = store.get('SELECT * FROM quotes WHERE id=?', Number(seg[2]));
                    if (!quote) return fail(404, 'پیشنهاد یافت نشد.');
                    store.run("UPDATE quotes SET status='approved', sent_at=? WHERE id=?", nowIso(), quote.id);
                    reshuffleDisplayOrders(quote.rfq_id);
                    audit(user.id, 'quote_approve', 'quote', quote.id, {});
                    notifyCompany(quote.company_id, 'quote_approved', 'پیشنهاد شما تأیید شد');
                    const rfq = store.get('SELECT * FROM rfqs WHERE id=?', quote.rfq_id);
                    if (rfq) notifyCompany(rfq.buyer_company_id, 'quote_approved', 'پیشنهاد جدید آمادهٔ مقایسه است');
                    return ok({ quote: toObj(store.get('SELECT * FROM quotes WHERE id=?', quote.id)) });
                }
            }

            // --- معاملات ---
            if (seg[1] === 'deals') {
                if (method === 'GET' && seg.length === 2) {
                    let rows = store.all('SELECT * FROM deals ORDER BY id DESC');
                    if (!isBroker(user) && !isFinance(user)) rows = rows.filter((d) => canAccessDeal(user, d));
                    return ok({ deals: rows.map((d) => dealView(user, d)) });
                }
                if (method === 'POST' && seg.length === 2) {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    const rfq = store.get('SELECT * FROM rfqs WHERE id=?', Number(body.rfq_id));
                    const quote = store.get('SELECT * FROM quotes WHERE id=?', Number(body.quote_id));
                    if (!rfq || !quote || Number(quote.rfq_id) !== Number(rfq.id)) return fail(422, 'پیشنهاد برنده برای این استعلام معتبر نیست.');
                    const buy = Number(quote.total_price || 0);
                    const sell = body.sell_price != null ? Number(body.sell_price) : Math.round(buy * 1.07 * 100) / 100;
                    const dealId = store.tx(() => {
                        const id = store.run(
                            `INSERT INTO deals(rfq_id,quote_id,broker_id,title,status,currency,buy_price,sell_price,margin,created_at)
                             VALUES(?,?,?,?,?,?,?,?,?,?)`,
                            rfq.id, quote.id, user.id, body.title || rfq.title, 'contracting',
                            quote.currency || rfq.currency, buy, sell, Math.round((sell - buy) * 100) / 100, nowIso(),
                        ).id;
                        store.run('INSERT INTO deal_parties(deal_id,company_id,role) VALUES(?,?,?)', id, rfq.buyer_company_id, 'buyer');
                        store.run('INSERT INTO deal_parties(deal_id,company_id,role) VALUES(?,?,?)', id, quote.company_id, 'supplier');
                        store.run("UPDATE quotes SET status='won' WHERE id=?", quote.id);
                        store.run("UPDATE rfqs SET status='closed' WHERE id=?", rfq.id);
                        return id;
                    });
                    audit(user.id, 'deal_create', 'deal', dealId, { quote_id: quote.id });
                    notifyCompany(rfq.buyer_company_id, 'deal_created', 'معاملهٔ شما در مرحلهٔ قرارداد است');
                    notifyCompany(quote.company_id, 'deal_created', 'پیشنهاد شما برنده شد؛ قرارداد تأمین در حال ساخت است');
                    return ok({ deal: toObj(store.get('SELECT * FROM deals WHERE id=?', dealId)) }, 201);
                }
                const dealId = Number(seg[2]);
                const deal = store.get('SELECT * FROM deals WHERE id=?', dealId);
                if (!deal) return fail(404, 'معامله یافت نشد.');
                if (!canAccessDeal(user, deal)) return fail(403, 'دسترسی کافی ندارید.');

                if (method === 'GET' && seg.length === 3) {
                    const parties = store.all('SELECT * FROM deal_parties WHERE deal_id=?', dealId);
                    const visibleParties = (isBroker(user) || isFinance(user))
                        ? parties
                        : parties.filter((p) => isMember(user, p.company_id));
                    return ok({
                        deal: dealView(user, deal),
                        parties: visibleParties.map((p) => ({
                            ...p,
                            company: toObj(store.get('SELECT * FROM companies WHERE id=?', p.company_id)),
                        })),
                    });
                }
                if (method === 'POST' && seg[3] === 'contracts' && seg[4] === 'build') {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    return ok(buildBackToBack(user, deal));
                }
                if (method === 'GET' && seg[3] === 'contracts' && seg.length === 4) {
                    let cs = store.all('SELECT * FROM contracts WHERE deal_id=? ORDER BY id', dealId);
                    if (!isBroker(user) && !isFinance(user)) {
                        cs = cs.filter((c) => {
                            const role = c.party_role === 'supply' ? 'supplier' : 'buyer';
                            const p = dealParty(dealId, role);
                            return p && isMember(user, p.company_id);
                        });
                    }
                    return ok({
                        contracts: cs.map((c) => {
                            const role = c.party_role === 'supply' ? 'supplier' : 'buyer';
                            const p = dealParty(dealId, role);
                            const sc = p ? store.get('SELECT name FROM companies WHERE id=?', p.company_id) : null;
                            return { ...c, signer_company_id: p ? Number(p.company_id) : null, signer_company_name: sc ? sc.name : null };
                        }),
                    });
                }
                if (method === 'GET' && seg[3] === 'escrow') {
                    const escrow = store.get('SELECT * FROM escrows WHERE deal_id=?', dealId);
                    if (!escrow) return ok({ escrow: null });
                    return ok({
                        escrow: toObj(escrow),
                        milestones: store.all('SELECT * FROM escrow_milestones WHERE escrow_id=? ORDER BY id', escrow.id),
                        transactions: store.all('SELECT * FROM escrow_transactions WHERE escrow_id=? ORDER BY id', escrow.id),
                    });
                }
                if (method === 'POST' && seg[3] === 'escrow' && seg[4] === 'open') {
                    const denied = need('finance', 'broker', 'admin');
                    if (denied) return denied;
                    return ok(openEscrow(user, deal, body));
                }
            }

            // --- قراردادها ---
            if (seg[1] === 'contracts') {
                const contract = store.get('SELECT * FROM contracts WHERE id=?', Number(seg[2]));
                if (!contract) return fail(404, 'قرارداد یافت نشد.');
                const deal = store.get('SELECT * FROM deals WHERE id=?', contract.deal_id);
                const roleNeeded = contract.party_role === 'supply' ? 'supplier' : 'buyer';
                const party = deal ? dealParty(contract.deal_id, roleNeeded) : null;
                const signerCompanyId = party ? Number(party.company_id) : null;
                const signerCompany = signerCompanyId
                    ? store.get('SELECT * FROM companies WHERE id=?', signerCompanyId) : null;
                const isSignerMember = signerCompanyId ? isMember(user, signerCompanyId) : false;
                const contractVisible = isBroker(user) || isSignerMember;

                if (method === 'GET' && seg.length === 3) {
                    if (!contractVisible) return fail(403, 'دسترسی کافی ندارید.');
                    const versions = store.all('SELECT * FROM contract_versions WHERE contract_id=? ORDER BY version', contract.id)
                        .map((v) => ({ ...v, payload: parseJson(v.payload_json, {}) }));
                    const signatures = store.all('SELECT * FROM contract_signatures WHERE contract_id=? ORDER BY id', contract.id);
                    const supply = contractOfParty(deal.id, 'supply');
                    const sale = contractOfParty(deal.id, 'sale');
                    const warnings = supply && sale ? detectContractMismatch(latestPayload(supply.id), latestPayload(sale.id)) : [];
                    return ok({
                        contract: {
                            ...toObj(contract),
                            signer_company_id: signerCompanyId,
                            signer_company_name: signerCompany ? signerCompany.name : null,
                        },
                        versions, signatures, mismatchWarnings: warnings,
                    });
                }
                if (method === 'POST' && seg[3] === 'sign') {
                    if (!isSignerMember) return fail(403, 'فقط امضاکنندهٔ مجاز این قرارداد می‌تواند امضا کند.');
                    if (Number(body.company_id) !== signerCompanyId) return fail(422, 'شرکت امضاکننده با طرف قرارداد مطابقت ندارد.');
                    if (String(body.otp_code || '') !== DEMO_OTP) return fail(401, 'کد تأیید نامعتبر است.');
                    if (contract.status === 'signed') return fail(409, 'قرارداد قبلاً کامل امضا شده است.');
                    const latest = store.get('SELECT * FROM contract_versions WHERE contract_id=? ORDER BY version DESC LIMIT 1', contract.id);
                    if (!latest) return fail(409, 'قرارداد هنوز نسخه‌ای ندارد.');
                    const hash = signatureHash(latest.hash, signerCompanyId, Math.floor(Date.now() / 1000));
                    const sigId = store.run(
                        'INSERT INTO contract_signatures(contract_id,company_id,user_id,method,hash,signed_at) VALUES(?,?,?,?,?,?)',
                        contract.id, signerCompanyId, user.id, 'otp', hash, nowIso(),
                    ).id;
                    const signedCompanies = store.all('SELECT DISTINCT company_id FROM contract_signatures WHERE contract_id=?', contract.id).length;
                    // در MVP امضای طرف قرارداد (به‌همراه صدور قرارداد توسط پلتفرم) قرارداد را امضاشده می‌کند؛
                    // در نسخهٔ لاراول امضای دو طرف (پلتفرم + طرف) جداگانه ثبت می‌شود.
                    store.run("UPDATE contracts SET status=? WHERE id=?",
                        signedCompanies >= 1 ? 'signed' : 'pending_signature', contract.id);
                    const dealContracts = store.all('SELECT status FROM contracts WHERE deal_id=?', deal.id);
                    if (dealContracts.length === 2 && dealContracts.every((c) => c.status === 'signed')) {
                        store.run("UPDATE deals SET status='signed' WHERE id=? AND status IN ('contracting','negotiating')", deal.id);
                    }
                    audit(user.id, 'contract_sign', 'contract', contract.id, { company_id: signerCompanyId });
                    return ok({ signature: toObj(store.get('SELECT * FROM contract_signatures WHERE id=?', sigId)) }, 201);
                }
                if (method === 'GET' && seg[3] === 'mismatch') {
                    if (!isBroker(user)) return fail(403, 'دسترسی کافی ندارید.');
                    const supply = contractOfParty(deal.id, 'supply');
                    const sale = contractOfParty(deal.id, 'sale');
                    const warnings = supply && sale ? detectContractMismatch(latestPayload(supply.id), latestPayload(sale.id)) : [];
                    return ok({ warnings });
                }
            }

            // --- امانی ---
            if (seg[1] === 'escrows' && seg[3] === 'fund' && method === 'POST') {
                const denied = need('finance', 'broker', 'admin');
                if (denied) return denied;
                const escrow = store.get('SELECT * FROM escrows WHERE id=?', Number(seg[2]));
                if (!escrow) return fail(404, 'حساب امانی یافت نشد.');
                const amount = Math.trunc(Number(body.amount_minor || 0));
                const key = String(body.idempotency_key || '');
                if (!key) return fail(422, 'کلید یکتا (idempotency_key) الزامی است.');
                if (!(amount > 0)) return fail(422, 'مبلغ واریز باید مثبت باشد.');
                const existing = store.get('SELECT * FROM escrow_transactions WHERE idempotency_key=?', key);
                if (existing) return ok({ transaction: toObj(existing), idempotent: true });
                const txnId = store.tx(() => {
                    const id = store.run(
                        'INSERT INTO escrow_transactions(escrow_id,direction,amount,idempotency_key,reference,actor_id,created_at) VALUES(?,?,?,?,?,?,?)',
                        escrow.id, 'credit', amount, key, body.reference || null, user.id, nowIso(),
                    ).id;
                    store.run("UPDATE escrows SET held_amount=held_amount+?, status='funded' WHERE id=?", amount, escrow.id);
                    return id;
                });
                audit(user.id, 'escrow_fund', 'escrow', escrow.id, { amount, key });
                return ok({ transaction: toObj(store.get('SELECT * FROM escrow_transactions WHERE id=?', txnId)) }, 201);
            }
            if (seg[1] === 'escrow-milestones' && seg[3] === 'release' && method === 'POST') {
                const denied = need('finance', 'broker', 'admin');
                if (denied) return denied;
                const milestone = store.get('SELECT * FROM escrow_milestones WHERE id=?', Number(seg[2]));
                if (!milestone) return fail(404, 'مرحله یافت نشد.');
                const escrow = store.get('SELECT * FROM escrows WHERE id=?', milestone.escrow_id);
                const deal = escrow ? store.get('SELECT * FROM deals WHERE id=?', escrow.deal_id) : null;
                if (deal && deal.status === 'disputed') return fail(409, 'معامله در وضعیت اختلاف است؛ آزادسازی وجه تا حل اختلاف متوقف می‌شود.');
                if (milestone.status === 'released') return fail(409, 'این مرحله قبلاً آزاد شده است.');
                if (body.trigger_event && body.trigger_event !== milestone.trigger_event) {
                    return fail(422, `رویداد فعال‌ساز این مرحله «${milestone.trigger_event}» است.`);
                }
                const second = store.get('SELECT * FROM users WHERE id=?', Number(body.second_approver_id || 0));
                if (!second || Number(second.id) !== Number(second.id) || second.id === user.id || !['finance', 'broker', 'admin'].includes(second.role)) {
                    return fail(422, 'آزادسازی وجه نیازمند تأیید دوم نفر متفاوت (با نقش مالی/کارگزار) است.');
                }
                if (Number(escrow.held_amount) < Number(milestone.amount)) return fail(422, 'موجودی امانی برای این آزادسازی کافی نیست.');
                const key = `escrow-${escrow.id}-milestone-${milestone.id}`;
                const txnId = store.tx(() => {
                    const id = store.run(
                        'INSERT INTO escrow_transactions(escrow_id,milestone_id,direction,amount,idempotency_key,reference,actor_id,created_at) VALUES(?,?,?,?,?,?,?,?)',
                        escrow.id, milestone.id, 'debit', milestone.amount, key, 'milestone:' + milestone.trigger_event, user.id, nowIso(),
                    ).id;
                    store.run("UPDATE escrow_milestones SET status='released', released_by=?, released_at=? WHERE id=?", user.id, nowIso(), milestone.id);
                    store.run('UPDATE escrows SET held_amount=held_amount-?, released_amount=released_amount+? WHERE id=?', milestone.amount, milestone.amount, escrow.id);
                    const fresh = store.get('SELECT * FROM escrows WHERE id=?', escrow.id);
                    store.run('UPDATE escrows SET status=? WHERE id=?', Number(fresh.held_amount) === 0 ? 'released' : 'partially_released', escrow.id);
                    return id;
                });
                audit(user.id, 'escrow_release', 'escrow_milestone', milestone.id, { second_approver_id: second.id });
                return ok({ transaction: toObj(store.get('SELECT * FROM escrow_transactions WHERE id=?', txnId)) });
            }

            // --- اتاق معامله ---
            if (seg[1] === 'threads') {
                if (method === 'GET' && seg.length === 2) {
                    const rows = store.all('SELECT * FROM threads ORDER BY id DESC')
                        .filter((t) => threadParticipant(user, t));
                    return ok({ threads: rows.map(toObj) });
                }
                if (method === 'POST' && seg.length === 2) {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    const id = store.run(
                        'INSERT INTO threads(deal_id,rfq_id,party_role,title,status,created_at) VALUES(?,?,?,?,?,?)',
                        body.deal_id || null, body.rfq_id || null, body.party_role || 'buyer', body.title || 'اتاق معامله', 'open', nowIso(),
                    ).id;
                    return ok({ thread: toObj(store.get('SELECT * FROM threads WHERE id=?', id)) }, 201);
                }
                const thread = store.get('SELECT * FROM threads WHERE id=?', Number(seg[2]));
                if (!thread) return fail(404, 'اتاق یافت نشد.');
                if (!threadParticipant(user, thread)) return fail(403, 'دسترسی کافی ندارید.');
                if (method === 'GET' && seg.length === 3) {
                    return ok({ thread: toObj(thread), messages: store.all('SELECT * FROM messages WHERE thread_id=? ORDER BY id', thread.id) });
                }
                if (method === 'POST' && seg[3] === 'messages') {
                    if (thread.status !== 'open') return fail(409, 'این اتاق بسته است.');
                    const result = sanitizeText(String(body.body || ''));
                    if (result.flagged) {
                        audit(user.id, 'message_blocked', 'thread', thread.id, { reason: 'contact_info_detected' });
                        return fail(422, 'پیام حاوی اطلاعات تماس احتمالی تشخیص داده شد و ارسال نشد. تبادل مستقیم تماس خارج از پلتفرم ممنوع است.', { flagged: true });
                    }
                    const id = store.run('INSERT INTO messages(thread_id,author_id,body,created_at) VALUES(?,?,?,?)',
                        thread.id, user.id, String(body.body || '').trim(), nowIso()).id;
                    return ok({ message: toObj(store.get('SELECT * FROM messages WHERE id=?', id)) }, 201);
                }
            }

            // --- حمل ---
            if (seg[1] === 'shipments') {
                if (method === 'GET' && seg.length === 2) {
                    const rows = store.all('SELECT * FROM shipments ORDER BY id DESC').filter((sh) => {
                        const d = store.get('SELECT * FROM deals WHERE id=?', sh.deal_id);
                        return user.role === 'logistics' || (d && canAccessDeal(user, d));
                    });
                    return ok({ shipments: rows.map(toObj) });
                }
                if (method === 'POST' && seg.length === 2) {
                    const denied = need('logistics', 'broker', 'admin');
                    if (denied) return denied;
                    const deal = store.get('SELECT * FROM deals WHERE id=?', Number(body.deal_id || 0));
                    if (!deal) return fail(404, 'معامله یافت نشد.');
                    const id = store.run(
                        'INSERT INTO shipments(deal_id,mode,origin,destination,incoterm,status,etd,eta,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
                        deal.id, body.mode || 'sea', body.origin || null, body.destination || null,
                        body.incoterm || null, 'planning', body.etd || null, body.eta || null, nowIso(),
                    ).id;
                    audit(user.id, 'shipment_create', 'shipment', id, { deal_id: deal.id });
                    return ok({ shipment: toObj(store.get('SELECT * FROM shipments WHERE id=?', id)) }, 201);
                }
                const shipment = store.get('SELECT * FROM shipments WHERE id=?', Number(seg[2]));
                if (!shipment) return fail(404, 'محموله یافت نشد.');
                const deal = store.get('SELECT * FROM deals WHERE id=?', shipment.deal_id);
                if (method === 'GET' && seg.length === 3) {
                    if (!canAccessDeal(user, deal) && user.role !== 'logistics') return fail(403, 'دسترسی کافی ندارید.');
                    return ok({
                        shipment: toObj(shipment),
                        events: store.all('SELECT * FROM shipment_events WHERE shipment_id=? ORDER BY id', shipment.id),
                        documents: store.all('SELECT * FROM shipment_documents WHERE shipment_id=? ORDER BY id', shipment.id),
                    });
                }
                if (method === 'POST' && seg[3] === 'events') {
                    const denied = need('logistics', 'broker', 'admin');
                    if (denied) return denied;
                    const id = store.run('INSERT INTO shipment_events(shipment_id,event,location,occurred_at,note,created_at) VALUES(?,?,?,?,?,?)',
                        shipment.id, body.event || 'update', body.location || null, body.occurred_at || nowIso(), body.note || null, nowIso()).id;
                    const statusMap = { loaded: 'loaded', departed: 'departed', customs: 'customs', delivered: 'delivered', arrived: 'in_transit' };
                    if (statusMap[body.event]) store.run('UPDATE shipments SET status=? WHERE id=?', statusMap[body.event], shipment.id);
                    return ok({ event: toObj(store.get('SELECT * FROM shipment_events WHERE id=?', id)) }, 201);
                }
                if (method === 'POST' && seg[3] === 'documents') {
                    const denied = need('logistics', 'broker', 'admin', 'supplier');
                    if (denied) return denied;
                    const id = store.run('INSERT INTO shipment_documents(shipment_id,type,number,status,created_at) VALUES(?,?,?,?,?)',
                        shipment.id, body.type || 'bl', body.number || null, 'pending', nowIso()).id;
                    return ok({ document: toObj(store.get('SELECT * FROM shipment_documents WHERE id=?', id)) }, 201);
                }
            }

            // --- اختلاف و امتیاز ---
            if (seg[1] === 'disputes') {
                if (method === 'GET' && seg.length === 2) {
                    const rows = store.all('SELECT * FROM disputes ORDER BY id DESC').filter((d) => {
                        if (isBroker(user) || user.role === 'arbitrator') return true;
                        const deal = store.get('SELECT * FROM deals WHERE id=?', d.deal_id);
                        return deal && canAccessDeal(user, deal);
                    });
                    return ok({ disputes: rows.map(toObj) });
                }
                if (method === 'POST' && seg.length === 2) {
                    const deal = store.get('SELECT * FROM deals WHERE id=?', Number(body.deal_id || 0));
                    if (!deal) return fail(404, 'معامله یافت نشد.');
                    if (!canAccessDeal(user, deal)) return fail(403, 'دسترسی کافی ندارید.');
                    const id = store.tx(() => {
                        const did = store.run('INSERT INTO disputes(deal_id,opened_by,reason,amount,status,created_at) VALUES(?,?,?,?,?,?)',
                            deal.id, user.id, body.reason || 'اختلاف', body.amount ?? null, 'open', nowIso()).id;
                        store.run("UPDATE deals SET status='disputed' WHERE id=?", deal.id);
                        return did;
                    });
                    audit(user.id, 'dispute_open', 'dispute', id, { deal_id: deal.id });
                    notifyBrokers('dispute_open', 'اختلاف جدید ثبت شد');
                    return ok({ dispute: toObj(store.get('SELECT * FROM disputes WHERE id=?', id)) }, 201);
                }
                const dispute = store.get('SELECT * FROM disputes WHERE id=?', Number(seg[2]));
                if (!dispute) return fail(404, 'اختلاف یافت نشد.');
                if (method === 'POST' && seg[3] === 'resolve') {
                    const denied = need('arbitrator', 'broker', 'admin');
                    if (denied) return denied;
                    store.run("UPDATE disputes SET status='resolved', resolution=?, resolved_at=? WHERE id=?",
                        body.resolution || '', nowIso(), dispute.id);
                    store.run("UPDATE deals SET status='signed' WHERE id=? AND status='disputed'", dispute.deal_id);
                    audit(user.id, 'dispute_resolve', 'dispute', dispute.id, {});
                    return ok({ dispute: toObj(store.get('SELECT * FROM disputes WHERE id=?', dispute.id)) });
                }
                if (method === 'GET' && seg.length === 3) return ok({ dispute: toObj(dispute) });
            }
            if (method === 'POST' && seg[1] === 'ratings') {
                const deal = store.get('SELECT * FROM deals WHERE id=?', Number(body.deal_id || 0));
                if (!deal) return fail(404, 'معامله یافت نشد.');
                const score = Number(body.score || 0);
                if (!(score >= 1 && score <= 5)) return fail(422, 'امتیاز باید بین ۱ تا ۵ باشد.');
                const myParty = store.all('SELECT company_id FROM deal_parties WHERE deal_id=?', deal.id)
                    .find((p) => isMember(user, p.company_id));
                if (!myParty) return fail(403, 'فقط طرف معامله می‌تواند امتیاز ثبت کند.');
                const id = store.run('INSERT INTO ratings(deal_id,rater_company_id,ratee_company_id,score,comment,created_at) VALUES(?,?,?,?,?,?)',
                    deal.id, myParty.company_id, body.ratee_company_id, score, body.comment || null, nowIso()).id;
                const avg = store.get('SELECT AVG(score) AS a FROM ratings WHERE ratee_company_id=?', body.ratee_company_id).a;
                store.run('UPDATE companies SET trust_score=? WHERE id=?', Math.round(Number(avg) * 20), body.ratee_company_id);
                return ok({ rating: toObj(store.get('SELECT * FROM ratings WHERE id=?', id)) }, 201);
            }

            // --- بینامی: افشای هویت ---
            if (seg[1] === 'anonymity') {
                const map = store.get('SELECT * FROM anonymity_map WHERE id=?', Number(seg[2]));
                if (!map) return fail(404, 'رکورد بینامی یافت نشد.');
                if (method === 'POST' && seg[3] === 'reveal') {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    if (!String(body.reason || '').trim()) return fail(422, 'افشای هویت بدون دلیل مجاز نیست.');
                    const second = store.get('SELECT * FROM users WHERE id=?', Number(body.second_approver_id || 0));
                    if (!second || second.id === user.id) return fail(422, 'افشای هویت باید با تأیید دوم نفر متفاوت انجام شود.');
                    store.run('INSERT INTO anonymity_access_logs(map_id,user_id,action,reason,created_at) VALUES(?,?,?,?,?)',
                        map.id, user.id, 'reveal', body.reason, nowIso());
                    store.run('INSERT INTO anonymity_access_logs(map_id,user_id,action,reason,created_at) VALUES(?,?,?,?,?)',
                        map.id, second.id, 'reveal_approved_by', body.reason, nowIso());
                    audit(user.id, 'identity_reveal', 'anonymity_map', map.id, { second_approver_id: second.id });
                    return ok({ company: toObj(store.get('SELECT * FROM companies WHERE id=?', map.company_id)) });
                }
                if (method === 'GET' && seg[3] === 'access-logs') {
                    const denied = need('broker', 'admin');
                    if (denied) return denied;
                    return ok({ logs: store.all('SELECT * FROM anonymity_access_logs WHERE map_id=? ORDER BY id', map.id) });
                }
            }

            // --- بلاک‌لیست ---
            if (method === 'POST' && seg[1] === 'blocklist') {
                const denied = need('compliance', 'broker', 'admin');
                if (denied) return denied;
                const id = store.run('INSERT INTO blocklist(company_id,reason,severity,ends_at,created_at) VALUES(?,?,?,?,?)',
                    body.company_id, body.reason || '', body.severity || 'watch', body.ends_at || null, nowIso()).id;
                return ok({ block: toObj(store.get('SELECT * FROM blocklist WHERE id=?', id)) }, 201);
            }

            // --- کاربران (برای انتخاب تأییدکنندهٔ دوم و نمایش نام‌ها) ---
            if (method === 'GET' && seg[1] === 'users') {
                const denied = need('finance', 'broker', 'admin', 'compliance', 'arbitrator');
                if (denied) return denied;
                return ok({ users: store.all('SELECT id,name,email,role FROM users ORDER BY id').map((u) => ({ ...u })) });
            }

            // --- داشبورد کارگزار ---
            if (method === 'GET' && seg[1] === 'dashboard' && seg[2] === 'broker') {
                const denied = need('broker', 'admin');
                if (denied) return denied;
                const funnel = { draft: 0, published: 0, collecting: 0, closed: 0 };
                for (const r of store.all('SELECT status, COUNT(*) AS c FROM rfqs GROUP BY status')) funnel[r.status] = Number(r.c);
                return ok({
                    funnel,
                    tasks: {
                        quotes_pending_approval: Number(store.get("SELECT COUNT(*) AS c FROM quotes WHERE status='pending_approval'").c),
                        contracts_pending_signature: Number(store.get("SELECT COUNT(*) AS c FROM contracts WHERE status='pending_signature'").c),
                        contracts_draft: Number(store.get("SELECT COUNT(*) AS c FROM contracts WHERE status='draft'").c),
                        rfqs_without_quotes: Number(store.get("SELECT COUNT(*) AS c FROM rfqs WHERE status IN ('published','collecting') AND id NOT IN (SELECT rfq_id FROM quotes)").c),
                        open_disputes: Number(store.get("SELECT COUNT(*) AS c FROM disputes WHERE status='open'").c),
                    },
                    recent_rfqs: store.all('SELECT * FROM rfqs ORDER BY id DESC LIMIT 10'),
                });
            }

            // --- اعلان‌ها و حسابرسی ---
            if (method === 'GET' && seg[1] === 'notifications') {
                return ok({ notifications: store.all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50', user.id) });
            }
            if (method === 'POST' && seg[1] === 'notifications' && seg[3] === 'read') {
                store.run('UPDATE notifications SET read_at=? WHERE id=? AND user_id=?', nowIso(), Number(seg[2]), user.id);
                return ok({ ok: true });
            }
            if (method === 'GET' && seg[1] === 'audit') {
                const denied = need('broker', 'admin');
                if (denied) return denied;
                return ok({ logs: store.all('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 100') });
            }

            return fail(404, 'مسیر یافت نشد.');
        } catch (err) {
            console.error('[api] error:', err);
            return { status: 500, body: { error: 'خطای داخلی سرور', detail: String((err && err.message) || err) } };
        }
    }

    function myCompanies(user) {
        const ids = companyIdsOf(user.id);
        if (!ids.length) return [];
        return store.all(`SELECT * FROM companies WHERE id IN (${inList(ids)})`, ...ids);
    }

    function rfqItems(rfqId) {
        return store.all('SELECT * FROM rfq_items WHERE rfq_id=? ORDER BY sort, id', rfqId)
            .map((i) => ({ ...i, spec: parseJson(i.spec_json, {}) }));
    }

    function rfqFull(rfqId) {
        return { ...toObj(store.get('SELECT * FROM rfqs WHERE id=?', rfqId)), items: rfqItems(rfqId) };
    }

    function runMatching(rfq) {
        const items = rfqItems(rfq.id);
        const requiredQty = items.reduce((a, i) => a + Number(i.quantity || 0), 0);
        const specKeys = [...new Set(items.flatMap((i) => Object.keys(i.spec || {})))];
        const blocked = new Set(
            store.all(
                "SELECT company_id FROM blocklist WHERE severity IN ('conditional','banned') AND (ends_at IS NULL OR ends_at >= ?)",
                nowIso(),
            ).map((r) => Number(r.company_id)),
        );
        const companies = store.all('SELECT * FROM companies');
        const created = [];
        const rejected = [];

        store.tx(() => {
            store.run("DELETE FROM matches WHERE rfq_id=? AND status='candidate'", rfq.id);
            for (const company of companies) {
                const product = rfq.category_id
                    ? store.get("SELECT * FROM products WHERE company_id=? AND category_id=? AND status='active' ORDER BY id LIMIT 1", company.id, rfq.category_id)
                    : null;
                const capacity = rfq.category_id
                    ? store.get('SELECT * FROM capacities WHERE company_id=? AND category_id=?', company.id, rfq.category_id)
                    : null;
                const certCount = product
                    ? Number(store.get('SELECT COUNT(*) AS c FROM product_certificates WHERE product_id=?', product.id).c)
                    : 0;
                const profileFilled = [company.legal_name, company.national_id, company.trade_license_no, company.tax_id]
                    .filter(Boolean).length;
                const result = computeMatch(rfq, company, {
                    product,
                    certCount,
                    capacityFree: capacity ? Number(capacity.capacity_monthly) - Number(capacity.used_monthly) : null,
                    blocked: blocked.has(Number(company.id)),
                    requiredQty,
                    specKeys,
                    profileFilled,
                });
                if (!result.hardPass) {
                    rejected.push({ company_id: company.id, company_name: company.name, reasons: result.hardReasons });
                    continue;
                }
                const id = store.run(
                    'INSERT INTO matches(rfq_id,company_id,hard_pass,score,status,reasons_json,created_at) VALUES(?,?,?,?,?,?,?)',
                    rfq.id, company.id, 1, result.score, 'candidate', JSON.stringify(result.reasons), nowIso(),
                ).id;
                created.push({ id, company_id: company.id, score: result.score });
            }
            created.sort((a, b) => b.score - a.score)
                .forEach((m, idx) => store.run('UPDATE matches SET rank=? WHERE id=?', idx + 1, m.id));
        });

        const matches = store.all('SELECT * FROM matches WHERE rfq_id=? ORDER BY rank', rfq.id)
            .map((m) => ({
                ...m,
                reasons: parseJson(m.reasons_json, []),
                supplier_name: store.get('SELECT name FROM companies WHERE id=?', m.company_id)?.name,
            }));
        audit(null, 'matching_run', 'rfq', rfq.id, { candidates: matches.length });
        return { matches, rejected, candidate_count: matches.length, single_source_risk: matches.length < 3 };
    }

    function contractNumber(prefix) {
        let n;
        do {
            n = `CTR-${prefix}-${new Date().getFullYear()}-${randomInt(100000, 1000000)}`;
        } while (store.get('SELECT id FROM contracts WHERE contract_number=?', n));
        return n;
    }

    function buildBackToBack(user, deal) {
        const existingSupply = contractOfParty(deal.id, 'supply');
        const existingSale = contractOfParty(deal.id, 'sale');
        if (existingSupply && existingSale) {
            return { supply: toObj(existingSupply), sale: toObj(existingSale), idempotent: true };
        }
        const supplier = dealParty(deal.id, 'supplier');
        const buyer = dealParty(deal.id, 'buyer');
        if (!supplier || !buyer) return { status: 422, body: { error: 'معامله باید طرف تأمین‌کننده و خریدار داشته باشد.' } };
        const quote = deal.quote_id ? store.get('SELECT * FROM quotes WHERE id=?', deal.quote_id) : null;
        const rfq = deal.rfq_id ? store.get('SELECT * FROM rfqs WHERE id=?', deal.rfq_id) : null;
        const qty = quote
            ? Number(store.get('SELECT COALESCE(SUM(quantity),0) AS s FROM quote_items WHERE quote_id=?', quote.id).s || 0)
            : 0;

        const supplyPayload = {
            party_role: 'supply',
            amount: Number(deal.buy_price),
            currency: deal.currency,
            quantity: qty,
            supplier_company_id: Number(supplier.company_id),
            incoterm: quote ? quote.incoterm : null,
            payment_terms: quote ? quote.payment_terms : null,
        };
        const salePayload = {
            party_role: 'sale',
            amount: Number(deal.sell_price),
            currency: deal.currency,
            quantity: qty,
            buyer_company_id: Number(buyer.company_id),
            incoterm: quote ? quote.incoterm : (rfq ? rfq.incoterm : null),
            payment_terms: rfq ? rfq.payment_terms : null,
        };

        const ids = store.tx(() => {
            const mk = (partyRole, prefix, title, payload) => {
                const cid = store.run(
                    'INSERT INTO contracts(deal_id,party_role,contract_number,title,status,current_version,created_at) VALUES(?,?,?,?,?,?,?)',
                    deal.id, partyRole, contractNumber(prefix), title, 'draft', 1, nowIso(),
                ).id;
                store.run('INSERT INTO contract_versions(contract_id,version,payload_json,hash,created_by,created_at) VALUES(?,?,?,?,?,?)',
                    cid, 1, JSON.stringify(payload), payloadHash(payload), user.id, nowIso());
                return cid;
            };
            return {
                supplyId: existingSupply ? existingSupply.id : mk('supply', 'SUP', `قرارداد تأمین — ${deal.title}`, supplyPayload),
                saleId: existingSale ? existingSale.id : mk('sale', 'SALE', `قرارداد فروش — ${deal.title}`, salePayload),
            };
        });
        audit(user.id, 'contracts_build', 'deal', deal.id, {});
        return {
            supply: toObj(store.get('SELECT * FROM contracts WHERE id=?', ids.supplyId)),
            sale: toObj(store.get('SELECT * FROM contracts WHERE id=?', ids.saleId)),
            warnings: detectContractMismatch(supplyPayload, salePayload),
        };
    }

    function openEscrow(user, deal, body) {
        const existing = store.get('SELECT * FROM escrows WHERE deal_id=?', deal.id);
        if (existing) return { escrow: toObj(existing), idempotent: true };
        const amount = Math.trunc(Number(body.amount_minor || Math.round(Number(deal.sell_price || 0) * 100)));
        const currency = body.currency || deal.currency || 'IRT';
        const escrowId = store.tx(() => {
            const id = store.run(
                'INSERT INTO escrows(deal_id,currency,amount,held_amount,released_amount,status,created_at) VALUES(?,?,?,?,?,?,?)',
                deal.id, currency, amount, 0, 0, 'open', nowIso(),
            ).id;
            for (const m of splitEscrow(amount)) {
                store.run('INSERT INTO escrow_milestones(escrow_id,name,amount,trigger_event,status) VALUES(?,?,?,?,?)',
                    id, m.name, m.amount, m.trigger_event, 'pending');
            }
            return id;
        });
        audit(user.id, 'escrow_open', 'escrow', escrowId, { amount, currency });
        return { escrow: toObj(store.get('SELECT * FROM escrows WHERE id=?', escrowId)) };
    }

    function threadParticipant(user, thread) {
        if (isBroker(user)) return true;
        let companyId = null;
        if (thread.deal_id) {
            const role = thread.party_role === 'supplier' ? 'supplier' : 'buyer';
            const party = dealParty(thread.deal_id, role);
            companyId = party ? party.company_id : null;
        } else if (thread.rfq_id) {
            const rfq = store.get('SELECT * FROM rfqs WHERE id=?', thread.rfq_id);
            if (rfq && thread.party_role === 'supplier') {
                return companyIdsOf(user.id).some((cid) =>
                    store.get('SELECT id FROM invitations WHERE rfq_id=? AND company_id=?', rfq.id, cid));
            }
            if (rfq) companyId = rfq.buyer_company_id;
        }
        return companyId ? isMember(user, companyId) : false;
    }

    return { handle };
}
