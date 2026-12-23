<?php

function install_schema(): void
{
    if (!is_dir(dirname(DB_PATH))) {
        mkdir(dirname(DB_PATH), 0777, true);
    }
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0777, true);
    }
    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $schema = <<<SQL
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    address_term TEXT NOT NULL DEFAULT 'брат' CHECK (address_term IN ('брат','сестра')),
    name TEXT NOT NULL,
    phone TEXT DEFAULT '',
    hide_phone INTEGER NOT NULL DEFAULT 0,
    birthday TEXT DEFAULT '',
    login TEXT DEFAULT '',
    email TEXT DEFAULT '',
    telegram TEXT DEFAULT '',
    telegram_chat_id INTEGER DEFAULT NULL,
    telegram_username TEXT DEFAULT '',
    telegram_code TEXT DEFAULT '',
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'СестраБрат',
    is_active INTEGER NOT NULL DEFAULT 1,
    is_approved INTEGER NOT NULL DEFAULT 1,
    group_id INTEGER DEFAULT 1,
    font_size INTEGER NOT NULL DEFAULT 100,
    theme TEXT DEFAULT '',
    avatar TEXT DEFAULT '',
    personal_consent INTEGER NOT NULL DEFAULT 0,
    remember_token TEXT DEFAULT '',
    remember_expires TEXT,
    email_idx TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS places (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    owner_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    region TEXT DEFAULT '',
    district TEXT DEFAULT '',
    locality TEXT DEFAULT '',
    street TEXT DEFAULT '',
    house TEXT DEFAULT '',
    house_letter TEXT DEFAULT '',
    entrance TEXT DEFAULT '',
    floor TEXT DEFAULT '',
    apartment TEXT DEFAULT '',
    intercom TEXT DEFAULT '',
    geo_link TEXT DEFAULT '',
    note TEXT DEFAULT '',
    is_active INTEGER NOT NULL DEFAULT 1,
    group_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS groups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    senior_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    join_code TEXT NOT NULL UNIQUE,
    registration_open INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS group_settings (
    group_id INTEGER NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
    key TEXT NOT NULL,
    value TEXT NOT NULL,
    PRIMARY KEY (group_id, key)
);

CREATE TABLE IF NOT EXISTS place_photos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    place_id INTEGER NOT NULL REFERENCES places(id) ON DELETE CASCADE,
    file_path TEXT NOT NULL,
    sort INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS meetings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    date TEXT NOT NULL,
    date_end TEXT,
    parent_id INTEGER REFERENCES meetings(id) ON DELETE SET NULL,
    kind TEXT NOT NULL DEFAULT 'meeting',
    group_id INTEGER NOT NULL DEFAULT 1,
    place_id INTEGER REFERENCES places(id) ON DELETE SET NULL,
    topic TEXT DEFAULT '',
    tag TEXT DEFAULT '',
    meeting_type TEXT DEFAULT '',
    service_type TEXT DEFAULT '',
    materials TEXT DEFAULT '[]',
    guests TEXT DEFAULT '',
    participants_count INTEGER DEFAULT 0,
    senior_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    stream_url TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status TEXT NOT NULL CHECK (status IN ('present','online','absent','undecided')),
    reason TEXT DEFAULT '',
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (meeting_id, user_id)
);

CREATE TABLE IF NOT EXISTS meeting_roles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    role TEXT NOT NULL,
    UNIQUE (meeting_id, user_id, role)
);

CREATE TABLE IF NOT EXISTS meeting_follow (
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    is_leader INTEGER NOT NULL DEFAULT 0,
    position REAL NOT NULL DEFAULT 0,
    updated_at INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (meeting_id, user_id)
);

CREATE TABLE IF NOT EXISTS expenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    amount REAL NOT NULL,
    description TEXT DEFAULT '',
    article TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS visits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    ip TEXT DEFAULT '',
    user_agent TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS treasury_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    date TEXT NOT NULL,
    period TEXT DEFAULT '',
    from_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    from_text TEXT DEFAULT '',
    purpose TEXT NOT NULL,
    amount REAL NOT NULL,
    note TEXT DEFAULT '',
    group_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS password_resets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS treasury_expenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    date TEXT NOT NULL,
    period TEXT DEFAULT '',
    amount REAL NOT NULL,
    type TEXT DEFAULT '',
    description TEXT DEFAULT '',
    to_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
    to_text TEXT DEFAULT '',
    group_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS treasury_articles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL DEFAULT 1,
    kind TEXT NOT NULL,
    key TEXT NOT NULL,
    name TEXT NOT NULL,
    archived INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (group_id, kind, key)
);

CREATE TABLE IF NOT EXISTS treasury_article_pairs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL DEFAULT 1,
    kind TEXT NOT NULL,
    key_a TEXT NOT NULL,
    key_b TEXT NOT NULL,
    UNIQUE (group_id, kind, key_a, key_b)
);

CREATE TABLE IF NOT EXISTS materials (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    description TEXT DEFAULT '',
    content TEXT DEFAULT '',
    body_format TEXT NOT NULL DEFAULT 'text',
    image_path TEXT DEFAULT '',
    tag TEXT DEFAULT '',
    group_id INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    updated_at TEXT
);

