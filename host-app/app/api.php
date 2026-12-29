<?php
// API دامنهٔ تجارت (نسخهٔ هاست) — پورت PHP از mvp/src/api.js با همان قرارداد و پیام‌ها.
// قواعد حساس: بینامی ساختاری، حداقل ۳ پیشنهاد، افشای دونفره با لاگ، پول با کلید یکتا و تأیید دوم،
// قرارداد پشت‌به‌پشت نسخه‌دار، فیلتر تماس در پیام‌ها.

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/domain.php';

final class TradeApi
{
    private string $otp;

    public function __construct(private PDO $db, string $otp = '123456')
    {
        $this->otp = $otp;
    }

    // میانبرهای دسترسی به دیتابیس (معادل store.get/all/run/tx در نسخهٔ Node)
    private function q(string $sql, array $params = []): ?array
    {
        return dbGet($this->db, $sql, $params);
    }

    private function qa(string $sql, array $params = []): array
    {
        return dbAll($this->db, $sql, $params);
    }

    private function qr(string $sql, array $params = []): array
    {
        return dbRun($this->db, $sql, $params);
    }

    private function tx(callable $fn): mixed
    {
        return dbTx($this->db, $fn);
    }

    private function ok(array $data, int $status = 200): array
    {
        return ['status' => $status, 'body' => $data];
    }

    private function fail(int $status, string $error, array $extra = []): array
    {
        return ['status' => $status, 'body' => array_merge(['error' => $error], $extra)];
    }

    private function pj($s, $dflt)
    {
        if (!$s) {
            return $dflt;
        }
        if (is_array($s)) {
            return $s;
        }
        $decoded = json_decode((string) $s, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $dflt;
    }

    private function audit(?int $userId, string $action, string $entity, ?int $entityId, array $detail = []): void
    {
        $this->qr(
            'INSERT INTO audit_logs(user_id,action,entity,entity_id,detail_json,created_at) VALUES(?,?,?,?,?,?)',
            [$userId, $action, $entity, $entityId, json_encode($detail, JSON_UNESCAPED_UNICODE), nowIso()],
        );
    }

    private function notifyUsers(array $userIds, string $type, string $title, string $body = ''): void
    {
        foreach (array_unique(array_filter($userIds)) as $uid) {
            $this->qr(
                'INSERT INTO notifications(user_id,type,title,body,created_at) VALUES(?,?,?,?,?)',
                [(int) $uid, $type, $title, $body, nowIso()],
            );
        }
    }

    private function notifyCompany($companyId, string $type, string $title, string $body = ''): void
    {
        $rows = $this->qa('SELECT user_id FROM company_members WHERE company_id=?', [$companyId]);
        $this->notifyUsers(array_column($rows, 'user_id'), $type, $title, $body);
    }

    private function notifyBrokers(string $type, string $title, string $body = ''): void
    {
        $rows = $this->qa("SELECT id FROM users WHERE role IN ('broker','admin')");
        $this->notifyUsers(array_column($rows, 'id'), $type, $title, $body);
    }

    private function isBroker(?array $u): bool
    {
        return $u !== null && in_array($u['role'] ?? '', ['broker', 'admin'], true);
    }

    private function isFinance(?array $u): bool
    {
        return $u !== null && in_array($u['role'] ?? '', ['finance', 'broker', 'admin'], true);
    }

    private function companyIdsOf($userId): array
    {
        return array_map('intval', array_column(
            $this->qa('SELECT company_id FROM company_members WHERE user_id=?', [(int) $userId]),
            'company_id',
        ));
    }

    private function isMember(array $user, $companyId): bool
    {
        return in_array((int) $companyId, $this->companyIdsOf($user['id']), true);
    }

    private function dealParty($dealId, string $role): ?array
    {
        return $this->q('SELECT * FROM deal_parties WHERE deal_id=? AND role=?', [(int) $dealId, $role]);
    }

    private function canAccessDeal(array $user, array $deal): bool
    {
        if ($this->isBroker($user) || $this->isFinance($user)) {
            return true;
        }
        foreach ($this->qa('SELECT company_id FROM deal_parties WHERE deal_id=?', [(int) $deal['id']]) as $p) {
            if ($this->isMember($user, $p['company_id'])) {
                return true;
            }
        }
        return false;
    }

    // نمای معامله متناسب با نقش: خریدار قیمت خرید و حاشیه را نمی‌بیند و تأمین‌کننده قیمت فروش را.
    private function dealView(array $user, array $deal): array
    {
        $v = $deal;
        if (!$this->isBroker($user) && !$this->isFinance($user)) {
            $myRoles = [];
            foreach ($this->qa('SELECT role, company_id FROM deal_parties WHERE deal_id=?', [(int) $deal['id']]) as $p) {
                if ($this->isMember($user, $p['company_id'])) {
                    $myRoles[] = $p['role'];
                }
            }
            if (in_array('buyer', $myRoles, true) && !in_array('supplier', $myRoles, true)) {
                unset($v['buy_price'], $v['margin']);
            }
            if (in_array('supplier', $myRoles, true) && !in_array('buyer', $myRoles, true)) {
                unset($v['sell_price'], $v['margin']);
            }
        }
        return $v;
    }

    private function quotePublicView(array $q): array
    {
        $map = $this->q('SELECT * FROM anonymity_map WHERE quote_id=?', [(int) $q['id']]);
        $items = $this->qa(
            'SELECT qi.unit_price, qi.quantity, ri.title FROM quote_items qi
             LEFT JOIN rfq_items ri ON ri.id=qi.rfq_item_id WHERE qi.quote_id=?',
            [(int) $q['id']],
        );
        return [
            'quote_number' => $q['quote_number'],
            'supplier_code' => $map ? $map['public_code'] : 'SUP-XXXX',
            'currency' => $q['currency'],
            'unit_price' => $q['unit_price'],
            'total_price' => $q['total_price'],
            'incoterm' => $q['incoterm'],
            'lead_time_days' => $q['lead_time_days'],
            'valid_until' => $q['valid_until'],
            'payment_terms' => $q['payment_terms'],
            'items' => array_map(static fn ($i) => [
                'title' => $i['title'], 'quantity' => $i['quantity'], 'unit_price' => $i['unit_price'],
            ], $items),
        ];
    }

    private function approvedQuotes($rfqId): array
    {
        return $this->qa(
            "SELECT * FROM quotes WHERE rfq_id=? AND status IN ('approved','sent','won') ORDER BY id",
            [(int) $rfqId],
        );
    }

    private function buyerListing(array $rfq): array
    {
        $quotes = $this->approvedQuotes($rfq['id']);
        if (count($quotes) < MIN_QUOTES_TO_SHOW) {
            return [
                'revealed' => false,
                'message' => 'پیشنهادها پس از دریافت حداقل ' . MIN_QUOTES_TO_SHOW . ' پیشنهاد قابل مقایسه نمایش داده می‌شوند.',
                'quotes' => [],
            ];
        }
        $withMap = [];
        foreach ($quotes as $q) {
            $m = $this->q('SELECT display_order FROM anonymity_map WHERE quote_id=?', [(int) $q['id']]);
            $withMap[] = ['q' => $q, 'order' => $m ? (int) $m['display_order'] : 1000000000];
        }
        usort($withMap, static fn ($a, $b) => $a['order'] <=> $b['order']);
        return [
            'revealed' => true,
            'quotes' => array_map(fn ($w) => $this->quotePublicView($w['q']), $withMap),
        ];
    }

    private function reshuffleDisplayOrders($rfqId): void
    {
        $ids = array_map(static fn ($q) => (int) $q['id'], $this->approvedQuotes($rfqId));
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }
        foreach ($ids as $idx => $qid) {
            $this->qr('UPDATE anonymity_map SET display_order=? WHERE quote_id=?', [$idx, $qid]);
        }
    }

    private function contractOfParty($dealId, string $partyRole): ?array
    {
        return $this->q('SELECT * FROM contracts WHERE deal_id=? AND party_role=?', [(int) $dealId, $partyRole]);
    }

    private function latestPayload($contractId): array
    {
        $v = $this->q('SELECT * FROM contract_versions WHERE contract_id=? ORDER BY version DESC LIMIT 1', [(int) $contractId]);
        return $v ? ($this->pj($v['payload_json'], []) ?: []) : [];
    }

