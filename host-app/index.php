<?php
// کنترلر جلویی نسخهٔ هاست — نقطهٔ ورود همهٔ درخواست‌ها.
// - درخواست‌های /api/* به لایهٔ API می‌روند (توکن از هدر، کوکی، پارامتر URL یا بدنه خوانده می‌شود؛
//   دقیقاً مثل سرور Node تا در هر میزبانی — حتی پشت پراکسی — ورود کار کند).
// - بقیهٔ مسیرها رابط کاربری فارسی (assets/) را سرو می‌کنند و روی هر زیرپوشه‌ای هم کار می‌کند.

declare(strict_types=1);

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/domain.php';
require_once __DIR__ . '/app/api.php';

/**
 * @param array $env {method, requestUri, scriptName, query, headers(lowercase), cookies, rawBody, https}
 * @return array{0:int,1:array<string,string>,2:string} [status, headers, body]
 */
function handleHttp(array $env): array
{
    $method = strtoupper((string) ($env['method'] ?? 'GET'));
    $requestUri = (string) ($env['requestUri'] ?? '/');
    $pathOnly = explode('?', $requestUri, 2)[0];
    $pathOnly = rawurldecode($pathOnly === '' ? '/' : $pathOnly);

    // محاسبهٔ زیرپوشهٔ نصب (مثلاً '' برای ریشهٔ دامنه یا '/b2b' برای نصب در زیرپوشه)
    $scriptName = str_replace('\\', '/', (string) ($env['scriptName'] ?? '/index.php'));
    $base = rtrim(dirname($scriptName), '/');
    if ($base === '.' || $base === '/') {
        $base = '';
    }
    $path = $pathOnly;
    if ($base !== '') {
        if ($path === $base) {
            $path = '/';
        } elseif (str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }
    }
    if ($path === '' || $path === null) {
        $path = '/';
    }
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }
    if (strlen($path) > 1) {
        $path = rtrim($path, '/');
    }

    // ---- فایل‌های استاتیک رابط (assets) ----
    if (str_starts_with($path, '/assets/')) {
        $rel = substr($path, strlen('/assets/'));
        if ($rel === '' || str_contains($rel, '..')) {
            return [404, ['Content-Type' => 'text/plain; charset=utf-8'], 'یافت نشد'];
        }
        $file = __DIR__ . '/assets/' . $rel;
        if (is_file($file)) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mime = [
                'css' => 'text/css; charset=utf-8',
                'js' => 'text/javascript; charset=utf-8',
                'html' => 'text/html; charset=utf-8',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'ico' => 'image/x-icon',
                'woff2' => 'font/woff2',
                'woff' => 'font/woff',
            ][$ext] ?? 'application/octet-stream';
            return [200, ['Content-Type' => $mime], (string) file_get_contents($file)];
        }
        return [404, ['Content-Type' => 'text/plain; charset=utf-8'], 'یافت نشد'];
    }

    // ---- API ----
    if ($path === '/api' || str_starts_with($path, '/api/')) {
        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $dbPath = getenv('B2B_DB_PATH');
        if ($dbPath === false || $dbPath === '') {
            $dbPath = __DIR__ . '/data/mvp.db';
        }
        try {
            $db = dbConnect($dbPath);
            dbInit($db);
        } catch (Throwable $e) {
            error_log('[b2b-host] DB error: ' . $e->getMessage());
            $payload = ['error' => 'خطا در اتصال به پایگاه داده. پوشهٔ data باید روی هاست قابل نوشتن باشد (دسترسی 775 یا 777).'];
            if (getenv('B2B_DEBUG') === '1') {
                $payload['detail'] = $e->getMessage();
            }
            return [500, ['Content-Type' => 'application/json; charset=utf-8'], json_encode($payload, $jsonFlags) ?: '{}'];
        }

        $body = [];
        if ($method !== 'GET') {
            $decoded = json_decode((string) ($env['rawBody'] ?? ''), true);
            $body = is_array($decoded) ? $decoded : [];
        }
        $query = is_array($env['query'] ?? null) ? $env['query'] : [];
        $headers = is_array($env['headers'] ?? null) ? $env['headers'] : [];
        $cookies = is_array($env['cookies'] ?? null) ? $env['cookies'] : [];

        // توکن نشست از چند مسیر (سازگار با پراکسی‌هایی که هدر Authorization را حذف می‌کنند):
        // هدر Authorization / X-Auth-Token، کوکی، پارامتر token در URL، فیلد token در بدنه.
        $token = '';
        $auth = (string) ($headers['authorization'] ?? '');
        if (str_starts_with($auth, 'Bearer ')) {
            $token = trim(substr($auth, 7));
        }
        if ($token === '') {
            $token = trim((string) ($headers['x-auth-token'] ?? ''));
        }
        if ($token === '' && isset($cookies['mvp_token'])) {
            $token = (string) $cookies['mvp_token'];
        }
        if ($token === '') {
            $token = (string) ($query['token'] ?? '');
        }
        if ($token === '' && is_array($body)) {
            $token = (string) ($body['token'] ?? $body['_token'] ?? '');
        }

        $user = null;
        if ($token !== '') {
            $row = dbGet(
                $db,
                'SELECT u.* FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token=?',
                [$token],
            );
            if ($row) {
                $row['id'] = (int) $row['id'];
                $user = $row;
            }
        }

        $result = apiHandle($db, $method, $path, $query, $body, $user);
        $status = (int) $result['status'];
        $payload = $result['body'];

        $respHeaders = ['Content-Type' => 'application/json; charset=utf-8'];
        $secure = !empty($env['https']) ? '; Secure' : '';
        if ($path === '/api/auth/login' && $status === 200 && !empty($payload['token'])) {
            $respHeaders['Set-Cookie'] = 'mvp_token=' . $payload['token']
                . '; Path=/; HttpOnly; SameSite=None' . $secure . '; Max-Age=86400';
        }
        if ($path === '/api/auth/logout') {
            $respHeaders['Set-Cookie'] = 'mvp_token=; Path=/; HttpOnly; SameSite=None' . $secure . '; Max-Age=0';
        }

        return [$status, $respHeaders, json_encode($payload, $jsonFlags) ?: '{}'];
    }

    // ---- رابط کاربری ----
    $htmlFile = __DIR__ . '/assets/index.html';
    if (!is_file($htmlFile)) {
        return [500, ['Content-Type' => 'text/html; charset=utf-8'],
            '<meta charset="utf-8"><p style="font-family:tahoma;text-align:center;margin-top:120px">فایل‌های رابط کاربری یافت نشد. مطمئن شوید پوشهٔ assets کنار index.php قرار دارد.</p>'];
    }
    $html = (string) file_get_contents($htmlFile);
    $inject = '<base href="' . $base . '/">'
        . "\n<script>window.API_BASE = '" . $base . "';</script>\n";
    if (str_contains($html, '</head>')) {
        $html = str_replace('</head>', $inject . '</head>', $html);
    } else {
        $html = $inject . $html;
    }
    return [200, ['Content-Type' => 'text/html; charset=utf-8'], $html];
}

// اجرای خودکار فقط وقتی این فایل نقطهٔ ورود واقعی وب‌سرور است (نه وقتی تست‌ها آن را include می‌کنند).
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    $headers = [];
    foreach (array_keys($_SERVER) as $key) {
        if (is_string($key) && str_starts_with($key, 'HTTP_')) {
            $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $_SERVER[$key];
        }
    }
    if (isset($_SERVER['CONTENT_TYPE'])) {
        $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    [$status, $respHeaders, $out] = handleHttp([
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'requestUri' => $_SERVER['REQUEST_URI'] ?? '/',
        'scriptName' => $_SERVER['SCRIPT_NAME'] ?? '/index.php',
        'query' => $_GET,
        'headers' => $headers,
        'cookies' => $_COOKIE,
        'rawBody' => (string) file_get_contents('php://input'),
        'https' => $https,
    ]);
    http_response_code($status);
    foreach ($respHeaders as $name => $value) {
        header($name . ': ' . $value, false);
    }
    echo $out;
}