CREATE TABLE IF NOT EXISTS meeting_checklist (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    item TEXT NOT NULL,
    checked INTEGER NOT NULL DEFAULT 0,
    comment TEXT DEFAULT '',
    updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (meeting_id, item)
);

CREATE TABLE IF NOT EXISTS vespers_readers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    passage_key TEXT NOT NULL,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (meeting_id, passage_key)
);

CREATE TABLE IF NOT EXISTS meeting_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    body TEXT DEFAULT '',
    format TEXT NOT NULL DEFAULT 'text',
    visibility TEXT NOT NULL DEFAULT 'private',
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (meeting_id, user_id)
);

CREATE TABLE IF NOT EXISTS meeting_note_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    note_id INTEGER NOT NULL REFERENCES meeting_notes(id) ON DELETE CASCADE,
    kind TEXT NOT NULL DEFAULT 'image',
    file_path TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    identifier TEXT NOT NULL DEFAULT '',
    ip TEXT NOT NULL DEFAULT '',
    user_agent TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT ''
);

CREATE INDEX IF NOT EXISTS idx_login_attempts_created ON login_attempts (created_at);
CREATE INDEX IF NOT EXISTS idx_users_email_idx ON users (email_idx);
CREATE INDEX IF NOT EXISTS idx_users_group ON users (group_id);
CREATE INDEX IF NOT EXISTS idx_places_group ON places (group_id);
CREATE INDEX IF NOT EXISTS idx_meetings_group_date ON meetings (group_id, date);
CREATE INDEX IF NOT EXISTS idx_materials_group ON materials (group_id);
CREATE INDEX IF NOT EXISTS idx_treasury_entries_group ON treasury_entries (group_id, date);
CREATE INDEX IF NOT EXISTS idx_treasury_expenses_group ON treasury_expenses (group_id, date);
SQL;

    $pdo->exec($schema);

    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('site_name', 'Группа катехизации')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('theme', '" . DEFAULT_THEME . "')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('mail_from', 'noreply@example.com')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('backup_enabled', '1')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('notify_bruteforce', '1')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('notify_admin_login', '1')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('meetings_auto_enabled', '0')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('meetings_auto_schedule', '{}')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '41')");
    $pdo->exec("INSERT OR IGNORE INTO settings (key, value) VALUES ('crypto_ready', '1')");

    // группа по умолчанию: с неё начинается любой существующий сайт
    $hasGroup = (int)$pdo->query('SELECT COUNT(*) FROM groups')->fetchColumn();
    if ($hasGroup === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO groups (id, name, is_active, join_code, registration_open) VALUES (1, ?, 1, ?, 1)'
        );
        $stmt->execute(['Группа катехизации', bin2hex(random_bytes(8))]);
    }
    foreach ([
        'stream_url' => '',
        'finance_enabled' => '1',
        'participants_count_mode' => 'present',
        'week_starts_on' => 'mon',
        'meetings_auto_enabled' => '0',
        'meetings_auto_schedule' => '{}',
    ] as $gKey => $gValue) {
        $pdo->prepare('INSERT OR IGNORE INTO group_settings (group_id, key, value) VALUES (1, ?, ?)')
            ->execute([$gKey, $gValue]);
    }

    // ключ шифрования создаётся сразу: без него данные некуда будет перешифровать.
    // Никогда не пересоздаём ключ, если в базе уже есть зашифрованные значения —
    // новый ключ сделал бы их нечитаемыми.
    if (!is_file(Crypto::keyPath()) && !crypto_has_encrypted_data()) {
        try {
            Crypto::createKey();
        } catch (Throwable $e) {
            error_log('Crypto: не удалось создать ключ: ' . $e->getMessage());
        }
    }

    // предустановленные статьи расходов
    foreach (EXPENSE_ARTICLES as $preset) {
        $stmt = $pdo->prepare(
            'INSERT OR IGNORE INTO treasury_articles (group_id, kind, key, name) VALUES (1, ?, ?, ?)'
        );
        $stmt->execute(['expense', article_key($preset), $preset]);
    }
}

