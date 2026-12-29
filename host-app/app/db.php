<?php
// لایهٔ ذخیره‌سازی نسخهٔ هاست روی SQLite + PDO — بدون وابستگی خارجی.
// اسکیما و دادهٔ نمایشی عیناً از mvp/src/store.js پورت شده‌اند تا رفتار دو نسخه یکی باشد.

declare(strict_types=1);

const DEMO_PASSWORD = 'demo1234';

function nowIso(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
}

function dbConnect(string $path): PDO
{
    if ($path !== ':memory:') {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            // ساخت پوشهٔ داده در اولین اجرا؛ اگر ممکن نشد، خطای واضح فارسی در index.php مدیریت می‌شود.
            @mkdir($dir, 0775, true);
        }
    }
    $db = new PDO('sqlite:' . $path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    try {
        if ($path !== ':memory:') {
            $db->exec('PRAGMA journal_mode=WAL');
        }
        $db->exec('PRAGMA busy_timeout=5000');
    } catch (Throwable) {
        // WAL روی بعضی هاست‌ها در دسترس نیست؛ حالت پیش‌فرض هم کار می‌کند.
    }
    return $db;
}

/** @return array<int,array<string,mixed>> */
function dbAll(PDO $db, string $sql, array $params = []): array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array<string,mixed>|null */
function dbGet(PDO $db, string $sql, array $params = []): ?array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

/** @return array{id:int,changes:int} */
function dbRun(PDO $db, string $sql, array $params = []): array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return ['id' => (int) $db->lastInsertId(), 'changes' => $stmt->rowCount()];
}

