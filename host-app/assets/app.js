// فرانت‌اند SPA بازارگاه — Vanilla JS (RTL فارسی)، مصرف‌کنندهٔ API در /api
const $app = document.getElementById('app');

let memToken = '';
const API_BASE = window.API_BASE || '';

const tokenStore = {
    get() { try { return localStorage.getItem('mvp_token') || memToken || ''; } catch { return memToken || ''; } },
    set(v) { memToken = v; try { localStorage.setItem('mvp_token', v); } catch { /* در دسترس نیست */ } },
    clear() { memToken = ''; try { localStorage.removeItem('mvp_token'); } catch { /* در دسترس نیست */ } },
};

const S = {
    token: tokenStore.get(),
    user: null,
    myCompanies: [],
    companies: [],
    categories: [],
    rfqs: [],
    invitations: [],
    quotes: [],
    deals: [],
    dealParties: {},
    dealContracts: {},
    contractDetails: {},
    dealEscrows: {},
    shipments: [],
    shipmentDetail: null,
    threads: [],
    threadDetail: null,
    disputes: [],
    notifications: [],
    users: [],
    dashboard: null,
    rfqDetail: null,
    rfqWarnings: null,
    matching: null,
    compare: null,
    quoteSelection: null, // {rfq_id, company_id}
    companyDocs: {},
    toast: null,
};

const ROLE_FA = {
    admin: 'مدیر سیستم', broker: 'کارگزار', buyer: 'خریدار', supplier: 'تأمین‌کننده',
    finance: 'مالی', compliance: 'انطباق', logistics: 'لجستیک', arbitrator: 'داور',
};

const STATUS_FA = {
    draft: 'پیش‌نویس', published: 'منتشرشده', collecting: 'در حال دریافت', closed: 'بسته',
    pending: 'در انتظار', viewed: 'مشاهده‌شده', quoted: 'پیشنهاد ثبت شده', declined: 'رد شده', expired: 'منقضی',
    pending_approval: 'در انتظار تأیید کارگزار', approved: 'تأییدشده', sent: 'ارسال‌شده', won: 'برنده',
    lost: 'بازنده', withdrawn: 'پس‌گرفته‌شده',
    negotiating: 'در حال مذاکره', contracting: 'در مرحلهٔ قرارداد', signed: 'امضاشده',
    in_execution: 'در حال اجرا', delivered: 'تحویل‌شده', cancelled: 'لغوشده', disputed: 'در اختلاف',
    open: 'باز', resolved: 'حل‌شده', review: 'در بررسی', arbitration: 'داوری',
    planning: 'برنامه‌ریزی', booked: 'رزروشده', loaded: 'بارگیری‌شده', departed: 'خارج‌شده',
    in_transit: 'در ترانزیت', customs: 'گمرک', funded: 'تأمین مالی شده', partially_released: 'بخشی آزاد شده',
    released: 'آزادشده', pending_signature: 'در انتظار امضا',
    verified: 'تأییدشده', rejected: 'ردشده', reviewing: 'در بررسی',
};

const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const num = (n) => (n == null || n === '' ? '—' : new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 }).format(Number(n)));
const st = (s) => `<span class="badge">${esc(STATUS_FA[s] || s || '—')}</span>`;
const isBroker = () => S.user && ['broker', 'admin'].includes(S.user.role);
const isFinanceLike = () => S.user && ['finance', 'broker', 'admin'].includes(S.user.role);
const myCompanyIds = () => S.myCompanies.map((c) => Number(c.id));
const companyName = (id) => S.companies.find((c) => Number(c.id) === Number(id))?.name
    || S.myCompanies.find((c) => Number(c.id) === Number(id))?.name || `#${id}`;
const categoryName = (id) => S.categories.find((c) => Number(c.id) === Number(id))?.name_fa || `#${id}`;
const userName = (id) => S.users.find((u) => Number(u.id) === Number(id))?.name || `#${id}`;

async function api(path, method = 'GET', body) {
    const opts = { method, headers: {} };
    if (S.token) {
        opts.headers.Authorization = `Bearer ${S.token}`;
        opts.headers['X-Auth-Token'] = S.token;
    }
    let url = API_BASE + path;
    if (method === 'GET' && S.token) {
        url += (url.includes('?') ? '&' : '?') + 'token=' + encodeURIComponent(S.token);
    }
    if (body !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        const payload = (body && typeof body === 'object' && !Array.isArray(body))
            ? { ...body, ...(S.token ? { token: S.token } : {}) }
            : body;
        opts.body = JSON.stringify(payload);
    }
    let res;
    try {
        res = await fetch(url, opts);
    } catch {
        throw new Error('اتصال به سرور برقرار نشد؛ لطفاً صفحه را تازه‌سازی کنید و دوباره تلاش کنید.');
    }
    let data = {};
    try { data = await res.json(); } catch { /* ignore */ }
    if (!res.ok) throw new Error(data.error || `خطای ${res.status}`);
    return data;
}

function toast(type, msg) {
    S.toast = { type, msg };
    render();
}
function clearToast() { S.toast = null; render(); }

async function loadAll() {
    const me = await api('/api/auth/me');
    S.user = me.user;
    S.myCompanies = me.companies || [];
    S.categories = (await api('/api/categories').catch(() => ({ categories: [] }))).categories || [];
    S.companies = (await api('/api/companies').catch(() => ({ companies: [] }))).companies || [];
    S.rfqs = (await api('/api/rfqs').catch(() => ({ rfqs: [] }))).rfqs || [];
    S.invitations = (await api('/api/invitations').catch(() => ({ invitations: [] }))).invitations || [];
    S.quotes = (await api('/api/quotes').catch(() => ({ quotes: [] }))).quotes || [];
    S.deals = (await api('/api/deals').catch(() => ({ deals: [] }))).deals || [];
    S.notifications = (await api('/api/notifications').catch(() => ({ notifications: [] }))).notifications || [];
    S.threads = (await api('/api/threads').catch(() => ({ threads: [] }))).threads || [];
    S.shipments = (await api('/api/shipments').catch(() => ({ shipments: [] }))).shipments || [];
    S.disputes = (await api('/api/disputes').catch(() => ({ disputes: [] }))).disputes || [];
    if (isBroker()) {
        S.dashboard = await api('/api/dashboard/broker').catch(() => null);
        S.users = (await api('/api/users').catch(() => ({ users: [] }))).users || [];
    } else if (isFinanceLike() || ['compliance', 'arbitrator'].includes(S.user.role)) {
        S.users = (await api('/api/users').catch(() => ({ users: [] }))).users || [];
    }
    // طرفین معاملات (برای نام‌ها)
    for (const d of S.deals) {
        try {
            const det = await api(`/api/deals/${d.id}`);
            S.dealParties[d.id] = det.parties || [];
        } catch { S.dealParties[d.id] = []; }
    }
}

async function doLogin(emailRaw, passwordRaw) {
    const email = normalizeCredential(emailRaw);
    const password = normalizeCredential(passwordRaw);
    const loginBody = JSON.stringify({ email, password });
    let res;
    try {
        res = await fetch(API_BASE + '/api/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: loginBody });
    } catch {
        try {
            res = await fetch(API_BASE + '/api/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: loginBody });
        } catch {
            throw new Error('اتصال به سرور برقرار نشد. لطفاً چند لحظه صبر کنید و دوباره تلاش کنید.');
        }
    }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.error || 'ورود ناموفق بود.');
    S.token = data.token;
    tokenStore.set(S.token);
    try { document.cookie = 'mvp_token=' + encodeURIComponent(S.token) + '; path=/; max-age=86400'; } catch { /* کوکی در دسترس نیست */ }
    await loadAll();
    S.toast = { type: 'ok', msg: `خوش آمدید، ${S.user.name} (${ROLE_FA[S.user.role] || S.user.role})` };
    render();
}

function logout() {
    S.token = '';
    tokenStore.clear();
    try { document.cookie = 'mvp_token=; path=/; max-age=0'; } catch { /* کوکی در دسترس نیست */ }
    S.user = null;
    render();
}

// ---------------------------------------------------------------- آیکون‌ها و ابزار ورودی
const ICONS = {
    gauge: '<path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/>',
    building: '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01M16 6h.01M12 6h.01M8 10h.01M16 10h.01M12 10h.01M8 14h.01M16 14h.01M12 14h.01"/>',
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8M16 17H8M10 9H8"/>',
    clipboard: '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    send: '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
    check: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    award: '<circle cx="12" cy="8" r="6"/><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"/>',
    truck: '<path d="M5 18H3c-.6 0-1-.4-1-1V7c0-.6.4-1 1-1h10c.6 0 1 .4 1 1v11"/><path d="M14 9h4l4 4v4c0 .6-.4 1-1 1h-2"/><circle cx="7" cy="18" r="2"/><path d="M9 18h6"/><circle cx="17" cy="18" r="2"/>',
    message: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    shield: '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="M12 8v4M12 16h.01"/>',
    bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
};

function icon(name, color = '#0284c7', small = false) {
    return `<span class="icon-chip${small ? ' sm' : ''}" style="--ic:${color}"><svg viewBox="0 0 24 24" fill="none" stroke="${color}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ''}</svg></span>`;
}

/** تبدیل ارقام فارسی/عربی به لاتین و حذف فاصلهٔ ابتدا/انتها — برای ورود روی صفحه‌کلید فارسی. */
function normalizeCredential(v) {
    return String(v ?? '')
        .replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
        .replace(/[٠-٩]/g, (d) => String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)))
        .replace(/[＠﹫]/g, '@')
        .trim();
}

