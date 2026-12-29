<?php
// تست‌های خودکار نسخهٔ هاست (PHP خالص) — اجرا: php tests/run-tests.php
// سه بخش: واحد دامنه، جریان کامل API، و شبیه‌سازی HTTP از طریق کنترلر جلویی (index.php).

declare(strict_types=1);

require_once __DIR__ . '/../index.php';

$PASS = 0;
$FAIL = 0;
$FAILURES = [];

function check(string $name, bool $cond, string $extra = ''): void
{
    global $PASS, $FAIL, $FAILURES;
    if ($cond) {
        $PASS++;
        echo "PASS  {$name}\n";
    } else {
        $FAIL++;
        $FAILURES[] = $name;
        echo "FAIL  {$name}" . ($extra !== '' ? "  -- {$extra}" : '') . "\n";
    }
}

function feq($a, $b): bool
{
    return abs(((float) $a) - ((float) $b)) < 0.005;
}

// ============================================================ بخش A: دامنه
echo "--- A: domain unit ---\n";

$split = splitEscrow(1000000);
check('A1 splitEscrow amounts', array_column($split, 'amount') === [300000, 400000, 200000, 100000], json_encode(array_column($split, 'amount')));
check('A2 splitEscrow odd sum exact', array_sum(array_column(splitEscrow(999983), 'amount')) === 999983);

$lc = landedCost(['unit_price' => 100, 'quantity' => 2, 'currency' => 'USD'], ['duty_rate' => 0.05]);
check('A3 landedCost lines', feq($lc['lines']['goods'], 100) && feq($lc['lines']['duty'], 5.0), json_encode($lc['lines']));
check('A4 landedCost totals', feq($lc['unit_landed'], 105) && feq($lc['total_landed'], 210));

$ranked = rankByLanded([
    ['quote' => ['unit_price' => 210, 'quantity' => 1, 'currency' => 'USD']],
    ['quote' => ['unit_price' => 100, 'quantity' => 1, 'currency' => 'USD']],
    ['quote' => ['unit_price' => 200, 'quantity' => 1, 'currency' => 'USD']],
]);
check('A5 rankByLanded order', feq($ranked[0]['landed']['unit_landed'], 100) && feq($ranked[2]['landed']['unit_landed'], 210));
check('A6 anomaly_low flag', $ranked[0]['anomaly_low'] === true && $ranked[1]['anomaly_low'] === false);

check('A7 sanitizeText persian phone', sanitizeText('تماس ۰۹۱۲۳۴۵۶۷۸۹')['flagged'] === true);
check('A8 sanitizeText email', sanitizeText('ایمیل user@mail.com است')['flagged'] === true);
check('A9 sanitizeText clean text', sanitizeText('سلام، وضعیت بار؟')['flagged'] === false);

$hard = computeMatch(['category_id' => 1, 'hs_code_id' => '720810'], ['verification_status' => 'pending', 'country' => 'IR', 'trust_score' => 50]);
check('A10 computeMatch hard fail unverified', $hard['hardPass'] === false && str_contains($hard['hardReasons'][0], 'احراز'));

$okMatch = computeMatch(
    ['category_id' => 1, 'hs_code_id' => '720810'],
    ['verification_status' => 'verified', 'country' => 'IR', 'trust_score' => 80],
    [
        'product' => ['category_id' => 1, 'hs_code_id' => '720810', 'title' => 'ورق DX51 grade', 'description' => 'thickness 0.5', 'lead_time_days' => 20],
        'certCount' => 2, 'capacityFree' => 500, 'requiredQty' => 100,
        'specKeys' => ['grade', 'thickness', 'standard'], 'profileFilled' => 4,
    ],
);
check('A11 computeMatch pass + 8 factors', $okMatch['hardPass'] === true && count($okMatch['reasons']) === 8 && $okMatch['score'] > 0, (string) $okMatch['score']);

check('A12 payloadHash key-order stable', payloadHash(['b' => 1, 'a' => 2]) === payloadHash(['a' => 2, 'b' => 1]));
check('A13 payloadHash sha256 format', (bool) preg_match('/^[0-9a-f]{64}$/', payloadHash(['x' => 1])));

