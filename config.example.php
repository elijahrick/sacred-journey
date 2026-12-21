<?php
// Sacred Journey Bible App: backend configuration example.
// Copy this file to config.php on the server and fill in real values.
// config.php is gitignored and must never be committed.
// No real credentials belong in this example file.

return [
    // MySQL / MariaDB connection (from Hostinger hPanel: Databases, MySQL Databases).
    'db_host' => 'localhost',
    'db_name' => 'REPLACE_WITH_DATABASE_NAME',
    'db_user' => 'REPLACE_WITH_DATABASE_USER',
    'db_pass' => 'REPLACE_WITH_DATABASE_PASSWORD',

    // Long random secret for this installation. Generate one locally, for example:
    // php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    // Reserved for future signing needs. Auth tokens themselves are random and
    // stored only as sha256 hashes in the auth_tokens table.
    'jwt_secret' => 'REPLACE_WITH_LONG_RANDOM_SECRET',

    // Google OAuth Web client ID (the audience the Android app requests an ID token for).
    // Leave empty until Raj provides it: Google login then returns HTTP 501 with
    // error "google_login_not_configured". Do not invent a value.
    'google_client_id' => '',

    // Firebase Cloud Messaging server key.
    // Leave empty until Raj provides it: push sending stays disabled and
    // announcements are only queued in push_queue with status disabled_no_key.
    // Do not invent a value.
    'fcm_server_key' => '',

    // Admin bootstrap note:
    // There is no default admin account. After importing schema.sql, create the
    // first admin from the command line:
    //   php admin/create-admin.php <username> <password>
    // See README.md for the Hostinger steps if SSH is not available.
];