// ---------------------------------------------------------------- نماها

function loginView() {
    const demos = [
        ['کارگزار', 'broker@demo.ir', 'تطبیق، دعوت، تأیید پیشنهاد، قرارداد'],
        ['خریدار', 'buyer@demo.ir', 'ثبت استعلام و مشاهدهٔ پیشنهاد بی‌نام'],
        ['خریدار خارجی (دبی)', 'buyer2@demo.ir', 'خریدار امارات'],
        ['تأمین‌کننده فولاد', 'supplier@demo.ir', 'ارسال پیشنهاد'],
        ['تأمین‌کننده پلیمر', 'supplier2@demo.ir', 'ارسال پیشنهاد پتروشیمی'],
        ['تأمین‌کننده نورد', 'supplier3@demo.ir', 'تأمین‌کنندهٔ دوم فولاد'],
        ['مالی', 'finance@demo.ir', 'امانی و آزادسازی با تأیید دوم'],
        ['انطباق', 'compliance@demo.ir', 'تأیید شرکت‌ها (KYB)'],
        ['لجستیک', 'logistics@demo.ir', 'محموله و رویدادهای حمل'],
        ['داور', 'arbitrator@demo.ir', 'حل اختلاف'],
    ];
    return `
    <div class="login-wrap"><div class="login-card">
        <h1>${icon('award', '#0369a1')} بازارگاه B2B صادراتی</h1>
        <p>میز معاملهٔ دیجیتالِ کارگزار صادرات — استعلام بی‌نام، تطبیق با دلیل، قرارداد پشت‌به‌پشت و امانی مرحله‌ای.</p>
        <form id="login-form">
            <label class="field">ایمیل
                <input id="login-email" type="email" required autocomplete="username" inputmode="email" placeholder="broker@demo.ir" dir="ltr">
            </label>
            <label class="field">رمز عبور
                <input id="login-password" type="password" required autocomplete="current-password" placeholder="demo1234" dir="ltr">
            </label>
            <button class="btn" type="submit" style="width:100%;justify-content:center">ورود</button>
        </form>
        <p style="margin-top:18px;font-size:13px;color:var(--muted)">ورود سریع آزمایشی (رمز همه: <span class="mono">demo1234</span>)</p>
        <div class="demo-grid">
            ${demos.map(([label, email, desc]) => `
                <button class="demo-btn" data-action="demo-login" data-email="${email}">
                    ${esc(label)}<small>${esc(email)}</small><small>${esc(desc)}</small>
                </button>`).join('')}
        </div>
        ${S.toast ? `<div class="notice bad">${esc(S.toast.msg)}</div>` : ''}
    </div></div>`;
}

function toastHtml() {
    if (!S.toast) return '';
    return `<div class="toast"><div class="toast-box ${S.toast.type === 'err' ? 'err' : 'ok'}">
        <span>${esc(S.toast.msg)}</span>
        <button class="btn secondary small" data-action="toast-close">بستن</button>
    </div></div>`;
}

function headerHtml() {
    const unread = S.notifications.filter((n) => !n.read_at).length;
    const navLink = (href, ic, color, label) =>
        `<a class="topnav-link" href="${href}">${icon(ic, color, true)}<span>${label}</span></a>`;
    const quotesHref = isBroker() ? '#panel-quotes' : '#panel-supplier';
    const nav = [
        isBroker() ? navLink('#panel-dashboard', 'gauge', '#7c3aed', 'میز کار') : '',
        navLink('#panel-companies', 'building', '#0284c7', 'شرکت‌ها'),
        navLink('#panel-rfqs', 'file', '#059669', 'استعلام‌ها'),
        isBroker() ? navLink('#panel-matching', 'users', '#e11d48', 'تطبیق') : '',
        (isBroker() || S.user.role === 'supplier') ? navLink(quotesHref, 'send', '#ea580c', 'پیشنهادها') : '',
        navLink('#panel-deals', 'award', '#4f46e5', 'معاملات و قراردادها'),
        navLink('#panel-shipments', 'truck', '#0891b2', 'حمل‌ونقل'),
        navLink('#panel-threads', 'message', '#db2777', 'اتاق معامله'),
        navLink('#panel-notifications', 'bell', '#d97706', 'اعلان‌ها'),
    ].join('');
    return `<header class="topbar"><div class="topbar-inner">
        <div class="brand">${icon('award', '#0369a1')}<span>بازارگاه B2B صادراتی<small>میز معاملهٔ کارگزار — نسخهٔ اجرایی</small></span></div>
        <div class="spacer"></div>
        <span class="user-chip"><b>${esc(S.user.name)}</b> · ${esc(ROLE_FA[S.user.role] || S.user.role)}${unread ? ` · <span class="badge warn">${num(unread)} اعلان خوانده‌نشده</span>` : ''}</span>
        <button class="btn secondary small" data-action="logout">خروج</button>
    </div><nav class="topnav">${nav}</nav></header>`;
}

function dashboardPanel() {
    if (!isBroker() || !S.dashboard) return '';
    const f = S.dashboard.funnel || {};
    const t = S.dashboard.tasks || {};
    const stat = (v, l, cls = '') => `<div class="stat ${cls}"><div class="v">${num(v)}</div><div class="l">${l}</div></div>`;
    return `<section class="panel" id="panel-dashboard"><h2>${icon('gauge', '#7c3aed')} میز کار کارگزار</h2>
        <p class="hint">قیف معاملات و کارتابل امروز.</p>
        <div class="cards">
            ${stat(f.draft, 'استعلام پیش‌نویس')}
            ${stat(f.published, 'منتشرشده')}
            ${stat(f.collecting, 'در حال دریافت پیشنهاد')}
            ${stat(f.closed, 'بسته', 'info')}
            ${stat(t.quotes_pending_approval, 'پیشنهاد در انتظار تأیید', 'warn')}
            ${stat((t.contracts_pending_signature || 0) + (t.contracts_draft || 0), 'قرارداد در انتظار امضا', 'info')}
            ${stat(t.rfqs_without_quotes, 'استعلام بدون پیشنهاد', 'bad')}
            ${stat(t.open_disputes, 'اختلاف باز', 'bad')}
        </div></section>`;
}

function companiesPanel() {
    const privileged = isBroker() || S.user.role === 'compliance';
    const list = privileged ? S.companies : S.myCompanies;
    const rows = list.map((c) => `<tr>
        <td><b>${esc(c.name)}</b>${c.legal_name && c.legal_name !== c.name ? `<br><small>${esc(c.legal_name)}</small>` : ''}</td>
        <td>${esc(c.country || '—')}</td>
        <td>${st(c.verification_status)}</td>
        <td>${num(c.trust_score)}</td>
        <td><span class="mono" dir="ltr">${esc(c.trade_license_no || '—')}</span></td>
        <td><div class="row-actions">
            <button class="btn secondary small" data-action="company-docs" data-id="${c.id}">مدارک</button>
            ${privileged && c.verification_status === 'pending' ? `<button class="btn ok small" data-action="company-verify" data-id="${c.id}">تأیید احراز</button>` : ''}
        </div>
        ${S.companyDocs[c.id] ? `<div style="margin-top:6px">${S.companyDocs[c.id].map((d) => `<span class="badge">${esc(d.type)} · ${esc(d.file_name)} · ${esc(STATUS_FA[d.status] || d.status)}</span>`).join(' ') || '<small>مدرکی ثبت نشده</small>'}</div>` : ''}
        </td></tr>`).join('');

    const myOptions = (privileged ? S.companies : S.myCompanies)
        .map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('');

    return `<section class="panel" id="panel-companies"><h2>${icon('building', '#0284c7')} شرکت‌ها و احراز هویت</h2>
        <p class="hint">ثبت شرکت‌محور است؛ سطح معامله بر اساس اعتماد و تأیید مدارک کنترل می‌شود.</p>
        <div class="table-wrap"><table><thead><tr><th>شرکت</th><th>کشور</th><th>وضعیت احراز</th><th>اعتماد</th><th>کارت بازرگانی</th><th>اقدام</th></tr></thead>
        <tbody>${rows || `<tr><td colspan="6" class="empty">شرکتی ثبت نشده است.</td></tr>`}</tbody></table></div>

        <h3 style="margin:20px 0 8px;font-size:15px">ثبت شرکت جدید</h3>
        <form id="company-form"><div class="form-grid">
            <label class="field">نام شرکت<input name="name" required></label>
            <label class="field">کشور (ISO)<input name="country" value="IR" maxlength="2" style="text-transform:uppercase"></label>
            <label class="field">شناسهٔ ملی<input name="national_id" dir="ltr"></label>
            <label class="field">شمارهٔ کارت بازرگانی<input name="trade_license_no" dir="ltr"></label>
            <label class="field">کد اقتصادی<input name="tax_id" dir="ltr"></label>
        </div><button class="btn" type="submit">ثبت شرکت (در انتظار تأیید)</button></form>

        ${S.myCompanies.length || privileged ? `
        <h3 style="margin:20px 0 8px;font-size:15px">افزودن مدرک</h3>
        <form id="doc-form"><div class="form-grid">
            <label class="field">شرکت<select name="company_id">${myOptions}</select></label>
            <label class="field">نوع مدرک<select name="type">
                <option value="trade_license">کارت بازرگانی</option><option value="statute">اساسنامه</option>
                <option value="vat_certificate">گواهی ارزش افزوده</option><option value="official_gazette">روزنامهٔ رسمی</option>
                <option value="bank_letter">نامهٔ بانک</option><option value="other">سایر</option>
            </select></label>
            <label class="field">نام فایل<input name="file_name" required placeholder="trade-license.pdf" dir="ltr"></label>
            <label class="field">تاریخ انقضا<input name="expires_at" type="date"></label>
        </div><button class="btn secondary" type="submit">ثبت مدرک</button></form>` : ''}

        ${privileged ? `
        <h3 style="margin:20px 0 8px;font-size:15px">مسدودسازی شرکت (بلاک‌لیست)</h3>
        <form id="blocklist-form"><div class="form-grid">
            <label class="field">شرکت<select name="company_id">${S.companies.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('')}</select></label>
            <label class="field">شدت<select name="severity"><option value="watch">تحت نظر</option><option value="conditional">مشروط</option><option value="banned">مسدود</option></select></label>
            <label class="field">دلیل<input name="reason" required></label>
        </div><button class="btn danger" type="submit">ثبت در بلاک‌لیست</button></form>` : ''}
    </section>`;
}