$mm = detectContractMismatch(
    ['quantity' => 100, 'currency' => 'USD', 'amount' => 100],
    ['quantity' => 90, 'currency' => 'EUR', 'amount' => 50],
);
check('A14 mismatch warnings', count($mm) === 3, json_encode($mm, JSON_UNESCAPED_UNICODE));

check('A15 public code format', (bool) preg_match('/^SUP-[A-Z0-9]{4}$/', generatePublicCode()));
check('A16 quote number format', (bool) preg_match('/^Q-\d{4}-\d{6}$/', generateQuoteNumber()));

$draft = suggestQuoteDraft(['price_min' => 100, 'price_max' => 200, 'lead_time_days' => 10, 'currency' => 'USD'], ['id' => 7, 'quantity' => 5]);
check('A17 suggestQuoteDraft midpoint', feq($draft['unit_price'], 150) && $draft['rfq_item_id'] === 7);

// ============================================================ بخش B: جریان API
echo "--- B: api flow ---\n";

$db = dbConnect(':memory:');
dbInit($db);

$userByEmail = static function (string $email) use ($db): ?array {
    return dbGet($db, 'SELECT * FROM users WHERE email=?', [$email]);
};
$companyOf = static function (?array $user) use ($db): ?int {
    if (!$user) {
        return null;
    }
    $row = dbGet($db, 'SELECT company_id FROM company_members WHERE user_id=? ORDER BY company_id', [(int) $user['id']]);
    return $row ? (int) $row['company_id'] : null;
};
$req = static function (string $method, string $path, array $body, ?array $user) use ($db): array {
    return apiHandle($db, $method, $path, [], $body, $user);
};

// ورود همهٔ حساب‌های نمایشی
$demoEmails = ['admin@demo.ir', 'broker@demo.ir', 'buyer@demo.ir', 'buyer2@demo.ir', 'supplier@demo.ir',
    'supplier2@demo.ir', 'supplier3@demo.ir', 'supplier4@demo.ir', 'supplier5@demo.ir', 'supplier6@demo.ir',
    'finance@demo.ir', 'compliance@demo.ir', 'logistics@demo.ir', 'arbitrator@demo.ir'];
