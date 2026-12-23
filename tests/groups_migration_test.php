<?php

/**
 * Тест миграции v40: существующая база v39 (один сайт) → группы (php tests/groups_migration_test.php).
 *
 * Строит базу со схемой v39 (без групп), заполняет данными и запускает миграции:
 * всё попадает в группу 1, первый Старший становится Администратором, групповые
 * настройки переносятся, справочник статей получает group_id без потери записей.
 */

$tmpDir = sys_get_temp_dir() . '/cms-groups-mig-' . getmypid();
@mkdir($tmpDir, 0777, true);
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}

putenv('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite');
putenv('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key');
putenv('CMS_CRYPTO=0');

require dirname(__DIR__) . '/cms/app/init.php';

ob_start();

$failures = 0;
$checks = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $checks;
    $checks++;
    if ($ok) {
        echo "  ok   $name\n";
        return;
    }
    $failures++;
    echo "  FAIL $name" . ($detail !== '' ? " ($detail)" : '') . "\n";
}

function eq(string $name, $expected, $actual): void
{
    check($name, $expected === $actual, 'ожидалось ' . var_export($expected, true) . ', получено ' . var_export($actual, true));
}

echo "Подготовка базы «как v39»\n";
install_schema();

// данные старого сайта (всё в группе 1)
$senior = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'СтарыйСтарший', 'role' => 'Старший', 'login' => 'star',
    'email' => 'star@example.com', 'password_hash' => password_hash('secret1', PASSWORD_DEFAULT),
    'is_active' => 1, 'group_id' => 1, 'is_approved' => 1,
]);
$helper = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'СтарыйПомощник', 'role' => 'Помощник', 'login' => 'pom',
    'email' => 'pom@example.com', 'password_hash' => password_hash('secret1', PASSWORD_DEFAULT),
    'is_active' => 1, 'group_id' => 1, 'is_approved' => 1,
]);
$place = Db::insert('places', ['title' => 'СтароеМесто', 'group_id' => 1]);
$meeting = Db::insert('meetings', ['date' => '2026-12-20T19:00', 'topic' => 'СтараяВстреча', 'place_id' => $place, 'group_id' => 1]);
$material = Db::insert('materials', ['user_id' => $helper, 'title' => 'СтарыйМатериал', 'group_id' => 1]);
$entry = Db::insert('treasury_entries', ['date' => '2026-12-01', 'purpose' => 'Взнос', 'amount' => 100.0, 'group_id' => 1]);
$expense = Db::insert('treasury_expenses', ['date' => '2026-12-02', 'type' => 'Трапеза', 'description' => 'Еда', 'amount' => 10.0, 'group_id' => 1]);
Db::q("INSERT INTO treasury_article_pairs (group_id, kind, key_a, key_b) VALUES (1, 'income', 'a', 'b')");
$articlesBefore = (int)Db::value('SELECT COUNT(*) FROM treasury_articles');
$articleIdsBefore = array_map('intval', array_column(Db::fetchAll('SELECT id FROM treasury_articles ORDER BY id'), 'id'));
$pairsBefore = (int)Db::value('SELECT COUNT(*) FROM treasury_article_pairs');
$entriesBefore = (int)Db::value('SELECT COUNT(*) FROM treasury_entries');

// старые общие настройки
Db::q("INSERT OR REPLACE INTO settings (key, value) VALUES ('stream_url', 'https://old.example/live')");
Db::q("INSERT OR REPLACE INTO settings (key, value) VALUES ('finance_enabled', '0')");
Db::q("INSERT OR REPLACE INTO settings (key, value) VALUES ('participants_count_mode', 'all')");
Db::q("INSERT OR REPLACE INTO settings (key, value) VALUES ('meetings_auto_enabled', '1')");
Db::q("INSERT OR REPLACE INTO settings (key, value) VALUES ('meetings_auto_schedule', '{\"1\":\"09:30\"}')");