function rfqsPanel() {
    const canCreate = ['buyer', 'admin', 'broker'].includes(S.user.role);
    const rows = S.rfqs.map((r) => `<tr>
        <td><b>${esc(r.title)}</b><br><small>${esc(categoryName(r.category_id))} · ${esc(r.destination_country || '')} ${esc(r.destination_port || '')}</small></td>
        <td>${esc(r.currency || '—')} / ${esc(r.incoterm || '—')}</td>
        <td>${r.items ? num(r.items.reduce((a, i) => a + Number(i.quantity || 0), 0)) : '—'} ${esc(r.items?.[0]?.unit || '')}</td>
        <td>${st(r.status)}</td>
        <td><div class="row-actions">
            <button class="btn secondary small" data-action="rfq-view" data-id="${r.id}">مشاهده</button>
            ${isBroker() && r.status === 'draft' ? `<button class="btn ok small" data-action="rfq-publish" data-id="${r.id}">انتشار</button>` : ''}
            ${isBroker() ? `<button class="btn small" data-action="rfq-matching" data-id="${r.id}">اجرای تطبیق</button>` : ''}
            ${(isBroker() || S.user.role === 'buyer') ? `<button class="btn secondary small" data-action="rfq-compare" data-id="${r.id}">مقایسهٔ بهای تمام‌شده</button>` : ''}
        </div></td></tr>`).join('');

    const itemRows = [0, 1, 2].map((i) => `<div class="form-grid" style="margin-bottom:8px">
        <label class="field">عنوان قلم ${i + 1}<input name="item_title_${i}" ${i === 0 ? 'required' : ''} placeholder="ورق گالوانیزه DX51"></label>
        <label class="field">مقدار<input name="item_qty_${i}" type="number" min="0" step="any" ${i === 0 ? 'required' : ''} placeholder="100"></label>
        <label class="field">واحد<input name="item_unit_${i}" value="ton"></label>
    </div>`).join('');

    return `<section class="panel" id="panel-rfqs"><h2>${icon('file', '#059669')} استعلام‌ها</h2>
        <p class="hint">مشخصات دقیق‌تر یعنی قیمت دقیق‌تر؛ نام خریدار به تأمین‌کننده بی‌نام می‌رسد.</p>
        <div class="table-wrap"><table><thead><tr><th>استعلام</th><th>ارز / اینکوترم</th><th>مقدار کل</th><th>وضعیت</th><th>اقدام</th></tr></thead>
        <tbody>${rows || `<tr><td colspan="5" class="empty">استعلامی وجود ندارد.</td></tr>`}</tbody></table></div>

        ${canCreate ? `
        <h3 style="margin:20px 0 8px;font-size:15px">ثبت استعلام جدید</h3>
        <form id="rfq-form">
            <div class="form-grid">
                <label class="field">عنوان<input name="title" required placeholder="ورق گالوانیزه 100 تن برای بصره"></label>
                <label class="field">شرکت خریدار<select name="buyer_company_id">
                    ${(isBroker() ? S.companies : S.myCompanies).map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('')}
                </select></label>
                <label class="field">دسته<select name="category_id">
                    ${S.categories.map((c) => `<option value="${c.id}">${esc(c.name_fa)} (${esc(c.hs_code || '')})</option>`).join('')}
                </select></label>
                <label class="field">کد HS (۶ رقمی)<input name="hs_code_id" dir="ltr" placeholder="720810"></label>
                <label class="field">کشور مقصد<input name="destination_country" maxlength="2" placeholder="IQ" style="text-transform:uppercase"></label>
                <label class="field">بندر/مقصد<input name="destination_port" placeholder="بصره"></label>
                <label class="field">ارز<select name="currency"><option>USD</option><option>EUR</option><option>AED</option><option>IRT</option></select></label>
                <label class="field">اینکوترم<select name="incoterm"><option>FOB</option><option>CIF</option><option>CFR</option><option>DAP</option><option>EXW</option></select></label>
                <label class="field">شرایط پرداخت<input name="payment_terms" placeholder="۳۰٪ پیش‌پرداخت، مانده با بارنامه"></label>
                <label class="field">مهلت دریافت پیشنهاد<input name="quote_deadline" type="datetime-local"></label>
            </div>
            ${itemRows}
            <button class="btn" type="submit">ذخیرهٔ پیش‌نویس استعلام</button>
        </form>` : ''}
    </section>`;
}

function rfqDetailPanel() {
    if (!S.rfqDetail) return '';
    const r = S.rfqDetail.rfq;
    const items = S.rfqDetail.items || [];
    const listing = S.rfqDetail.buyerListing;
    let listingHtml = '';
    if (listing) {
        if (!listing.revealed) {
            listingHtml = `<div class="notice warn">${esc(listing.message)}</div>`;
        } else {
            listingHtml = `<div class="table-wrap"><table><thead><tr>
                <th>کد پیشنهاد</th><th>تأمین‌کننده</th><th>قیمت واحد</th><th>اینکوترم</th><th>زمان تحویل</th><th>اعتبار تا</th><th>شرایط پرداخت</th>
                </tr></thead><tbody>
                ${listing.quotes.map((q) => `<tr>
                    <td class="mono">${esc(q.quote_number)}</td>
                    <td class="mono">${esc(q.supplier_code)}</td>
                    <td>${num(q.unit_price)} ${esc(q.currency)}</td>
                    <td>${esc(q.incoterm || '—')}</td>
                    <td>${q.lead_time_days != null ? `${num(q.lead_time_days)} روز` : '—'}</td>
                    <td>${esc(q.valid_until || '—')}</td>
                    <td>${esc(q.payment_terms || '—')}</td>
                </tr>`).join('')}
                </tbody></table></div>
                <p class="hint" style="margin-top:8px">نام و مشخصات تأمین‌کننده طبق سیاست بینامی پنهان است؛ مقایسه بر مبنای بهای تمام‌شده در مقصد انجام می‌شود.</p>`;
        }
    }
    const warnings = S.rfqWarnings && S.rfqWarnings.length
        ? `<div class="notice warn"><b>هشدارهای کیفیت استعلام:</b><ul style="margin:6px 0 0;padding-inline-start:18px">${S.rfqWarnings.map((w) => `<li>${esc(w)}</li>`).join('')}</ul></div>`
        : '';

    return `<section class="panel" id="panel-rfq-detail"><h2>${icon('clipboard', '#d97706')} ${esc(r.title)}</h2>
        <p class="hint">${esc(categoryName(r.category_id))} · مقصد: ${esc(r.destination_country || '—')} ${esc(r.destination_port || '')} · ${esc(r.currency)} / ${esc(r.incoterm || '—')} · ${st(r.status)}</p>
        ${warnings}
        <div class="table-wrap"><table><thead><tr><th>قلم</th><th>مقدار</th><th>مشخصات</th></tr></thead>
        <tbody>${items.map((i) => `<tr><td>${esc(i.title)}</td><td>${num(i.quantity)} ${esc(i.unit)}</td>
            <td>${esc(Object.entries(i.spec || {}).map(([k, v]) => `${k}: ${v}`).join('، ') || '—')}</td></tr>`).join('')}</tbody></table></div>
        ${listingHtml}
        ${S.compare && Number(S.compare.rfq_id) === Number(r.id) ? compareHtml() : ''}
    </section>`;
}