$allLogin = true;
foreach ($demoEmails as $em) {
    $r = $req('POST', '/api/auth/login', ['email' => $em, 'password' => 'demo1234'], null);
    if ($r['status'] !== 200 || empty($r['body']['token'])) {
        $allLogin = false;
        echo "  login failed for {$em}: " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
check('B1 login all 14 demo accounts', $allLogin);

$bad = $req('POST', '/api/auth/login', ['email' => 'broker@demo.ir', 'password' => 'wrong'], null);
check('B2 login wrong password 401', $bad['status'] === 401);

$noAuth = $req('GET', '/api/auth/me', [], null);
check('B3 me without token 401 persian', $noAuth['status'] === 401 && str_contains($noAuth['body']['error'], 'وارد شوید'));

$broker = $userByEmail('broker@demo.ir');
$buyer = $userByEmail('buyer@demo.ir');
$finance = $userByEmail('finance@demo.ir');
$logistics = $userByEmail('logistics@demo.ir');
$arbitrator = $userByEmail('arbitrator@demo.ir');
$admin = $userByEmail('admin@demo.ir');
$steel1User = $userByEmail('supplier@demo.ir');
$steel2User = $userByEmail('supplier3@demo.ir');
$steel3User = $userByEmail('supplier4@demo.ir');
$steel1Co = $companyOf($steel1User);
$steel2Co = $companyOf($steel2User);
$steel3Co = $companyOf($steel3User);
$buyerCo = $companyOf($buyer);

$rfqRow = dbGet($db, 'SELECT * FROM rfqs ORDER BY id DESC');
$rfqId = (int) $rfqRow['id'];
$itemRow = dbGet($db, 'SELECT id FROM rfq_items WHERE rfq_id=? ORDER BY sort, id', [$rfqId]);
$rfqItemId = (int) $itemRow['id'];

$me = $req('GET', '/api/auth/me', [], $buyer);
check('B4 me returns buyer companies', $me['status'] === 200 && count($me['body']['companies']) >= 1);

$matchRes = $req('POST', "/api/rfqs/{$rfqId}/matching/run", [], $broker);
check('B5 matching candidates = 3', ($matchRes['body']['candidate_count'] ?? -1) === 3, json_encode($matchRes['body']['candidate_count'] ?? null));
check('B6 matching rejected includes pending supplier', collectHasCompany($matchRes['body']['rejected'] ?? [], 'تأمین‌کننده تازه‌ثبت'));

$matches = $matchRes['body']['matches'];
foreach ($matches as $m) {
    $req('POST', "/api/matches/{$m['id']}/invite", ['message' => 'لطفاً پیشنهاد دهید'], $broker);
}
$inv = $req('GET', '/api/invitations', [], $steel1User);
check('B7 invitations visible to supplier', $inv['status'] === 200 && count($inv['body']['invitations']) >= 1);

$submitQuote = static function (?array $user, $companyId, float $price) use ($req, $rfqId, $rfqItemId): array {
    return $req('POST', '/api/quotes', [
        'rfq_id' => $rfqId, 'company_id' => $companyId, 'unit_price' => $price, 'currency' => 'USD',
        'items' => [['rfq_item_id' => $rfqItemId, 'quantity' => 100, 'unit_price' => $price]],
    ], $user);
};
$q1 = $submitQuote($steel1User, $steel1Co, 1180);
$q2 = $submitQuote($steel2User, $steel2Co, 1240);
$q3 = $submitQuote($steel3User, $steel3Co, 1300);
check('B8 quotes submitted', $q1['status'] === 201 && $q2['status'] === 201 && $q3['status'] === 201,
    json_encode([$q1['status'], $q2['status'], $q3['status']]));

$preBuyer = $req('GET', "/api/rfqs/{$rfqId}/quotes/buyer", [], $buyer);
check('B9 buyer listing hidden before 3 approvals', ($preBuyer['body']['revealed'] ?? true) === false);

foreach ([$q1, $q2, $q3] as $q) {
    $req('POST', "/api/quotes/{$q['body']['quote']['id']}/approve", [], $broker);
}
$buyerList = $req('GET', "/api/rfqs/{$rfqId}/quotes/buyer", [], $buyer);
$qs = $buyerList['body']['quotes'] ?? [];
check('B10 buyer listing revealed with 3 anonymized quotes', ($buyerList['body']['revealed'] ?? false) === true && count($qs) === 3);
$jsonList = json_encode($qs, JSON_UNESCAPED_UNICODE);
check('B11 anonymity: no supplier names leaked', !str_contains($jsonList, 'فولاد گستر') && !str_contains($jsonList, 'نورد فولاد'));
check('B12 supplier codes present', count($qs) === 3 && str_starts_with((string) $qs[0]['supplier_code'], 'SUP-'));

$cmp = $req('POST', "/api/rfqs/{$rfqId}/compare", [], $buyer);
$rows = $cmp['body']['rows'] ?? [];
check('B13 compare cheapest first', count($rows) === 3 && feq($rows[0]['unit_price'], 1180) && feq($rows[2]['unit_price'], 1300),
    json_encode(array_column($rows, 'unit_price')));

$winnerQuoteId = (int) $q1['body']['quote']['id'];
$dealRes = $req('POST', '/api/deals', ['rfq_id' => $rfqId, 'quote_id' => $winnerQuoteId], $broker);
$deal = $dealRes['body']['deal'] ?? null;
check('B14 deal created B2B prices', $dealRes['status'] === 201 && $deal && feq($deal['buy_price'], 118000) && feq($deal['sell_price'], 126260) && feq($deal['margin'], 8260),
    json_encode($deal, JSON_UNESCAPED_UNICODE));
$dealId = (int) $deal['id'];

$buyerDealView = $req('GET', "/api/deals/{$dealId}", [], $buyer);
check('B15 buyer cannot see buy price/margin', !array_key_exists('buy_price', $buyerDealView['body']['deal']) && !array_key_exists('margin', $buyerDealView['body']['deal']));
$supplierDealView = $req('GET', "/api/deals/{$dealId}", [], $steel1User);
check('B16 supplier cannot see sell price/margin', !array_key_exists('sell_price', $supplierDealView['body']['deal']) && !array_key_exists('margin', $supplierDealView['body']['deal']));

$built = $req('POST', "/api/deals/{$dealId}/contracts/build", [], $broker);
$supplyId = (int) ($built['body']['supply']['id'] ?? 0);
$saleId = (int) ($built['body']['sale']['id'] ?? 0);
check('B17 back-to-back contracts built', $supplyId > 0 && $saleId > 0 && ($built['body']['warnings'] ?? ['x']) === []);

$wrongOtp = $req('POST', "/api/contracts/{$supplyId}/sign", ['company_id' => $steel1Co, 'otp_code' => '000000'], $steel1User);
check('B18 sign with wrong OTP rejected', $wrongOtp['status'] === 401);
$sign1 = $req('POST', "/api/contracts/{$supplyId}/sign", ['company_id' => $steel1Co, 'otp_code' => '123456'], $steel1User);
$sign2 = $req('POST', "/api/contracts/{$saleId}/sign", ['company_id' => $buyerCo, 'otp_code' => '123456'], $buyer);
check('B19 both contracts signed', $sign1['status'] === 201 && $sign2['status'] === 201);
$dealAfter = $req('GET', "/api/deals/{$dealId}", [], $broker);
check('B20 deal status signed', ($dealAfter['body']['deal']['status'] ?? '') === 'signed');

$escOpen = $req('POST', "/api/deals/{$dealId}/escrow/open", ['amount_minor' => 1000000], $finance);
$escrowId = (int) ($escOpen['body']['escrow']['id'] ?? 0);
$escView = $req('GET', "/api/deals/{$dealId}/escrow", [], $finance);
$milestones = $escView['body']['milestones'] ?? [];
check('B21 escrow opened, milestone split sums to total', $escrowId > 0 && count($milestones) === 4
    && array_sum(array_map('intval', array_column($milestones, 'amount'))) === 1000000);
$m1 = (int) $milestones[0]['id'];
$m2 = (int) $milestones[1]['id'];
$m3 = (int) $milestones[2]['id'];

$fund = $req('POST', "/api/escrows/{$escrowId}/fund", ['amount_minor' => 1000000, 'idempotency_key' => 'dep-1'], $finance);
$fundAgain = $req('POST', "/api/escrows/{$escrowId}/fund", ['amount_minor' => 1000000, 'idempotency_key' => 'dep-1'], $finance);
check('B22 escrow fund + idempotency', $fund['status'] === 201 && ($fundAgain['body']['idempotent'] ?? false) === true);

$relWrongTrigger = $req('POST', "/api/escrow-milestones/{$m1}/release", ['trigger_event' => 'ready', 'second_approver_id' => (int) $broker['id']], $finance);
check('B23 release wrong trigger 422', $relWrongTrigger['status'] === 422);
$relSamePerson = $req('POST', "/api/escrow-milestones/{$m1}/release", ['trigger_event' => 'advance', 'second_approver_id' => (int) $finance['id']], $finance);
check('B24 release same-person second approval 422', $relSamePerson['status'] === 422);
$rel1 = $req('POST', "/api/escrow-milestones/{$m1}/release", ['trigger_event' => 'advance', 'second_approver_id' => (int) $broker['id']], $finance);
check('B25 release milestone 1 with second approval', $rel1['status'] === 200, json_encode($rel1, JSON_UNESCAPED_UNICODE));
$relAgain = $req('POST', "/api/escrow-milestones/{$m1}/release", ['second_approver_id' => (int) $broker['id']], $finance);
check('B26 double release blocked 409', $relAgain['status'] === 409);

$threadRes = $req('POST', '/api/threads', ['deal_id' => $dealId, 'party_role' => 'supplier', 'title' => 'اتاق تأمین'], $broker);
$threadId = (int) ($threadRes['body']['thread']['id'] ?? 0);
$badMsg = $req('POST', "/api/threads/{$threadId}/messages", ['body' => 'شماره من ۰۹۱۲۳۴۵۶۷۸۹ است'], $steel1User);
check('B27 contact-info message blocked', $badMsg['status'] === 422 && ($badMsg['body']['flagged'] ?? false) === true);
$goodMsg = $req('POST', "/api/threads/{$threadId}/messages", ['body' => 'قرارداد را بررسی کردم، مشکلی نیست.'], $steel1User);
check('B28 clean message accepted', $goodMsg['status'] === 201);
$buyerThread = $req('GET', "/api/threads/{$threadId}", [], $buyer);
check('B29 buyer cannot access supplier thread', $buyerThread['status'] === 403);

$shipRes = $req('POST', '/api/shipments', ['deal_id' => $dealId, 'mode' => 'sea', 'origin' => 'بندرعباس', 'destination' => 'بصره'], $logistics);
$shipId = (int) ($shipRes['body']['shipment']['id'] ?? 0);
$evRes = $req('POST', "/api/shipments/{$shipId}/events", ['event' => 'departed', 'location' => 'بندرعباس'], $logistics);
$shipView = $req('GET', "/api/shipments/{$shipId}", [], $logistics);
check('B30 shipment departed status', $shipId > 0 && $evRes['status'] === 201 && ($shipView['body']['shipment']['status'] ?? '') === 'departed');

$disputeRes = $req('POST', '/api/disputes', ['deal_id' => $dealId, 'reason' => 'تأخیر در حمل', 'amount' => 5000], $buyer);
$disputeId = (int) ($disputeRes['body']['dispute']['id'] ?? 0);
$relBlocked = $req('POST', "/api/escrow-milestones/{$m2}/release", ['second_approver_id' => (int) $broker['id']], $finance);
check('B31 dispute blocks escrow release', $disputeId > 0 && $relBlocked['status'] === 409);
$resolveRes = $req('POST', "/api/disputes/{$disputeId}/resolve", ['resolution' => 'توافق طرفین'], $arbitrator);
$dealAfterResolve = $req('GET', "/api/deals/{$dealId}", [], $broker);
check('B32 dispute resolved, deal signed again', $resolveRes['status'] === 200 && ($dealAfterResolve['body']['deal']['status'] ?? '') === 'signed');
$rel2 = $req('POST', "/api/escrow-milestones/{$m2}/release", ['second_approver_id' => (int) $broker['id']], $finance);
check('B33 release works after resolve', $rel2['status'] === 200);

$rateRes = $req('POST', '/api/ratings', ['deal_id' => $dealId, 'ratee_company_id' => $steel1Co, 'score' => 5], $buyer);
$coRow = dbGet($db, 'SELECT trust_score FROM companies WHERE id=?', [$steel1Co]);
check('B34 rating updates trust score', $rateRes['status'] === 201 && (int) $coRow['trust_score'] === 100);

$dash = $req('GET', '/api/dashboard/broker', [], $broker);
check('B35 broker dashboard', $dash['status'] === 200 && ($dash['body']['funnel']['closed'] ?? 0) >= 1 && ($dash['body']['tasks']['open_disputes'] ?? -1) === 0);

$notifs = $req('GET', '/api/notifications', [], $buyer);
check('B36 buyer notifications exist', $notifs['status'] === 200 && count($notifs['body']['notifications']) >= 1);

$mapRow = dbGet($db, 'SELECT am.id AS mid, c.name AS cname FROM anonymity_map am JOIN companies c ON c.id=am.company_id WHERE am.company_id=?', [$steel1Co]);
$revealNoReason = $req('POST', "/api/anonymity/{$mapRow['mid']}/reveal", ['second_approver_id' => (int) $admin['id']], $broker);
$reveal = $req('POST', "/api/anonymity/{$mapRow['mid']}/reveal", ['reason' => 'بررسی صلاحیت', 'second_approver_id' => (int) $admin['id']], $broker);
check('B37 identity reveal requires reason + second person', $revealNoReason['status'] === 422 && $reveal['status'] === 200
    && ($reveal['body']['company']['name'] ?? '') === 'فولاد گستر پارس');

$compliance = $userByEmail('compliance@demo.ir');
$blockRes = $req('POST', '/api/blocklist', ['company_id' => $steel3Co, 'reason' => 'محدودیت موقت', 'severity' => 'banned'], $compliance);
$rematch = $req('POST', "/api/rfqs/{$rfqId}/matching/run", [], $broker);
check('B38 blocklisted company rejected in rematch', $blockRes['status'] === 201 && collectHasReason($rematch['body']['rejected'] ?? [], $steel3Co, 'مسدودی'));

function collectHasCompany(array $rows, string $name): bool
{
    foreach ($rows as $r) {
        if (($r['company_name'] ?? '') === $name) {
            return true;
        }
    }
    return false;
}

function collectHasReason(array $rows, int $companyId, string $needle): bool
{
    foreach ($rows as $r) {
        if ((int) ($r['company_id'] ?? 0) === $companyId) {
            foreach (($r['reasons'] ?? []) as $reason) {
                if (str_contains((string) $reason, $needle)) {
                    return true;
                }
            }
        }
    }
    return false;
}

// ============================================================ بخش C: کنترلر جلویی
echo "--- C: front controller (HTTP simulation) ---\n";

$tmpDb = sys_get_temp_dir() . '/b2b-host-test-' . getmypid() . '.db';
foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpDb . '-journal'] as $f) {
    @unlink($f);
}
putenv('B2B_DB_PATH=' . $tmpDb);