function run_migrations(): void
{
    if (!is_file(DB_PATH)) {
        return;
    }
    try {
        $version = (int)(Db::value('SELECT value FROM settings WHERE key = ?', ['schema_version']) ?? 0);
        if ($version >= 41) {
            return;
        }
        if ($version >= 21) {
            migrate_v22();
            migrate_v23();
            migrate_v24();
            migrate_v25();
            migrate_v26();
            migrate_v27();
            migrate_v28();
            migrate_v29();
            migrate_v30();
            migrate_v31();
            migrate_v32();
            migrate_v33();
            migrate_v34();
            migrate_v35();
            migrate_v36();
            migrate_v37();
            migrate_v38();
            migrate_v39();
            migrate_v40();
            migrate_v41();
            return;
        }

        $cols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
        if (!in_array('theme', $cols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN theme TEXT DEFAULT ''");
        }
        if (!in_array('telegram', $cols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN telegram TEXT DEFAULT ''");
        }
        if (!in_array('font_size', $cols, true)) {
            Db::q('ALTER TABLE users ADD COLUMN font_size INTEGER NOT NULL DEFAULT 100');
        }
        if (!in_array('login', $cols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN login TEXT DEFAULT ''");
            foreach (Db::fetchAll("SELECT id, email FROM users WHERE email != ''") as $u) {
                $login = explode('@', mb_strtolower($u['email']), 2)[0];
                if ($login !== '') {
                    Db::q('UPDATE users SET login = ? WHERE id = ?', [$login, $u['id']]);
                }
            }
        }
        $mCols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
        if (!in_array('tag', $mCols, true)) {
            Db::q("ALTER TABLE meetings ADD COLUMN tag TEXT DEFAULT ''");
        }
        Db::q('CREATE TABLE IF NOT EXISTS password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            token TEXT NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            used INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
        )');
        Db::q('CREATE TABLE IF NOT EXISTS treasury_expenses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            date TEXT NOT NULL,
            amount REAL NOT NULL,
            description TEXT DEFAULT \'\',
            created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
        )');
        $tCols = array_column(Db::fetchAll('PRAGMA table_info(treasury_expenses)'), 'name');
        if (!in_array('type', $tCols, true)) {
            Db::q("ALTER TABLE treasury_expenses ADD COLUMN type TEXT DEFAULT ''");
        }
        Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('mail_from', 'noreply@example.com')");
        Db::q('CREATE TABLE IF NOT EXISTS materials (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            title TEXT NOT NULL,
            description TEXT DEFAULT \'\',
            content TEXT DEFAULT \'\',
            image_path TEXT DEFAULT \'\',
            tag TEXT DEFAULT \'\',
            created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
            updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            updated_at TEXT
        )');
        Db::q('CREATE TABLE IF NOT EXISTS meeting_checklist (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
            item TEXT NOT NULL,
            checked INTEGER NOT NULL DEFAULT 0,
            comment TEXT DEFAULT \'\',
            updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            updated_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
            UNIQUE (meeting_id, item)
        )');
        Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '9')");
        Db::q("UPDATE settings SET value = '9' WHERE key = 'schema_version'");
        Db::q("UPDATE treasury_entries SET purpose = 'Регулярный взнос' WHERE purpose = 'РегулярныйВзнос'");
        Db::q('DROP TABLE IF EXISTS service_assignments');
        Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '11')");
        Db::q("UPDATE settings SET value = '11' WHERE key = 'schema_version'");
        $uCols2 = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
        if (!in_array('hide_phone', $uCols2, true)) {
            Db::q('ALTER TABLE users ADD COLUMN hide_phone INTEGER NOT NULL DEFAULT 0');
        }
        Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '12')");
        Db::q("UPDATE settings SET value = '12' WHERE key = 'schema_version'");
        Db::q('CREATE TABLE IF NOT EXISTS vespers_readers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
            passage_key TEXT NOT NULL,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            updated_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            updated_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
            UNIQUE (meeting_id, passage_key)
        )');
        Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '13')");
        Db::q("UPDATE settings SET value = '13' WHERE key = 'schema_version'");
        $tgCols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
        if (!in_array('telegram_chat_id', $tgCols, true)) {
            Db::q('ALTER TABLE users ADD COLUMN telegram_chat_id INTEGER DEFAULT NULL');
        }
        if (!in_array('telegram_username', $tgCols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN telegram_username TEXT DEFAULT ''");
        }
        if (!in_array('telegram_code', $tgCols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN telegram_code TEXT DEFAULT ''");
        }
        Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '14')");
        Db::q("UPDATE settings SET value = '14' WHERE key = 'schema_version'");
        $avCols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
        if (!in_array('avatar', $avCols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN avatar TEXT DEFAULT ''");
        }
        $senCols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
        if (!in_array('senior_user_id', $senCols, true)) {
            Db::q("ALTER TABLE meetings ADD COLUMN senior_user_id INTEGER");
        }
        $pdCols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
        if (!in_array('personal_consent', $pdCols, true)) {
            Db::q("ALTER TABLE users ADD COLUMN personal_consent INTEGER NOT NULL DEFAULT 0");
        }
        $teCols = array_column(Db::fetchAll('PRAGMA table_info(treasury_expenses)'), 'name');
        if (!in_array('to_user_id', $teCols, true)) {
            Db::q("ALTER TABLE treasury_expenses ADD COLUMN to_user_id INTEGER");
        }
        if (!in_array('to_text', $teCols, true)) {
            Db::q("ALTER TABLE treasury_expenses ADD COLUMN to_text TEXT DEFAULT ''");
        }
        $teCols2 = array_column(Db::fetchAll('PRAGMA table_info(treasury_expenses)'), 'name');
        if (!in_array('period', $teCols2, true)) {
            Db::q("ALTER TABLE treasury_expenses ADD COLUMN period TEXT DEFAULT ''");
        }
        $tentCols = array_column(Db::fetchAll('PRAGMA table_info(treasury_entries)'), 'name');
        if (!in_array('period', $tentCols, true)) {
            Db::q("ALTER TABLE treasury_entries ADD COLUMN period TEXT DEFAULT ''");
        }
        $mtCols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
        if (!in_array('meeting_type', $mtCols, true)) {
            Db::q("ALTER TABLE meetings ADD COLUMN meeting_type TEXT DEFAULT ''");
        }
        $exCols = array_column(Db::fetchAll('PRAGMA table_info(expenses)'), 'name');
        if (!in_array('article', $exCols, true)) {
            Db::q("ALTER TABLE expenses ADD COLUMN article TEXT DEFAULT ''");
        }
        Db::q('CREATE TABLE IF NOT EXISTS visits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            ip TEXT DEFAULT \'\',
            user_agent TEXT DEFAULT \'\',
            created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
        )');
        migrate_v22();
        migrate_v23();
        migrate_v24();
        migrate_v25();
        migrate_v26();
        migrate_v27();
        migrate_v28();
        migrate_v29();
        migrate_v30();
        migrate_v31();
        migrate_v32();
        migrate_v33();
        migrate_v34();
        migrate_v35();
        migrate_v36();
        migrate_v37();
        migrate_v38();
        migrate_v39();
        migrate_v40();
        migrate_v41();
    } catch (Throwable $e) {
    }
}

/** v23: единое написание статей казны (регистр, лишние пробелы). */
function migrate_v23(): void
{
    foreach ([['treasury_entries', 'purpose'], ['treasury_expenses', 'type']] as [$table, $column]) {
        $rows = Db::fetchAll(
            "SELECT $column AS name, COUNT(*) AS cnt FROM $table
             WHERE TRIM($column) != '' GROUP BY $column"
        );
        $groups = [];
        foreach ($rows as $r) {
            $groups[article_key((string)$r['name'])][(string)$r['name']] = (int)$r['cnt'];
        }
        foreach ($groups as $variants) {
            // целевое написание: уже канонический вариант, иначе самый частый
            $target = null;
            foreach (array_keys($variants) as $spelling) {
                if (article_canonical($spelling) === $spelling) {
                    $target = $spelling;
                    break;
                }
            }
            if ($target === null) {
                arsort($variants);
                $target = article_canonical((string)array_key_first($variants));
            }
            foreach (array_keys($variants) as $spelling) {
                if ($spelling !== $target) {
                    Db::q("UPDATE $table SET $column = ? WHERE $column = ?", [$target, $spelling]);
                }
            }
        }
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '23')");
    Db::q("UPDATE settings SET value = '23' WHERE key = 'schema_version'");
}

/** v24: справочник статей казны + пары «это разные статьи». */
function migrate_v24(): void
{
    Db::q('CREATE TABLE IF NOT EXISTS treasury_articles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        kind TEXT NOT NULL,
        key TEXT NOT NULL,
        name TEXT NOT NULL,
        archived INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
        UNIQUE (kind, key)
    )');
    Db::q('CREATE TABLE IF NOT EXISTS treasury_article_pairs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        kind TEXT NOT NULL,
        key_a TEXT NOT NULL,
        key_b TEXT NOT NULL,
        UNIQUE (kind, key_a, key_b)
    )');

    // переносим существующие статьи из записей казны
    foreach ([['income', 'treasury_entries', 'purpose'], ['expense', 'treasury_expenses', 'type']] as [$kind, $table, $column]) {
        foreach (collect_articles($table, $column) as $key => $name) {
            Db::q(
                'INSERT OR IGNORE INTO treasury_articles (kind, key, name) VALUES (?, ?, ?)',
                [$kind, $key, $name]
            );
        }
    }
    // предустановленные статьи расходов
    foreach (EXPENSE_ARTICLES as $preset) {
        Db::q(
            'INSERT OR IGNORE INTO treasury_articles (kind, key, name) VALUES (?, ?, ?)',
            ['expense', article_key($preset), $preset]
        );
    }

    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '24')");
    Db::q("UPDATE settings SET value = '24' WHERE key = 'schema_version'");
}

