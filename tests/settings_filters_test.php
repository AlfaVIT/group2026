<?php

/**
 * Тест отборов на вкладках настроек (php tests/settings_filters_test.php).
 *
 * Пользователи: роль, брат/сестра, активность (по умолчанию — только активные).
 * Места: хозяин (включая «без хозяина») и статус.
 * Встречи: год/месяц (по умолчанию текущие) и метка.
 */

$tmpDir = sys_get_temp_dir() . '/cms-settings-filters-' . getmypid();
@mkdir($tmpDir, 0777, true);
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}

putenv('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite');
putenv('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key');
putenv('CMS_CRYPTO=0');

require dirname(__DIR__) . '/cms/app/init.php';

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

function renderSettings(array $get): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new SettingsController())->index();
    return (string)ob_get_clean();
}

function has(string $html, string $needle): bool
{
    return strpos($html, $needle) !== false;
}

/** Содержимое таблицы вкладки (без шапки сайта, где тоже есть имя пользователя). */
function tableBody(string $html): string
{
    return preg_match('~<tbody>(.*?)</tbody>~s', $html, $m) ? $m[1] : '';
}

echo "Подготовка\n";
install_schema();
$admin = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'АктивныйСтарший', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$assistant = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'АктивныйПомощник', 'role' => 'Помощник',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$inactive = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'НеактивныйБрат', 'role' => 'Помощник',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 0,
]);
$_SESSION['uid'] = $admin;

$placeOwned = Db::insert('places', ['title' => 'ДомСХозяином', 'owner_id' => $admin, 'is_active' => 1]);
$placeFree = Db::insert('places', ['title' => 'ДомБезХозяина', 'owner_id' => null, 'is_active' => 1]);
$placeInactive = Db::insert('places', ['title' => 'НеактивноеМесто', 'owner_id' => $assistant, 'is_active' => 0]);

$meetDec = Db::insert('meetings', ['date' => '2026-12-10T19:00', 'topic' => 'Декабрьская', 'tag' => 'Пост']);
$meetNov = Db::insert('meetings', ['date' => '2026-11-10T19:00', 'topic' => 'Ноябрьская', 'tag' => '']);
$meetJan = Db::insert('meetings', ['date' => '2027-01-05T19:00', 'topic' => 'Январская', 'tag' => 'Праздник']);
$trip = Db::insert('meetings', [
    'date' => '2026-12-30T09:00', 'date_end' => '2027-01-02T18:00', 'kind' => 'trip', 'topic' => 'ВыездНаСтык',
]);

echo "\nПользователи\n";
$html = renderSettings(['tab' => 'users']);
$rows = tableBody($html);
check('по умолчанию активные видны', has($rows, 'АктивныйСтарший') && has($rows, 'АктивныйПомощник'));
check('по умолчанию неактивные скрыты', !has($rows, 'НеактивныйБрат'));
check('выбран фильтр активных', has($html, 'value="1" selected'));

$html = renderSettings(['tab' => 'users', 'u_active' => 'all', 'u_role' => 'Помощник', 'u_term' => 'all']);
$rows = tableBody($html);
check('роль Помощник: есть помощник', has($rows, 'АктивныйПомощник'));
check('роль Помощник: есть неактивный помощник', has($rows, 'НеактивныйБрат'));
check('роль Помощник: нет старшего', !has($rows, 'АктивныйСтарший'));

$html = renderSettings(['tab' => 'users', 'u_active' => 'all', 'u_role' => 'all', 'u_term' => 'сестра']);
$rows = tableBody($html);
check('сестра: только сестра', has($rows, 'АктивныйПомощник') && !has($rows, 'НеактивныйБрат') && !has($rows, 'АктивныйСтарший'));

$html = renderSettings(['tab' => 'users', 'u_active' => '0', 'u_role' => 'all', 'u_term' => 'all']);
$rows = tableBody($html);
check('только неактивные', has($rows, 'НеактивныйБрат') && !has($rows, 'АктивныйПомощник'));

echo "\nМеста\n";
$html = renderSettings(['tab' => 'places']);
check('без фильтра — все места',
    has($html, 'ДомСХозяином') && has($html, 'ДомБезХозяина') && has($html, 'НеактивноеМесто'));

$html = renderSettings(['tab' => 'places', 'pl_owner' => 'none', 'pl_status' => 'all']);
check('без хозяина — только свободное',
    has($html, 'ДомБезХозяина') && !has($html, 'ДомСХозяином') && !has($html, 'НеактивноеМесто'));

$html = renderSettings(['tab' => 'places', 'pl_owner' => 'yes', 'pl_status' => 'all']);
check('с хозяином — только места с хозяином',
    has($html, 'ДомСХозяином') && has($html, 'НеактивноеМесто') && !has($html, 'ДомБезХозяина'));

$html = renderSettings(['tab' => 'places', 'pl_owner' => (string)$assistant, 'pl_status' => 'all']);
check('хозяин — помощник', has($html, 'НеактивноеМесто') && !has($html, 'ДомСХозяином'));

$html = renderSettings(['tab' => 'places', 'pl_owner' => 'all', 'pl_status' => '1']);
check('активные места', has($html, 'ДомСХозяином') && has($html, 'ДомБезХозяина') && !has($html, 'НеактивноеМесто'));

$html = renderSettings(['tab' => 'places', 'pl_owner' => 'all', 'pl_status' => '0']);
check('неактивные места', has($html, 'НеактивноеМесто') && !has($html, 'ДомСХозяином'));

echo "\nВстречи\n";
$html = renderSettings(['tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => '12', 'mt_tag' => '']);
check('декабрь 2026: декабрьская есть', has($html, 'Декабрьская'));
check('декабрь 2026: многодневный выезд есть', has($html, 'ВыездНаСтык'));
check('декабрь 2026: ноябрьской нет', !has($html, 'Ноябрьская'));
check('декабрь 2026: январской нет', !has($html, 'Январская'));

$html = renderSettings(['tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => '11', 'mt_tag' => '']);
check('ноябрь 2026: только ноябрьская',
    has($html, 'Ноябрьская') && !has($html, 'Декабрьская') && !has($html, 'ВыездНаСтык'));

$html = renderSettings(['tab' => 'meetings', 'mt_year' => '2027', 'mt_month' => '1', 'mt_tag' => '']);
check('январь 2027: январская есть', has($html, 'Январская'));
check('январь 2027: выезд со стыка есть', has($html, 'ВыездНаСтык'));
check('январь 2027: декабрьской нет', !has($html, 'Декабрьская'));

$html = renderSettings(['tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => 'all', 'mt_tag' => '']);
check('весь 2026: ноябрь и декабрь есть', has($html, 'Ноябрьская') && has($html, 'Декабрьская'));
check('весь 2026: 2027 не попал', !has($html, 'Январская'));

$html = renderSettings(['tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => '12', 'mt_tag' => 'Пост']);
check('метка «Пост»: только декабрьская', has($html, 'Декабрьская') && !has($html, 'ВыездНаСтык'));

echo "\nЗначения по умолчанию\n";
$html = renderSettings(['tab' => 'meetings']);
check('год по умолчанию выбран',
    (bool)preg_match('~name="mt_year"[^>]*>.*?value="' . date('Y') . '"\s+selected~s', $html));
check('месяц по умолчанию выбран', has($html, 'name="mt_month"'));
check('форма отбора пользователей есть', has(renderSettings(['tab' => 'users']), 'name="u_role"'));
check('форма отбора мест есть', has(renderSettings(['tab' => 'places']), 'name="pl_owner"'));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
