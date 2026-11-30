<?php

function db_connect(array $c): PDO
{
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $dsn = 'mysql:host=' . $c['host'] . ';port=' . ($c['port'] ?? 3306) . ';dbname=' . $c['name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $opts + [PDO::ATTR_EMULATE_PREPARES => false]);
    } else {
        $pdo = new PDO('sqlite:' . $c['path'], null, null, $opts);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = db_connect(config('db', []));
    }
    return $pdo;
}

function db_driver(): string
{
    return config('db', [])['driver'] ?? 'sqlite';
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute(array_values($params));
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r ?: null;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int)db()->lastInsertId();
}

function update(string $table, array $data, int $id): void
{
    if (!$data) return;
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
    q("UPDATE $table SET $set WHERE id = ?", [...array_values($data), $id]);
}

/** Build "?, ?, ?" for IN clauses. */
function in_list(array $vals): string
{
    return implode(',', array_fill(0, max(1, count($vals)), '?'));
}

function all_settings(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        try {
            foreach (rows('SELECT skey, svalue FROM settings') as $r) {
                $cache[$r['skey']] = $r['svalue'];
            }
        } catch (PDOException $e) {
            $cache = [];
        }
    }
    return $cache;
}

function setting(string $key, $default = null)
{
    $all = all_settings();
    return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
}

function set_setting(string $key, $value): void
{
    if (val('SELECT COUNT(*) FROM settings WHERE skey = ?', [$key])) {
        q('UPDATE settings SET svalue = ? WHERE skey = ?', [(string)$value, $key]);
    } else {
        q('INSERT INTO settings (skey, svalue) VALUES (?, ?)', [$key, (string)$value]);
    }
    all_settings(true);
}