/** v25: конспекты встреч (текст, изображения, аудио) с приватностью. */
function migrate_v25(): void
{
    Db::q('CREATE TABLE IF NOT EXISTS meeting_notes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        body TEXT DEFAULT \'\',
        visibility TEXT NOT NULL DEFAULT \'private\',
        created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
        updated_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
        UNIQUE (meeting_id, user_id)
    )');
    Db::q('CREATE TABLE IF NOT EXISTS meeting_note_files (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        note_id INTEGER NOT NULL REFERENCES meeting_notes(id) ON DELETE CASCADE,
        kind TEXT NOT NULL DEFAULT \'image\',
        file_path TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
    )');
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '25')");
    Db::q("UPDATE settings SET value = '25' WHERE key = 'schema_version'");
}

/** v26: у конспекта появился формат — обычный текст или HTML из редактора. */
function migrate_v26(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(meeting_notes)'), 'name');
    if (!in_array('format', $cols, true)) {
        Db::q("ALTER TABLE meeting_notes ADD COLUMN format TEXT NOT NULL DEFAULT 'text'");
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '26')");
    Db::q("UPDATE settings SET value = '26' WHERE key = 'schema_version'");
}

/** v27: формат текста материалов — обычный текст или HTML из редактора. */
function migrate_v27(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(materials)'), 'name');
    if (!in_array('body_format', $cols, true)) {
        Db::q("ALTER TABLE materials ADD COLUMN body_format TEXT NOT NULL DEFAULT 'text'");
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '27')");
    Db::q("UPDATE settings SET value = '27' WHERE key = 'schema_version'");
}