    private function inList(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    private function need(array $user, string ...$roles): ?array
    {
        return in_array($user['role'] ?? '', $roles, true) ? null : $this->fail(403, 'دسترسی کافی ندارید.');
    }

    public function handle(string $method, string $path, array $query = [], array $body = [], ?array $user = null): array
    {
        $seg = array_values(array_filter(explode('/', $path), static fn ($s) => $s !== ''));
        try {
            if (($seg[0] ?? null) !== 'api') {
                return $this->fail(404, 'یافت نشد');
            }

            // --- عمومی ---
            if ($method === 'GET' && ($seg[1] ?? null) === 'health') {
                return $this->ok(['status' => 'ok', 'app' => 'b2b-trade-mvp']);
            }
            if ($method === 'POST' && ($seg[1] ?? null) === 'auth' && ($seg[2] ?? null) === 'login') {
                $u = $this->q('SELECT * FROM users WHERE email=?', [(string) ($body['email'] ?? '')]);
                if (!$u || !password_verify((string) ($body['password'] ?? ''), (string) $u['password_hash'])) {
                    return $this->fail(401, 'ایمیل یا رمز عبور نادرست است.');
                }
                $token = bin2hex(random_bytes(24));
                $this->qr('INSERT INTO sessions(token,user_id,created_at) VALUES(?,?,?)', [$token, (int) $u['id'], nowIso()]);
                return $this->ok([
                    'token' => $token,
                    'user' => ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']],
                ]);
            }
            if (!$user) {
                return $this->fail(401, 'برای این عملیات باید وارد شوید.');
            }
            if ($method === 'GET' && ($seg[1] ?? null) === 'auth' && ($seg[2] ?? null) === 'me') {
                return $this->ok([
                    'user' => ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']],
                    'companies' => $this->myCompanies($user),
                ]);
            }
            if ($method === 'POST' && ($seg[1] ?? null) === 'auth' && ($seg[2] ?? null) === 'logout') {
                return $this->ok(['ok' => true]);
            }

            // --- دسته‌ها ---
            if ($method === 'GET' && ($seg[1] ?? null) === 'categories') {
                return $this->ok(['categories' => $this->qa('SELECT * FROM categories ORDER BY id')]);
            }

            // --- شرکت‌ها و احراز هویت سازمانی ---
            if (($seg[1] ?? null) === 'companies') {
                if ($method === 'GET' && count($seg) === 2) {
                    if ($this->isBroker($user) || ($user['role'] ?? '') === 'compliance') {
                        $rows = $this->qa('SELECT * FROM companies ORDER BY id');
                    } else {
                        $ids = $this->companyIdsOf($user['id']);
                        $rows = $ids ? $this->qa("SELECT * FROM companies WHERE id IN ({$this->inList($ids)}) ORDER BY id", $ids) : [];
                    }
                    return $this->ok(['companies' => $rows]);
                }
                if ($method === 'POST' && count($seg) === 2) {
                    if (empty($body['name'])) {
                        return $this->fail(422, 'نام شرکت الزامی است.');
                    }
                    $id = $this->tx(function () use ($body, $user) {
                        $cid = $this->qr(
                            'INSERT INTO companies(name,legal_name,country,national_id,trade_license_no,tax_id,verification_status,visibility,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
                            [
                                $body['name'], !empty($body['legal_name']) ? $body['legal_name'] : $body['name'],
                                $body['country'] ?? 'IR', $body['national_id'] ?? null,
                                $body['trade_license_no'] ?? null, $body['tax_id'] ?? null, 'pending', 'hidden', nowIso(),
                            ],
                        )['id'];
                        $this->qr('INSERT INTO company_members(company_id,user_id,role) VALUES(?,?,?)', [$cid, (int) $user['id'], 'owner']);
                        return $cid;
                    });
                    $this->audit((int) $user['id'], 'company_create', 'company', $id, ['name' => $body['name']]);
                    return $this->ok(['company' => $this->q('SELECT * FROM companies WHERE id=?', [$id])], 201);
                }
                $companyId = (int) ($seg[2] ?? 0);
                $company = $this->q('SELECT * FROM companies WHERE id=?', [$companyId]);
                if (!$company) {
                    return $this->fail(404, 'شرکت یافت نشد.');
                }
                $privileged = $this->isBroker($user) || ($user['role'] ?? '') === 'compliance';
                if ($method === 'GET' && count($seg) === 3) {
                    if (!$privileged && !$this->isMember($user, $companyId) && ($company['visibility'] ?? '') !== 'public') {
                        return $this->fail(403, 'دسترسی به این شرکت مجاز نیست.');
                    }
                    return $this->ok(['company' => $company]);
                }
                if (($seg[3] ?? null) === 'documents') {
                    if ($method === 'GET') {
                        if (!$privileged && !$this->isMember($user, $companyId)) {
                            return $this->fail(403, 'دسترسی کافی ندارید.');
                        }
                        return $this->ok(['documents' => $this->qa('SELECT * FROM company_documents WHERE company_id=? ORDER BY id DESC', [$companyId])]);
                    }
                    if ($method === 'POST') {
                        if (!$this->isMember($user, $companyId) && !$privileged) {
                            return $this->fail(403, 'دسترسی کافی ندارید.');
                        }
                        $id = $this->qr(
                            'INSERT INTO company_documents(company_id,type,file_name,status,expires_at,created_at) VALUES(?,?,?,?,?,?)',
                            [$companyId, $body['type'] ?? 'other', $body['file_name'] ?? 'document', 'pending', $body['expires_at'] ?? null, nowIso()],
                        )['id'];
                        return $this->ok(['document' => $this->q('SELECT * FROM company_documents WHERE id=?', [$id])], 201);
                    }
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'verify') {
                    $denied = $this->need($user, 'compliance', 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $status = (($body['decision'] ?? null) === 'reject') ? 'rejected' : 'verified';
                    $this->qr('UPDATE companies SET verification_status=? WHERE id=?', [$status, $companyId]);
                    $this->audit((int) $user['id'], 'company_verify', 'company', $companyId, ['status' => $status]);
                    $this->notifyCompany($companyId, 'company_verified', $status === 'verified' ? 'شرکت شما تأیید شد' : 'احراز شرکت رد شد');
                    return $this->ok(['company' => $this->q('SELECT * FROM companies WHERE id=?', [$companyId])]);
                }
            }

            // --- محصولات و ظرفیت ---
            if (($seg[1] ?? null) === 'products') {
                if ($method === 'GET') {
                    $rows = $this->qa('SELECT * FROM products ORDER BY id DESC');
                    $rows = array_values(array_filter($rows, fn ($p) => $this->isBroker($user)
                        || $this->isMember($user, $p['company_id'])
                        || (($p['visibility'] ?? '') === 'public' && ($p['status'] ?? '') === 'active')));
                    if (!empty($query['company_id'])) {
                        $rows = array_values(array_filter($rows, static fn ($p) => (int) $p['company_id'] === (int) $query['company_id']));
                    }
                    if (!empty($query['category_id'])) {
                        $rows = array_values(array_filter($rows, static fn ($p) => (int) $p['category_id'] === (int) $query['category_id']));
                    }
                    return $this->ok(['products' => $rows]);
                }
                if ($method === 'POST') {
                    if (!$this->isMember($user, $body['company_id'] ?? 0) && !$this->isBroker($user)) {
                        return $this->fail(403, 'شما عضو این شرکت نیستید.');
                    }
                    if (empty($body['title']) || empty($body['category_id'])) {
                        return $this->fail(422, 'عنوان و دسته الزامی است.');
                    }
                    $id = $this->qr(
                        'INSERT INTO products(company_id,category_id,hs_code_id,title,description,price_min,price_max,currency,moq,lead_time_days,visibility,status,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [
                            $body['company_id'], $body['category_id'], $body['hs_code_id'] ?? null, $body['title'],
                            $body['description'] ?? null, $body['price_min'] ?? null, $body['price_max'] ?? null,
                            $body['currency'] ?? 'USD', $body['moq'] ?? null, $body['lead_time_days'] ?? null,
                            $body['visibility'] ?? 'hidden', $body['status'] ?? 'active', nowIso(),
                        ],
                    )['id'];
                    return $this->ok(['product' => $this->q('SELECT * FROM products WHERE id=?', [$id])], 201);
                }
            }
            if ($method === 'POST' && ($seg[1] ?? null) === 'capacities') {
                if (!$this->isMember($user, $body['company_id'] ?? 0) && !$this->isBroker($user)) {
                    return $this->fail(403, 'شما عضو این شرکت نیستید.');
                }
                $this->qr(
                    'INSERT INTO capacities(company_id,category_id,capacity_monthly,used_monthly,unit) VALUES(?,?,?,?,?)
                     ON CONFLICT(company_id,category_id) DO UPDATE SET capacity_monthly=excluded.capacity_monthly, used_monthly=excluded.used_monthly, unit=excluded.unit',
                    [
                        $body['company_id'], $body['category_id'],
                        ($body['capacity_monthly'] ?? 0) ?: 0, ($body['used_monthly'] ?? 0) ?: 0, $body['unit'] ?? 'ton',
                    ],
                );
                return $this->ok(['ok' => true]);
            }

            // --- استعلام‌ها ---
            if (($seg[1] ?? null) === 'rfqs') {
                if ($method === 'GET' && count($seg) === 2) {
                    if ($this->isBroker($user) || ($user['role'] ?? '') === 'compliance') {
                        $rows = $this->qa('SELECT * FROM rfqs ORDER BY id DESC');
                    } elseif (($user['role'] ?? '') === 'supplier') {
                        $ids = $this->companyIdsOf($user['id']);
                        $rows = $ids ? $this->qa(
                            "SELECT r.* FROM rfqs r JOIN invitations i ON i.rfq_id=r.id AND i.company_id IN ({$this->inList($ids)}) GROUP BY r.id ORDER BY r.id DESC",
                            $ids,
                        ) : [];
                    } else {
                        $ids = $this->companyIdsOf($user['id']);
                        $rows = $ids
                            ? $this->qa("SELECT * FROM rfqs WHERE buyer_company_id IN ({$this->inList($ids)}) ORDER BY id DESC", $ids)
                            : [];
                    }
                    return $this->ok(['rfqs' => array_map(fn ($r) => array_merge($r, ['items' => $this->rfqItems($r['id'])]), $rows)]);
                }
                if ($method === 'POST' && count($seg) === 2) {
                    if (!isset($body['items']) || !is_array($body['items']) || !$body['items']) {
                        return $this->fail(422, 'استعلام باید دست‌کم یک قلم داشته باشد.');
                    }
                    if (!$this->isMember($user, $body['buyer_company_id'] ?? 0) && !$this->isBroker($user)) {
                        return $this->fail(403, 'شما عضو شرکت خریدار نیستید.');
                    }
                    $rfqId = $this->tx(function () use ($body, $user) {
                        $id = $this->qr(
                            'INSERT INTO rfqs(buyer_company_id,title,category_id,hs_code_id,destination_country,destination_port,currency,incoterm,payment_terms,need_by,quote_deadline,confidentiality,type,status,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                            [
                                $body['buyer_company_id'], $body['title'] ?? 'استعلام جدید', $body['category_id'] ?? null,
                                $body['hs_code_id'] ?? null, $body['destination_country'] ?? null, $body['destination_port'] ?? null,
                                $body['currency'] ?? 'USD', $body['incoterm'] ?? null, $body['payment_terms'] ?? null,
                                $body['need_by'] ?? null, $body['quote_deadline'] ?? null,
                                $body['confidentiality'] ?? 'normal', $body['type'] ?? 'goods', 'draft',
                                (int) $user['id'], nowIso(),
                            ],
                        )['id'];
                        foreach ($body['items'] as $idx => $item) {
                            $this->qr(
                                'INSERT INTO rfq_items(rfq_id,title,quantity,unit,spec_json,sort) VALUES(?,?,?,?,?,?)',
                                [
                                    $id, $item['title'] ?? '', (float) ($item['quantity'] ?? 0), $item['unit'] ?? 'ton',
                                    json_encode($item['spec'] ?? [], JSON_UNESCAPED_UNICODE), $idx,
                                ],
                            );
                        }
                        return $id;
                    });
                    $this->audit((int) $user['id'], 'rfq_create', 'rfq', $rfqId, []);
                    return $this->ok(['rfq' => $this->rfqFull($rfqId)], 201);
                }

                $rfqId = (int) ($seg[2] ?? 0);
                $rfq = $this->q('SELECT * FROM rfqs WHERE id=?', [$rfqId]);
                if (!$rfq) {
                    return $this->fail(404, 'استعلام یافت نشد.');
                }
                $isBuyerOwner = $this->isMember($user, $rfq['buyer_company_id']);
                $invited = false;
                foreach ($this->companyIdsOf($user['id']) as $cid) {
                    if ($this->q('SELECT id FROM invitations WHERE rfq_id=? AND company_id=?', [$rfqId, $cid])) {
                        $invited = true;
                        break;
                    }
                }

                if ($method === 'GET' && count($seg) === 3) {
                    if (!$this->isBroker($user) && !$isBuyerOwner && !$invited && ($user['role'] ?? '') !== 'compliance') {
                        return $this->fail(403, 'دسترسی به این استعلام مجاز نیست.');
                    }
                    $out = ['rfq' => $rfq, 'items' => $this->rfqItems($rfqId)];
                    if ($isBuyerOwner || $this->isBroker($user)) {
                        $out['buyerListing'] = $this->buyerListing($rfq);
                    }
                    if ($this->isBroker($user)) {
                        $out['matches'] = array_map(fn ($m) => array_merge($m, ['reasons' => $this->pj($m['reasons_json'], [])]), 
                            $this->qa('SELECT * FROM matches WHERE rfq_id=? ORDER BY rank', [$rfqId]));
                    }
                    return $this->ok($out);
                }
                if ($method === 'GET' && ($seg[3] ?? null) === 'quality') {
                    if (!$this->isBroker($user) && !$isBuyerOwner) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    return $this->ok(['warnings' => rfqQualityWarnings($rfq, $this->rfqItems($rfqId))]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'publish') {
                    if (!$this->isBroker($user) && !$isBuyerOwner) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    if (($rfq['status'] ?? '') !== 'draft') {
                        return $this->fail(409, 'فقط استعلام پیش‌نویس قابل انتشار است.');
                    }
                    $this->qr("UPDATE rfqs SET status='published' WHERE id=?", [$rfqId]);
                    $this->audit((int) $user['id'], 'rfq_publish', 'rfq', $rfqId, []);
                    return $this->ok(['rfq' => $this->rfqFull($rfqId), 'warnings' => rfqQualityWarnings($rfq, $this->rfqItems($rfqId))]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'matching' && ($seg[4] ?? null) === 'run') {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    return $this->ok($this->runMatching($rfq));
                }
                if ($method === 'GET' && ($seg[3] ?? null) === 'quotes' && ($seg[4] ?? null) === 'buyer') {
                    if (!$isBuyerOwner && !$this->isBroker($user)) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    return $this->ok($this->buyerListing($rfq));
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'compare') {
                    if (!$isBuyerOwner && !$this->isBroker($user)) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    $quotes = $this->approvedQuotes($rfqId);
                    if (count($quotes) < MIN_QUOTES_TO_SHOW) {
                        return $this->ok(['revealed' => false, 'message' => 'حداقل ' . MIN_QUOTES_TO_SHOW . ' پیشنهاد لازم است.', 'rows' => []]);
                    }
                    $cat = !empty($rfq['category_id']) ? $this->q('SELECT * FROM categories WHERE id=?', [(int) $rfq['category_id']]) : null;
                    $dutyRow = (!empty($rfq['destination_country']) && !empty($rfq['hs_code_id']))
                        ? $this->q('SELECT rate FROM duty_rates WHERE country=? AND hs_code=?', [$rfq['destination_country'], $rfq['hs_code_id']])
                        : null;
                    $defaultDuty = $dutyRow ? (float) $dutyRow['rate'] : ($cat ? (float) ($cat['duty_rate'] ?? 0) : 0.0);
                    $costsByQuote = $body['costs_by_quote'] ?? [];
                    if (!is_array($costsByQuote)) {
                        $costsByQuote = [];
                    }
                    $entries = [];
                    foreach ($quotes as $q) {
                        $qtyRow = $this->q('SELECT COALESCE(SUM(quantity),0) AS s FROM quote_items WHERE quote_id=?', [(int) $q['id']]);
                        $map = $this->q('SELECT public_code FROM anonymity_map WHERE quote_id=?', [(int) $q['id']]);
                        $quote = $q;
                        $quote['quantity'] = (float) ($qtyRow['s'] ?? 0);
                        $entries[] = [
                            'quote' => $quote,
                            'supplier_code' => $map ? $map['public_code'] : null,
                            'costs' => array_merge(['duty_rate' => $defaultDuty], $costsByQuote[(int) $q['id']] ?? []),
                        ];
                    }
                    $ranked = rankByLanded($entries);
                    return $this->ok([
                        'revealed' => true,
                        'rows' => array_map(static fn ($r) => [
                            'quote_number' => $r['quote']['quote_number'],
                            'supplier_code' => $r['supplier_code'],
                            'incoterm' => $r['quote']['incoterm'],
                            'lead_time_days' => $r['quote']['lead_time_days'],
                            'unit_price' => $r['quote']['unit_price'],
                            'currency' => $r['quote']['currency'],
                            'landed' => $r['landed'],
                            'anomaly_low' => $r['anomaly_low'],
                        ], $ranked),
                    ]);
                }
            }

            // --- تطبیق: دعوت/نادیده‌گرفتن ---
            if (($seg[1] ?? null) === 'matches' && $method === 'POST') {
                $denied = $this->need($user, 'broker', 'admin');
                if ($denied) {
                    return $denied;
                }
                $match = $this->q('SELECT * FROM matches WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$match) {
                    return $this->fail(404, 'تطبیق یافت نشد.');
                }
                if (($seg[3] ?? null) === 'invite') {
                    $rfq = $this->q('SELECT * FROM rfqs WHERE id=?', [(int) $match['rfq_id']]);
                    $invId = $this->tx(function () use ($match, $rfq, $body, $user) {
                        $this->qr("UPDATE matches SET status='invited', invited_by=?, invited_at=? WHERE id=?", [(int) $user['id'], nowIso(), (int) $match['id']]);
                        return $this->qr(
                            'INSERT INTO invitations(rfq_id,company_id,invited_by,message,status,expires_at,created_at) VALUES(?,?,?,?,?,?,?)',
                            [(int) $match['rfq_id'], (int) $match['company_id'], (int) $user['id'], $body['message'] ?? null, 'pending', $rfq ? $rfq['quote_deadline'] : null, nowIso()],
                        )['id'];
                    });
                    $this->notifyCompany($match['company_id'], 'invitation', 'دعوت به ارائهٔ پیشنهاد', (string) ($body['message'] ?? ''));
                    $this->audit((int) $user['id'], 'match_invite', 'match', (int) $match['id'], ['invitation_id' => $invId]);
                    return $this->ok(['invitation' => $this->q('SELECT * FROM invitations WHERE id=?', [$invId])], 201);
                }
                if (($seg[3] ?? null) === 'ignore') {
                    if (empty($body['reason'])) {
                        return $this->fail(422, 'دلیل نادیده‌گرفتن الزامی است.');
                    }
                    $this->qr("UPDATE matches SET status='ignored', ignored_reason=? WHERE id=?", [$body['reason'], (int) $match['id']]);
                    $this->audit((int) $user['id'], 'match_ignore', 'match', (int) $match['id'], ['reason' => $body['reason']]);
                    return $this->ok(['ok' => true]);
                }
            }

            // --- دعوت‌ها ---
            if ($method === 'GET' && ($seg[1] ?? null) === 'invitations') {
                if ($this->isBroker($user)) {
                    $rows = $this->qa('SELECT * FROM invitations ORDER BY id DESC');
                } else {
                    $ids = $this->companyIdsOf($user['id']);
                    $rows = $ids ? $this->qa("SELECT * FROM invitations WHERE company_id IN ({$this->inList($ids)}) ORDER BY id DESC", $ids) : [];
                }
                return $this->ok(['invitations' => $rows]);
            }

            // --- پیشنهادها ---
            if (($seg[1] ?? null) === 'quotes') {
                if ($method === 'POST' && count($seg) === 2) {
                    $rfq = $this->q('SELECT * FROM rfqs WHERE id=?', [(int) ($body['rfq_id'] ?? 0)]);
                    if (!$rfq) {
                        return $this->fail(404, 'استعلام یافت نشد.');
                    }
                    if (!$this->isMember($user, $body['company_id'] ?? 0)) {
                        return $this->fail(403, 'شما عضو شرکت تأمین‌کننده نیستید.');
                    }
                    $invitation = $this->q(
                        'SELECT * FROM invitations WHERE rfq_id=? AND company_id=?',
                        [(int) $rfq['id'], (int) $body['company_id']],
                    );
                    if (!$invitation) {
                        return $this->fail(403, 'برای این استعلام دعوت نشده‌اید؛ ارسال پیشنهاد فقط با دعوت کارگزار ممکن است.');
                    }
                    $items = (isset($body['items']) && is_array($body['items'])) ? $body['items'] : [];
                    $totalQty = 0.0;
                    foreach ($items as $i) {
                        $totalQty += (float) ($i['quantity'] ?? 0);
                    }
                    $quoteNumber = generateQuoteNumber(fn ($n) => (bool) $this->q('SELECT id FROM quotes WHERE quote_number=?', [$n]));
                    $unitPrice = (float) ($body['unit_price'] ?? 0);
                    $totalPrice = round2($unitPrice * ($totalQty ?: 1));
                    $quoteId = $this->tx(function () use ($rfq, $body, $items, $quoteNumber, $unitPrice, $totalPrice, $invitation) {
                        $id = $this->qr(
                            'INSERT INTO quotes(rfq_id,company_id,quote_number,currency,unit_price,total_price,incoterm,lead_time_days,valid_until,payment_terms,status,submitted_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
                            [
                                (int) $rfq['id'], (int) $body['company_id'], $quoteNumber,
                                $body['currency'] ?? $rfq['currency'] ?? 'USD', $unitPrice, $totalPrice,
                                $body['incoterm'] ?? null, $body['lead_time_days'] ?? null,
                                $body['valid_until'] ?? null, $body['payment_terms'] ?? null,
                                'pending_approval', nowIso(), nowIso(),
                            ],
                        )['id'];
                        foreach ($items as $item) {
                            $this->qr(
                                'INSERT INTO quote_items(quote_id,rfq_item_id,unit_price,quantity) VALUES(?,?,?,?)',
                                [$id, $item['rfq_item_id'] ?? null, (float) ($item['unit_price'] ?? 0), (float) ($item['quantity'] ?? 0)],
                            );
                        }
                        $code = generatePublicCode(fn ($c) => (bool) $this->q('SELECT id FROM anonymity_map WHERE public_code=?', [$c]));
                        $this->qr(
                            'INSERT INTO anonymity_map(quote_id,company_id,public_code,display_order,created_at) VALUES(?,?,?,?,?)',
                            [$id, (int) $body['company_id'], $code, random_int(0, 1000000000), nowIso()],
                        );
                        $this->qr("UPDATE invitations SET status='quoted' WHERE id=?", [(int) $invitation['id']]);
                        return $id;
                    });
                    $this->audit((int) $user['id'], 'quote_submit', 'quote', $quoteId, ['rfq_id' => (int) $rfq['id']]);
                    $this->notifyBrokers('quote_new', 'پیشنهاد جدید ثبت شد', $quoteNumber);
                    return $this->ok(['quote' => $this->q('SELECT * FROM quotes WHERE id=?', [$quoteId])], 201);
                }
                if ($method === 'GET' && count($seg) === 2) {
                    if ($this->isBroker($user)) {
                        $rows = $this->qa('SELECT * FROM quotes ORDER BY id DESC');
                    } else {
                        $ids = $this->companyIdsOf($user['id']);
                        $rows = $ids ? $this->qa("SELECT * FROM quotes WHERE company_id IN ({$this->inList($ids)}) ORDER BY id DESC", $ids) : [];
                    }
                    return $this->ok(['quotes' => $rows]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'approve') {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $quote = $this->q('SELECT * FROM quotes WHERE id=?', [(int) ($seg[2] ?? 0)]);
                    if (!$quote) {
                        return $this->fail(404, 'پیشنهاد یافت نشد.');
                    }
                    $this->qr("UPDATE quotes SET status='approved', sent_at=? WHERE id=?", [nowIso(), (int) $quote['id']]);
                    $this->reshuffleDisplayOrders($quote['rfq_id']);
                    $this->audit((int) $user['id'], 'quote_approve', 'quote', (int) $quote['id'], []);
                    $this->notifyCompany($quote['company_id'], 'quote_approved', 'پیشنهاد شما تأیید شد');
                    $rfq = $this->q('SELECT * FROM rfqs WHERE id=?', [(int) $quote['rfq_id']]);
                    if ($rfq) {
                        $this->notifyCompany($rfq['buyer_company_id'], 'quote_approved', 'پیشنهاد جدید آمادهٔ مقایسه است');
                    }
                    return $this->ok(['quote' => $this->q('SELECT * FROM quotes WHERE id=?', [(int) $quote['id']])]);
                }
            }

            // --- معاملات ---
            if (($seg[1] ?? null) === 'deals') {
                if ($method === 'GET' && count($seg) === 2) {
                    $rows = $this->qa('SELECT * FROM deals ORDER BY id DESC');
                    if (!$this->isBroker($user) && !$this->isFinance($user)) {
                        $rows = array_values(array_filter($rows, fn ($d) => $this->canAccessDeal($user, $d)));
                    }
                    return $this->ok(['deals' => array_map(fn ($d) => $this->dealView($user, $d), $rows)]);
                }
                if ($method === 'POST' && count($seg) === 2) {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $rfq = $this->q('SELECT * FROM rfqs WHERE id=?', [(int) ($body['rfq_id'] ?? 0)]);
                    $quote = $this->q('SELECT * FROM quotes WHERE id=?', [(int) ($body['quote_id'] ?? 0)]);
                    if (!$rfq || !$quote || (int) $quote['rfq_id'] !== (int) $rfq['id']) {
                        return $this->fail(422, 'پیشنهاد برنده برای این استعلام معتبر نیست.');
                    }
                    $buy = (float) ($quote['total_price'] ?? 0);
                    $sell = array_key_exists('sell_price', $body) && $body['sell_price'] !== null
                        ? (float) $body['sell_price']
                        : round2($buy * 1.07);
                    $dealId = $this->tx(function () use ($rfq, $quote, $body, $buy, $sell, $user) {
                        $id = $this->qr(
                            'INSERT INTO deals(rfq_id,quote_id,broker_id,title,status,currency,buy_price,sell_price,margin,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
                            [
                                (int) $rfq['id'], (int) $quote['id'], (int) $user['id'],
                                $body['title'] ?? $rfq['title'], 'contracting', $quote['currency'] ?? $rfq['currency'],
                                $buy, $sell, round2($sell - $buy), nowIso(),
                            ],
                        )['id'];
                        $this->qr('INSERT INTO deal_parties(deal_id,company_id,role) VALUES(?,?,?)', [$id, (int) $rfq['buyer_company_id'], 'buyer']);
                        $this->qr('INSERT INTO deal_parties(deal_id,company_id,role) VALUES(?,?,?)', [$id, (int) $quote['company_id'], 'supplier']);
                        $this->qr("UPDATE quotes SET status='won' WHERE id=?", [(int) $quote['id']]);
                        $this->qr("UPDATE rfqs SET status='closed' WHERE id=?", [(int) $rfq['id']]);
                        return $id;
                    });
                    $this->audit((int) $user['id'], 'deal_create', 'deal', $dealId, ['quote_id' => (int) $quote['id']]);
                    $this->notifyCompany($rfq['buyer_company_id'], 'deal_created', 'معاملهٔ شما در مرحلهٔ قرارداد است');
                    $this->notifyCompany($quote['company_id'], 'deal_created', 'پیشنهاد شما برنده شد؛ قرارداد تأمین در حال ساخت است');
                    return $this->ok(['deal' => $this->q('SELECT * FROM deals WHERE id=?', [$dealId])], 201);
                }
                $dealId = (int) ($seg[2] ?? 0);
                $deal = $this->q('SELECT * FROM deals WHERE id=?', [$dealId]);
                if (!$deal) {
                    return $this->fail(404, 'معامله یافت نشد.');
                }
                if (!$this->canAccessDeal($user, $deal)) {
                    return $this->fail(403, 'دسترسی کافی ندارید.');
                }

                if ($method === 'GET' && count($seg) === 3) {
                    $parties = $this->qa('SELECT * FROM deal_parties WHERE deal_id=?', [$dealId]);
                    $visibleParties = ($this->isBroker($user) || $this->isFinance($user))
                        ? $parties
                        : array_values(array_filter($parties, fn ($p) => $this->isMember($user, $p['company_id'])));
                    return $this->ok([
                        'deal' => $this->dealView($user, $deal),
                        'parties' => array_map(fn ($p) => array_merge($p, [
                            'company' => $this->q('SELECT * FROM companies WHERE id=?', [(int) $p['company_id']]),
                        ]), $visibleParties),
                    ]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'contracts' && ($seg[4] ?? null) === 'build') {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $built = $this->buildBackToBack($user, $deal);
                    return isset($built['status']) ? $built : $this->ok($built);
                }
                if ($method === 'GET' && ($seg[3] ?? null) === 'contracts' && count($seg) === 4) {
                    $cs = $this->qa('SELECT * FROM contracts WHERE deal_id=? ORDER BY id', [$dealId]);
                    if (!$this->isBroker($user) && !$this->isFinance($user)) {
                        $cs = array_values(array_filter($cs, function ($c) use ($dealId, $user) {
                            $role = ($c['party_role'] ?? '') === 'supply' ? 'supplier' : 'buyer';
                            $p = $this->dealParty($dealId, $role);
                            return $p && $this->isMember($user, $p['company_id']);
                        }));
                    }
                    return $this->ok(['contracts' => array_map(function ($c) use ($dealId) {
                        $role = ($c['party_role'] ?? '') === 'supply' ? 'supplier' : 'buyer';
                        $p = $this->dealParty($dealId, $role);
                        $sc = $p ? $this->q('SELECT name FROM companies WHERE id=?', [(int) $p['company_id']]) : null;
                        return array_merge($c, [
                            'signer_company_id' => $p ? (int) $p['company_id'] : null,
                            'signer_company_name' => $sc ? $sc['name'] : null,
                        ]);
                    }, $cs)]);
                }
                if ($method === 'GET' && ($seg[3] ?? null) === 'escrow') {
                    $escrow = $this->q('SELECT * FROM escrows WHERE deal_id=?', [$dealId]);
                    if (!$escrow) {
                        return $this->ok(['escrow' => null]);
                    }
                    return $this->ok([
                        'escrow' => $escrow,
                        'milestones' => $this->qa('SELECT * FROM escrow_milestones WHERE escrow_id=? ORDER BY id', [(int) $escrow['id']]),
                        'transactions' => $this->qa('SELECT * FROM escrow_transactions WHERE escrow_id=? ORDER BY id', [(int) $escrow['id']]),
                    ]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'escrow' && ($seg[4] ?? null) === 'open') {
                    $denied = $this->need($user, 'finance', 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    return $this->ok($this->openEscrow($user, $deal, $body));
                }
            }

            // --- قراردادها ---
            if (($seg[1] ?? null) === 'contracts') {
                $contract = $this->q('SELECT * FROM contracts WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$contract) {
                    return $this->fail(404, 'قرارداد یافت نشد.');
                }
                $deal = $this->q('SELECT * FROM deals WHERE id=?', [(int) $contract['deal_id']]);
                $roleNeeded = ($contract['party_role'] ?? '') === 'supply' ? 'supplier' : 'buyer';
                $party = $deal ? $this->dealParty($contract['deal_id'], $roleNeeded) : null;
                $signerCompanyId = $party ? (int) $party['company_id'] : null;
                $signerCompany = $signerCompanyId ? $this->q('SELECT * FROM companies WHERE id=?', [$signerCompanyId]) : null;
                $isSignerMember = $signerCompanyId ? $this->isMember($user, $signerCompanyId) : false;
                $contractVisible = $this->isBroker($user) || $isSignerMember;

                if ($method === 'GET' && count($seg) === 3) {
                    if (!$contractVisible) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    $versions = array_map(fn ($v) => array_merge($v, ['payload' => $this->pj($v['payload_json'], [])]),
                        $this->qa('SELECT * FROM contract_versions WHERE contract_id=? ORDER BY version', [(int) $contract['id']]));
                    $signatures = $this->qa('SELECT * FROM contract_signatures WHERE contract_id=? ORDER BY id', [(int) $contract['id']]);
                    $supply = $deal ? $this->contractOfParty($deal['id'], 'supply') : null;
                    $sale = $deal ? $this->contractOfParty($deal['id'], 'sale') : null;
                    $warnings = ($supply && $sale)
                        ? detectContractMismatch($this->latestPayload($supply['id']), $this->latestPayload($sale['id']))
                        : [];
                    return $this->ok([
                        'contract' => array_merge($contract, [
                            'signer_company_id' => $signerCompanyId,
                            'signer_company_name' => $signerCompany ? $signerCompany['name'] : null,
                        ]),
                        'versions' => $versions,
                        'signatures' => $signatures,
                        'mismatchWarnings' => $warnings,
                    ]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'sign') {
                    if (!$isSignerMember) {
                        return $this->fail(403, 'فقط امضاکنندهٔ مجاز این قرارداد می‌تواند امضا کند.');
                    }
                    if ((int) ($body['company_id'] ?? 0) !== $signerCompanyId) {
                        return $this->fail(422, 'شرکت امضاکننده با طرف قرارداد مطابقت ندارد.');
                    }
                    if ((string) ($body['otp_code'] ?? '') !== $this->otp) {
                        return $this->fail(401, 'کد تأیید نامعتبر است.');
                    }
                    if (($contract['status'] ?? '') === 'signed') {
                        return $this->fail(409, 'قرارداد قبلاً کامل امضا شده است.');
                    }
                    $latest = $this->q('SELECT * FROM contract_versions WHERE contract_id=? ORDER BY version DESC LIMIT 1', [(int) $contract['id']]);
                    if (!$latest) {
                        return $this->fail(409, 'قرارداد هنوز نسخه‌ای ندارد.');
                    }
                    $hash = signatureHash((string) $latest['hash'], $signerCompanyId, time());
                    $sigId = $this->qr(
                        'INSERT INTO contract_signatures(contract_id,company_id,user_id,method,hash,signed_at) VALUES(?,?,?,?,?,?)',
                        [(int) $contract['id'], $signerCompanyId, (int) $user['id'], 'otp', $hash, nowIso()],
                    )['id'];
                    $signedRow = $this->q('SELECT COUNT(DISTINCT company_id) AS c FROM contract_signatures WHERE contract_id=?', [(int) $contract['id']]);
                    $signedCompanies = (int) ($signedRow['c'] ?? 0);
                    // در MVP امضای طرف قرارداد (به‌همراه صدور قرارداد توسط پلتفرم) قرارداد را امضاشده می‌کند؛
                    // در نسخهٔ لاراول امضای دو طرف (پلتفرم + طرف) جداگانه ثبت می‌شود.
                    $this->qr('UPDATE contracts SET status=? WHERE id=?', [
                        $signedCompanies >= 1 ? 'signed' : 'pending_signature', (int) $contract['id'],
                    ]);
                    $dealContracts = $this->qa('SELECT status FROM contracts WHERE deal_id=?', [(int) $deal['id']]);
                    if (count($dealContracts) === 2
                        && ($dealContracts[0]['status'] ?? '') === 'signed'
                        && ($dealContracts[1]['status'] ?? '') === 'signed') {
                        $this->qr("UPDATE deals SET status='signed' WHERE id=? AND status IN ('contracting','negotiating')", [(int) $deal['id']]);
                    }
                    $this->audit((int) $user['id'], 'contract_sign', 'contract', (int) $contract['id'], ['company_id' => $signerCompanyId]);
                    return $this->ok(['signature' => $this->q('SELECT * FROM contract_signatures WHERE id=?', [$sigId])], 201);
                }
                if ($method === 'GET' && ($seg[3] ?? null) === 'mismatch') {
                    if (!$this->isBroker($user)) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    $supply = $deal ? $this->contractOfParty($deal['id'], 'supply') : null;
                    $sale = $deal ? $this->contractOfParty($deal['id'], 'sale') : null;
                    $warnings = ($supply && $sale)
                        ? detectContractMismatch($this->latestPayload($supply['id']), $this->latestPayload($sale['id']))
                        : [];
                    return $this->ok(['warnings' => $warnings]);
                }
            }

            // --- امانی ---
            if (($seg[1] ?? null) === 'escrows' && ($seg[3] ?? null) === 'fund' && $method === 'POST') {
                $denied = $this->need($user, 'finance', 'broker', 'admin');
                if ($denied) {
                    return $denied;
                }
                $escrow = $this->q('SELECT * FROM escrows WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$escrow) {
                    return $this->fail(404, 'حساب امانی یافت نشد.');
                }
                $amount = (int) (float) ($body['amount_minor'] ?? 0);
                $key = (string) ($body['idempotency_key'] ?? '');
                if ($key === '') {
                    return $this->fail(422, 'کلید یکتا (idempotency_key) الزامی است.');
                }
                if (!($amount > 0)) {
                    return $this->fail(422, 'مبلغ واریز باید مثبت باشد.');
                }
                $existing = $this->q('SELECT * FROM escrow_transactions WHERE idempotency_key=?', [$key]);
                if ($existing) {
                    return $this->ok(['transaction' => $existing, 'idempotent' => true]);
                }
                $txnId = $this->tx(function () use ($escrow, $amount, $key, $body, $user) {
                    $id = $this->qr(
                        'INSERT INTO escrow_transactions(escrow_id,direction,amount,idempotency_key,reference,actor_id,created_at) VALUES(?,?,?,?,?,?,?)',
                        [(int) $escrow['id'], 'credit', $amount, $key, $body['reference'] ?? null, (int) $user['id'], nowIso()],
                    )['id'];
                    $this->qr("UPDATE escrows SET held_amount=held_amount+?, status='funded' WHERE id=?", [$amount, (int) $escrow['id']]);
                    return $id;
                });
                $this->audit((int) $user['id'], 'escrow_fund', 'escrow', (int) $escrow['id'], ['amount' => $amount, 'key' => $key]);
                return $this->ok(['transaction' => $this->q('SELECT * FROM escrow_transactions WHERE id=?', [$txnId])], 201);
            }
            if (($seg[1] ?? null) === 'escrow-milestones' && ($seg[3] ?? null) === 'release' && $method === 'POST') {
                $denied = $this->need($user, 'finance', 'broker', 'admin');
                if ($denied) {
                    return $denied;
                }
                $milestone = $this->q('SELECT * FROM escrow_milestones WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$milestone) {
                    return $this->fail(404, 'مرحله یافت نشد.');
                }
                $escrow = $this->q('SELECT * FROM escrows WHERE id=?', [(int) $milestone['escrow_id']]);
                $deal = $escrow ? $this->q('SELECT * FROM deals WHERE id=?', [(int) $escrow['deal_id']]) : null;
                if ($deal && ($deal['status'] ?? '') === 'disputed') {
                    return $this->fail(409, 'معامله در وضعیت اختلاف است؛ آزادسازی وجه تا حل اختلاف متوقف می‌شود.');
                }
                if (($milestone['status'] ?? '') === 'released') {
                    return $this->fail(409, 'این مرحله قبلاً آزاد شده است.');
                }
                if (!empty($body['trigger_event']) && $body['trigger_event'] !== $milestone['trigger_event']) {
                    return $this->fail(422, 'رویداد فعال‌ساز این مرحله «' . $milestone['trigger_event'] . '» است.');
                }
                $second = $this->q('SELECT * FROM users WHERE id=?', [(int) ($body['second_approver_id'] ?? 0)]);
                if (!$second || (int) $second['id'] === (int) $user['id']
                    || !in_array($second['role'] ?? '', ['finance', 'broker', 'admin'], true)) {
                    return $this->fail(422, 'آزادسازی وجه نیازمند تأیید دوم نفر متفاوت (با نقش مالی/کارگزار) است.');
                }
                if ((int) $escrow['held_amount'] < (int) $milestone['amount']) {
                    return $this->fail(422, 'موجودی امانی برای این آزادسازی کافی نیست.');
                }
                $key = 'escrow-' . $escrow['id'] . '-milestone-' . $milestone['id'];
                $txnId = $this->tx(function () use ($escrow, $milestone, $key, $user) {
                    $id = $this->qr(
                        'INSERT INTO escrow_transactions(escrow_id,milestone_id,direction,amount,idempotency_key,reference,actor_id,created_at) VALUES(?,?,?,?,?,?,?,?)',
                        [(int) $escrow['id'], (int) $milestone['id'], 'debit', (int) $milestone['amount'], $key,
                         'milestone:' . $milestone['trigger_event'], (int) $user['id'], nowIso()],
                    )['id'];
                    $this->qr("UPDATE escrow_milestones SET status='released', released_by=?, released_at=? WHERE id=?", [(int) $user['id'], nowIso(), (int) $milestone['id']]);
                    $this->qr('UPDATE escrows SET held_amount=held_amount-?, released_amount=released_amount+? WHERE id=?', [(int) $milestone['amount'], (int) $milestone['amount'], (int) $escrow['id']]);
                    $fresh = $this->q('SELECT * FROM escrows WHERE id=?', [(int) $escrow['id']]);
                    $this->qr('UPDATE escrows SET status=? WHERE id=?', [(int) ($fresh['held_amount'] ?? 0) === 0 ? 'released' : 'partially_released', (int) $escrow['id']]);
                    return $id;
                });
                $this->audit((int) $user['id'], 'escrow_release', 'escrow_milestone', (int) $milestone['id'], ['second_approver_id' => (int) $second['id']]);
                return $this->ok(['transaction' => $this->q('SELECT * FROM escrow_transactions WHERE id=?', [$txnId])]);
            }

            // --- اتاق معامله ---
            if (($seg[1] ?? null) === 'threads') {
                if ($method === 'GET' && count($seg) === 2) {
                    $rows = array_values(array_filter(
                        $this->qa('SELECT * FROM threads ORDER BY id DESC'),
                        fn ($t) => $this->threadParticipant($user, $t),
                    ));
                    return $this->ok(['threads' => $rows]);
                }
                if ($method === 'POST' && count($seg) === 2) {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $id = $this->qr(
                        'INSERT INTO threads(deal_id,rfq_id,party_role,title,status,created_at) VALUES(?,?,?,?,?,?)',
                        [
                            $body['deal_id'] ?? null, $body['rfq_id'] ?? null, $body['party_role'] ?? 'buyer',
                            $body['title'] ?? 'اتاق معامله', 'open', nowIso(),
                        ],
                    )['id'];
                    return $this->ok(['thread' => $this->q('SELECT * FROM threads WHERE id=?', [$id])], 201);
                }
                $thread = $this->q('SELECT * FROM threads WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$thread) {
                    return $this->fail(404, 'اتاق یافت نشد.');
                }
                if (!$this->threadParticipant($user, $thread)) {
                    return $this->fail(403, 'دسترسی کافی ندارید.');
                }
                if ($method === 'GET' && count($seg) === 3) {
                    return $this->ok([
                        'thread' => $thread,
                        'messages' => $this->qa('SELECT * FROM messages WHERE thread_id=? ORDER BY id', [(int) $thread['id']]),
                    ]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'messages') {
                    if (($thread['status'] ?? '') !== 'open') {
                        return $this->fail(409, 'این اتاق بسته است.');
                    }
                    $result = sanitizeText((string) ($body['body'] ?? ''));
                    if ($result['flagged']) {
                        $this->audit((int) $user['id'], 'message_blocked', 'thread', (int) $thread['id'], ['reason' => 'contact_info_detected']);
                        return $this->fail(422, 'پیام حاوی اطلاعات تماس احتمالی تشخیص داده شد و ارسال نشد. تبادل مستقیم تماس خارج از پلتفرم ممنوع است.', ['flagged' => true]);
                    }
                    $id = $this->qr(
                        'INSERT INTO messages(thread_id,author_id,body,created_at) VALUES(?,?,?,?)',
                        [(int) $thread['id'], (int) $user['id'], trim((string) ($body['body'] ?? '')), nowIso()],
                    )['id'];
                    return $this->ok(['message' => $this->q('SELECT * FROM messages WHERE id=?', [$id])], 201);
                }
            }

            // --- حمل ---
            if (($seg[1] ?? null) === 'shipments') {
                if ($method === 'GET' && count($seg) === 2) {
                    $rows = array_values(array_filter($this->qa('SELECT * FROM shipments ORDER BY id DESC'), function ($sh) use ($user) {
                        $d = $this->q('SELECT * FROM deals WHERE id=?', [(int) $sh['deal_id']]);
                        return ($user['role'] ?? '') === 'logistics' || ($d && $this->canAccessDeal($user, $d));
                    }));
                    return $this->ok(['shipments' => $rows]);
                }
                if ($method === 'POST' && count($seg) === 2) {
                    $denied = $this->need($user, 'logistics', 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $deal = $this->q('SELECT * FROM deals WHERE id=?', [(int) ($body['deal_id'] ?? 0)]);
                    if (!$deal) {
                        return $this->fail(404, 'معامله یافت نشد.');
                    }
                    $id = $this->qr(
                        'INSERT INTO shipments(deal_id,mode,origin,destination,incoterm,status,etd,eta,created_at) VALUES(?,?,?,?,?,?,?,?,?)',
                        [
                            (int) $deal['id'], $body['mode'] ?? 'sea', $body['origin'] ?? null, $body['destination'] ?? null,
                            $body['incoterm'] ?? null, 'planning', $body['etd'] ?? null, $body['eta'] ?? null, nowIso(),
                        ],
                    )['id'];
                    $this->audit((int) $user['id'], 'shipment_create', 'shipment', $id, ['deal_id' => (int) $deal['id']]);
                    return $this->ok(['shipment' => $this->q('SELECT * FROM shipments WHERE id=?', [$id])], 201);
                }
                $shipment = $this->q('SELECT * FROM shipments WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$shipment) {
                    return $this->fail(404, 'محموله یافت نشد.');
                }
                $deal = $this->q('SELECT * FROM deals WHERE id=?', [(int) $shipment['deal_id']]);
                if ($method === 'GET' && count($seg) === 3) {
                    if (!$deal || (!$this->canAccessDeal($user, $deal) && ($user['role'] ?? '') !== 'logistics')) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    return $this->ok([
                        'shipment' => $shipment,
                        'events' => $this->qa('SELECT * FROM shipment_events WHERE shipment_id=? ORDER BY id', [(int) $shipment['id']]),
                        'documents' => $this->qa('SELECT * FROM shipment_documents WHERE shipment_id=? ORDER BY id', [(int) $shipment['id']]),
                    ]);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'events') {
                    $denied = $this->need($user, 'logistics', 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $id = $this->qr(
                        'INSERT INTO shipment_events(shipment_id,event,location,occurred_at,note,created_at) VALUES(?,?,?,?,?,?)',
                        [
                            (int) $shipment['id'], $body['event'] ?? 'update', $body['location'] ?? null,
                            $body['occurred_at'] ?? nowIso(), $body['note'] ?? null, nowIso(),
                        ],
                    )['id'];
                    $statusMap = ['loaded' => 'loaded', 'departed' => 'departed', 'customs' => 'customs', 'delivered' => 'delivered', 'arrived' => 'in_transit'];
                    if (isset($statusMap[$body['event'] ?? ''])) {
                        $this->qr('UPDATE shipments SET status=? WHERE id=?', [$statusMap[$body['event']], (int) $shipment['id']]);
                    }
                    return $this->ok(['event' => $this->q('SELECT * FROM shipment_events WHERE id=?', [$id])], 201);
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'documents') {
                    $denied = $this->need($user, 'logistics', 'broker', 'admin', 'supplier');
                    if ($denied) {
                        return $denied;
                    }
                    $id = $this->qr(
                        'INSERT INTO shipment_documents(shipment_id,type,number,status,created_at) VALUES(?,?,?,?,?)',
                        [(int) $shipment['id'], $body['type'] ?? 'bl', $body['number'] ?? null, 'pending', nowIso()],
                    )['id'];
                    return $this->ok(['document' => $this->q('SELECT * FROM shipment_documents WHERE id=?', [$id])], 201);
                }
            }

            // --- اختلاف و امتیاز ---
            if (($seg[1] ?? null) === 'disputes') {
                if ($method === 'GET' && count($seg) === 2) {
                    $rows = array_values(array_filter($this->qa('SELECT * FROM disputes ORDER BY id DESC'), function ($d) use ($user) {
                        if ($this->isBroker($user) || ($user['role'] ?? '') === 'arbitrator') {
                            return true;
                        }
                        $deal = $this->q('SELECT * FROM deals WHERE id=?', [(int) $d['deal_id']]);
                        return $deal && $this->canAccessDeal($user, $deal);
                    }));
                    return $this->ok(['disputes' => $rows]);
                }
                if ($method === 'POST' && count($seg) === 2) {
                    $deal = $this->q('SELECT * FROM deals WHERE id=?', [(int) ($body['deal_id'] ?? 0)]);
                    if (!$deal) {
                        return $this->fail(404, 'معامله یافت نشد.');
                    }
                    if (!$this->canAccessDeal($user, $deal)) {
                        return $this->fail(403, 'دسترسی کافی ندارید.');
                    }
                    $id = $this->tx(function () use ($deal, $body, $user) {
                        $did = $this->qr(
                            'INSERT INTO disputes(deal_id,opened_by,reason,amount,status,created_at) VALUES(?,?,?,?,?,?)',
                            [(int) $deal['id'], (int) $user['id'], $body['reason'] ?? 'اختلاف', $body['amount'] ?? null, 'open', nowIso()],
                        )['id'];
                        $this->qr("UPDATE deals SET status='disputed' WHERE id=?", [(int) $deal['id']]);
                        return $did;
                    });
                    $this->audit((int) $user['id'], 'dispute_open', 'dispute', $id, ['deal_id' => (int) $deal['id']]);
                    $this->notifyBrokers('dispute_open', 'اختلاف جدید ثبت شد');
                    return $this->ok(['dispute' => $this->q('SELECT * FROM disputes WHERE id=?', [$id])], 201);
                }
                $dispute = $this->q('SELECT * FROM disputes WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$dispute) {
                    return $this->fail(404, 'اختلاف یافت نشد.');
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'resolve') {
                    $denied = $this->need($user, 'arbitrator', 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    $this->qr(
                        "UPDATE disputes SET status='resolved', resolution=?, resolved_at=? WHERE id=?",
                        [(string) ($body['resolution'] ?? ''), nowIso(), (int) $dispute['id']],
                    );
                    $this->qr("UPDATE deals SET status='signed' WHERE id=? AND status='disputed'", [(int) $dispute['deal_id']]);
                    $this->audit((int) $user['id'], 'dispute_resolve', 'dispute', (int) $dispute['id'], []);
                    return $this->ok(['dispute' => $this->q('SELECT * FROM disputes WHERE id=?', [(int) $dispute['id']])]);
                }
                if ($method === 'GET' && count($seg) === 3) {
                    return $this->ok(['dispute' => $dispute]);
                }
            }
            if ($method === 'POST' && ($seg[1] ?? null) === 'ratings') {
                $deal = $this->q('SELECT * FROM deals WHERE id=?', [(int) ($body['deal_id'] ?? 0)]);
                if (!$deal) {
                    return $this->fail(404, 'معامله یافت نشد.');
                }
                $score = (int) ($body['score'] ?? 0);
                if (!($score >= 1 && $score <= 5)) {
                    return $this->fail(422, 'امتیاز باید بین ۱ تا ۵ باشد.');
                }
                $myParty = null;
                foreach ($this->qa('SELECT company_id FROM deal_parties WHERE deal_id=?', [(int) $deal['id']]) as $p) {
                    if ($this->isMember($user, $p['company_id'])) {
                        $myParty = $p;
                        break;
                    }
                }
                if (!$myParty) {
                    return $this->fail(403, 'فقط طرف معامله می‌تواند امتیاز ثبت کند.');
                }
                $id = $this->qr(
                    'INSERT INTO ratings(deal_id,rater_company_id,ratee_company_id,score,comment,created_at) VALUES(?,?,?,?,?,?)',
                    [(int) $deal['id'], (int) $myParty['company_id'], $body['ratee_company_id'] ?? null, $score, $body['comment'] ?? null, nowIso()],
                )['id'];
                $avgRow = $this->q('SELECT AVG(score) AS a FROM ratings WHERE ratee_company_id=?', [$body['ratee_company_id'] ?? null]);
                $avg = (float) ($avgRow['a'] ?? 0);
                $this->qr('UPDATE companies SET trust_score=? WHERE id=?', [(int) round($avg * 20), $body['ratee_company_id'] ?? null]);
                return $this->ok(['rating' => $this->q('SELECT * FROM ratings WHERE id=?', [$id])], 201);
            }

            // --- بینامی: افشای هویت ---
            if (($seg[1] ?? null) === 'anonymity') {
                $map = $this->q('SELECT * FROM anonymity_map WHERE id=?', [(int) ($seg[2] ?? 0)]);
                if (!$map) {
                    return $this->fail(404, 'رکورد بینامی یافت نشد.');
                }
                if ($method === 'POST' && ($seg[3] ?? null) === 'reveal') {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    if (trim((string) ($body['reason'] ?? '')) === '') {
                        return $this->fail(422, 'افشای هویت بدون دلیل مجاز نیست.');
                    }
                    $second = $this->q('SELECT * FROM users WHERE id=?', [(int) ($body['second_approver_id'] ?? 0)]);
                    if (!$second || (int) $second['id'] === (int) $user['id']) {
                        return $this->fail(422, 'افشای هویت باید با تأیید دوم نفر متفاوت انجام شود.');
                    }
                    $this->qr('INSERT INTO anonymity_access_logs(map_id,user_id,action,reason,created_at) VALUES(?,?,?,?,?)',
                        [(int) $map['id'], (int) $user['id'], 'reveal', $body['reason'], nowIso()]);
                    $this->qr('INSERT INTO anonymity_access_logs(map_id,user_id,action,reason,created_at) VALUES(?,?,?,?,?)',
                        [(int) $map['id'], (int) $second['id'], 'reveal_approved_by', $body['reason'], nowIso()]);
                    $this->audit((int) $user['id'], 'identity_reveal', 'anonymity_map', (int) $map['id'], ['second_approver_id' => (int) $second['id']]);
                    return $this->ok(['company' => $this->q('SELECT * FROM companies WHERE id=?', [(int) $map['company_id']])]);
                }
                if ($method === 'GET' && ($seg[3] ?? null) === 'access-logs') {
                    $denied = $this->need($user, 'broker', 'admin');
                    if ($denied) {
                        return $denied;
                    }
                    return $this->ok(['logs' => $this->qa('SELECT * FROM anonymity_access_logs WHERE map_id=? ORDER BY id', [(int) $map['id']])]);
                }
            }

            // --- بلاک‌لیست ---
            if ($method === 'POST' && ($seg[1] ?? null) === 'blocklist') {
                $denied = $this->need($user, 'compliance', 'broker', 'admin');
                if ($denied) {
                    return $denied;
                }
                $id = $this->qr(
                    'INSERT INTO blocklist(company_id,reason,severity,ends_at,created_at) VALUES(?,?,?,?,?)',
                    [$body['company_id'] ?? null, $body['reason'] ?? '', $body['severity'] ?? 'watch', $body['ends_at'] ?? null, nowIso()],
                )['id'];
                return $this->ok(['block' => $this->q('SELECT * FROM blocklist WHERE id=?', [$id])], 201);
            }

            // --- کاربران (برای انتخاب تأییدکنندهٔ دوم و نمایش نام‌ها) ---
            if ($method === 'GET' && ($seg[1] ?? null) === 'users') {
                $denied = $this->need($user, 'finance', 'broker', 'admin', 'compliance', 'arbitrator');
                if ($denied) {
                    return $denied;
                }
                return $this->ok(['users' => $this->qa('SELECT id,name,email,role FROM users ORDER BY id')]);
            }

            // --- داشبورد کارگزار ---
            if ($method === 'GET' && ($seg[1] ?? null) === 'dashboard' && ($seg[2] ?? null) === 'broker') {
                $denied = $this->need($user, 'broker', 'admin');
                if ($denied) {
                    return $denied;
                }
                $funnel = ['draft' => 0, 'published' => 0, 'collecting' => 0, 'closed' => 0];
                foreach ($this->qa('SELECT status, COUNT(*) AS c FROM rfqs GROUP BY status') as $r) {
                    $funnel[$r['status']] = (int) $r['c'];
                }
                $cnt = fn (string $sql) => (int) ($this->q($sql)['c'] ?? 0);
                return $this->ok([
                    'funnel' => $funnel,
                    'tasks' => [
                        'quotes_pending_approval' => $cnt("SELECT COUNT(*) AS c FROM quotes WHERE status='pending_approval'"),
                        'contracts_pending_signature' => $cnt("SELECT COUNT(*) AS c FROM contracts WHERE status='pending_signature'"),
                        'contracts_draft' => $cnt("SELECT COUNT(*) AS c FROM contracts WHERE status='draft'"),
                        'rfqs_without_quotes' => $cnt("SELECT COUNT(*) AS c FROM rfqs WHERE status IN ('published','collecting') AND id NOT IN (SELECT rfq_id FROM quotes)"),
                        'open_disputes' => $cnt("SELECT COUNT(*) AS c FROM disputes WHERE status='open'"),
                    ],
                    'recent_rfqs' => $this->qa('SELECT * FROM rfqs ORDER BY id DESC LIMIT 10'),
                ]);
            }

            // --- اعلان‌ها و حسابرسی ---
            if ($method === 'GET' && ($seg[1] ?? null) === 'notifications') {
                return $this->ok(['notifications' => $this->qa(
                    'SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50',
                    [(int) $user['id']],
                )]);
            }
            if ($method === 'POST' && ($seg[1] ?? null) === 'notifications' && ($seg[3] ?? null) === 'read') {
                $this->qr('UPDATE notifications SET read_at=? WHERE id=? AND user_id=?', [nowIso(), (int) ($seg[2] ?? 0), (int) $user['id']]);
                return $this->ok(['ok' => true]);
            }
            if ($method === 'GET' && ($seg[1] ?? null) === 'audit') {
                $denied = $this->need($user, 'broker', 'admin');
                if ($denied) {
                    return $denied;
                }
                return $this->ok(['logs' => $this->qa('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 100')]);
            }

            return $this->fail(404, 'مسیر یافت نشد.');
        } catch (Throwable $err) {
            error_log('[api] error: ' . $err->getMessage());
            $payload = ['error' => 'خطای داخلی سرور'];
            if (getenv('B2B_DEBUG') === '1') {
                $payload['detail'] = $err->getMessage();
            }
            return ['status' => 500, 'body' => $payload];
        }
    }

    private function myCompanies(array $user): array
    {
        $ids = $this->companyIdsOf($user['id']);
        if (!$ids) {
            return [];
        }
        return $this->qa("SELECT * FROM companies WHERE id IN ({$this->inList($ids)})", $ids);
    }

    private function rfqItems($rfqId): array
    {
        return array_map(fn ($i) => array_merge($i, ['spec' => $this->pj($i['spec_json'] ?? null, [])]),
            $this->qa('SELECT * FROM rfq_items WHERE rfq_id=? ORDER BY sort, id', [(int) $rfqId]));
    }

    private function rfqFull($rfqId): array
    {
        return array_merge($this->q('SELECT * FROM rfqs WHERE id=?', [(int) $rfqId]) ?? [], ['items' => $this->rfqItems($rfqId)]);
    }

    private function runMatching(array $rfq): array
    {
        $items = $this->rfqItems($rfq['id']);
        $requiredQty = 0.0;
        foreach ($items as $i) {
            $requiredQty += (float) ($i['quantity'] ?? 0);
        }
        $specKeys = [];
        foreach ($items as $i) {
            foreach (($i['spec'] ?? []) as $k => $_v) {
                $specKeys[$k] = true;
            }
        }
        $specKeys = array_keys($specKeys);
        $blocked = [];
        foreach ($this->qa(
            "SELECT company_id FROM blocklist WHERE severity IN ('conditional','banned') AND (ends_at IS NULL OR ends_at >= ?)",
            [nowIso()],
        ) as $r) {
            $blocked[(int) $r['company_id']] = true;
        }
        $companies = $this->qa('SELECT * FROM companies');
        $created = [];
        $rejected = [];

        $this->tx(function () use ($rfq, $companies, $blocked, $requiredQty, $specKeys, &$created, &$rejected) {
            $this->qr("DELETE FROM matches WHERE rfq_id=? AND status='candidate'", [(int) $rfq['id']]);
            foreach ($companies as $company) {
                $product = !empty($rfq['category_id'])
                    ? $this->q("SELECT * FROM products WHERE company_id=? AND category_id=? AND status='active' ORDER BY id LIMIT 1", [(int) $company['id'], (int) $rfq['category_id']])
                    : null;
                $capacity = !empty($rfq['category_id'])
                    ? $this->q('SELECT * FROM capacities WHERE company_id=? AND category_id=?', [(int) $company['id'], (int) $rfq['category_id']])
                    : null;
                $certRow = $product ? $this->q('SELECT COUNT(*) AS c FROM product_certificates WHERE product_id=?', [(int) $product['id']]) : null;
                $certCount = $certRow ? (int) $certRow['c'] : 0;
                $profileFilled = 0;
                foreach (['legal_name', 'national_id', 'trade_license_no', 'tax_id'] as $f) {
                    if (!empty($company[$f] ?? null)) {
                        $profileFilled++;
                    }
                }
                $result = computeMatch($rfq, $company, [
                    'product' => $product,
                    'certCount' => $certCount,
                    'capacityFree' => $capacity ? (float) $capacity['capacity_monthly'] - (float) $capacity['used_monthly'] : null,
                    'blocked' => isset($blocked[(int) $company['id']]),
                    'requiredQty' => $requiredQty,
                    'specKeys' => $specKeys,
                    'profileFilled' => $profileFilled,
                ]);
                if (!$result['hardPass']) {
                    $rejected[] = [
                        'company_id' => (int) $company['id'],
                        'company_name' => $company['name'],
                        'reasons' => $result['hardReasons'],
                    ];
                    continue;
                }
                $id = $this->qr(
                    'INSERT INTO matches(rfq_id,company_id,hard_pass,score,status,reasons_json,created_at) VALUES(?,?,?,?,?,?,?)',
                    [(int) $rfq['id'], (int) $company['id'], 1, $result['score'], 'candidate',
                     json_encode($result['reasons'], JSON_UNESCAPED_UNICODE), nowIso()],
                )['id'];
                $created[] = ['id' => $id, 'company_id' => (int) $company['id'], 'score' => $result['score']];
            }
            usort($created, static fn ($a, $b) => $b['score'] <=> $a['score']);
            foreach ($created as $idx => $m) {
                $this->qr('UPDATE matches SET rank=? WHERE id=?', [$idx + 1, $m['id']]);
            }
        });

        $matches = array_map(function ($m) {
            $co = $this->q('SELECT name FROM companies WHERE id=?', [(int) $m['company_id']]);
            return array_merge($m, [
                'reasons' => $this->pj($m['reasons_json'] ?? null, []),
                'supplier_name' => $co['name'] ?? null,
            ]);
        }, $this->qa('SELECT * FROM matches WHERE rfq_id=? ORDER BY rank', [(int) $rfq['id']]));

        $this->audit(null, 'matching_run', 'rfq', (int) $rfq['id'], ['candidates' => count($matches)]);
        return [
            'matches' => $matches,
            'rejected' => $rejected,
            'candidate_count' => count($matches),
            'single_source_risk' => count($matches) < 3,
        ];
    }

    private function contractNumber(string $prefix): string
    {
        do {
            $n = 'CTR-' . $prefix . '-' . gmdate('Y') . '-' . random_int(100000, 999999);
        } while ($this->q('SELECT id FROM contracts WHERE contract_number=?', [$n]));
        return $n;
    }

    private function buildBackToBack(array $user, array $deal): array
    {
        $existingSupply = $this->contractOfParty($deal['id'], 'supply');
        $existingSale = $this->contractOfParty($deal['id'], 'sale');
        if ($existingSupply && $existingSale) {
            return ['supply' => $existingSupply, 'sale' => $existingSale, 'idempotent' => true];
        }
        $supplier = $this->dealParty($deal['id'], 'supplier');
        $buyer = $this->dealParty($deal['id'], 'buyer');
        if (!$supplier || !$buyer) {
            return $this->fail(422, 'معامله باید طرف تأمین‌کننده و خریدار داشته باشد.');
        }
        $quote = !empty($deal['quote_id']) ? $this->q('SELECT * FROM quotes WHERE id=?', [(int) $deal['quote_id']]) : null;
        $rfq = !empty($deal['rfq_id']) ? $this->q('SELECT * FROM rfqs WHERE id=?', [(int) $deal['rfq_id']]) : null;
        $qty = 0.0;
        if ($quote) {
            $row = $this->q('SELECT COALESCE(SUM(quantity),0) AS s FROM quote_items WHERE quote_id=?', [(int) $quote['id']]);
            $qty = (float) ($row['s'] ?? 0);
        }

        $supplyPayload = [
            'party_role' => 'supply',
            'amount' => (float) ($deal['buy_price'] ?? 0),
            'currency' => $deal['currency'] ?? null,
            'quantity' => $qty,
            'supplier_company_id' => (int) $supplier['company_id'],
            'incoterm' => $quote['incoterm'] ?? null,
            'payment_terms' => $quote['payment_terms'] ?? null,
        ];
        $salePayload = [
            'party_role' => 'sale',
            'amount' => (float) ($deal['sell_price'] ?? 0),
            'currency' => $deal['currency'] ?? null,
            'quantity' => $qty,
            'buyer_company_id' => (int) $buyer['company_id'],
            'incoterm' => $quote['incoterm'] ?? ($rfq['incoterm'] ?? null),
            'payment_terms' => $rfq['payment_terms'] ?? null,
        ];

        $ids = $this->tx(function () use ($deal, $existingSupply, $existingSale, $supplyPayload, $salePayload, $user) {
            $mk = function (string $partyRole, string $prefix, string $title, array $payload) use ($deal, $user): int {
                $cid = $this->qr(
                    'INSERT INTO contracts(deal_id,party_role,contract_number,title,status,current_version,created_at) VALUES(?,?,?,?,?,?,?)',
                    [(int) $deal['id'], $partyRole, $this->contractNumber($prefix), $title, 'draft', 1, nowIso()],
                )['id'];
                $this->qr(
                    'INSERT INTO contract_versions(contract_id,version,payload_json,hash,created_by,created_at) VALUES(?,?,?,?,?,?)',
                    [$cid, 1, json_encode($payload, JSON_UNESCAPED_UNICODE), payloadHash($payload), (int) $user['id'], nowIso()],
                );
                return $cid;
            };
            return [
                'supplyId' => $existingSupply ? (int) $existingSupply['id'] : $mk('supply', 'SUP', 'قرارداد تأمین — ' . ($deal['title'] ?? ''), $supplyPayload),
                'saleId' => $existingSale ? (int) $existingSale['id'] : $mk('sale', 'SALE', 'قرارداد فروش — ' . ($deal['title'] ?? ''), $salePayload),
            ];
        });
        $this->audit((int) $user['id'], 'contracts_build', 'deal', (int) $deal['id'], []);
        return [
            'supply' => $this->q('SELECT * FROM contracts WHERE id=?', [$ids['supplyId']]),
            'sale' => $this->q('SELECT * FROM contracts WHERE id=?', [$ids['saleId']]),
            'warnings' => detectContractMismatch($supplyPayload, $salePayload),
        ];
    }

    private function openEscrow(array $user, array $deal, array $body): array
    {
        $existing = $this->q('SELECT * FROM escrows WHERE deal_id=?', [(int) $deal['id']]);
        if ($existing) {
            return ['escrow' => $existing, 'idempotent' => true];
        }
        $amount = (array_key_exists('amount_minor', $body) && $body['amount_minor'] !== null)
            ? (int) (float) $body['amount_minor']
            : (int) round(((float) ($deal['sell_price'] ?? 0)) * 100);
        $currency = (string) ($body['currency'] ?? $deal['currency'] ?? 'IRT');
        $escrowId = $this->tx(function () use ($deal, $amount, $currency) {
            $id = $this->qr(
                'INSERT INTO escrows(deal_id,currency,amount,held_amount,released_amount,status,created_at) VALUES(?,?,?,?,?,?,?)',
                [(int) $deal['id'], $currency, $amount, 0, 0, 'open', nowIso()],
            )['id'];
            foreach (splitEscrow($amount) as $m) {
                $this->qr(
                    'INSERT INTO escrow_milestones(escrow_id,name,amount,trigger_event,status) VALUES(?,?,?,?,?)',
                    [$id, $m['name'], $m['amount'], $m['trigger_event'], 'pending'],
                );
            }
            return $id;
        });
        $this->audit((int) $user['id'], 'escrow_open', 'escrow', $escrowId, ['amount' => $amount, 'currency' => $currency]);
        return ['escrow' => $this->q('SELECT * FROM escrows WHERE id=?', [$escrowId])];
    }

    private function threadParticipant(array $user, array $thread): bool
    {
        if ($this->isBroker($user)) {
            return true;
        }
        $companyId = null;
        if (!empty($thread['deal_id'])) {
            $role = (($thread['party_role'] ?? '') === 'supplier') ? 'supplier' : 'buyer';
            $party = $this->dealParty($thread['deal_id'], $role);
            $companyId = $party ? (int) $party['company_id'] : null;
        } elseif (!empty($thread['rfq_id'])) {
            $rfq = $this->q('SELECT * FROM rfqs WHERE id=?', [(int) $thread['rfq_id']]);
            if ($rfq && (($thread['party_role'] ?? '') === 'supplier')) {
                foreach ($this->companyIdsOf($user['id']) as $cid) {
                    if ($this->q('SELECT id FROM invitations WHERE rfq_id=? AND company_id=?', [(int) $rfq['id'], $cid])) {
                        return true;
                    }
                }
                return false;
            }
            if ($rfq) {
                $companyId = (int) $rfq['buyer_company_id'];
            }
        }
        return $companyId ? $this->isMember($user, $companyId) : false;
    }
}

/** نقطهٔ ورود API (معادل createApi().handle در نسخهٔ Node). */
function apiHandle(PDO $db, string $method, string $path, array $query, array $body, ?array $user): array
{
    $otp = getenv('B2B_DEMO_OTP');
    if ($otp === false || $otp === '') {
        $otp = '123456';
    }
    $api = new TradeApi($db, $otp);
    return $api->handle($method, $path, $query, $body, $user);
}