// убираем всё, чего не было в v39
foreach (['idx_users_group', 'idx_places_group', 'idx_meetings_group_date', 'idx_materials_group',
             'idx_treasury_entries_group', 'idx_treasury_expenses_group'] as $idx) {
    Db::q("DROP INDEX IF EXISTS $idx");
}
foreach (['users', 'places', 'meetings', 'materials', 'treasury_entries', 'treasury_expenses'] as $table) {
    Db::q("ALTER TABLE $table DROP COLUMN group_id");
}
Db::q('ALTER TABLE users DROP COLUMN is_approved');
Db::q('ALTER TABLE treasury_articles RENAME TO ta_tmp');
Db::q('CREATE TABLE treasury_articles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kind TEXT NOT NULL,
    key TEXT NOT NULL,
    name TEXT NOT NULL,
    archived INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
    UNIQUE (kind, key)
)');
Db::q('INSERT INTO treasury_articles (id, kind, key, name, archived, created_at)
       SELECT id, kind, key, name, archived, created_at FROM ta_tmp');
Db::q('DROP TABLE ta_tmp');
Db::q('ALTER TABLE treasury_article_pairs RENAME TO tap_tmp');
Db::q('CREATE TABLE treasury_article_pairs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kind TEXT NOT NULL,
    key_a TEXT NOT NULL,
    key_b TEXT NOT NULL,
    UNIQUE (kind, key_a, key_b)
)');
Db::q('INSERT INTO treasury_article_pairs (id, kind, key_a, key_b)
       SELECT id, kind, key_a, key_b FROM tap_tmp');
Db::q('DROP TABLE tap_tmp');
Db::q('DROP TABLE group_settings');
Db::q('DROP TABLE groups');
Db::q("UPDATE settings SET value = '39' WHERE key = 'schema_version'");

echo "\nМиграция v39 → v40\n";
run_migrations();
eq('версия схемы стала 41', '41', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
eq('создана одна группа', 1, (int)Db::value('SELECT COUNT(*) FROM groups'));
$group = Db::fetch('SELECT * FROM groups ORDER BY id LIMIT 1');
$gid = (int)$group['id'];
eq('название группы из названия сайта', (string)Setting::siteName(), (string)$group['name']);
check('у группы есть код приглашения', strlen((string)$group['join_code']) >= 16);
eq('группа активна и регистрация открыта', 1, (int)$group['is_active'] * (int)$group['registration_open']);

echo "\nРоли и привязка данных\n";
eq('первый Старший стал Администратором', 'Администратор', (string)Db::value('SELECT role FROM users WHERE id = ?', [$senior]));
eq('второй участник сохранил роль', 'Помощник', (string)Db::value('SELECT role FROM users WHERE id = ?', [$helper]));
eq('старший группы — Администратор', $senior, (int)$group['senior_user_id']);
eq('все пользователи в группе 1', 2, (int)Db::value('SELECT COUNT(*) FROM users WHERE group_id = ?', [$gid]));
eq('все пользователи подтверждены', 2, (int)Db::value('SELECT COUNT(*) FROM users WHERE is_approved = 1 AND group_id = ?', [$gid]));
eq('место в группе 1', $gid, (int)Db::value('SELECT group_id FROM places WHERE id = ?', [$place]));
eq('встреча в группе 1', $gid, (int)Db::value('SELECT group_id FROM meetings WHERE id = ?', [$meeting]));
eq('материал в группе 1', $gid, (int)Db::value('SELECT group_id FROM materials WHERE id = ?', [$material]));
eq('запись казны в группе 1', $gid, (int)Db::value('SELECT group_id FROM treasury_entries WHERE id = ?', [$entry]));
eq('расход казны в группе 1', $gid, (int)Db::value('SELECT group_id FROM treasury_expenses WHERE id = ?', [$expense]));
eq('записи казны не потеряны', $entriesBefore, (int)Db::value('SELECT COUNT(*) FROM treasury_entries WHERE group_id = ?', [$gid]));

echo "\nСправочник статей и пары\n";
$keptIds = array_map('intval', array_column(
    Db::fetchAll('SELECT id FROM treasury_articles WHERE group_id = ? ORDER BY id', [$gid]),
    'id'
));
check('все прежние статьи на месте в группе 1', !array_diff($articleIdsBefore, $keptIds));
check('все статьи привязаны к группе 1',
    (int)Db::value('SELECT COUNT(*) FROM treasury_articles WHERE group_id = ?', [$gid]) >= $articlesBefore);
eq('пары не потеряны', $pairsBefore, (int)Db::value('SELECT COUNT(*) FROM treasury_article_pairs WHERE group_id = ?', [$gid]));
$g2 = group_create('Другая группа');
Db::insert('treasury_articles', ['group_id' => $gid, 'kind' => 'income', 'key' => 'migtestkey', 'name' => 'МиграцияТест']);
$dupSameGroup = false;
try {
    Db::insert('treasury_articles', ['group_id' => $gid, 'kind' => 'income', 'key' => 'migtestkey', 'name' => 'МиграцияТест']);
} catch (Throwable $e) {
    $dupSameGroup = true;
}
check('дубль статьи в своей группе запрещён', $dupSameGroup);
$dupOtherGroup = false;
try {
    Db::insert('treasury_articles', ['group_id' => $g2, 'kind' => 'income', 'key' => 'migtestkey', 'name' => 'МиграцияТест']);
} catch (Throwable $e) {
    $dupOtherGroup = true;
}
check('та же статья в другой группе разрешена', !$dupOtherGroup);

echo "\nГрупповые настройки из старых общих\n";
eq('ссылка трансляции перенесена', 'https://old.example/live', Setting::streamUrl($gid));
check('финансы перенесены выключенными', !Setting::financeEnabled($gid));
eq('алгоритм подсчёта перенесён', 'all', Setting::participantsCountMode($gid));
eq('автосоздание перенесено', '09:30', (string)(auto_meetings_schedule($gid)[1] ?? ''));

echo "\nПовторная миграция и вход\n";
run_migrations();
eq('повторный запуск безопасен', '41', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
$_SESSION = [];
Auth::reset();
check('Администратор входит', Auth::attempt('star', 'secret1'));
eq('его группа по умолчанию', $gid, current_group_id());

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