/** v28: журнал неудачных входов и настройки обслуживания (бекапы, уведомления). */
function migrate_v28(): void
{
    Db::q('CREATE TABLE IF NOT EXISTS login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        identifier TEXT NOT NULL DEFAULT \'\',
        ip TEXT NOT NULL DEFAULT \'\',
        user_agent TEXT NOT NULL DEFAULT \'\',
        created_at TEXT NOT NULL DEFAULT \'\'
    )');
    Db::q('CREATE INDEX IF NOT EXISTS idx_login_attempts_created ON login_attempts (created_at)');
    $defaults = [
        'backup_enabled'     => '0',
        'backup_freq'        => 'daily',
        'backup_time'        => '03:00',
        'backup_weekday'     => '1',
        'backup_day'         => '1',
        'notify_bruteforce'  => '1',
        'notify_admin_login' => '1',
    ];
    foreach ($defaults as $key => $value) {
        Db::q('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)', [$key, $value]);
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '28')");
    Db::q("UPDATE settings SET value = '28' WHERE key = 'schema_version'");
}

/** v29: выбор текста служения для встречи (Литургия или Вечерня). */
function migrate_v29(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
    if (!in_array('service_type', $cols, true)) {
        Db::q("ALTER TABLE meetings ADD COLUMN service_type TEXT DEFAULT ''");
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '29')");
    Db::q("UPDATE settings SET value = '29' WHERE key = 'schema_version'");
}

/**
 * v30: шифрование персональных данных (см. app/crypto.php).
 *
 * Здесь только подготовка: колонка слепого индекса для входа по email,
 * ключ шифрования и разовый расчёт индекса. Сами данные остаются открытыми
 * до включения CRYPTO_ENABLED и запуска перешифровки из «Обслуживания».
 */
function migrate_v30(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
    if (!in_array('email_idx', $cols, true)) {
        Db::q("ALTER TABLE users ADD COLUMN email_idx TEXT NOT NULL DEFAULT ''");
    }
    Db::q('CREATE INDEX IF NOT EXISTS idx_users_email_idx ON users (email_idx)');

    // Ключ создаётся один раз. Если в базе уже есть зашифрованные значения,
    // а файла нет — новый ключ не создаём: это не восстановит данные, а только
    // замаскирует потерю. Файл нужно было сохранить отдельно от базы.
    if (!is_file(Crypto::keyPath())) {
        if (crypto_has_encrypted_data()) {
            error_log('Crypto: файл ключа отсутствует, но в базе есть зашифрованные данные: ' . Crypto::keyPath());
        } else {
            try {
                Crypto::createKey();
            } catch (Throwable $e) {
                error_log('Crypto: не удалось создать ключ: ' . $e->getMessage());
            }
        }
    }

    // Индекс нужен уже сейчас — до включения шифрования, иначе вход по email
    // перестанет находить пользователей.
    if (is_file(Crypto::keyPath())) {
        foreach (Db::fetchAll("SELECT id, email FROM users WHERE email != '' AND (email_idx IS NULL OR email_idx = '')") as $u) {
            $email = mb_strtolower(trim((string)$u['email']));
            if ($email === '') {
                continue;
            }
            Db::q('UPDATE users SET email_idx = ? WHERE id = ?', [Crypto::blindIndex('users.email', $email), (int)$u['id']]);
        }
        Setting::set('crypto_ready', '1');
    }

    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '30')");
    Db::q("UPDATE settings SET value = '30' WHERE key = 'schema_version'");
}

/**
 * v31: у места встречи появился флаг активности.
 *
 * Неактивные места остаются в истории встреч, но в форме регистрации новой
 * встречи не предлагаются (см. MeetingController::edit).
 */
function migrate_v31(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(places)'), 'name');
    if (!in_array('is_active', $cols, true)) {
        Db::q('ALTER TABLE places ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1');
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '31')");
    Db::q("UPDATE settings SET value = '31' WHERE key = 'schema_version'");
}

/** v32: состояние слежения за старшим (см. app/follow.php). */
function migrate_v32(): void
{
    Db::q('CREATE TABLE IF NOT EXISTS meeting_follow (
        meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        is_leader INTEGER NOT NULL DEFAULT 0,
        position REAL NOT NULL DEFAULT 0,
        updated_at INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (meeting_id, user_id)
    )');
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '32')");
    Db::q("UPDATE settings SET value = '32' WHERE key = 'schema_version'");
}

/**
 * v33: расписание бекапов переехало во внешний планировщик.
 *
 * Настройки расписания больше не используются — чистим ключи, чтобы в базе
 * не оставалось «мёртвых» переключателей.
 */
function migrate_v33(): void
{
    Db::q("DELETE FROM settings WHERE key IN ('backup_enabled', 'backup_freq', 'backup_time', 'backup_weekday', 'backup_day')");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '33')");
    Db::q("UPDATE settings SET value = '33' WHERE key = 'schema_version'");
}

/**
 * v34: выключатель отправки бекапа на почту.
 *
 * Расписания по-прежнему нет (его задаёт внешний планировщик), но письма
 * можно выключить одним переключателем. По умолчанию включено.
 */
function migrate_v34(): void
{
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('backup_enabled', '1')");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '34')");
    Db::q("UPDATE settings SET value = '34' WHERE key = 'schema_version'");
}