function dbTx(PDO $db, callable $fn): mixed
{
    $own = !$db->inTransaction();
    if ($own) {
        $db->beginTransaction();
    }
    try {
        $out = $fn();
        if ($own) {
            $db->commit();
        }
        return $out;
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function dbSchema(PDO $db): void
{
    $schema = <<<'SQL'
CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, name TEXT, email TEXT UNIQUE, password_hash TEXT, role TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS sessions (token TEXT PRIMARY KEY, user_id INTEGER, created_at TEXT);
CREATE TABLE IF NOT EXISTS companies (id INTEGER PRIMARY KEY, name TEXT, legal_name TEXT, country TEXT DEFAULT 'IR', national_id TEXT, trade_license_no TEXT, tax_id TEXT, risk_level TEXT DEFAULT 'L0', verification_status TEXT DEFAULT 'pending', visibility TEXT DEFAULT 'hidden', trust_score INTEGER DEFAULT 0, created_at TEXT);
CREATE TABLE IF NOT EXISTS company_documents (id INTEGER PRIMARY KEY, company_id INTEGER, type TEXT, file_name TEXT, status TEXT DEFAULT 'pending', expires_at TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS company_members (id INTEGER PRIMARY KEY, company_id INTEGER, user_id INTEGER, role TEXT DEFAULT 'viewer', UNIQUE(company_id, user_id));
CREATE TABLE IF NOT EXISTS categories (id INTEGER PRIMARY KEY, name_fa TEXT, name_en TEXT, slug TEXT UNIQUE, hs_code TEXT, duty_rate REAL DEFAULT 0);
CREATE TABLE IF NOT EXISTS duty_rates (id INTEGER PRIMARY KEY, country TEXT, hs_code TEXT, rate REAL, UNIQUE(country, hs_code));
CREATE TABLE IF NOT EXISTS products (id INTEGER PRIMARY KEY, company_id INTEGER, category_id INTEGER, hs_code_id TEXT, title TEXT, description TEXT, price_min REAL, price_max REAL, currency TEXT DEFAULT 'USD', moq REAL, lead_time_days INTEGER, visibility TEXT DEFAULT 'hidden', status TEXT DEFAULT 'draft', created_at TEXT);
CREATE TABLE IF NOT EXISTS product_certificates (id INTEGER PRIMARY KEY, product_id INTEGER, certificate TEXT, issuer TEXT);
CREATE TABLE IF NOT EXISTS capacities (id INTEGER PRIMARY KEY, company_id INTEGER, category_id INTEGER, capacity_monthly REAL, used_monthly REAL DEFAULT 0, unit TEXT DEFAULT 'ton', UNIQUE(company_id, category_id));
CREATE TABLE IF NOT EXISTS rfqs (id INTEGER PRIMARY KEY, buyer_company_id INTEGER, title TEXT, category_id INTEGER, hs_code_id TEXT, destination_country TEXT, destination_port TEXT, currency TEXT DEFAULT 'USD', incoterm TEXT, payment_terms TEXT, need_by TEXT, quote_deadline TEXT, confidentiality TEXT DEFAULT 'normal', type TEXT DEFAULT 'goods', status TEXT DEFAULT 'draft', created_by INTEGER, created_at TEXT);
CREATE TABLE IF NOT EXISTS rfq_items (id INTEGER PRIMARY KEY, rfq_id INTEGER, title TEXT, quantity REAL, unit TEXT DEFAULT 'ton', spec_json TEXT, sort INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS matches (id INTEGER PRIMARY KEY, rfq_id INTEGER, company_id INTEGER, hard_pass INTEGER DEFAULT 0, score REAL DEFAULT 0, rank INTEGER, status TEXT DEFAULT 'candidate', ignored_reason TEXT, reasons_json TEXT, invited_by INTEGER, invited_at TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS invitations (id INTEGER PRIMARY KEY, rfq_id INTEGER, company_id INTEGER, invited_by INTEGER, message TEXT, status TEXT DEFAULT 'pending', expires_at TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS quotes (id INTEGER PRIMARY KEY, rfq_id INTEGER, company_id INTEGER, quote_number TEXT UNIQUE, currency TEXT DEFAULT 'USD', unit_price REAL, total_price REAL, incoterm TEXT, lead_time_days INTEGER, valid_until TEXT, payment_terms TEXT, status TEXT DEFAULT 'draft', submitted_at TEXT, sent_at TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS quote_items (id INTEGER PRIMARY KEY, quote_id INTEGER, rfq_item_id INTEGER, unit_price REAL, quantity REAL);
CREATE TABLE IF NOT EXISTS anonymity_map (id INTEGER PRIMARY KEY, quote_id INTEGER, company_id INTEGER, public_code TEXT, display_order INTEGER DEFAULT 0, created_at TEXT, UNIQUE(quote_id, company_id));
CREATE TABLE IF NOT EXISTS anonymity_access_logs (id INTEGER PRIMARY KEY, map_id INTEGER, user_id INTEGER, action TEXT, reason TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS deals (id INTEGER PRIMARY KEY, rfq_id INTEGER, quote_id INTEGER, broker_id INTEGER, title TEXT, status TEXT DEFAULT 'negotiating', currency TEXT DEFAULT 'USD', buy_price REAL DEFAULT 0, sell_price REAL DEFAULT 0, margin REAL DEFAULT 0, created_at TEXT);
CREATE TABLE IF NOT EXISTS deal_parties (id INTEGER PRIMARY KEY, deal_id INTEGER, company_id INTEGER, role TEXT, UNIQUE(deal_id, company_id, role));
CREATE TABLE IF NOT EXISTS contracts (id INTEGER PRIMARY KEY, deal_id INTEGER, party_role TEXT, contract_number TEXT UNIQUE, title TEXT, status TEXT DEFAULT 'draft', current_version INTEGER DEFAULT 0, created_at TEXT);
CREATE TABLE IF NOT EXISTS contract_versions (id INTEGER PRIMARY KEY, contract_id INTEGER, version INTEGER, payload_json TEXT, hash TEXT, created_by INTEGER, created_at TEXT, UNIQUE(contract_id, version));
CREATE TABLE IF NOT EXISTS contract_signatures (id INTEGER PRIMARY KEY, contract_id INTEGER, company_id INTEGER, user_id INTEGER, method TEXT DEFAULT 'otp', hash TEXT, signed_at TEXT);
CREATE TABLE IF NOT EXISTS escrows (id INTEGER PRIMARY KEY, deal_id INTEGER, currency TEXT DEFAULT 'IRT', amount INTEGER DEFAULT 0, held_amount INTEGER DEFAULT 0, released_amount INTEGER DEFAULT 0, status TEXT DEFAULT 'open', created_at TEXT);
CREATE TABLE IF NOT EXISTS escrow_milestones (id INTEGER PRIMARY KEY, escrow_id INTEGER, name TEXT, amount INTEGER, trigger_event TEXT, status TEXT DEFAULT 'pending', released_by INTEGER, released_at TEXT);
CREATE TABLE IF NOT EXISTS escrow_transactions (id INTEGER PRIMARY KEY, escrow_id INTEGER, milestone_id INTEGER, direction TEXT, amount INTEGER, idempotency_key TEXT UNIQUE, reference TEXT, actor_id INTEGER, created_at TEXT);
CREATE TABLE IF NOT EXISTS threads (id INTEGER PRIMARY KEY, deal_id INTEGER, rfq_id INTEGER, party_role TEXT, title TEXT, status TEXT DEFAULT 'open', created_at TEXT);
CREATE TABLE IF NOT EXISTS messages (id INTEGER PRIMARY KEY, thread_id INTEGER, author_id INTEGER, body TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS shipments (id INTEGER PRIMARY KEY, deal_id INTEGER, mode TEXT DEFAULT 'sea', origin TEXT, destination TEXT, incoterm TEXT, status TEXT DEFAULT 'planning', etd TEXT, eta TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS shipment_events (id INTEGER PRIMARY KEY, shipment_id INTEGER, event TEXT, location TEXT, occurred_at TEXT, note TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS shipment_documents (id INTEGER PRIMARY KEY, shipment_id INTEGER, type TEXT, number TEXT, status TEXT DEFAULT 'pending', created_at TEXT);
CREATE TABLE IF NOT EXISTS disputes (id INTEGER PRIMARY KEY, deal_id INTEGER, opened_by INTEGER, reason TEXT, amount REAL, status TEXT DEFAULT 'open', resolution TEXT, created_at TEXT, resolved_at TEXT);
CREATE TABLE IF NOT EXISTS ratings (id INTEGER PRIMARY KEY, deal_id INTEGER, rater_company_id INTEGER, ratee_company_id INTEGER, score INTEGER, comment TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY, user_id INTEGER, type TEXT, title TEXT, body TEXT, read_at TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS audit_logs (id INTEGER PRIMARY KEY, user_id INTEGER, action TEXT, entity TEXT, entity_id INTEGER, detail_json TEXT, created_at TEXT);
CREATE TABLE IF NOT EXISTS blocklist (id INTEGER PRIMARY KEY, company_id INTEGER, reason TEXT, severity TEXT DEFAULT 'watch', ends_at TEXT, created_at TEXT);
SQL;
    $db->exec($schema);
}

/** دادهٔ نمایشی: کاربران، شرکت‌ها، دسته‌ها، محصولات، یک استعلام منتشرشده. */
function seedDemo(PDO $db): array
{
    $count = dbGet($db, 'SELECT COUNT(*) AS c FROM users');
    if ($count && (int) $count['c'] > 0) {
        return [];
    }
    $t = nowIso();
    $pw = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);

    $mkUser = static function (string $name, string $email, string $role) use ($db, $pw, $t): int {
        return dbRun($db, 'INSERT INTO users(name,email,password_hash,role,created_at) VALUES(?,?,?,?,?)', [$name, $email, $pw, $role, $t])['id'];
    };

    $admin = $mkUser('مدیر سیستم', 'admin@demo.ir', 'admin');
    $broker = $mkUser('کارگزار ارشد', 'broker@demo.ir', 'broker');
    $buyerUser = $mkUser('کاربر خریدار', 'buyer@demo.ir', 'buyer');
    $buyer2User = $mkUser('خریدار خارجی', 'buyer2@demo.ir', 'buyer');
    $finance = $mkUser('کارشناس مالی', 'finance@demo.ir', 'finance');
    $compliance = $mkUser('کارشناس انطباق', 'compliance@demo.ir', 'compliance');
    $logistics = $mkUser('کارشناس لجستیک', 'logistics@demo.ir', 'logistics');
    $arbitrator = $mkUser('داور', 'arbitrator@demo.ir', 'arbitrator');
    $s1 = $mkUser('مدیر فروش فولاد', 'supplier@demo.ir', 'supplier');
    $s2 = $mkUser('مدیر فروش پلیمر', 'supplier2@demo.ir', 'supplier');
    $s3 = $mkUser('مدیر فروش نورد', 'supplier3@demo.ir', 'supplier');
    $s4 = $mkUser('مدیر فروش تک‌فولاد', 'supplier4@demo.ir', 'supplier');
    $s5 = $mkUser('تأمین‌کننده تازه', 'supplier5@demo.ir', 'supplier');
    $foodUser = $mkUser('مدیر فروش مواد غذایی', 'supplier6@demo.ir', 'supplier');

    $mkCompany = static function (string $name, string $country, string $status, int $trust, ?int $ownerId, array $extra = []) use ($db, $t): int {
        $id = dbRun($db,
            'INSERT INTO companies(name,legal_name,country,national_id,trade_license_no,tax_id,risk_level,verification_status,visibility,trust_score,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
            [
                $name, $extra['legal_name'] ?? $name, $country, $extra['national_id'] ?? null,
                $extra['trade_license_no'] ?? null, $extra['tax_id'] ?? null, $extra['risk_level'] ?? 'L1',
                $status, $extra['visibility'] ?? 'hidden', $trust, $t,
            ])['id'];
        if ($ownerId) {
            dbRun($db, 'INSERT INTO company_members(company_id,user_id,role) VALUES(?,?,?)', [$id, $ownerId, 'owner']);
        }
        return $id;
    };

    $buyerCo = $mkCompany('بازرگانی خاورمیانه', 'IR', 'verified', 85, $buyerUser, ['national_id' => '1010203040', 'trade_license_no' => 'TL-1001', 'tax_id' => '4111']);
    $mkCompany('Dubai Trading LLC', 'AE', 'verified', 90, $buyer2User, ['risk_level' => 'L2']);
    $steel1 = $mkCompany('فولاد گستر پارس', 'IR', 'verified', 88, $s1, ['national_id' => '1020304050', 'trade_license_no' => 'TL-2001', 'tax_id' => '4222', 'risk_level' => 'L2']);
    $steel2 = $mkCompany('نورد فولاد شرق', 'IR', 'verified', 72, $s3, ['national_id' => '1030405060', 'trade_license_no' => 'TL-2002', 'tax_id' => '4333']);
    $steel3 = $mkCompany('تک‌فولاد', 'IR', 'verified', 60, $s4, ['national_id' => '1040506070', 'trade_license_no' => 'TL-2003', 'tax_id' => '4444', 'risk_level' => 'L0']);
    $petro = $mkCompany('پتروشیمی آریا', 'IR', 'verified', 76, $s2, ['national_id' => '1050607080', 'trade_license_no' => 'TL-3001', 'tax_id' => '4555']);
    $food = $mkCompany('مواد غذایی ساحل', 'IR', 'verified', 70, $foodUser, ['national_id' => '1060708090', 'trade_license_no' => 'TL-4001', 'tax_id' => '4666']);
    $mkCompany('تأمین‌کننده تازه‌ثبت', 'IR', 'pending', 10, $s5, []);

    $mkCat = static function (string $fa, string $en, string $slug, string $hs, float $duty) use ($db): int {
        return dbRun($db, 'INSERT INTO categories(name_fa,name_en,slug,hs_code,duty_rate) VALUES(?,?,?,?,?)', [$fa, $en, $slug, $hs, $duty])['id'];
    };
    $catSteel = $mkCat('مصالح ساختمانی و فولاد', 'Construction & Steel', 'steel', '720810', 0.05);
    $catFood = $mkCat('مواد غذایی بسته‌بندی‌شده', 'Packaged Food', 'packaged-food', '151211', 0.10);
    $catPetro = $mkCat('پتروشیمی و پلیمر', 'Petrochemicals & Polymers', 'petrochemical', '390110', 0.06);

    foreach ([['IQ', '720810', 0.05], ['AE', '720810', 0.05], ['OM', '720810', 0.05], ['IQ', '151211', 0.10], ['AE', '151211', 0.08], ['IQ', '390110', 0.06], ['AE', '390110', 0.05], ['OM', '390110', 0.05]] as [$country, $hs, $rate]) {
        dbRun($db, 'INSERT OR IGNORE INTO duty_rates(country,hs_code,rate) VALUES(?,?,?)', [$country, $hs, $rate]);
    }

    $mkProduct = static function (int $companyId, int $catId, string $title, string $desc, float $min, float $max, int $lead, string $hs) use ($db, $t): int {
        return dbRun($db,
            'INSERT INTO products(company_id,category_id,hs_code_id,title,description,price_min,price_max,currency,moq,lead_time_days,visibility,status,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$companyId, $catId, $hs, $title, $desc, $min, $max, 'USD', 25, $lead, 'hidden', 'active', $t])['id'];
    };

    $pSteel1 = $mkProduct($steel1, $catSteel, 'ورق گالوانیزه DX51 ضخامت 0.5 standard DIN', 'گرید DX51، ضخامت 0.5 میلی‌متر، استاندارد DIN EN 10346', 1180, 1260, 21, '720810');
    $mkProduct($steel2, $catSteel, 'ورق گالوانیزه DX51', 'گرید DX51، پوشش روی 275', 1210, 1300, 25, '720810');
    $mkProduct($steel3, $catSteel, 'ورق گالوانیزه SGCC', 'گرید SGCC ضخامت 0.5', 1240, 1350, 30, '720810');
    $pPetro = $mkProduct($petro, $catPetro, 'پلی‌اتیلن سنگین فیلم HDPE', 'HDPE film grade، MFI 0.2', 980, 1050, 14, '390110');
    $mkProduct($food, $catFood, 'روغن آفتابگردان 1 لیتری', 'بسته‌بندی 12 عددی، برند صادراتی', 1450, 1600, 18, '151211');

    dbRun($db, 'INSERT INTO product_certificates(product_id,certificate,issuer) VALUES(?,?,?)', [$pSteel1, 'ISO 9001', 'TÜV']);
    dbRun($db, 'INSERT INTO product_certificates(product_id,certificate,issuer) VALUES(?,?,?)', [$pSteel1, 'CE', '—']);
    dbRun($db, 'INSERT INTO product_certificates(product_id,certificate,issuer) VALUES(?,?,?)', [$pPetro, 'ISO 14001', 'Bureau Veritas']);

    foreach ([[$steel1, $catSteel, 1000, 500], [$steel2, $catSteel, 800, 200], [$steel3, $catSteel, 600, 100], [$petro, $catPetro, 2000, 1700], [$food, $catFood, 500, 300]] as [$cid, $cat, $cap, $used]) {
        dbRun($db, 'INSERT INTO capacities(company_id,category_id,capacity_monthly,used_monthly,unit) VALUES(?,?,?,?,?)', [$cid, $cat, $cap, $used, 'ton']);
    }

    $deadline = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+7 days')->format('Y-m-d\TH:i:s.v\Z');
    $rfqId = dbRun($db,
        'INSERT INTO rfqs(buyer_company_id,title,category_id,hs_code_id,destination_country,destination_port,currency,incoterm,payment_terms,quote_deadline,confidentiality,type,status,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [
            $buyerCo, 'ورق گالوانیزه 100 تن برای بصره', $catSteel, '720810', 'IQ', 'بصره', 'USD', 'CIF',
            '۳۰٪ پیش‌پرداخت، مانده با بارنامه', $deadline, 'normal', 'goods', 'published', $buyerUser, $t,
        ])['id'];
    dbRun($db,
        'INSERT INTO rfq_items(rfq_id,title,quantity,unit,spec_json,sort) VALUES(?,?,?,?,?,?)',
        [$rfqId, 'ورق گالوانیزه DX51 ضخامت 0.5', 100, 'ton', json_encode(['grade' => 'DX51', 'thickness' => '0.5', 'standard' => 'DIN'], JSON_UNESCAPED_UNICODE), 0]);

    return [
        'admin' => $admin, 'broker' => $broker, 'buyerUser' => $buyerUser, 'buyer2User' => $buyer2User,
        'finance' => $finance, 'compliance' => $compliance, 'logistics' => $logistics, 'arbitrator' => $arbitrator,
        'rfqId' => $rfqId, 'catSteel' => $catSteel, 'catFood' => $catFood, 'catPetro' => $catPetro,
    ];
}

function dbInit(PDO $db): void
{
    dbSchema($db);
    seedDemo($db);
}