function compareHtml() {
    const c = S.compare;
    if (!c.revealed) return `<div class="notice warn" style="margin-top:14px">${esc(c.message || 'پیشنهادها هنوز قابل مقایسه نیستند.')}</div>`;
    const lineFa = { goods: 'قیمت کالا', freight: 'کرایه تا مقصد', insurance: 'بیمه', duty: 'حقوق ورودی مقصد', clearance: 'ترخیص', warehousing: 'انبار', inspection: 'بازرسی', financing: 'تأمین مالی/انتقال', risk: 'ضریب ریسک' };
    return `<h3 style="margin:18px 0 8px;font-size:15px">مقایسهٔ بهای تمام‌شده در مقصد</h3>
    <div class="table-wrap"><table><thead><tr><th>رتبه</th><th>پیشنهاد</th><th>تأمین‌کننده</th><th>قیمت خام</th><th>بهای تمام‌شدهٔ واحد</th><th>ریز هزینه‌ها</th></tr></thead>
    <tbody>${c.rows.map((row, i) => `<tr>
        <td>${num(i + 1)}${i === 0 ? ' <span class="badge ok">بهترین ارزش</span>' : ''}${row.anomaly_low ? ' <span class="badge bad">قیمت غیرعادی پایین</span>' : ''}</td>
        <td class="mono">${esc(row.quote_number)}</td>
        <td class="mono">${esc(row.supplier_code || '—')}</td>
        <td>${num(row.unit_price)} ${esc(row.currency)}</td>
        <td><b>${num(row.landed.unit_landed)}</b> ${esc(row.landed.currency)}<br><small>جمع کل: ${num(row.landed.total_landed)}</small></td>
        <td><details class="reasons"><summary>جزئیات</summary><ul>
            ${Object.entries(row.landed.lines).map(([k, v]) => `<li>${esc(lineFa[k] || k)}: ${num(v)}</li>`).join('')}
        </ul></details></td>
    </tr>`).join('')}</tbody></table></div>`;
}

// ---------------------------------------------------------------- پنل‌ها (۲)

function matchingPanel() {
    const m = S.matching;
    if (!m) return '';
    const rfq = S.rfqs.find((r) => Number(r.id) === Number(m.rfq_id));
    const rows = (m.matches || []).map((mt) => `<tr>
        <td>${num(mt.rank)}</td>
        <td><b>${esc(mt.supplier_name || companyName(mt.company_id))}</b></td>
        <td>${num(mt.score)}</td>
        <td>${st(mt.status)}</td>
        <td><details class="reasons"><summary>دلیل امتیاز</summary><ul>
            ${(mt.reasons || []).map((r) => `<li>${esc(r.note)} <span class="badge">${num(r.points)} / ${num(r.weight)}</span></li>`).join('')}
        </ul></details></td>
        <td><div class="row-actions">
            ${mt.status === 'candidate' ? `<button class="btn ok small" data-action="match-invite" data-id="${mt.id}" data-rfq="${m.rfq_id}">دعوت</button>
            <button class="btn secondary small" data-action="match-ignore" data-id="${mt.id}" data-rfq="${m.rfq_id}">نادیده گرفتن</button>` : ''}
        </div></td></tr>`).join('');
    const rejected = (m.rejected || []).length
        ? `<details class="reasons" style="margin-top:10px"><summary>کاندیدهای حذف‌شده (${num(m.rejected.length)}) — فیلتر سخت</summary><ul>
            ${m.rejected.map((r) => `<li>${esc(r.company_name)}: ${esc((r.reasons || []).join('؛ '))}</li>`).join('')}
           </ul></details>` : '';
    return `<section class="panel" id="panel-matching"><h2>${icon('users', '#e11d48')} نتیجهٔ تطبیق${rfq ? ` — ${esc(rfq.title)}` : ''}</h2>
        <p class="hint">کاندید واجد شرط: ${num(m.candidate_count)} — امتیازها توضیح‌پذیرند و دلیل به‌ازای هر عامل ثبت می‌شود.</p>
        ${m.single_source_risk ? `<div class="notice bad">هشدار تک‌منبعی: کمتر از ۳ تأمین‌کنندهٔ واجد شرط وجود دارد؛ جذب تأمین‌کننده لازم است.</div>` : ''}
        <div class="table-wrap"><table><thead><tr><th>رتبه</th><th>تأمین‌کننده</th><th>امتیاز</th><th>وضعیت</th><th>دلیل</th><th>اقدام</th></tr></thead>
        <tbody>${rows || `<tr><td colspan="6" class="empty">کاندیدی یافت نشد.</td></tr>`}</tbody></table></div>
        ${rejected}
    </section>`;
}