/**
 * v35: автосоздание встреч внешним планировщиком (см. app/auto_meetings.php).
 *
 * По умолчанию механизм выключен: включить и выбрать дни недели можно в
 * настройках → «Обслуживание».
 */
function migrate_v35(): void
{
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('meetings_auto_enabled', '0')");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('meetings_auto_days', '[]')");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('meetings_auto_time', '18:00')");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '35')");
    Db::q("UPDATE settings SET value = '35' WHERE key = 'schema_version'");
}

/**
 * v36: у каждого дня недели своё время встречи.
 *
 * Старое «дни + одно время» превращаем в расписание {день: время}
 * (по умолчанию 19:00), старые ключи убираем.
 */
function migrate_v36(): void
{
    $exists = Db::value("SELECT value FROM settings WHERE key = 'meetings_auto_schedule'");
    if ($exists === null) {
        $days = json_decode((string)Db::value("SELECT value FROM settings WHERE key = 'meetings_auto_days'"), true);
        $time = trim((string)(Db::value("SELECT value FROM settings WHERE key = 'meetings_auto_time'") ?? ''));
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = '19:00';
        }
        $schedule = [];
        foreach (is_array($days) ? $days : [] as $day) {
            $num = (int)$day;
            if ($num >= 1 && $num <= 7) {
                $schedule[$num] = $time;
            }
        }
        ksort($schedule);
        Db::q("INSERT INTO settings (key, value) VALUES ('meetings_auto_schedule', ?)", [json_encode($schedule)]);
    }
    Db::q("DELETE FROM settings WHERE key IN ('meetings_auto_days', 'meetings_auto_time')");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '36')");
    Db::q("UPDATE settings SET value = '36' WHERE key = 'schema_version'");
}

/**
 * v37: иерархия событий.
 *
 * parent_id — родительское событие (выезд/событие), kind — вид события:
 * встреча (лист), выезд или событие (могут содержать вложенные).
 * При удалении родителя дети остаются самостоятельными (ON DELETE SET NULL).
 */
function migrate_v37(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
    if (!in_array('parent_id', $cols, true)) {
        Db::q('ALTER TABLE meetings ADD COLUMN parent_id INTEGER REFERENCES meetings(id) ON DELETE SET NULL');
    }
    if (!in_array('kind', $cols, true)) {
        Db::q("ALTER TABLE meetings ADD COLUMN kind TEXT NOT NULL DEFAULT 'meeting'");
    }
    Db::q('CREATE INDEX IF NOT EXISTS idx_meetings_parent ON meetings(parent_id)');
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '37')");
    Db::q("UPDATE settings SET value = '37' WHERE key = 'schema_version'");
}

/**
 * v38: многодневные события — дата окончания.
 *
 * date_end пустой у обычных встреч; если задан, событие занимает диапазон
 * с date по date_end включительно.
 */
function migrate_v38(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
    if (!in_array('date_end', $cols, true)) {
        Db::q('ALTER TABLE meetings ADD COLUMN date_end TEXT');
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '38')");
    Db::q("UPDATE settings SET value = '38' WHERE key = 'schema_version'");
}

/**
 * v39: чистка «Названия события» и «Метки».
 *
 * Поля не объединяем (название = заголовок, метка = бейдж-отбор), но убираем
 * типовые расхождения: пробелы по краям, разный регистр, опечатки и старый
 * тип «Выезд», который теперь означает вид события.
 */
function migrate_v39(): void
{
    Db::q('UPDATE meetings SET meeting_type = TRIM(meeting_type), tag = TRIM(tag)');
    Db::q("UPDATE meetings SET meeting_type = 'Встреча группы' WHERE meeting_type = 'Встреча Группы'");
    Db::q("UPDATE meetings SET tag = 'Вечерня' WHERE tag = 'Веченря'");
    Db::q("UPDATE meetings SET tag = 'Утреня + ИЗО' WHERE tag = 'Утрення + ИЗО'");
    Db::q("UPDATE meetings SET kind = 'trip' WHERE meeting_type = 'Выезд' AND kind = 'meeting'");
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '39')");
    Db::q("UPDATE settings SET value = '39' WHERE key = 'schema_version'");
}

/**
 * v40: несколько изолированных групп на одном сайте.
 *
 * Всё «корневое» (пользователи, места, встречи, материалы, казна, статьи)
 * получает group_id; дочерние таблицы наследуют группу через родителя.
 * Существующие данные попадают в группу 1, первый Старший становится
 * Администратором, его группа — группой по умолчанию.
 */
