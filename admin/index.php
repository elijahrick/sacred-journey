<?php
// Sacred Journey Bible App: admin panel.
// Server rendered, session login against admin_users, CSRF on every form.

declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
session_start();

const CONTENT_KINDS = ['article', 'daily_bread', 'quiz', 'wallpaper', 'music'];

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function config(): ?array
{
    $path = dirname(__DIR__) . '/config.php';
    if (!is_file($path)) {
        return null;
    }
    $loaded = require $path;
    return is_array($loaded) ? $loaded : null;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $cfg = config();
        $dsn = 'mysql:host=' . ($cfg['db_host'] ?? 'localhost')
            . ';dbname=' . ($cfg['db_name'] ?? '')
            . ';charset=utf8mb4';
        $pdo = new PDO($dsn, (string)($cfg['db_user'] ?? ''), (string)($cfg['db_pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Invalid CSRF token. Go back and try again.');
    }
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function redirect(string $page): void
{
    header('Location: index.php?page=' . urlencode($page));
    exit;
}

function layout(string $title, string $content): void
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $loggedIn = !empty($_SESSION['admin_id']);
    $page = (string)($_GET['page'] ?? 'dashboard');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' | Sacred Journey Admin</title><style>';
    echo ':root{--bg:#202332;--card:#262A3D;--card2:#2C3148;--line:#434E60;--tan:#BC9876;--mist:#8B9A9F;--text:#F4F1EC}';
    echo '*{box-sizing:border-box}body{background:var(--bg);color:var(--text);font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;padding-bottom:84px}';
    echo 'header{position:sticky;top:0;z-index:10;background:rgba(23,25,36,.96);backdrop-filter:blur(8px);padding:10px 16px;display:flex;align-items:center;gap:12px;border-bottom:1px solid var(--line)}';
    echo 'header img{width:40px;height:40px;border-radius:10px;object-fit:cover}';
    echo 'header .brand{font-weight:800;font-size:17px;line-height:1.15}header .sub{color:var(--mist);font-size:12px}';
    echo 'header .spacer{flex:1}.who{color:var(--mist);font-size:13px}';
    echo 'main{max-width:980px;margin:0 auto;padding:18px 16px}';
    echo 'h1{font-size:26px;margin:4px 0 6px}h2{font-size:19px;margin:0 0 12px}';
    echo '.card{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:18px;margin-bottom:16px}';
    echo '.flash{background:#2E3B33;border:1px solid var(--tan);padding:12px 14px;border-radius:12px;margin-bottom:16px}';
    echo '.note{color:var(--mist);line-height:1.5}.accent{color:var(--tan)}';
    echo '.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px}';
    echo '.stat{background:var(--card2);border:1px solid var(--line);border-radius:16px;padding:16px;text-align:center}';
    echo '.stat .num{font-size:32px;color:var(--tan);font-weight:800}.stat .lbl{color:var(--mist);font-size:13px;margin-top:2px}';
    echo '.actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}';
    echo '.tile{display:block;background:var(--card2);border:1px solid var(--line);border-radius:16px;padding:18px;color:var(--text);text-decoration:none}';
    echo '.tile b{display:block;font-size:16px;margin-bottom:4px}.tile span{color:var(--mist);font-size:13px;line-height:1.4}';
    echo '.tile:active,.tile:hover{border-color:var(--tan)}';
    echo 'label{display:block;margin:14px 0 6px;color:var(--mist);font-size:13px;font-weight:600}';
    echo 'input,select,textarea{width:100%;background:#171924;color:var(--text);border:1px solid var(--line);border-radius:12px;padding:13px;font-size:16px}';
    echo 'input:focus,select:focus,textarea:focus{outline:2px solid var(--tan);border-color:transparent}';
    echo 'button,.btn{display:inline-block;background:var(--tan);color:#202332;border:0;border-radius:12px;padding:13px 20px;font-weight:800;font-size:15px;cursor:pointer;margin-top:16px;text-decoration:none;text-align:center}';
    echo 'button.danger{background:#5A2E2E;color:#F4F1EC}button.ghost,.btn.ghost{background:var(--card2);color:var(--text);border:1px solid var(--line)}';
    echo 'button.small{padding:9px 14px;margin-top:0;font-size:13px}.full{width:100%}';
    echo '.row{display:flex;gap:12px;flex-wrap:wrap}.row>div{flex:1;min-width:150px}';
    echo '.chips{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}.chip{padding:8px 14px;border-radius:999px;border:1px solid var(--line);color:var(--mist);text-decoration:none;font-size:13px;font-weight:700}';
    echo '.chip.on{background:var(--tan);color:#202332;border-color:var(--tan)}';
    echo '.item{background:var(--card2);border:1px solid var(--line);border-radius:16px;padding:16px;margin-bottom:12px}';
    echo '.item h3{margin:0 0 6px;font-size:17px}.meta{color:var(--mist);font-size:12px;line-height:1.6}';
    echo '.badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800;margin-right:6px}';
    echo '.badge.pub{background:#2E4B38;color:#A7D7B5}.badge.draft{background:#4B4230;color:#E3C98F}.badge.kind{background:#333A55;color:#B9C4E8}';
    echo '.item .ops{display:flex;gap:10px;margin-top:12px}.item .ops a,.item .ops button{margin-top:0}';
    echo 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:10px 8px;border-bottom:1px solid var(--line);vertical-align:top;font-size:14px}th{color:var(--mist)}';
    echo '.tablewrap{overflow-x:auto}form.inline{display:inline}a{color:var(--tan)}';
    echo '.toggle{display:flex;align-items:center;gap:12px;background:#171924;border:1px solid var(--line);border-radius:12px;padding:13px;margin-top:14px}';
    echo '.toggle input{width:22px;height:22px;accent-color:var(--tan)}.toggle label{margin:0;color:var(--text);font-size:15px}';
    echo '.loginwrap{max-width:420px;margin:6vh auto 0}.loginwrap img{width:84px;height:84px;border-radius:20px;display:block;margin:0 auto 14px;object-fit:cover}';
    echo '.loginwrap h1{text-align:center}.loginwrap .note{text-align:center}';
    echo 'nav.bottom{position:fixed;left:0;right:0;bottom:0;z-index:10;background:rgba(23,25,36,.97);border-top:1px solid var(--line);display:flex}';
    echo 'nav.bottom a{flex:1;text-align:center;padding:10px 2px 12px;color:var(--mist);text-decoration:none;font-size:11px;font-weight:700}';
    echo 'nav.bottom a .ic{display:block;font-size:20px;line-height:1.2}nav.bottom a.on{color:var(--tan)}';
    echo '@media(min-width:760px){body{padding-bottom:0}nav.bottom{display:none}header .desk{display:flex;gap:18px}header .desk a{color:var(--mist);text-decoration:none;font-weight:700;font-size:14px}header .desk a.on{color:var(--tan)}}';
    echo '@media(max-width:759px){header .desk{display:none}.who{display:none}}';
    echo '</style></head><body>';
    echo '<header><img src="../logo.png" alt="Sacred Journey"><div><div class="brand">Sacred Journey</div><div class="sub">Admin dashboard</div></div>';
    if ($loggedIn) {
        $links = ['dashboard' => 'Dashboard', 'content' => 'Content', 'content_edit' => 'Add new', 'push' => 'Push', 'users' => 'Users'];
        echo '<div class="spacer"></div><div class="desk">';
        foreach ($links as $k => $label) {
            echo '<a class="' . ($page === $k ? 'on' : '') . '" href="index.php?page=' . $k . '">' . $label . '</a>';
        }
        echo '</div><span class="who">' . h($_SESSION['admin_name'] ?? '') . '</span>';
        echo '<form class="inline" method="post" action="index.php">' . csrf_field();
        echo '<input type="hidden" name="action" value="logout">';
        echo '<button class="small ghost" type="submit">Log out</button></form>';
    }
    echo '</header><main>';
    if ($flash !== null) {
        echo '<div class="flash">' . h($flash) . '</div>';
    }
    echo $content;
    echo '</main>';
    if ($loggedIn) {
        $nav = [
            'dashboard' => ['&#8962;', 'Home'],
            'content' => ['&#9776;', 'Content'],
            'content_edit' => ['&#43;', 'Add'],
            'push' => ['&#128276;', 'Push'],
            'users' => ['&#128101;', 'Users'],
        ];
        echo '<nav class="bottom">';
        foreach ($nav as $k => $v) {
            echo '<a class="' . ($page === $k ? 'on' : '') . '" href="index.php?page=' . $k . '"><span class="ic">' . $v[0] . '</span>' . $v[1] . '</a>';
        }
        echo '</nav>';
    }
    echo '</body></html>';
    exit;
}