function schema_statements(string $driver): array
{
    $my = $driver === 'mysql';
    $pk = $my ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $id = $my ? 'INT UNSIGNED' : 'INTEGER';
    $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $t = fn(string $name, string $cols) => "CREATE TABLE IF NOT EXISTS $name ($cols)$tail";

    return [
        $t('settings', "skey VARCHAR(100) NOT NULL PRIMARY KEY, svalue TEXT"),

        $t('users', "id $pk, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'member',
            client_id $id NULL, phone VARCHAR(40) NULL, title VARCHAR(120) NULL,
            active TINYINT NOT NULL DEFAULT 1, must_change_password TINYINT NOT NULL DEFAULT 0,
            last_login_at DATETIME NULL, last_seen_at DATETIME NULL, created_at DATETIME NOT NULL"),

        $t('login_attempts', "id $pk, ip VARCHAR(64) NOT NULL, email VARCHAR(190) NULL, created_at DATETIME NOT NULL"),

        $t('clients', "id $pk, name VARCHAR(190) NOT NULL, platform VARCHAR(40) NULL, platform_username VARCHAR(190) NULL,
            company VARCHAR(190) NULL, email VARCHAR(190) NULL, phone VARCHAR(60) NULL, whatsapp VARCHAR(60) NULL,
            country VARCHAR(80) NULL, timezone VARCHAR(60) NULL, website VARCHAR(255) NULL, tags VARCHAR(255) NULL,
            source VARCHAR(80) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', notes TEXT NULL,
            owner_id $id NULL, created_by $id NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL"),

        $t('leads', "id $pk, name VARCHAR(190) NOT NULL, company VARCHAR(190) NULL, email VARCHAR(190) NULL, phone VARCHAR(60) NULL,
            platform VARCHAR(40) NULL, source VARCHAR(80) NULL, service_interest VARCHAR(255) NULL, est_value DECIMAL(12,2) NOT NULL DEFAULT 0,
            stage VARCHAR(20) NOT NULL DEFAULT 'new', owner_id $id NULL, next_followup DATE NULL, notes TEXT NULL,
            client_id $id NULL, lost_reason VARCHAR(255) NULL, sort_order INT NOT NULL DEFAULT 0,
            created_by $id NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL"),

        $t('orders', "id $pk, client_id $id NOT NULL, title VARCHAR(255) NOT NULL, platform VARCHAR(40) NULL, order_url VARCHAR(500) NULL,
            price DECIMAL(12,2) NOT NULL DEFAULT 0, currency VARCHAR(8) NOT NULL DEFAULT 'USD', amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'new', priority VARCHAR(10) NOT NULL DEFAULT 'normal', billing_type VARCHAR(20) NOT NULL DEFAULT 'one_time',
            start_date DATE NULL, due_date DATE NULL, completed_at DATETIME NULL,
            website_url VARCHAR(500) NULL, admin_url VARCHAR(500) NULL, description TEXT NULL, note TEXT NULL,
            created_by $id NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL"),

        $t('order_assignees', "order_id $id NOT NULL, user_id $id NOT NULL, PRIMARY KEY (order_id, user_id)"),

        $t('order_services', "id $pk, order_id $id NOT NULL, service VARCHAR(80) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'todo',
            link VARCHAR(500) NULL, account_id VARCHAR(190) NULL, notes VARCHAR(500) NULL, updated_at DATETIME NULL"),

        $t('links', "id $pk, entity_type VARCHAR(20) NOT NULL, entity_id $id NOT NULL, label VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL,
            created_by $id NULL, created_at DATETIME NOT NULL"),

        $t('tasks', "id $pk, title VARCHAR(255) NOT NULL, description TEXT NULL, order_id $id NULL, client_id $id NULL,
            assignee_id $id NULL, created_by $id NULL, status VARCHAR(20) NOT NULL DEFAULT 'todo', priority VARCHAR(10) NOT NULL DEFAULT 'normal',
            due_date DATE NULL, completed_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL"),

        $t('payments', "id $pk, order_id $id NULL, client_id $id NULL, amount DECIMAL(12,2) NOT NULL, currency VARCHAR(8) NOT NULL DEFAULT 'USD',
            method VARCHAR(40) NULL, reference VARCHAR(190) NULL, paid_at DATE NOT NULL, note VARCHAR(500) NULL,
            created_by $id NULL, created_at DATETIME NOT NULL"),

        $t('credentials', "id $pk, client_id $id NULL, order_id $id NULL, type VARCHAR(30) NOT NULL DEFAULT 'other', label VARCHAR(190) NOT NULL,
            url VARCHAR(500) NULL, username VARCHAR(255) NULL, secret_enc TEXT NULL, notes_enc TEXT NULL,
            submitted_by_client TINYINT NOT NULL DEFAULT 0, created_by $id NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL"),

        $t('files', "id $pk, entity_type VARCHAR(20) NOT NULL, entity_id $id NOT NULL, original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(120) NOT NULL, size_bytes INT NOT NULL DEFAULT 0, mime VARCHAR(120) NULL,
            uploaded_by $id NULL, created_at DATETIME NOT NULL"),

        $t('channels', "id $pk, type VARCHAR(20) NOT NULL, name VARCHAR(190) NULL, order_id $id NULL, client_id $id NULL,
            created_by $id NULL, created_at DATETIME NOT NULL, last_message_at DATETIME NULL"),

        $t('channel_members', "channel_id $id NOT NULL, user_id $id NOT NULL, PRIMARY KEY (channel_id, user_id)"),

        $t('channel_reads', "channel_id $id NOT NULL, user_id $id NOT NULL, last_read_id $id NOT NULL DEFAULT 0, PRIMARY KEY (channel_id, user_id)"),

        $t('messages', "id $pk, channel_id $id NOT NULL, user_id $id NOT NULL, body TEXT NULL, file_id $id NULL,
            created_at DATETIME NOT NULL, deleted_at DATETIME NULL"),

        $t('meetings', "id $pk, title VARCHAR(255) NOT NULL, agenda TEXT NULL, client_id $id NULL, order_id $id NULL, lead_id $id NULL,
            start_at DATETIME NOT NULL, duration_min INT NOT NULL DEFAULT 30, type VARCHAR(20) NOT NULL DEFAULT 'jitsi',
            meeting_url VARCHAR(500) NULL, status VARCHAR(20) NOT NULL DEFAULT 'scheduled', minutes TEXT NULL,
            invite_client TINYINT NOT NULL DEFAULT 0, created_by $id NULL, created_at DATETIME NOT NULL, updated_at DATETIME NULL"),

        $t('meeting_attendees', "meeting_id $id NOT NULL, user_id $id NOT NULL, PRIMARY KEY (meeting_id, user_id)"),

        $t('notes', "id $pk, entity_type VARCHAR(20) NOT NULL, entity_id $id NOT NULL, user_id $id NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL"),

        $t('activities', "id $pk, user_id $id NULL, entity_type VARCHAR(20) NOT NULL, entity_id $id NULL, action VARCHAR(60) NOT NULL,
            details VARCHAR(500) NULL, created_at DATETIME NOT NULL"),

        $t('notifications', "id $pk, user_id $id NOT NULL, title VARCHAR(255) NOT NULL, link VARCHAR(500) NULL,
            is_read TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL"),

        'CREATE INDEX idx_orders_client ON orders (client_id)',
        'CREATE INDEX idx_orders_status ON orders (status)',
        'CREATE INDEX idx_services_order ON order_services (order_id)',
        'CREATE INDEX idx_tasks_assignee ON tasks (assignee_id, status)',
        'CREATE INDEX idx_tasks_order ON tasks (order_id)',
        'CREATE INDEX idx_payments_order ON payments (order_id)',
        'CREATE INDEX idx_messages_channel ON messages (channel_id, id)',
        'CREATE INDEX idx_notes_entity ON notes (entity_type, entity_id)',
        'CREATE INDEX idx_act_entity ON activities (entity_type, entity_id)',
        'CREATE INDEX idx_notif_user ON notifications (user_id, is_read)',
        'CREATE INDEX idx_files_entity ON files (entity_type, entity_id)',
        'CREATE INDEX idx_links_entity ON links (entity_type, entity_id)',
        'CREATE INDEX idx_cred_client ON credentials (client_id)',
        'CREATE INDEX idx_login_ip ON login_attempts (ip, created_at)',
    ];
}

/** Create / upgrade tables. Cheap when already current. */
function migrate(): void
{
    $current = (int)setting('schema_version', 0);
    if ($current >= SCHEMA_VERSION) {
        return;
    }
    if ($current < 1) {
        foreach (schema_statements(db_driver()) as $sql) {
            db()->exec($sql);
        }
        set_setting('schema_version', 1);
    }
    all_settings(true);
}
