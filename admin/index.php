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

const CONTENT_KINDS = ['article', 'daily_bread', 'quiz', 'wallpaper'];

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
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' | Sacred Journey Admin</title><style>';
    echo 'body{background:#202332;color:#F0F2F0;font-family:system-ui,Arial,sans-serif;margin:0}';
    echo 'header{background:#171924;padding:14px 20px;display:flex;flex-wrap:wrap;gap:14px;align-items:center}';
    echo 'header .brand{color:#BC9876;font-weight:700;margin-right:10px}';
    echo 'header a{color:#8B9A9F;text-decoration:none}header a:hover{color:#BC9876}';
    echo 'main{max-width:980px;margin:0 auto;padding:20px}';
    echo '.card{background:#262A3D;border:1px solid #434E60;border-radius:10px;padding:18px;margin-bottom:18px}';
    echo '.flash{background:#2E3B33;border:1px solid #BC9876;color:#F0F2F0;padding:10px 14px;border-radius:8px;margin-bottom:16px}';
    echo '.note{color:#8B9A9F}.accent{color:#BC9876}';
    echo 'table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px;border-bottom:1px solid #434E60;vertical-align:top}';
    echo 'th{color:#8B9A9F;font-weight:600}';
    echo 'label{display:block;margin:12px 0 4px;color:#8B9A9F}';
    echo 'input,select,textarea{width:100%;box-sizing:border-box;background:#171924;color:#F0F2F0;border:1px solid #434E60;border-radius:6px;padding:9px}';
    echo 'button{background:#BC9876;color:#202332;border:0;border-radius:6px;padding:9px 16px;font-weight:700;cursor:pointer;margin-top:14px}';
    echo 'button.danger{background:#434E60;color:#F0F2F0}button.small{padding:5px 10px;margin-top:0}';
    echo '.row{display:flex;gap:14px;flex-wrap:wrap}.row>div{flex:1;min-width:180px}';
    echo '.stats{display:flex;gap:14px;flex-wrap:wrap}.stat{flex:1;min-width:150px;text-align:center}';
    echo '.stat .num{font-size:30px;color:#BC9876;font-weight:700}';
    echo 'form.inline{display:inline}a{color:#BC9876}';
    echo '</style></head><body>';
    echo '<header><span class="brand">Sacred Journey Admin</span>';
    if ($loggedIn) {
        echo '<a href="index.php?page=dashboard">Dashboard</a>';
        echo '<a href="index.php?page=content">Content</a>';
        echo '<a href="index.php?page=content_edit">New content</a>';
        echo '<a href="index.php?page=push">Push announcement</a>';
        echo '<a href="index.php?page=users">Users</a>';
        echo '<form class="inline" method="post" action="index.php">' . csrf_field();
        echo '<input type="hidden" name="action" value="logout">';
        echo '<button class="small danger" type="submit">Log out (' . h($_SESSION['admin_name'] ?? '') . ')</button></form>';
    }
    echo '</header><main>';
    if ($flash !== null) {
        echo '<div class="flash">' . h($flash) . '</div>';
    }
    echo $content;
    echo '</main></body></html>';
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
    $html = '<div class="card"><h1>Admin login</h1>'
        . '<p class="note">First time here: create an admin with the command line script '
        . 'admin/create-admin.php as described in README.md. There is no default account.</p>'
        . '<form method="post" action="index.php">' . csrf_field()
        . '<input type="hidden" name="action" value="login">'
        . '<label for="username">Username</label>'
        . '<input id="username" name="username" autocomplete="username" required>'
        . '<label for="password">Password</label>'
        . '<input id="password" name="password" type="password" autocomplete="current-password" required>'
        . '<button type="submit">Log in</button></form></div>';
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

        $html = '<div class="card"><h1>Content</h1>';
        $html .= '<form method="get" action="index.php"><input type="hidden" name="page" value="content">';
        $html .= '<div class="row"><div><label for="kind">Filter by kind</label><select id="kind" name="kind">';
        $html .= '<option value="">All kinds</option>';
        foreach (CONTENT_KINDS as $k) {
            $html .= '<option value="' . h($k) . '"' . ($kind === $k ? ' selected' : '') . '>' . h($k) . '</option>';
        }
        $html .= '</select></div><div><button type="submit">Filter</button> ';
        $html .= '<a href="index.php?page=content_edit">New content</a></div></div></form>';
        $html .= '<table><tr><th>Title</th><th>Kind</th><th>Slug</th><th>Language</th>'
            . '<th>Sort</th><th>Published</th><th>Actions</th></tr>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . h($row['title']) . '</td><td>' . h($row['kind']) . '</td>'
                . '<td>' . h($row['slug']) . '</td><td>' . h($row['language']) . '</td>'
                . '<td>' . h($row['sort_order']) . '</td>'
                . '<td>' . ((int)$row['published'] === 1 ? 'Yes' : 'No') . '</td>'
                . '<td><a href="index.php?page=content_edit&amp;id=' . (int)$row['id'] . '">Edit</a> '
                . '<form class="inline" method="post" action="index.php" '
                . 'onsubmit="return confirm(\'Delete this content item?\')">' . csrf_field()
                . '<input type="hidden" name="action" value="content_delete">'
                . '<input type="hidden" name="id" value="' . (int)$row['id'] . '">'
                . '<button class="small danger" type="submit">Delete</button></form></td></tr>';
        }
        if ($rows === []) {
            $html .= '<tr><td colspan="7" class="note">No content items yet.</td></tr>';
        }
        $html .= '</table></div>';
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
        $html .= '<div class="row"><div><label for="kind">Kind</label><select id="kind" name="kind">';
        foreach (CONTENT_KINDS as $k) {
            $html .= '<option value="' . h($k) . '"' . ($item['kind'] === $k ? ' selected' : '') . '>' . h($k) . '</option>';
        }
        $html .= '</select></div>';
        $html .= '<div><label for="language">Language code</label>'
            . '<input id="language" name="language" value="' . h($item['language']) . '" maxlength="16"></div>';
        $html .= '<div><label for="category">Category</label>'
            . '<input id="category" name="category" value="' . h($item['category']) . '" maxlength="120"></div></div>';
        $html .= '<label for="title">Title</label>'
            . '<input id="title" name="title" value="' . h($item['title']) . '" maxlength="255" required>';
        $html .= '<label for="slug">Slug: lowercase letters, numbers and hyphens, unique</label>'
            . '<input id="slug" name="slug" value="' . h($item['slug']) . '" maxlength="191" required>';
        $html .= '<label for="body">Body</label>'
            . '<textarea id="body" name="body" rows="10">' . h($item['body']) . '</textarea>';
        $html .= '<label for="reference">Bible reference</label>'
            . '<input id="reference" name="reference" value="' . h($item['reference']) . '" maxlength="255">';
        $html .= '<label for="image_url">Image URL</label>'
            . '<input id="image_url" name="image_url" value="' . h($item['image_url']) . '" maxlength="1024">';
        $html .= '<div class="row"><div><label for="sort_order">Sort order</label>'
            . '<input id="sort_order" name="sort_order" type="number" value="' . h($item['sort_order']) . '"></div>';
        $html .= '<div><label for="published">Published</label>'
            . '<input id="published" name="published" type="checkbox" value="1" style="width:auto"'
            . ((int)$item['published'] === 1 ? ' checked' : '') . '> Visible in the app API</div></div>';
        $html .= '<button type="submit">Save content</button></form></div>';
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
        $html .= '<div class="card"><h2>Recent queue</h2><table>'
            . '<tr><th>Title</th><th>Status</th><th>Created (UTC)</th></tr>';
        foreach ($queue as $row) {
            $html .= '<tr><td>' . h($row['title']) . '</td><td>' . h($row['status']) . '</td>'
                . '<td>' . h($row['created_at']) . '</td></tr>';
        }
        if ($queue === []) {
            $html .= '<tr><td colspan="3" class="note">Nothing queued yet.</td></tr>';
        }
        $html .= '</table></div>';
        layout('Push announcement', $html);
    }

    if ($page === 'users') {
        $count = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $rows = db()->query(
            'SELECT id, email, display_name, language, created_at FROM users ORDER BY id DESC LIMIT 100'
        )->fetchAll();
        $html = '<div class="card"><h1>Users: ' . $count . ' total</h1>';
        $html .= '<p class="note">Showing the latest 100. Password hashes are never shown.</p>';
        $html .= '<table><tr><th>Email</th><th>Name</th><th>Language</th><th>Created (UTC)</th></tr>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . h($row['email']) . '</td><td>' . h($row['display_name']) . '</td>'
                . '<td>' . h($row['language']) . '</td><td>' . h($row['created_at']) . '</td></tr>';
        }
        if ($rows === []) {
            $html .= '<tr><td colspan="4" class="note">No users yet.</td></tr>';
        }
        $html .= '</table></div>';
        layout('Users', $html);
    }

    // Dashboard (default page).
    $users = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $content = (int)db()->query('SELECT COUNT(*) FROM content_items')->fetchColumn();
    $published = (int)db()->query('SELECT COUNT(*) FROM content_items WHERE published = 1')->fetchColumn();
    $tokens = (int)db()->query('SELECT COUNT(*) FROM push_tokens')->fetchColumn();
    $queued = (int)db()->query("SELECT COUNT(*) FROM push_queue WHERE status = 'queued'")->fetchColumn();
    $html = '<div class="card"><h1>Dashboard</h1><div class="stats">'
        . '<div class="stat"><div class="num">' . $users . '</div><div class="note">Users</div></div>'
        . '<div class="stat"><div class="num">' . $content . '</div><div class="note">Content items</div></div>'
        . '<div class="stat"><div class="num">' . $published . '</div><div class="note">Published</div></div>'
        . '<div class="stat"><div class="num">' . $tokens . '</div><div class="note">Push tokens</div></div>'
        . '<div class="stat"><div class="num">' . $queued . '</div><div class="note">Queued pushes</div></div>'
        . '</div></div>';
    $html .= '<div class="card"><h2>Quick links</h2>'
        . '<p><a href="index.php?page=content">Manage content</a> | '
        . '<a href="index.php?page=content_edit">Create content</a> | '
        . '<a href="index.php?page=push">Queue a push announcement</a> | '
        . '<a href="index.php?page=users">View users</a></p>'
        . '<p class="note">API health check: open ../api/health in the browser. '
        . 'It should return JSON with ok true.</p></div>';
    layout('Dashboard', $html);
} catch (PDOException $e) {
    layout('Database error', '<div class="card"><h1>Database error</h1>'
        . '<p>The database could not be reached or the schema is not imported yet. '
        . 'Check config.php values and import schema.sql, then reload.</p></div>');
}