$fc = static function (string $method, string $uri, array $headers = [], array $cookies = [], string $rawBody = '', string $scriptName = '/index.php'): array {
    $q = [];
    $queryString = parse_url($uri, PHP_URL_QUERY);
    if (is_string($queryString)) {
        parse_str($queryString, $q);
    }
    return handleHttp([
        'method' => $method,
        'requestUri' => $uri,
        'scriptName' => $scriptName,
        'query' => $q,
        'headers' => $headers,
        'cookies' => $cookies,
        'rawBody' => $rawBody,
        'https' => false,
    ]);
};

[$st, $hd, $bd] = $fc('POST', '/api/auth/login', [], [], json_encode(['email' => 'broker@demo.ir', 'password' => 'demo1234']));
$loginData = json_decode($bd, true);
$token = (string) ($loginData['token'] ?? '');
check('C1 front login 200 + token', $st === 200 && $token !== '');
check('C2 login sets session cookie', isset($hd['Set-Cookie']) && str_contains($hd['Set-Cookie'], 'mvp_token=' . $token));

[$st, , $bd] = $fc('GET', '/api/auth/me?token=' . $token);
$meData = json_decode($bd, true);
check('C3 token via query works (preview scenario)', $st === 200 && ($meData['user']['email'] ?? '') === 'broker@demo.ir');