if (config() === null) {
    // One-time installer. Runs only while config.php is missing and requires
    // the setup token whose sha256 hash is below. Writes config.php and
    // creates the first admin, then this branch never runs again.
    $setupTokenHash = 'ee52cca6da35e1db3ac1136fc2a8213a91a227088bcf45e4fd4fd15cc69e6e00';
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        csrf_check();
        $token = trim((string)($_POST['setup_token'] ?? ''));
        $dbHost = trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost';
        $dbName = trim((string)($_POST['db_name'] ?? ''));
        $dbUser = trim((string)($_POST['db_user'] ?? ''));
        $dbPass = (string)($_POST['db_pass'] ?? '');
        $adminUser = trim((string)($_POST['admin_username'] ?? ''));
        $adminPass = (string)($_POST['admin_password'] ?? '');
        if (!hash_equals($setupTokenHash, hash('sha256', $token))) {
            $error = 'Invalid setup token.';
        } elseif ($dbName === '' || $dbUser === '' || $dbPass === '' || $adminUser === '' || strlen($adminPass) < 8) {
            $error = 'Fill every field. Admin password needs at least 8 characters.';
        } else {
            try {
                $pdo = new PDO(
                    'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4',
                    $dbUser,
                    $dbPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
                $stmt = $pdo->prepare(
                    'INSERT INTO admin_users (username, password_hash) VALUES (:u, :p)
                     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)'
                );
                $stmt->execute([':u' => $adminUser, ':p' => password_hash($adminPass, PASSWORD_DEFAULT)]);
                $cfg = "<?php\nreturn [\n"
                    . "    'db_host' => " . var_export($dbHost, true) . ",\n"
                    . "    'db_name' => " . var_export($dbName, true) . ",\n"
                    . "    'db_user' => " . var_export($dbUser, true) . ",\n"
                    . "    'db_pass' => " . var_export($dbPass, true) . ",\n"
                    . "    'jwt_secret' => " . var_export(bin2hex(random_bytes(32)), true) . ",\n"
                    . "    'google_client_id' => '',\n"
                    . "    'fcm_server_key' => '',\n"
                    . "];\n";
                if (file_put_contents(dirname(__DIR__) . '/config.php', $cfg, LOCK_EX) === false) {
                    $error = 'Could not write config.php. Check folder permissions.';
                } else {
                    flash('Setup complete. Log in with your admin username and password.');
                    redirect('login');
                }
            } catch (Throwable $e) {
                $error = 'Database connection failed. Check the database values.';
            }
        }
    }
    $form = '<div class="card"><h1>Sacred Journey setup</h1>'
        . '<p class="note">One-time setup. Enter the setup token, database values, and your admin login.</p>'
        . ($error !== '' ? '<div class="flash">' . h($error) . '</div>' : '')
        . '<form method="post" action="index.php">' . csrf_field()
        . '<label>Setup token</label><input name="setup_token" type="password" required>'
        . '<label>Database host</label><input name="db_host" value="localhost" required>'
        . '<label>Database name</label><input name="db_name" required>'
        . '<label>Database user</label><input name="db_user" required>'
        . '<label>Database password</label><input name="db_pass" type="password" required>'
        . '<label>Admin username</label><input name="admin_username" required>'
        . '<label>Admin password</label><input name="admin_password" type="password" required>'
        . '<button type="submit">Complete setup</button></form></div>';
    layout('Setup', $form);
}

