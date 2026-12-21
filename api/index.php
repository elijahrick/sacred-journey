<?php
// Sacred Journey Bible App: Phase 2 REST API front controller.
// PHP 8.1+, core + PDO only, no Composer dependencies.
// All responses are JSON. Errors use the shape {"error": "code"}.

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

const SYNC_TYPES = ['bookmark', 'note', 'journal', 'prayer_journal', 'church_note', 'streak', 'points', 'saved_article'];
const CONTENT_KINDS = ['article', 'daily_bread', 'quiz', 'wallpaper', 'music'];

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function error_out(string $code, int $status): void
{
    json_out(['error' => $code], $status);
}

function config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = dirname(__DIR__) . '/config.php';
        if (!is_file($path)) {
            error_out('server_not_configured', 500);
        }
        $loaded = require $path;
        if (!is_array($loaded)) {
            error_out('server_not_configured', 500);
        }
        $cfg = $loaded;
    }
    return $cfg;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $cfg = config();
        $dsn = 'mysql:host=' . ($cfg['db_host'] ?? 'localhost')
            . ';dbname=' . ($cfg['db_name'] ?? '')
            . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, (string)($cfg['db_user'] ?? ''), (string)($cfg['db_pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '+00:00'");
        } catch (PDOException $e) {
            error_out('database_unavailable', 500);
        }
    }
    return $pdo;
}

function body_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        error_out('invalid_json', 400);
    }
    return $data;
}

function public_user(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'email' => $row['email'],
        'display_name' => $row['display_name'],
        'language' => $row['language'],
        'created_at' => iso_utc((string)$row['created_at']),
    ];
}

function iso_utc(string $mysqlDatetime): string
{
    $ts = strtotime($mysqlDatetime . ' UTC');
    return $ts === false ? $mysqlDatetime : gmdate('Y-m-d\TH:i:s\Z', $ts);
}

function issue_token(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $stmt = db()->prepare(
        'INSERT INTO auth_tokens (user_id, token_hash, expires_at)
         VALUES (:user_id, :token_hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 90 DAY))'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':token_hash' => hash('sha256', $token),
    ]);
    return $token;
}

function bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                if (strcasecmp((string)$name, 'Authorization') === 0) {
                    $header = (string)$value;
                    break;
                }
            }
        }
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim((string)$header), $m) === 1) {
        return $m[1];
    }
    return null;
}

function require_user(): array
{
    $token = bearer_token();
    if ($token === null) {
        error_out('unauthorized', 401);
    }
    $stmt = db()->prepare(
        'SELECT u.* FROM auth_tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = :token_hash AND t.expires_at > UTC_TIMESTAMP()
         LIMIT 1'
    );
    $stmt->execute([':token_hash' => hash('sha256', $token)]);
    $user = $stmt->fetch();
    if ($user === false) {
        error_out('unauthorized', 401);
    }
    return $user;
}

function valid_email(string $email): bool
{
    return strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_language(string $language): bool
{
    return preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $language) === 1;
}

function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function auth_response(array $user, int $status = 200): void
{
    json_out([
        'token' => issue_token((int)$user['id']),
        'user' => public_user($user),
    ], $status);
}