[$st] = $fc('GET', '/api/auth/me', [], ['mvp_token' => $token]);
check('C4 token via cookie works', $st === 200);

[$st] = $fc('GET', '/api/auth/me', ['authorization' => 'Bearer ' . $token]);
check('C5 token via Authorization header works', $st === 200);

[$st, $hd, $bd] = $fc('POST', '/api/auth/logout', [], [], json_encode(['token' => $token]));
check('C6 token via POST body works + cookie cleared', $st === 200 && isset($hd['Set-Cookie']) && str_contains($hd['Set-Cookie'], 'Max-Age=0'));

[$st, , $bd] = $fc('GET', '/api/auth/me');
check('C7 no token 401', $st === 401 && str_contains($bd, 'وارد شوید'));

[$st, , $bd] = $fc('GET', '/');
check('C8 UI served with API_BASE injection', $st === 200 && str_contains($bd, 'window.API_BASE') && str_contains($bd, '<base href="/">'));

[$st, $hd, $bd] = $fc('GET', '/assets/app.js');
check('C9 static app.js served', $st === 200 && str_contains($bd, 'API_BASE'));

[$st, $hd] = $fc('GET', '/assets/style.css');
check('C10 static css served', $st === 200 && str_contains((string) ($hd['Content-Type'] ?? ''), 'text/css'));

[$st, , $bd] = $fc('GET', '/b2b/', [], [], '', '/b2b/index.php');
check('C11 subdir install UI base', $st === 200 && str_contains($bd, "window.API_BASE = '/b2b'"));

[$st] = $fc('GET', '/b2b/api/auth/me?token=' . $token, [], [], '', '/b2b/index.php');
check('C12 subdir install api path', $st === 200);

[$st] = $fc('GET', '/api/health');
check('C13 health endpoint', $st === 200);

foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpDb . '-journal'] as $f) {
    @unlink($f);
}
putenv('B2B_DB_PATH');

echo "\nRESULT: {$PASS} passed, {$FAIL} failed\n";
if ($FAIL > 0) {
    echo 'Failed: ' . implode(' | ', $FAILURES) . "\n";
}
exit($FAIL > 0 ? 1 : 0);