function migrate_v40(): void
{
    Db::q('CREATE TABLE IF NOT EXISTS groups (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1,
        senior_user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
        join_code TEXT NOT NULL UNIQUE,
        registration_open INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
    )');
    Db::q('CREATE TABLE IF NOT EXISTS group_settings (
        group_id INTEGER NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
        key TEXT NOT NULL,
        value TEXT NOT NULL,
        PRIMARY KEY (group_id, key)
    )');

    $defaultGroup = (int)(Db::value('SELECT id FROM groups ORDER BY id LIMIT 1') ?? 0);
    if ($defaultGroup === 0) {
        $siteName = trim((string)(Db::value("SELECT value FROM settings WHERE key = 'site_name'") ?? ''));
        if ($siteName === '') {
            $siteName = 'Группа катехизации';
        }
        $defaultGroup = Db::insert('groups', [
            'name' => $siteName,
            'is_active' => 1,
            'join_code' => bin2hex(random_bytes(8)),
            'registration_open' => 1,
        ]);
    }

    $addRoot = static function (string $table, string $column = 'group_id'): bool {
        $cols = array_column(Db::fetchAll("PRAGMA table_info($table)"), 'name');
        if (in_array($column, $cols, true)) {
            return false;
        }
        Db::q("ALTER TABLE $table ADD COLUMN $column INTEGER");
        return true;
    };

    $userCols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
    if (!in_array('is_approved', $userCols, true)) {
        Db::q('ALTER TABLE users ADD COLUMN is_approved INTEGER NOT NULL DEFAULT 1');
    }
    if ($addRoot('users')) {
        // существующие пользователи — в группу по умолчанию (в т.ч. будущий администратор)
        Db::q('UPDATE users SET group_id = ?', [$defaultGroup]);
    }
    foreach (['places', 'meetings', 'materials', 'treasury_entries', 'treasury_expenses'] as $table) {
        if ($addRoot($table)) {
            Db::q("UPDATE $table SET group_id = ? WHERE group_id IS NULL", [$defaultGroup]);
        }
    }

    // справочник статей и пары «это разные статьи»: уникальность теперь в пределах группы
    $articleCols = array_column(Db::fetchAll('PRAGMA table_info(treasury_articles)'), 'name');
    if (!in_array('group_id', $articleCols, true)) {
        Db::q('ALTER TABLE treasury_articles RENAME TO treasury_articles_old');
        Db::q('CREATE TABLE treasury_articles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            group_id INTEGER NOT NULL DEFAULT 1,
            kind TEXT NOT NULL,
            key TEXT NOT NULL,
            name TEXT NOT NULL,
            archived INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
            UNIQUE (group_id, kind, key)
        )');
        Db::q("INSERT INTO treasury_articles (id, group_id, kind, key, name, archived, created_at)
                SELECT id, ?, kind, key, name, archived, created_at FROM treasury_articles_old", [$defaultGroup]);
        Db::q('DROP TABLE treasury_articles_old');
    }
    $pairCols = array_column(Db::fetchAll('PRAGMA table_info(treasury_article_pairs)'), 'name');
    if (!in_array('group_id', $pairCols, true)) {
        Db::q('ALTER TABLE treasury_article_pairs RENAME TO treasury_article_pairs_old');
        Db::q('CREATE TABLE treasury_article_pairs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            group_id INTEGER NOT NULL DEFAULT 1,
            kind TEXT NOT NULL,
            key_a TEXT NOT NULL,
            key_b TEXT NOT NULL,
            UNIQUE (group_id, kind, key_a, key_b)
        )');
        Db::q("INSERT INTO treasury_article_pairs (id, group_id, kind, key_a, key_b)
                SELECT id, ?, kind, key_a, key_b FROM treasury_article_pairs_old", [$defaultGroup]);
        Db::q('DROP TABLE treasury_article_pairs_old');
    }

    // первый Старший становится Администратором, чтобы было кому управлять группами
    if (!Db::fetch("SELECT id FROM users WHERE role = 'Администратор' LIMIT 1")) {
        $firstSenior = Db::fetch("SELECT id, group_id FROM users WHERE role = 'Старший' AND is_active = 1 ORDER BY id LIMIT 1");
        if ($firstSenior) {
            Db::q("UPDATE users SET role = 'Администратор', is_active = 1, is_approved = 1 WHERE id = ?", [(int)$firstSenior['id']]);
        }
    }

    // старший группы по умолчанию: первый оставшийся Старший, иначе сам администратор
    $groupRow = Db::fetch('SELECT * FROM groups WHERE id = ?', [$defaultGroup]);
    if ($groupRow && empty($groupRow['senior_user_id'])) {
        $senior = Db::fetch(
            "SELECT id FROM users WHERE role = 'Старший' AND is_active = 1 AND group_id = ? ORDER BY id LIMIT 1",
            [$defaultGroup]
        );
        if (!$senior) {
            $senior = Db::fetch(
                "SELECT id FROM users WHERE role = 'Администратор' AND group_id = ? ORDER BY id LIMIT 1",
                [$defaultGroup]
            );
        }
        if ($senior) {
            $seniorId = (int)$senior['id'];
            Db::q('UPDATE groups SET senior_user_id = ? WHERE id = ?', [$seniorId, $defaultGroup]);
            // в группе остаётся один Старший: остальных понижаем до Помощника
            Db::q(
                "UPDATE users SET role = 'Помощник'
                 WHERE group_id = ? AND role = 'Старший' AND id != ?",
                [$defaultGroup, $seniorId]
            );
        }
    }

    // групповые настройки: переносим прежние общие значения в группу по умолчанию
    $defaults = [
        'stream_url' => (string)(Db::value("SELECT value FROM settings WHERE key = 'stream_url'") ?? ''),
        'finance_enabled' => (string)(Db::value("SELECT value FROM settings WHERE key = 'finance_enabled'") ?? '1'),
        'participants_count_mode' => (string)(Db::value("SELECT value FROM settings WHERE key = 'participants_count_mode'") ?? 'present'),
        'meetings_auto_enabled' => (string)(Db::value("SELECT value FROM settings WHERE key = 'meetings_auto_enabled'") ?? '0'),
        'meetings_auto_schedule' => (string)(Db::value("SELECT value FROM settings WHERE key = 'meetings_auto_schedule'") ?? '{}'),
    ];
    foreach ($defaults as $key => $value) {
        Db::q(
            'INSERT OR IGNORE INTO group_settings (group_id, key, value) VALUES (?, ?, ?)',
            [$defaultGroup, $key, $value]
        );
    }

    Db::q('CREATE INDEX IF NOT EXISTS idx_users_group ON users (group_id)');
    Db::q('CREATE INDEX IF NOT EXISTS idx_places_group ON places (group_id)');
    Db::q('CREATE INDEX IF NOT EXISTS idx_meetings_group_date ON meetings (group_id, date)');
    Db::q('CREATE INDEX IF NOT EXISTS idx_materials_group ON materials (group_id)');
    Db::q('CREATE INDEX IF NOT EXISTS idx_treasury_entries_group ON treasury_entries (group_id, date)');
    Db::q('CREATE INDEX IF NOT EXISTS idx_treasury_expenses_group ON treasury_expenses (group_id, date)');

    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '40')");
    Db::q("UPDATE settings SET value = '40' WHERE key = 'schema_version'");
}

/**
 * v41: новый вариант участия «Пока под вопросом» (статус undecided).
 *
 * В SQLite CHECK-ограничение нельзя изменить через ALTER TABLE, поэтому
 * таблица attendance пересобирается с тем же составом полей и расширенным
 * списком статусов; все существующие отметки сохраняются.
 */
function migrate_v41(): void
{
    $sql = (string)(Db::value("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'attendance'") ?? '');
    if ($sql !== '' && strpos($sql, 'undecided') === false) {
        Db::q('ALTER TABLE attendance RENAME TO attendance_old');
        Db::q("CREATE TABLE attendance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            status TEXT NOT NULL CHECK (status IN ('present','online','absent','undecided')),
            reason TEXT DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT (datetime('now')),
            UNIQUE (meeting_id, user_id)
        )");
        Db::q('INSERT INTO attendance (id, meeting_id, user_id, status, reason, updated_at)
                SELECT id, meeting_id, user_id, status, reason, updated_at FROM attendance_old');
        Db::q('DROP TABLE attendance_old');
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '41')");
    Db::q("UPDATE settings SET value = '41' WHERE key = 'schema_version'");
}

/** v22: токен «запомнить меня» в users (см. Auth::issueRemember). */
function migrate_v22(): void
{
    $cols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
    if (!in_array('remember_token', $cols, true)) {
        Db::q("ALTER TABLE users ADD COLUMN remember_token TEXT DEFAULT ''");
    }
    if (!in_array('remember_expires', $cols, true)) {
        Db::q('ALTER TABLE users ADD COLUMN remember_expires TEXT');
    }
    Db::q("INSERT OR IGNORE INTO settings (key, value) VALUES ('schema_version', '22')");
    Db::q("UPDATE settings SET value = '22' WHERE key = 'schema_version'");
}

/** Проверка данных администратора без обращения к БД (можно вызывать до install_schema). */
function install_validate_admin_data(array $data): array
{
    $errors = [];
    if (!in_array($data['address_term'] ?? '', ADDRESS_TERMS, true)) {
        $errors[] = 'Выберите обращение (брат или сестра)';
    }
    if (mb_strlen((string)($data['name'] ?? '')) < 2) {
        $errors[] = 'Укажите имя (не менее 2 символов)';
    }
    $loe = resolve_login_email((string)($data['login_or_email'] ?? ''));
    if ($loe['error']) {
        $errors[] = $loe['error'];
    }
    if (mb_strlen((string)($data['password'] ?? '')) < 6) {
        $errors[] = 'Пароль должен быть не короче 6 символов';
    }
    if (($data['password'] ?? '') !== ($data['password_confirm'] ?? '')) {
        $errors[] = 'Пароли не совпадают';
    }
    return $errors;
}

function install_create_admin(array $data): array
{
    $errors = install_validate_admin_data($data);
    $loe = resolve_login_email($data['login_or_email'] ?? '');
    $loginTaken = $loe['login'] !== ''
        && (bool)Db::fetch('SELECT id FROM users WHERE lower(login) = lower(?)', [$loe['login']]);
    $emailTaken = $loe['email'] !== '' && user_email_taken($loe['email']);
    if (!$errors && ($loginTaken || $emailTaken)) {
        $errors[] = 'Пользователь с таким логином или email уже существует';
    }
    if ($errors) {
        return $errors;
    }

    Db::insert('users', [
        'address_term'  => $data['address_term'],
        'name'          => $data['name'],
        'phone'         => $data['phone'] ?? '',
        'birthday'      => $data['birthday'] ?? '',
        'login'         => $loe['login'],
        'email'         => $loe['email'],
        'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
        'role'          => 'Администратор',
        'is_active'     => 1,
        'is_approved'   => 1,
        'group_id'      => (int)(Db::value('SELECT id FROM groups ORDER BY id LIMIT 1') ?? 1),
    ]);
    return [];
}