// Handle form posts.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'login') {
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $stmt = db()->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = :u LIMIT 1');
            $stmt->execute([':u' => $username]);
            $admin = $stmt->fetch();
            if ($admin !== false && password_verify($password, (string)$admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int)$admin['id'];
                $_SESSION['admin_name'] = (string)$admin['username'];
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                redirect('dashboard');
            }
            flash('Invalid username or password.');
            redirect('login');
        }

        if (empty($_SESSION['admin_id'])) {
            redirect('login');
        }

        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            header('Location: index.php?page=login');
            exit;
        }

        if ($action === 'content_save') {
            $id = (int)($_POST['id'] ?? 0);
            $kind = (string)($_POST['kind'] ?? '');
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            $category = trim((string)($_POST['category'] ?? ''));
            $language = trim((string)($_POST['language'] ?? 'en'));
            $title = trim((string)($_POST['title'] ?? ''));
            $body = (string)($_POST['body'] ?? '');
            $reference = trim((string)($_POST['reference'] ?? ''));
            $imageUrl = trim((string)($_POST['image_url'] ?? ''));
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $published = isset($_POST['published']) ? 1 : 0;
            if (!in_array($kind, CONTENT_KINDS, true)) {
                flash('Invalid content kind.');
                redirect('content');
            }
            if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > 191) {
                flash('Slug must use lowercase letters, numbers and single hyphens only.');
                redirect('content');
            }
            if ($title === '' || strlen($title) > 255) {
                flash('Title is required and must be 255 characters or less.');
                redirect('content');
            }
            $params = [
                ':kind' => $kind,
                ':slug' => $slug,
                ':category' => ($category === '' ? null : $category),
                ':language' => ($language === '' ? 'en' : $language),
                ':title' => $title,
                ':body' => ($body === '' ? null : $body),
                ':reference' => ($reference === '' ? null : $reference),
                ':image_url' => ($imageUrl === '' ? null : $imageUrl),
                ':sort_order' => $sortOrder,
                ':published' => $published,
            ];
            try {
                if ($id > 0) {
                    $params[':id'] = $id;
                    $stmt = db()->prepare(
                        'UPDATE content_items SET kind = :kind, slug = :slug, category = :category,
                         language = :language, title = :title, body = :body, reference = :reference,
                         image_url = :image_url, sort_order = :sort_order, published = :published
                         WHERE id = :id'
                    );
                    $stmt->execute($params);
                    flash('Content updated.');
                } else {
                    $stmt = db()->prepare(
                        'INSERT INTO content_items
                         (kind, slug, category, language, title, body, reference, image_url, sort_order, published)
                         VALUES (:kind, :slug, :category, :language, :title, :body, :reference,
                                 :image_url, :sort_order, :published)'
                    );
                    $stmt->execute($params);
                    flash('Content created.');
                }
            } catch (PDOException $e) {
                if ((string)$e->getCode() === '23000') {
                    flash('That slug is already used by another content item.');
                } else {
                    throw $e;
                }
            }
            redirect('content');
        }

        if ($action === 'content_delete') {
            $stmt = db()->prepare('DELETE FROM content_items WHERE id = :id');
            $stmt->execute([':id' => (int)($_POST['id'] ?? 0)]);
            flash('Content deleted.');
            redirect('content');
        }

        if ($action === 'push_queue') {
            $title = trim((string)($_POST['title'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            if ($title === '' || $body === '') {
                flash('Push title and body are both required.');
                redirect('push');
            }
            $cfg = config();
            $hasKey = trim((string)($cfg['fcm_server_key'] ?? '')) !== '';
            $status = $hasKey ? 'queued' : 'disabled_no_key';
            $stmt = db()->prepare(
                'INSERT INTO push_queue (title, body, data, status) VALUES (:title, :body, NULL, :status)'
            );
            $stmt->execute([':title' => $title, ':body' => $body, ':status' => $status]);
            flash($hasKey
                ? 'Announcement queued. Sending is handled by the push sender once FCM is wired.'
                : 'Announcement saved with status disabled_no_key: no FCM server key is configured, so nothing was sent.');
            redirect('push');
        }
    } catch (PDOException $e) {
        layout('Database error', '<div class="card"><h1>Database error</h1>'
            . '<p>The database could not be reached or the schema is not imported yet. '
            . 'Check config.php values and import schema.sql, then reload.</p></div>');
    }
    redirect('dashboard');
}

$page = (string)($_GET['page'] ?? 'dashboard');

if (empty($_SESSION['admin_id'])) {
    $html = '<div class="loginwrap"><div class="card"><img src="../logo.png" alt="Sacred Journey">'
        . '<h1>Welcome back</h1><p class="note">Log in to manage Sacred Journey content.</p>'
        . '<form method="post" action="index.php">' . csrf_field()
        . '<input type="hidden" name="action" value="login">'
        . '<label for="username">Username</label>'
        . '<input id="username" name="username" autocomplete="username" required>'
        . '<label for="password">Password</label>'
        . '<input id="password" name="password" type="password" autocomplete="current-password" required>'
        . '<button class="full" type="submit">Log in</button></form></div></div>';
    layout('Login', $html);
}

try {
    if ($page === 'content') {
        $kind = (string)($_GET['kind'] ?? '');
        $sql = 'SELECT id, kind, slug, category, language, title, sort_order, published, updated_at
                FROM content_items';
        $params = [];
        if (in_array($kind, CONTENT_KINDS, true)) {
            $sql .= ' WHERE kind = :kind';
            $params[':kind'] = $kind;
        }
        $sql .= ' ORDER BY kind ASC, sort_order ASC, id DESC LIMIT 200';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $kindLabels = ['article' => 'Articles', 'daily_bread' => 'Daily Bread', 'quiz' => 'Quiz', 'wallpaper' => 'Wallpapers', 'music' => 'Music'];
        $html = '<h1>Content</h1><p class="note">Everything shown in the app Library.</p>';
        $html .= '<div class="chips"><a class="chip' . ($kind === '' ? ' on' : '') . '" href="index.php?page=content">All</a>';
        foreach ($kindLabels as $k => $label) {
            $html .= '<a class="chip' . ($kind === $k ? ' on' : '') . '" href="index.php?page=content&amp;kind=' . $k . '">' . $label . '</a>';
        }
        $html .= '</div>';
        $html .= '<p><a class="btn" href="index.php?page=content_edit">+ Add new content</a></p>';
        if ($rows === []) {
            $html .= '<div class="card"><p class="note">No content here yet. Tap Add new content to create the first item.</p></div>';
        }
        foreach ($rows as $row) {
            $html .= '<div class="item"><h3>' . h($row['title']) . '</h3><div class="meta">'
                . '<span class="badge kind">' . h($kindLabels[$row['kind']] ?? $row['kind']) . '</span>'
                . ((int)$row['published'] === 1 ? '<span class="badge pub">Published</span>' : '<span class="badge draft">Draft</span>')
                . 'Language: ' . h($row['language']) . ' &middot; Order: ' . h($row['sort_order'])
                . '<br>Updated: ' . h($row['updated_at']) . ' UTC</div>'
                . '<div class="ops"><a class="btn ghost small" href="index.php?page=content_edit&amp;id=' . (int)$row['id'] . '">Edit</a>'
                . '<form class="inline" method="post" action="index.php" '
                . 'onsubmit="return confirm(\'Delete this content item?\')">' . csrf_field()
                . '<input type="hidden" name="action" value="content_delete">'
                . '<input type="hidden" name="id" value="' . (int)$row['id'] . '">'
                . '<button class="small danger" type="submit">Delete</button></form></div></div>';
        }
        layout('Content', $html);
    }

    if ($page === 'content_edit') {
        $id = (int)($_GET['id'] ?? 0);
        $item = [
            'id' => 0, 'kind' => 'article', 'slug' => '', 'category' => '', 'language' => 'en',
            'title' => '', 'body' => '', 'reference' => '', 'image_url' => '',
            'sort_order' => 0, 'published' => 0,
        ];
        if ($id > 0) {
            $stmt = db()->prepare('SELECT * FROM content_items WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $found = $stmt->fetch();
            if ($found === false) {
                flash('Content item not found.');
                redirect('content');
            }
            $item = $found;
        }
        $html = '<div class="card"><h1>' . ($id > 0 ? 'Edit content' : 'New content') . '</h1>';
        $html .= '<form method="post" action="index.php">' . csrf_field();
        $html .= '<input type="hidden" name="action" value="content_save">';
        $html .= '<input type="hidden" name="id" value="' . (int)$item['id'] . '">';
        $kindLabels = ['article' => 'Article', 'daily_bread' => 'Daily Bread', 'quiz' => 'Quiz question', 'wallpaper' => 'Wallpaper', 'music' => 'Music track'];
        $languages = ['en' => 'English', 'te' => 'Telugu', 'hi' => 'Hindi', 'ta' => 'Tamil', 'ml' => 'Malayalam', 'kn' => 'Kannada', 'mr' => 'Marathi', 'bn' => 'Bengali', 'pa' => 'Punjabi', 'or' => 'Odia', 'gu' => 'Gujarati', 'as' => 'Assamese', 'ur' => 'Urdu'];
        $html .= '<div class="row"><div><label for="kind">Type</label><select id="kind" name="kind">';
        foreach ($kindLabels as $k => $label) {
            $html .= '<option value="' . $k . '"' . ($item['kind'] === $k ? ' selected' : '') . '>' . $label . '</option>';
        }
        $html .= '</select></div>';
        $html .= '<div><label for="language">Language</label><select id="language" name="language">';
        foreach ($languages as $code => $label) {
            $html .= '<option value="' . $code . '"' . ($item['language'] === $code ? ' selected' : '') . '>' . $label . '</option>';
        }
        $html .= '</select></div>';
        $html .= '<div><label for="category">Category</label>'
            . '<input id="category" name="category" value="' . h($item['category']) . '" maxlength="120"></div></div>';
        $html .= '<p class="note" id="music-help" style="display:none">Peaceful Sleeping Music track: '
            . 'Title is the track name. Body must be the audio file URL (mp3 link). '
            . 'Image URL is the cover image. Duration or category goes in the field below the body. '
            . 'Publish to show it in the app Music player.</p>';
        $html .= '<label for="title" id="title-label">Title</label>'
            . '<input id="title" name="title" value="' . h($item['title']) . '" maxlength="255" required>';
        $html .= '<label for="slug">Link name (auto filled from title)</label>'
            . '<input id="slug" name="slug" value="' . h($item['slug']) . '" maxlength="191" required>'
            . '<script>var t=document.getElementById("title"),g=document.getElementById("slug");'
            . 't.addEventListener("input",function(){if(g.dataset.touched)return;'
            . 'g.value=t.value.toLowerCase().replace(/[^a-z0-9]+/g,"-").replace(/^-+|-+$/g,"");});'
            . 'g.addEventListener("input",function(){g.dataset.touched="1";});</script>';
        $html .= '<label for="body" id="body-label">Body</label>'
            . '<textarea id="body" name="body" rows="10">' . h($item['body']) . '</textarea>';
        $html .= '<label for="reference" id="reference-label">Bible reference</label>'
            . '<input id="reference" name="reference" value="' . h($item['reference']) . '" maxlength="255">';
        $html .= '<label for="image_url" id="image-label">Image URL</label>'
            . '<input id="image_url" name="image_url" value="' . h($item['image_url']) . '" maxlength="1024">';
        $html .= '<div class="row"><div><label for="sort_order">Sort order</label>'
            . '<input id="sort_order" name="sort_order" type="number" value="' . h($item['sort_order']) . '"></div>';
        $html .= '</div>';
        $html .= '<div class="toggle"><input id="published" name="published" type="checkbox" value="1"'
            . ((int)$item['published'] === 1 ? ' checked' : '') . '>'
            . '<label for="published">Publish in the app</label></div>';
        $html .= '<script>(function(){var k=document.getElementById("kind");'
            . 'function upd(){var m=k.value==="music";'
            . 'document.getElementById("music-help").style.display=m?"block":"none";'
            . 'document.getElementById("title-label").textContent=m?"Track name":"Title";'
            . 'document.getElementById("body-label").textContent=m?"Audio file URL (mp3 link)":"Body";'
            . 'document.getElementById("reference-label").textContent=m?"Duration or category (example: 10 min, Sleep)":"Bible reference";'
            . 'document.getElementById("image-label").textContent=m?"Cover image URL":"Image URL";}'
            . 'k.addEventListener("change",upd);upd();})();</script>';
        $html .= '<button class="full" type="submit">Save</button></form></div>';
        layout($id > 0 ? 'Edit content' : 'New content', $html);
    }

    if ($page === 'push') {
        $cfg = config();
        $hasKey = trim((string)($cfg['fcm_server_key'] ?? '')) !== '';
        $tokenCount = (int)db()->query('SELECT COUNT(*) FROM push_tokens')->fetchColumn();
        $queue = db()->query(
            'SELECT id, title, body, status, created_at FROM push_queue ORDER BY id DESC LIMIT 20'
        )->fetchAll();
        $html = '<div class="card"><h1>Push announcement</h1>';
        $html .= '<p class="note">Registered device tokens: ' . $tokenCount . '. ';
        $html .= $hasKey
            ? 'An FCM server key is configured: announcements are queued for the push sender.'
            : 'No FCM server key is configured yet: announcements are saved with status disabled_no_key and nothing is sent.';
        $html .= '</p>';
        $html .= '<form method="post" action="index.php">' . csrf_field();
        $html .= '<input type="hidden" name="action" value="push_queue">';
        $html .= '<label for="ptitle">Title</label><input id="ptitle" name="title" maxlength="255" required>';
        $html .= '<label for="pbody">Body</label><textarea id="pbody" name="body" rows="4" required></textarea>';
        $html .= '<button type="submit">' . ($hasKey ? 'Queue announcement' : 'Save announcement (sending disabled)') . '</button>';
        $html .= '</form></div>';
        $html .= '<div class="card"><h2>Recent announcements</h2><div class="tablewrap"><table>'
            . '<tr><th>Title</th><th>Status</th><th>Created (UTC)</th></tr>';
        foreach ($queue as $row) {
            $html .= '<tr><td>' . h($row['title']) . '</td><td>' . h($row['status']) . '</td>'
                . '<td>' . h($row['created_at']) . '</td></tr>';
        }
        if ($queue === []) {
            $html .= '<tr><td colspan="3" class="note">Nothing queued yet.</td></tr>';
        }
        $html .= '</table></div></div>';
        layout('Push announcement', $html);
    }

    if ($page === 'users') {
        $count = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $rows = db()->query(
            'SELECT id, email, display_name, language, created_at FROM users ORDER BY id DESC LIMIT 100'
        )->fetchAll();
        $html = '<div class="card"><h1>Users: ' . $count . ' total</h1>';
        $html .= '<p class="note">Showing the latest 100. Password hashes are never shown.</p>';
        $html .= '<div class="tablewrap"><table><tr><th>Email</th><th>Name</th><th>Language</th><th>Created (UTC)</th></tr>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . h($row['email']) . '</td><td>' . h($row['display_name']) . '</td>'
                . '<td>' . h($row['language']) . '</td><td>' . h($row['created_at']) . '</td></tr>';
        }
        if ($rows === []) {
            $html .= '<tr><td colspan="4" class="note">No users yet.</td></tr>';
        }
        $html .= '</table></div></div>';
        layout('Users', $html);
    }

    // Dashboard (default page).
    $users = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $content = (int)db()->query('SELECT COUNT(*) FROM content_items')->fetchColumn();
    $published = (int)db()->query('SELECT COUNT(*) FROM content_items WHERE published = 1')->fetchColumn();
    $tokens = (int)db()->query('SELECT COUNT(*) FROM push_tokens')->fetchColumn();
    $recent = db()->query(
        'SELECT id, kind, title, language, published FROM content_items ORDER BY id DESC LIMIT 5'
    )->fetchAll();
    $html = '<h1>Dashboard</h1><p class="note">Sacred Journey app overview.</p>';
    $html .= '<div class="stats">'
        . '<div class="stat"><div class="num">' . $users . '</div><div class="lbl">App users</div></div>'
        . '<div class="stat"><div class="num">' . $published . '</div><div class="lbl">Published</div></div>'
        . '<div class="stat"><div class="num">' . $content . '</div><div class="lbl">Total content</div></div>'
        . '<div class="stat"><div class="num">' . $tokens . '</div><div class="lbl">Push devices</div></div>'
        . '</div>';
    $html .= '<div class="card" style="margin-top:16px"><h2>Quick actions</h2><div class="actions">'
        . '<a class="tile" href="index.php?page=content_edit"><b>+ Add content</b><span>Article, Daily Bread, quiz or wallpaper</span></a>'
        . '<a class="tile" href="index.php?page=content"><b>Manage content</b><span>Edit, publish or delete items</span></a>'
        . '<a class="tile" href="index.php?page=push"><b>Push announcement</b><span>Send a message to app users</span></a>'
        . '<a class="tile" href="index.php?page=users"><b>App users</b><span>See who created an account</span></a>'
        . '</div></div>';
    $html .= '<div class="card"><h2>Latest content</h2>';
    if ($recent === []) {
        $html .= '<p class="note">Nothing yet. Tap Add content to publish your first item.</p>';
    }
    foreach ($recent as $row) {
        $html .= '<div class="item"><h3>' . h($row['title']) . '</h3><div class="meta">'
            . '<span class="badge kind">' . h($row['kind']) . '</span>'
            . ((int)$row['published'] === 1 ? '<span class="badge pub">Published</span>' : '<span class="badge draft">Draft</span>')
            . h($row['language']) . '</div>'
            . '<div class="ops"><a class="btn ghost small" href="index.php?page=content_edit&amp;id=' . (int)$row['id'] . '">Edit</a></div></div>';
    }
    $html .= '</div>';
    layout('Dashboard', $html);
} catch (PDOException $e) {
    layout('Database error', '<div class="card"><h1>Database error</h1>'
        . '<p>The database could not be reached or the schema is not imported yet. '
        . 'Check config.php values and import schema.sql, then reload.</p></div>');
}