function supplierPanel() {
    if (!S.user || S.user.role !== 'supplier') return '';
    const invRows = S.invitations.map((inv) => {
        const rfq = S.rfqs.find((r) => Number(r.id) === Number(inv.rfq_id));
        return `<tr>
            <td>${esc(rfq ? rfq.title : `#${inv.rfq_id}`)}</td>
            <td>${esc(companyName(inv.company_id))}</td>
            <td>${st(inv.status)}</td>
            <td>${esc(inv.expires_at || '—')}</td>
            <td><button class="btn small" data-action="quote-select" data-rfq="${inv.rfq_id}" data-company="${inv.company_id}">ثبت پیشنهاد</button></td>
        </tr>`;
    }).join('');

    const sel = S.quoteSelection;
    const selRfq = sel ? S.rfqs.find((r) => Number(r.id) === Number(sel.rfq_id)) : null;
    const itemInputs = selRfq ? (selRfq.items || []).map((i) => `
        <label class="field">${esc(i.title)} — مقدار ${num(i.quantity)} ${esc(i.unit)}
            <input name="qp_${i.id}" type="number" min="0" step="any" placeholder="قیمت واحد این قلم (دلار)">
        </label>`).join('') : '';

    const myQuotes = S.quotes.filter((q) => myCompanyIds().includes(Number(q.company_id)));
    const quoteRows = myQuotes.map((q) => `<tr>
        <td class="mono">${esc(q.quote_number)}</td>
        <td>${num(q.unit_price)} ${esc(q.currency)}</td>
        <td>${num(q.total_price)} ${esc(q.currency)}</td>
        <td>${st(q.status)}</td>
    </tr>`).join('');

    return `<section class="panel" id="panel-supplier"><h2>${icon('send', '#ea580c')} دعوت‌ها و پیشنهادهای من</h2>
        <p class="hint">فقط استعلام‌هایی که کارگزار دعوت کرده‌اید قابل پیشنهاد است؛ پیشنهاد پس از تأیید کارگزار به‌صورت بی‌نام به خریدار می‌رسد.</p>
        <div class="table-wrap"><table><thead><tr><th>استعلام</th><th>شرکت من</th><th>وضعیت دعوت</th><th>مهلت</th><th>اقدام</th></tr></thead>
        <tbody>${invRows || `<tr><td colspan="5" class="empty">دعوتی دریافت نشده است.</td></tr>`}</tbody></table></div>

        <h3 style="margin:20px 0 8px;font-size:15px">ثبت پیشنهاد</h3>
        <form id="quote-form"><div class="form-grid">
            <label class="field">دعوت<select id="quote-rfq-select" name="invitation" required>
                <option value="">انتخاب کنید…</option>
                ${S.invitations.map((inv) => {
                    const rfq = S.rfqs.find((r) => Number(r.id) === Number(inv.rfq_id));
                    const v = `${inv.rfq_id}|${inv.company_id}`;
                    const selected = sel && Number(sel.rfq_id) === Number(inv.rfq_id) && Number(sel.company_id) === Number(inv.company_id);
                    return `<option value="${v}" ${selected ? 'selected' : ''}>${esc(rfq ? rfq.title : `#${inv.rfq_id}`)} — ${esc(companyName(inv.company_id))}</option>`;
                }).join('')}
            </select></label>
            <label class="field">قیمت واحد کلی (اگر قلمی خالی بود)<input name="unit_price" type="number" min="0" step="any" placeholder="1240"></label>
            <label class="field">اینکوترم<select name="incoterm"><option>FOB</option><option>CIF</option><option>CFR</option><option>DAP</option><option>EXW</option></select></label>
            <label class="field">زمان تحویل (روز)<input name="lead_time_days" type="number" min="0" placeholder="21"></label>
            <label class="field">شرایط پرداخت<input name="payment_terms" placeholder="۳۰٪ پیش‌پرداخت…"></label>
            <label class="field">اعتبار تا<input name="valid_until" type="date"></label>
        </div>
        ${itemInputs ? `<div class="form-grid">${itemInputs}</div>` : ''}
        <button class="btn" type="submit">ارسال پیشنهاد (در انتظار تأیید کارگزار)</button></form>

        ${myQuotes.length ? `<h3 style="margin:20px 0 8px;font-size:15px">پیشنهادهای من</h3>
        <div class="table-wrap"><table><thead><tr><th>شماره</th><th>قیمت واحد</th><th>مبلغ کل</th><th>وضعیت</th></tr></thead>
        <tbody>${quoteRows}</tbody></table></div>` : ''}
    </section>`;
}

function brokerQuotesPanel() {
    if (!isBroker()) return '';
    const rows = S.quotes.map((q) => {
        const rfq = S.rfqs.find((r) => Number(r.id) === Number(q.rfq_id));
        return `<tr>
            <td class="mono">${esc(q.quote_number)}</td>
            <td>${esc(companyName(q.company_id))}</td>
            <td>${esc(rfq ? rfq.title : `#${q.rfq_id}`)}</td>
            <td>${num(q.unit_price)} ${esc(q.currency)}</td>
            <td>${num(q.total_price)} ${esc(q.currency)}</td>
            <td>${st(q.status)}</td>
            <td><div class="row-actions">
                ${q.status === 'pending_approval' ? `<button class="btn ok small" data-action="quote-approve" data-id="${q.id}">تأیید و ارسال بی‌نام</button>` : ''}
                ${q.status === 'approved' ? `<button class="btn small" data-action="quote-create-deal" data-id="${q.id}" data-rfq="${q.rfq_id}">ایجاد معامله (برنده)</button>` : ''}
            </div></td></tr>`;
    }).join('');
    return `<section class="panel" id="panel-quotes"><h2>${icon('check', '#0d9488')} پیشنهادها</h2>
        <p class="hint">خریدار فقط پس از تأیید حداقل ۳ پیشنهاد، نمای بی‌نام را می‌بیند. حاشیهٔ شما فقط این‌جا قابل مشاهده است.</p>
        <div class="table-wrap"><table><thead><tr><th>شماره پیشنهاد</th><th>تأمین‌کننده</th><th>استعلام</th><th>قیمت واحد</th><th>مبلغ کل خرید</th><th>وضعیت</th><th>اقدام</th></tr></thead>
        <tbody>${rows || `<tr><td colspan="7" class="empty">پیشنهادی ثبت نشده است.</td></tr>`}</tbody></table></div>
    </section>`;
}

function contractCard(c) {
    const det = S.contractDetails[c.id];
    const versions = det?.versions || [];
    const latest = versions[versions.length - 1];
    const sigs = det?.signatures || [];
    const warnings = det?.mismatchWarnings || [];
    const canSign = c.signer_company_id && myCompanyIds().includes(Number(c.signer_company_id)) && c.status !== 'signed';
    return `<div style="border:1px solid var(--line);border-radius:12px;padding:14px;margin-top:10px;background:#fbfdff">
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <b>${esc(c.title)}</b>
            <span class="mono" dir="ltr">${esc(c.contract_number)}</span>
            ${st(c.status)}
            <span class="badge">${c.party_role === 'supply' ? 'قرارداد تأمین' : 'قرارداد فروش'}</span>
            ${c.signer_company_name ? `<span class="badge">طرف: ${esc(c.signer_company_name)}</span>` : ''}
        </div>
        ${isBroker() && warnings.length ? `<div class="notice warn" style="margin-top:10px"><b>هشدار مغایرت دو قرارداد:</b><ul style="margin:5px 0 0;padding-inline-start:18px">${warnings.map((w) => `<li>${esc(w)}</li>`).join('')}</ul></div>` : ''}
        ${latest ? `<pre class="json">${esc(JSON.stringify(latest.payload, null, 2))}</pre>
        <small style="color:var(--muted)">نسخه ${num(latest.version)} · هش: <span class="mono">${esc(String(latest.hash || '').slice(0, 16))}…</span></small>` : ''}
        ${sigs.length ? `<div style="margin-top:8px;font-size:13px;color:var(--muted)">${sigs.map((sg) => `امضا: ${esc(companyName(sg.company_id))} (${esc(sg.method)})`).join(' · ')}</div>` : ''}
        ${canSign ? `<form id="sign-form-${c.id}" class="inline-form" style="margin-top:12px">
            <input type="hidden" name="company_id" value="${c.signer_company_id}">
            <label class="field" style="flex:1 1 200px">کد تأیید پیامکی (کد نمایشی: 123456)
                <input name="otp_code" value="123456" dir="ltr" required>
            </label>
            <button class="btn ok" type="submit">امضا و ثبت هش سند</button>
        </form>` : ''}
    </div>`;
}

function escrowHtml(deal) {
    const data = S.dealEscrows[deal.id];
    if (!data) return '';
    if (!data.escrow) {
        return `<div class="notice info" style="margin-top:12px">حساب امانی این معامله هنوز باز نشده است.
            ${isFinanceLike() ? `<button class="btn small" data-action="escrow-open" data-deal="${deal.id}" style="margin-inline-start:8px">بازکردن امانی</button>` : ''}</div>`;
    }
    const e = data.escrow;
    const approvers = (S.users || []).filter((u) => ['finance', 'broker', 'admin'].includes(u.role) && Number(u.id) !== Number(S.user.id));
    const milestones = (data.milestones || []).map((m) => `<tr>
        <td>${esc(m.name)}</td>
        <td class="mono">${esc(m.trigger_event)}</td>
        <td>${num(m.amount)} ${esc(e.currency)}</td>
        <td>${st(m.status)}</td>
        <td>${m.status === 'pending' && isFinanceLike() ? `<div class="inline-form">
            <select id="second-${m.id}">${approvers.map((u) => `<option value="${u.id}">${esc(u.name)} (${esc(ROLE_FA[u.role] || u.role)})</option>`).join('')}</select>
            <button class="btn ok small" data-action="milestone-release" data-id="${m.id}" data-trigger="${esc(m.trigger_event)}">آزادسازی (تأیید دوم)</button>
        </div>` : '—'}</td>
    </tr>`).join('');
    const txs = (data.transactions || []).map((t) => `<tr>
        <td>${t.direction === 'credit' ? 'واریز' : 'آزادسازی'}</td>
        <td>${num(t.amount)}</td>
        <td class="mono" style="font-size:11px">${esc(t.idempotency_key)}</td>
        <td>${esc(t.reference || '—')}</td>
    </tr>`).join('');
    return `<div style="margin-top:14px">
        <div class="cards">
            <div class="stat"><div class="v" style="font-size:18px">${num(e.amount)}</div><div class="l">مبلغ امانی (${esc(e.currency)})</div></div>
            <div class="stat info"><div class="v" style="font-size:18px">${num(e.held_amount)}</div><div class="l">نگه‌داشته‌شده</div></div>
            <div class="stat warn"><div class="v" style="font-size:18px">${num(e.released_amount)}</div><div class="l">آزادشده</div></div>
            <div class="stat"><div class="v" style="font-size:18px">${esc(STATUS_FA[e.status] || e.status)}</div><div class="l">وضعیت امانی</div></div>
        </div>
        ${isFinanceLike() ? `<form id="escrow-fund-form" data-escrow="${e.id}" class="inline-form" style="margin-top:12px">
            <label class="field">مبلغ واریز (واحد پول پایه)<input name="amount_minor" type="number" min="1" required placeholder="مثلاً 1000000"></label>
            <label class="field">کلید یکتا<input name="idempotency_key" value="fund-${deal.id}-${Date.now()}" dir="ltr" required></label>
            <label class="field">رسید/مرجع واریز<input name="reference" placeholder="REF-…"></label>
            <button class="btn" type="submit">ثبت واریز به امانی</button>
        </form>` : ''}
        <div class="table-wrap" style="margin-top:12px"><table><thead><tr><th>مرحله</th><th>رویداد فعال‌ساز</th><th>مبلغ</th><th>وضعیت</th><th>آزادسازی</th></tr></thead>
        <tbody>${milestones}</tbody></table></div>
        ${txs ? `<h4 style="margin:14px 0 6px;font-size:14px">دفتر تراکنش امانی</h4>
        <div class="table-wrap"><table><thead><tr><th>نوع</th><th>مبلغ</th><th>کلید یکتا</th><th>مرجع</th></tr></thead><tbody>${txs}</tbody></table></div>` : ''}
    </div>`;
}

function dealsPanel() {
    if (!['broker', 'admin', 'buyer', 'supplier', 'finance'].includes(S.user.role)) return '';
    const cards = S.deals.map((d) => {
        const parties = S.dealParties[d.id] || [];
        const partyHtml = parties.map((p) => `<span class="badge">${p.role === 'buyer' ? 'خریدار' : p.role === 'supplier' ? 'تأمین‌کننده' : esc(p.role)}: ${esc(p.company?.name || companyName(p.company_id))}</span>`).join(' ');
        const prices = [
            d.buy_price != null ? `قیمت خرید: <b>${num(d.buy_price)}</b>` : null,
            d.sell_price != null ? `قیمت فروش: <b>${num(d.sell_price)}</b>` : null,
            d.margin != null ? `حاشیه: ${num(d.margin)}` : null,
        ].filter(Boolean).join(' · ');
        const contracts = S.dealContracts[d.id];
        return `<article style="border:1px solid var(--line);border-radius:12px;padding:16px;margin-top:12px;background:#fff">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                <b>${esc(d.title)}</b> ${st(d.status)}
                <span class="badge">${esc(d.currency)}</span>
            </div>
            <div style="margin-top:6px;font-size:13px;color:var(--muted)">${partyHtml}</div>
            ${prices ? `<div style="margin-top:4px;font-size:13.5px">${prices}</div>` : ''}
            <div class="row-actions" style="margin-top:10px">
                <button class="btn secondary small" data-action="deal-contracts" data-deal="${d.id}">قراردادها</button>
                ${isBroker() ? `<button class="btn small" data-action="deal-build" data-deal="${d.id}">ساخت قرارداد پشت‌به‌پشت</button>` : ''}
                <button class="btn secondary small" data-action="deal-escrow" data-deal="${d.id}">امانی</button>
                ${['buyer', 'supplier'].includes(S.user.role) ? `<button class="btn danger small" data-action="dispute-open" data-deal="${d.id}">ثبت اختلاف</button>` : ''}
            </div>
            ${contracts ? contracts.map((c) => contractCard(c)).join('') : ''}
            ${S.dealEscrows[d.id] ? escrowHtml(d) : ''}
        </article>`;
    }).join('');
    return `<section class="panel" id="panel-deals"><h2>${icon('award', '#4f46e5')} معاملات و قراردادها</h2>
        <p class="hint">دو قرارداد جدا (تأمین و فروش)؛ هیچ طرفی مبلغ یا طرف مقابل را نمی‌بیند. نسخهٔ امضاشده هرگز بازنویسی نمی‌شود.</p>
        ${cards || `<div class="empty">معامله‌ای وجود ندارد. کارگزار از پیشنهاد تأییدشده معامله می‌سازد.</div>`}
    </section>`;
}

function shipmentsPanel() {
    const canManage = ['logistics', 'broker', 'admin'].includes(S.user.role);
    const rows = S.shipments.map((sh) => `<tr>
        <td>#${sh.id}</td>
        <td>${esc(sh.mode)} · ${esc(sh.origin || '—')} ← ${esc(sh.destination || '—')}</td>
        <td>${st(sh.status)}</td>
        <td>معامله #${sh.deal_id}</td>
        <td><button class="btn secondary small" data-action="shipment-view" data-id="${sh.id}">مشاهده</button></td>
    </tr>`).join('');

    let detail = '';
    if (S.shipmentDetail) {
        const sd = S.shipmentDetail;
        detail = `<div style="margin-top:14px">
            <b>محموله #${sd.shipment.id}</b> — ${esc(STATUS_FA[sd.shipment.status] || sd.shipment.status)}
            <div class="table-wrap" style="margin-top:8px"><table><thead><tr><th>رویداد</th><th>مکان</th><th>زمان</th><th>یادداشت</th></tr></thead>
            <tbody>${(sd.events || []).map((ev) => `<tr><td>${esc(ev.event)}</td><td>${esc(ev.location || '—')}</td><td>${esc(ev.occurred_at || '—')}</td><td>${esc(ev.note || '—')}</td></tr>`).join('') || '<tr><td colspan="4" class="empty">رویدادی ثبت نشده</td></tr>'}</tbody></table></div>
            ${(sd.documents || []).length ? `<div style="margin-top:8px">${sd.documents.map((doc) => `<span class="badge">${esc(doc.type)} · ${esc(doc.number || '—')} · ${esc(STATUS_FA[doc.status] || doc.status)}</span>`).join(' ')}</div>` : ''}
            ${canManage || S.user.role === 'supplier' ? `<form id="shipment-event-form" data-shipment="${sd.shipment.id}" class="inline-form" style="margin-top:12px">
                <label class="field">رویداد<select name="event"><option value="loaded">بارگیری (loaded)</option><option value="departed">خروج (departed)</option><option value="customs">گمرک (customs)</option><option value="delivered">تحویل (delivered)</option><option value="update">به‌روزرسانی</option></select></label>
                <label class="field">مکان<input name="location"></label>
                <label class="field">یادداشت<input name="note"></label>
                <button class="btn small" type="submit">ثبت رویداد</button>
            </form>
            <form id="shipment-doc-form" data-shipment="${sd.shipment.id}" class="inline-form" style="margin-top:8px">
                <label class="field">نوع سند<select name="type"><option value="bl">بارنامه (B/L)</option><option value="packing_list">پکینگ‌لیست</option><option value="commercial_invoice">فاکتور تجاری</option><option value="coo">گواهی مبدأ</option><option value="customs">گمرکی</option><option value="insurance">بیمه</option></select></label>
                <label class="field">شماره سند<input name="number" dir="ltr"></label>
                <button class="btn secondary small" type="submit">ثبت سند</button>
            </form>` : ''}
        </div>`;
    }

    return `<section class="panel" id="panel-shipments"><h2>${icon('truck', '#0891b2')} حمل‌ونقل و اسناد</h2>
        <p class="hint">رویدادهای محموله با تاریخ مؤثر ثبت می‌شود؛ اسناد (بارنامه، پکینگ‌لیست، گواهی مبدأ…) به معامله وصل‌اند.</p>
        <div class="table-wrap"><table><thead><tr><th>شناسه</th><th>مسیر</th><th>وضعیت</th><th>معامله</th><th>اقدام</th></tr></thead>
        <tbody>${rows || `<tr><td colspan="5" class="empty">محموله‌ای ثبت نشده است.</td></tr>`}</tbody></table></div>
        ${canManage ? `<h3 style="margin:18px 0 8px;font-size:15px">ایجاد محموله</h3>
        <form id="shipment-form"><div class="form-grid">
            <label class="field">معامله<select name="deal_id">${S.deals.map((d) => `<option value="${d.id}">#${d.id} — ${esc(d.title)}</option>`).join('')}</select></label>
            <label class="field">شیوه<select name="mode"><option value="sea">دریایی</option><option value="air">هوایی</option><option value="road">زمینی</option><option value="rail">ریلی</option></select></label>
            <label class="field">مبدأ<input name="origin" placeholder="بندرعباس"></label>
            <label class="field">مقصد<input name="destination" placeholder="بصره"></label>
            <label class="field">اینکوترم<input name="incoterm" placeholder="CIF"></label>
            <label class="field">حرکت (ETD)<input name="etd" type="datetime-local"></label>
            <label class="field">رسیدن (ETA)<input name="eta" type="datetime-local"></label>
        </div><button class="btn" type="submit" ${S.deals.length ? '' : 'disabled'}>ایجاد محموله</button></form>` : ''}
        ${detail}
    </section>`;
}

function threadsPanel() {
    const list = S.threads.map((t) => `<button class="btn ${S.threadDetail && Number(S.threadDetail.thread.id) === Number(t.id) ? '' : 'secondary'} small" data-action="thread-view" data-id="${t.id}">
        #${t.id} · ${esc(t.title || 'اتاق معامله')} (${t.party_role === 'supplier' ? 'تأمین‌کننده' : 'خریدار'})</button>`).join(' ');

    let detail = '';
    if (S.threadDetail) {
        const td = S.threadDetail;
        detail = `<div style="margin-top:14px">
            <b>${esc(td.thread.title || 'اتاق معامله')}</b>
            <div class="messages" style="margin-top:8px">
                ${(td.messages || []).map((m) => `<div class="msg"><div class="meta">${esc(userName(m.author_id))} · ${esc(m.created_at || '')}</div>${esc(m.body)}</div>`).join('') || '<div class="empty">پیامی نیست.</div>'}
            </div>
            <form id="thread-msg-form" data-thread="${td.thread.id}" class="inline-form" style="margin-top:10px">
                <label class="field" style="flex:1 1 320px">پیام جدید (اطلاعات تماس مسدود می‌شود)<input name="body" required placeholder="زمان تحویل را تأیید کنید…"></label>
                <button class="btn small" type="submit">ارسال</button>
            </form>
        </div>`;
    }

    return `<section class="panel" id="panel-threads"><h2>${icon('message', '#db2777')} اتاق معامله</h2>
        <p class="hint">خریدار و تأمین‌کننده هرگز در یک اتاق نیستند؛ همهٔ پیام‌ها از فیلتر تماس عبور می‌کنند.</p>
        ${isBroker() ? `<form id="thread-create-form" class="inline-form" style="margin-bottom:12px">
            <label class="field">معامله<select name="deal_id">${S.deals.map((d) => `<option value="${d.id}">#${d.id} — ${esc(d.title)}</option>`).join('')}</select></label>
            <label class="field">طرف گفتگو<select name="party_role"><option value="buyer">خریدار</option><option value="supplier">تأمین‌کننده</option></select></label>
            <button class="btn small" type="submit" ${S.deals.length ? '' : 'disabled'}>ساخت اتاق</button>
        </form>` : ''}
        <div class="row-actions">${list || '<span class="empty" style="padding:4px">اتاقی ساخته نشده است.</span>'}</div>
        ${detail}
    </section>`;
}

function disputesPanel() {
    if (!['broker', 'admin', 'arbitrator', 'buyer', 'supplier'].includes(S.user.role)) return '';
    const rows = S.disputes.map((d) => `<tr>
        <td>#${d.id}</td><td>معامله #${d.deal_id}</td><td>${esc(d.reason)}</td>
        <td>${d.amount != null ? num(d.amount) : '—'}</td><td>${st(d.status)}</td>
        <td>${(isBroker() || S.user.role === 'arbitrator') && d.status === 'open'
            ? `<button class="btn ok small" data-action="dispute-resolve" data-id="${d.id}">حل اختلاف</button>` : ''}</td>
    </tr>`).join('');
    return `<section class="panel" id="panel-disputes"><h2>${icon('shield', '#dc2626')} اختلاف‌ها و داوری</h2>
        <p class="hint">با ثبت اختلاف، آزادسازی وجه امانی تا حل آن متوقف می‌شود.</p>
        <div class="table-wrap"><table><thead><tr><th>شناسه</th><th>معامله</th><th>دلیل</th><th>مبلغ</th><th>وضعیت</th><th>اقدام</th></tr></thead>
        <tbody>${rows || `<tr><td colspan="6" class="empty">اختلافی ثبت نشده است.</td></tr>`}</tbody></table></div>
    </section>`;
}

function notificationsPanel() {
    const rows = S.notifications.map((n) => `<tr style="${n.read_at ? '' : 'font-weight:600'}">
        <td><span class="badge ${n.read_at ? 'ok' : 'warn'}">${n.read_at ? 'خوانده‌شده' : 'جدید'}</span></td>
        <td><b>${esc(n.title)}</b><br><small>${esc(n.body || '')}</small></td>
        <td>${esc(n.created_at || '')}</td>
        <td>${n.read_at ? '' : `<button class="btn secondary small" data-action="notif-read" data-id="${n.id}">خواندن</button>`}</td>
    </tr>`).join('');
    return `<section class="panel" id="panel-notifications"><h2>${icon('bell', '#d97706')} اعلان‌ها</h2>
        <div class="table-wrap"><table><thead><tr><th>وضعیت</th><th>عنوان</th><th>زمان</th><th></th></tr></thead>
        <tbody>${rows || `<tr><td colspan="4" class="empty">اعلانی نیست.</td></tr>`}</tbody></table></div>
    </section>`;
}

function layout() {
    const panels = [
        dashboardPanel(), companiesPanel(), rfqsPanel(), rfqDetailPanel(), matchingPanel(),
        supplierPanel(), brokerQuotesPanel(), dealsPanel(), shipmentsPanel(),
        threadsPanel(), disputesPanel(), notificationsPanel(),
    ].join('');
    return `${headerHtml()}${toastHtml()}<main class="main">${panels}</main>`;
}

function render() {
    try {
        $app.innerHTML = S.user ? layout() : loginView();
    } catch (err) {
        console.error(err);
        $app.innerHTML = `<div class="login-wrap"><div class="login-card"><div class="notice bad">در نمایش صفحه خطایی رخ داد. لطفاً صفحه را تازه‌سازی کنید.</div><button class="btn" onclick="location.reload()">تازه‌سازی صفحه</button></div></div>`;
    }
}

// ---------------------------------------------------------------- اقدامات و فرم‌ها

async function safe(fn) {
    try { await fn(); } catch (e) {
        S.toast = { type: 'err', msg: e.message };
        render();
    }
}

async function refreshRfqDetail(id) {
    S.rfqDetail = await api(`/api/rfqs/${id}`);
}

async function reloadPreserving() {
    await loadAll();
    if (S.rfqDetail) { try { await refreshRfqDetail(S.rfqDetail.rfq.id); } catch { /* ignore */ } }
    render();
}

async function loadDealContracts(dealId) {
    const res = await api(`/api/deals/${dealId}/contracts`);
    S.dealContracts[dealId] = res.contracts;
    for (const c of res.contracts) {
        try { S.contractDetails[c.id] = await api(`/api/contracts/${c.id}`); } catch { /* ignore */ }
    }
}

async function loadDealEscrow(dealId) {
    S.dealEscrows[dealId] = await api(`/api/deals/${dealId}/escrow`);
}

function findDealByEscrow(escrowId) {
    for (const [dealId, data] of Object.entries(S.dealEscrows)) {
        if (data.escrow && Number(data.escrow.id) === Number(escrowId)) return Number(dealId);
    }
    return null;
}

const actions = {
    'toast-close': () => clearToast(),
    'logout': () => logout(),
    'demo-login': (el) => safe(() => doLogin(el.dataset.email, 'demo1234')),

    'company-docs': (el) => safe(async () => {
        const res = await api(`/api/companies/${el.dataset.id}/documents`);
        S.companyDocs[el.dataset.id] = res.documents;
        render();
    }),
    'company-verify': (el) => safe(async () => {
        await api(`/api/companies/${el.dataset.id}/verify`, 'POST', { decision: 'verify' });
        S.toast = { type: 'ok', msg: 'شرکت تأیید شد.' };
        await reloadPreserving();
    }),

    'rfq-view': (el) => safe(async () => {
        await refreshRfqDetail(el.dataset.id);
        S.rfqWarnings = null;
        if (!S.compare || Number(S.compare.rfq_id) !== Number(el.dataset.id)) S.compare = null;
        render();
    }),
    'rfq-publish': (el) => safe(async () => {
        const res = await api(`/api/rfqs/${el.dataset.id}/publish`, 'POST', {});
        S.rfqWarnings = res.warnings || [];
        S.toast = { type: 'ok', msg: 'استعلام منتشر شد و آمادهٔ تطبیق است.' };
        await reloadPreserving();
    }),
    'rfq-matching': (el) => safe(async () => {
        const res = await api(`/api/rfqs/${el.dataset.id}/matching/run`, 'POST', {});
        S.matching = { ...res, rfq_id: Number(el.dataset.id) };
        S.toast = { type: 'ok', msg: `تطبیق انجام شد: ${res.candidate_count} کاندید واجد شرط.` };
        render();
    }),
    'rfq-compare': (el) => safe(async () => {
        const res = await api(`/api/rfqs/${el.dataset.id}/compare`, 'POST', {});
        S.compare = { ...res, rfq_id: Number(el.dataset.id) };
        if (!S.rfqDetail || Number(S.rfqDetail.rfq.id) !== Number(el.dataset.id)) await refreshRfqDetail(el.dataset.id);
        render();
    }),
    'match-invite': (el) => safe(async () => {
        await api(`/api/matches/${el.dataset.id}/invite`, 'POST', {});
        const det = await api(`/api/rfqs/${el.dataset.rfq}`);
        if (S.matching) S.matching.matches = det.matches || [];
        S.toast = { type: 'ok', msg: 'دعوت تأمین‌کننده ارسال شد.' };
        render();
    }),
    'match-ignore': (el) => safe(async () => {
        const reason = prompt('دلیل نادیده‌گرفتن این تأمین‌کننده (برای یادگیری مدل ثبت می‌شود):');
        if (!reason) return;
        await api(`/api/matches/${el.dataset.id}/ignore`, 'POST', { reason });
        const det = await api(`/api/rfqs/${el.dataset.rfq}`);
        if (S.matching) S.matching.matches = det.matches || [];
        S.toast = { type: 'ok', msg: 'کاندید نادیده گرفته شد و دلیل ثبت شد.' };
        render();
    }),

    'quote-select': (el) => safe(async () => {
        S.quoteSelection = { rfq_id: Number(el.dataset.rfq), company_id: Number(el.dataset.company) };
        render();
    }),
    'quote-approve': (el) => safe(async () => {
        await api(`/api/quotes/${el.dataset.id}/approve`, 'POST', {});
        S.toast = { type: 'ok', msg: 'پیشنهاد تأیید شد و در نمای بی‌نام خریدار قرار گرفت.' };
        await reloadPreserving();
    }),
    'quote-create-deal': (el) => safe(async () => {
        const sell = prompt('قیمت فروش به خریدار — خالی یعنی خرید + ۷٪ حاشیهٔ پیش‌فرض:', '');
        const body = { rfq_id: Number(el.dataset.rfq), quote_id: Number(el.dataset.id) };
        if (sell) body.sell_price = Number(sell);
        await api('/api/deals', 'POST', body);
        S.toast = { type: 'ok', msg: 'معامله ساخته شد؛ حالا دو قرارداد پشت‌به‌پشت را بسازید.' };
        await reloadPreserving();
    }),

    'deal-contracts': (el) => safe(async () => {
        await loadDealContracts(el.dataset.deal);
        render();
    }),
    'deal-build': (el) => safe(async () => {
        await api(`/api/deals/${el.dataset.deal}/contracts/build`, 'POST', {});
        await loadDealContracts(el.dataset.deal);
        S.toast = { type: 'ok', msg: 'دو قرارداد پشت‌به‌پشت ساخته شد.' };
        render();
    }),
    'deal-escrow': (el) => safe(async () => {
        await loadDealEscrow(el.dataset.deal);
        render();
    }),
    'escrow-open': (el) => safe(async () => {
        const amt = prompt('مبلغ امانی (عدد صحیح در واحد پول پایه):', '1000000');
        await api(`/api/deals/${el.dataset.deal}/escrow/open`, 'POST', { amount_minor: Number(amt || 1000000) });
        await loadDealEscrow(el.dataset.deal);
        S.toast = { type: 'ok', msg: 'حساب امانی و مراحل آزادسازی ساخته شد.' };
        render();
    }),
    'milestone-release': (el) => safe(async () => {
        const sel = document.getElementById(`second-${el.dataset.id}`);
        await api(`/api/escrow-milestones/${el.dataset.id}/release`, 'POST', {
            second_approver_id: Number(sel ? sel.value : 0),
            trigger_event: el.dataset.trigger,
        });
        const dealId = findDealByEscrow(Object.keys(S.dealEscrows).length ? (S.dealEscrows[el.dataset.deal]?.escrow?.id || 0) : 0);
        // یافتن معامله از روی مرحله: ساده‌ترین مسیر، بارگذاری همهٔ امانی‌های بازشده
        for (const did of Object.keys(S.dealEscrows)) await loadDealEscrow(did);
        S.toast = { type: 'ok', msg: 'مرحله آزاد شد و در دفتر امانی ثبت شد.' };
        render();
    }),

    'shipment-view': (el) => safe(async () => {
        S.shipmentDetail = await api(`/api/shipments/${el.dataset.id}`);
        render();
    }),
    'thread-view': (el) => safe(async () => {
        S.threadDetail = await api(`/api/threads/${el.dataset.id}`);
        render();
    }),
    'dispute-open': (el) => safe(async () => {
        const reason = prompt('دلیل اختلاف:');
        if (!reason) return;
        const amt = prompt('مبلغ اختلاف (اختیاری):', '');
        await api('/api/disputes', 'POST', { deal_id: Number(el.dataset.deal), reason, amount: amt ? Number(amt) : null });
        S.toast = { type: 'ok', msg: 'اختلاف ثبت شد؛ آزادسازی وجه تا حل آن متوقف است.' };
        await reloadPreserving();
    }),
    'dispute-resolve': (el) => safe(async () => {
        const resolution = prompt('نتیجهٔ داوری/حل اختلاف:');
        if (!resolution) return;
        await api(`/api/disputes/${el.dataset.id}/resolve`, 'POST', { resolution });
        S.toast = { type: 'ok', msg: 'اختلاف حل شد.' };
        await reloadPreserving();
    }),
    'notif-read': (el) => safe(async () => {
        await api(`/api/notifications/${el.dataset.id}/read`, 'POST', {});
        const n = S.notifications.find((x) => Number(x.id) === Number(el.dataset.id));
        if (n) n.read_at = new Date().toISOString();
        render();
    }),
};

const formHandlers = {
    'login-form': (f) => safe(() => doLogin(f.querySelector('#login-email').value, f.querySelector('#login-password').value)),

    'company-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api('/api/companies', 'POST', d);
        S.toast = { type: 'ok', msg: 'شرکت ثبت شد و در انتظار تأیید کارشناس انطباق است.' };
        await reloadPreserving();
    }),

    'doc-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api(`/api/companies/${d.company_id}/documents`, 'POST', {
            type: d.type, file_name: d.file_name, expires_at: d.expires_at || null,
        });
        delete S.companyDocs[d.company_id];
        S.toast = { type: 'ok', msg: 'مدرک ثبت شد.' };
        await reloadPreserving();
    }),

    'blocklist-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api('/api/blocklist', 'POST', d);
        S.toast = { type: 'ok', msg: 'شرکت در بلاک‌لیست ثبت شد و در تطبیق‌های بعدی حذف می‌شود.' };
        await reloadPreserving();
    }),

    'rfq-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        const items = [];
        for (let i = 0; i < 3; i++) {
            const title = (d[`item_title_${i}`] || '').trim();
            const qty = Number(d[`item_qty_${i}`] || 0);
            if (title && qty > 0) items.push({ title, quantity: qty, unit: d[`item_unit_${i}`] || 'ton', spec: {} });
        }
        const res = await api('/api/rfqs', 'POST', {
            title: d.title,
            buyer_company_id: Number(d.buyer_company_id),
            category_id: d.category_id ? Number(d.category_id) : null,
            hs_code_id: d.hs_code_id || null,
            destination_country: (d.destination_country || '').toUpperCase() || null,
            destination_port: d.destination_port || null,
            currency: d.currency,
            incoterm: d.incoterm,
            payment_terms: d.payment_terms || null,
            quote_deadline: d.quote_deadline ? new Date(d.quote_deadline).toISOString() : null,
            items,
        });
        S.toast = { type: 'ok', msg: 'پیش‌نویس استعلام ساخته شد.' };
        await loadAll();
        if (res.rfq) { try { await refreshRfqDetail(res.rfq.id); } catch { /* ignore */ } }
        render();
    }),

    'quote-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        const [rfqId, companyId] = String(d.invitation || '').split('|').map(Number);
        if (!rfqId || !companyId) throw new Error('دعوت را انتخاب کنید.');
        const rfq = S.rfqs.find((r) => Number(r.id) === rfqId);
        const overall = Number(d.unit_price || 0);
        const items = (rfq?.items || []).map((i) => {
            const p = Number(d[`qp_${i.id}`] || 0);
            return { rfq_item_id: i.id, unit_price: p || overall, quantity: Number(i.quantity || 0) };
        });
        const unitPrice = overall || (items[0]?.unit_price || 0);
        await api('/api/quotes', 'POST', {
            rfq_id: rfqId,
            company_id: companyId,
            unit_price: unitPrice,
            incoterm: d.incoterm || null,
            lead_time_days: d.lead_time_days ? Number(d.lead_time_days) : null,
            payment_terms: d.payment_terms || null,
            valid_until: d.valid_until || null,
            items,
        });
        S.toast = { type: 'ok', msg: 'پیشنهاد ثبت شد و در انتظار تأیید کارگزار است.' };
        await reloadPreserving();
    }),

    'escrow-fund-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        const escrowId = f.dataset.escrow;
        await api(`/api/escrows/${escrowId}/fund`, 'POST', {
            amount_minor: Number(d.amount_minor),
            idempotency_key: d.idempotency_key,
            reference: d.reference || null,
        });
        const dealId = findDealByEscrow(escrowId);
        if (dealId) await loadDealEscrow(dealId);
        S.toast = { type: 'ok', msg: 'واریز در دفتر امانی ثبت شد.' };
        render();
    }),

    'shipment-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api('/api/shipments', 'POST', {
            deal_id: Number(d.deal_id),
            mode: d.mode,
            origin: d.origin || null,
            destination: d.destination || null,
            incoterm: d.incoterm || null,
            etd: d.etd ? new Date(d.etd).toISOString() : null,
            eta: d.eta ? new Date(d.eta).toISOString() : null,
        });
        S.toast = { type: 'ok', msg: 'محموله ایجاد شد.' };
        await reloadPreserving();
    }),

    'shipment-event-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api(`/api/shipments/${f.dataset.shipment}/events`, 'POST', {
            event: d.event, location: d.location || null, note: d.note || null,
        });
        S.shipmentDetail = await api(`/api/shipments/${f.dataset.shipment}`);
        S.toast = { type: 'ok', msg: 'رویداد محموله ثبت شد.' };
        render();
    }),

    'shipment-doc-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api(`/api/shipments/${f.dataset.shipment}/documents`, 'POST', {
            type: d.type, number: d.number || null,
        });
        S.shipmentDetail = await api(`/api/shipments/${f.dataset.shipment}`);
        S.toast = { type: 'ok', msg: 'سند محموله ثبت شد.' };
        render();
    }),

    'thread-create-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api('/api/threads', 'POST', {
            deal_id: d.deal_id ? Number(d.deal_id) : null,
            party_role: d.party_role,
            title: 'اتاق معامله',
        });
        S.toast = { type: 'ok', msg: 'اتاق معامله ساخته شد.' };
        await reloadPreserving();
    }),

    'thread-msg-form': (f) => safe(async () => {
        const d = Object.fromEntries(new FormData(f).entries());
        await api(`/api/threads/${f.dataset.thread}/messages`, 'POST', { body: d.body });
        S.threadDetail = await api(`/api/threads/${f.dataset.thread}`);
        render();
    }),
};