// Resolve the route: everything after the /api segment, so the backend works
// in a subfolder such as https://example.com/sacred-journey/api/health
$requestPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$route = $requestPath;
if (preg_match('#/api(/.*)?$#', $requestPath, $m) === 1) {
    $route = ($m[1] ?? '') === '' ? '/' : $m[1];
}
$route = '/' . trim($route, '/');
if ($route === '/index.php') {
    $route = '/';
}
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    // GET /health
    if ($route === '/health') {
        if ($method !== 'GET') {
            error_out('method_not_allowed', 405);
        }
        $dbState = 'not_configured';
        if (is_file(dirname(__DIR__) . '/config.php')) {
            try {
                // Direct connection attempt so a bad config reports
                // database:error here instead of failing the health check.
                $cfg = config();
                $probe = new PDO(
                    'mysql:host=' . ($cfg['db_host'] ?? 'localhost')
                        . ';dbname=' . ($cfg['db_name'] ?? '') . ';charset=utf8mb4',
                    (string)($cfg['db_user'] ?? ''),
                    (string)($cfg['db_pass'] ?? ''),
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                $probe->query('SELECT 1');
                $dbState = 'connected';
            } catch (Throwable $e) {
                $dbState = 'error';
            }
        }
        json_out([
            'ok' => true,
            'service' => 'sacred-journey-bible-api',
            'time' => gmdate('Y-m-d\TH:i:s\Z'),
            'database' => $dbState,
        ]);
    }

    // POST /auth/register
    if ($route === '/auth/register') {
        if ($method !== 'POST') {
            error_out('method_not_allowed', 405);
        }
        $body = body_json();
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');
        $displayName = isset($body['display_name']) ? trim((string)$body['display_name']) : null;
        $language = trim((string)($body['language'] ?? 'en'));
        if (!valid_email($email)) {
            error_out('invalid_email', 422);
        }
        if (strlen($password) < 8) {
            error_out('password_too_short', 422);
        }
        if ($displayName !== null && strlen($displayName) > 120) {
            error_out('display_name_too_long', 422);
        }
        if (!valid_language($language)) {
            error_out('invalid_language', 422);
        }
        if (find_user_by_email($email) !== null) {
            error_out('email_already_registered', 409);
        }
        $stmt = db()->prepare(
            'INSERT INTO users (email, password_hash, display_name, language)
             VALUES (:email, :password_hash, :display_name, :language)'
        );
        $stmt->execute([
            ':email' => $email,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':display_name' => ($displayName === '' ? null : $displayName),
            ':language' => $language,
        ]);
        $user = find_user_by_email($email);
        auth_response($user, 201);
    }

    // POST /auth/login
    if ($route === '/auth/login') {
        if ($method !== 'POST') {
            error_out('method_not_allowed', 405);
        }
        $body = body_json();
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');
        if (!valid_email($email) || $password === '') {
            error_out('invalid_credentials', 401);
        }
        $user = find_user_by_email($email);
        if ($user === null || empty($user['password_hash'])
            || !password_verify($password, (string)$user['password_hash'])) {
            error_out('invalid_credentials', 401);
        }
        auth_response($user);
    }

    // POST /auth/google
    if ($route === '/auth/google') {
        if ($method !== 'POST') {
            error_out('method_not_allowed', 405);
        }
        $clientId = trim((string)(config()['google_client_id'] ?? ''));
        if ($clientId === '') {
            error_out('google_login_not_configured', 501);
        }
        $body = body_json();
        $idToken = trim((string)($body['id_token'] ?? ''));
        if ($idToken === '') {
            error_out('missing_id_token', 422);
        }
        $context = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
        $raw = @file_get_contents(
            'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken),
            false,
            $context
        );
        $info = $raw === false ? null : json_decode($raw, true);
        if (!is_array($info) || empty($info['sub']) || empty($info['email'])) {
            error_out('invalid_google_token', 401);
        }
        if ((string)($info['aud'] ?? '') !== $clientId) {
            error_out('invalid_google_token', 401);
        }
        $verified = $info['email_verified'] ?? false;
        if ($verified !== true && $verified !== 'true') {
            error_out('google_email_not_verified', 401);
        }
        if (isset($info['exp']) && (int)$info['exp'] < time()) {
            error_out('invalid_google_token', 401);
        }
        $email = strtolower(trim((string)$info['email']));
        $sub = (string)$info['sub'];
        $displayName = isset($info['name']) ? substr(trim((string)$info['name']), 0, 120) : null;

        $stmt = db()->prepare('SELECT * FROM users WHERE google_sub = :sub LIMIT 1');
        $stmt->execute([':sub' => $sub]);
        $user = $stmt->fetch();
        if ($user === false) {
            $user = find_user_by_email($email);
            if ($user !== null) {
                $upd = db()->prepare('UPDATE users SET google_sub = :sub WHERE id = :id');
                $upd->execute([':sub' => $sub, ':id' => (int)$user['id']]);
                $user['google_sub'] = $sub;
            } else {
                $ins = db()->prepare(
                    'INSERT INTO users (email, password_hash, google_sub, display_name, language)
                     VALUES (:email, NULL, :sub, :display_name, :language)'
                );
                $ins->execute([
                    ':email' => $email,
                    ':sub' => $sub,
                    ':display_name' => ($displayName === '' ? null : $displayName),
                    ':language' => 'en',
                ]);
                $user = find_user_by_email($email);
            }
        }
        auth_response($user);
    }

    // POST /auth/logout
    if ($route === '/auth/logout') {
        if ($method !== 'POST') {
            error_out('method_not_allowed', 405);
        }
        require_user();
        $stmt = db()->prepare('DELETE FROM auth_tokens WHERE token_hash = :token_hash');
        $stmt->execute([':token_hash' => hash('sha256', (string)bearer_token())]);
        json_out(['ok' => true]);
    }

    // GET /me and DELETE /me
    if ($route === '/me') {
        if ($method === 'GET') {
            json_out(['user' => public_user(require_user())]);
        }
        if ($method === 'DELETE') {
            $user = require_user();
            // Foreign keys cascade to auth_tokens, sync_items and push_tokens.
            $stmt = db()->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute([':id' => (int)$user['id']]);
            json_out(['deleted' => true]);
        }
        error_out('method_not_allowed', 405);
    }

    // GET /sync and POST /sync
    if ($route === '/sync') {
        $user = require_user();
        $userId = (int)$user['id'];
        if ($method === 'GET') {
            $stmt = db()->prepare(
                'SELECT item_type, item_key, payload, updated_at, deleted
                 FROM sync_items WHERE user_id = :user_id
                 ORDER BY updated_at ASC, id ASC'
            );
            $stmt->execute([':user_id' => $userId]);
            $items = [];
            foreach ($stmt->fetchAll() as $row) {
                $items[] = [
                    'item_type' => $row['item_type'],
                    'item_key' => $row['item_key'],
                    'payload' => $row['payload'] === null ? null : json_decode((string)$row['payload'], true),
                    'updated_at' => iso_utc((string)$row['updated_at']),
                    'deleted' => (bool)(int)$row['deleted'],
                ];
            }
            json_out(['items' => $items, 'server_time' => gmdate('Y-m-d\TH:i:s\Z')]);
        }
        if ($method === 'POST') {
            $body = body_json();
            $items = $body['items'] ?? null;
            if (!is_array($items)) {
                error_out('invalid_items', 422);
            }
            if (count($items) > 500) {
                error_out('too_many_items', 422);
            }
            $applied = 0;
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $sel = $pdo->prepare(
                    'SELECT updated_at FROM sync_items
                     WHERE user_id = :user_id AND item_type = :item_type AND item_key = :item_key
                     LIMIT 1'
                );
                $ins = $pdo->prepare(
                    'INSERT INTO sync_items (user_id, item_type, item_key, payload, updated_at, deleted)
                     VALUES (:user_id, :item_type, :item_key, :payload, :updated_at, :deleted)'
                );
                $upd = $pdo->prepare(
                    'UPDATE sync_items SET payload = :payload, updated_at = :updated_at, deleted = :deleted
                     WHERE user_id = :user_id AND item_type = :item_type AND item_key = :item_key'
                );
                foreach ($items as $item) {
                    if (!is_array($item)) {
                        error_out('invalid_item', 422);
                    }
                    $type = (string)($item['item_type'] ?? '');
                    $key = (string)($item['item_key'] ?? '');
                    if (!in_array($type, SYNC_TYPES, true)) {
                        error_out('invalid_item_type', 422);
                    }
                    if ($key === '' || strlen($key) > 191) {
                        error_out('invalid_item_key', 422);
                    }
                    $rawUpdated = $item['updated_at'] ?? null;
                    if (is_int($rawUpdated) || (is_string($rawUpdated) && ctype_digit($rawUpdated))) {
                        $ts = (int)$rawUpdated;
                        if ($ts > 4102444800) { // milliseconds since epoch
                            $ts = intdiv($ts, 1000);
                        }
                    } elseif (is_string($rawUpdated) && $rawUpdated !== '') {
                        $ts = strtotime($rawUpdated);
                        if ($ts === false) {
                            error_out('invalid_updated_at', 422);
                        }
                    } else {
                        error_out('invalid_updated_at', 422);
                    }
                    $updatedAt = gmdate('Y-m-d H:i:s', $ts);
                    $deleted = !empty($item['deleted']) ? 1 : 0;
                    $payload = array_key_exists('payload', $item) && $item['payload'] !== null
                        ? json_encode($item['payload'], JSON_UNESCAPED_UNICODE)
                        : null;
                    if ($payload === false) {
                        error_out('invalid_payload', 422);
                    }
                    $sel->execute([':user_id' => $userId, ':item_type' => $type, ':item_key' => $key]);
                    $existing = $sel->fetch();
                    if ($existing === false) {
                        $ins->execute([
                            ':user_id' => $userId, ':item_type' => $type, ':item_key' => $key,
                            ':payload' => $payload, ':updated_at' => $updatedAt, ':deleted' => $deleted,
                        ]);
                        $applied++;
                    } elseif ($updatedAt >= (string)$existing['updated_at']) {
                        // Last write wins, compared in UTC.
                        $upd->execute([
                            ':user_id' => $userId, ':item_type' => $type, ':item_key' => $key,
                            ':payload' => $payload, ':updated_at' => $updatedAt, ':deleted' => $deleted,
                        ]);
                        $applied++;
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            json_out(['applied' => $applied, 'server_time' => gmdate('Y-m-d\TH:i:s\Z')]);
        }
        error_out('method_not_allowed', 405);
    }

    // GET /content and GET /content/{slug}
    if ($route === '/content' || str_starts_with($route, '/content/')) {
        if ($method !== 'GET') {
            error_out('method_not_allowed', 405);
        }
        $columns = 'id, kind, slug, category, language, title, body, reference, image_url, sort_order, created_at, updated_at';
        if ($route === '/content') {
            $where = ['published = 1'];
            $params = [];
            $kind = trim((string)($_GET['kind'] ?? ''));
            if ($kind !== '') {
                if (!in_array($kind, CONTENT_KINDS, true)) {
                    error_out('invalid_kind', 422);
                }
                $where[] = 'kind = :kind';
                $params[':kind'] = $kind;
            }
            $language = trim((string)($_GET['language'] ?? ''));
            if ($language !== '') {
                if (!valid_language($language)) {
                    error_out('invalid_language', 422);
                }
                $where[] = 'language = :language';
                $params[':language'] = $language;
            }
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
            $limit = max(1, min(200, $limit));
            $offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;
            $sql = 'SELECT ' . $columns . ' FROM content_items WHERE ' . implode(' AND ', $where)
                . ' ORDER BY sort_order ASC, created_at DESC, id DESC LIMIT :limit OFFSET :offset';
            $stmt = db()->prepare($sql);
            foreach ($params as $name => $value) {
                $stmt->bindValue($name, $value, PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $items = array_map('content_out', $stmt->fetchAll());
            json_out(['items' => $items]);
        }
        $slug = urldecode(substr($route, strlen('/content/')));
        if ($slug === '' || str_contains($slug, '/')) {
            error_out('not_found', 404);
        }
        $stmt = db()->prepare(
            'SELECT ' . $columns . ' FROM content_items WHERE slug = :slug AND published = 1 LIMIT 1'
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch();
        if ($row === false) {
            error_out('not_found', 404);
        }
        json_out(['item' => content_out($row)]);
    }

    // POST /push/register
    if ($route === '/push/register') {
        if ($method !== 'POST') {
            error_out('method_not_allowed', 405);
        }
        $body = body_json();
        $token = trim((string)($body['token'] ?? ''));
        $platform = strtolower(trim((string)($body['platform'] ?? 'android')));
        if ($token === '' || strlen($token) > 512) {
            error_out('invalid_push_token', 422);
        }
        if (!in_array($platform, ['android', 'ios', 'web'], true)) {
            error_out('invalid_platform', 422);
        }
        $userId = null;
        if (bearer_token() !== null) {
            $userId = (int)require_user()['id'];
        }
        $stmt = db()->prepare(
            'INSERT INTO push_tokens (user_id, token, platform)
             VALUES (:user_id, :token, :platform)
             ON DUPLICATE KEY UPDATE
                user_id = COALESCE(VALUES(user_id), user_id),
                platform = VALUES(platform),
                updated_at = UTC_TIMESTAMP()'
        );
        $stmt->execute([':user_id' => $userId, ':token' => $token, ':platform' => $platform]);
        json_out(['ok' => true]);
    }

    error_out('not_found', 404);
} catch (PDOException $e) {
    error_out('database_error', 500);
} catch (Throwable $e) {
    error_out('internal_error', 500);
}

function content_out(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'kind' => $row['kind'],
        'slug' => $row['slug'],
        'category' => $row['category'],
        'language' => $row['language'],
        'title' => $row['title'],
        'body' => $row['body'],
        'reference' => $row['reference'],
        'image_url' => $row['image_url'],
        'sort_order' => (int)$row['sort_order'],
        'created_at' => iso_utc((string)$row['created_at']),
        'updated_at' => iso_utc((string)$row['updated_at']),
    ];
}