async function handleSignForm(form) {
    const contractId = Number(form.id.replace('sign-form-', ''));
    const d = Object.fromEntries(new FormData(form).entries());
    await api(`/api/contracts/${contractId}/sign`, 'POST', {
        company_id: Number(d.company_id),
        otp_code: d.otp_code,
    });
    // بارگذاری مجدد جزئیات قرارداد
    try { S.contractDetails[contractId] = await api(`/api/contracts/${contractId}`); } catch { /* ignore */ }
    S.toast = { type: 'ok', msg: 'امضا ثبت شد.' };
    render();
}

document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-action]');
    if (!el) return;
    const fn = actions[el.dataset.action];
    if (fn) fn(el, e);
});

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.id && form.id.startsWith('sign-form-')) {
        e.preventDefault();
        safe(() => handleSignForm(form));
        return;
    }
    if (form.id && formHandlers[form.id]) {
        e.preventDefault();
        formHandlers[form.id](form);
    }
});

document.addEventListener('change', (e) => {
    if (e.target.id === 'quote-rfq-select') {
        const [rfqId, companyId] = String(e.target.value || '').split('|').map(Number);
        S.quoteSelection = rfqId ? { rfq_id: rfqId, company_id: companyId } : null;
        render();
    }
});

// ---------------------------------------------------------------- راه‌اندازی

(async function init() {
    if (S.token) {
        try {
            await loadAll();
        } catch {
            S.token = '';
            tokenStore.clear();
            S.user = null;
            S.toast = { type: 'err', msg: 'نشست شما منقضی شده است؛ دوباره وارد شوید.' };
        }
    }
    render();
})();
