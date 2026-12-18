<?php

/**
 * Тест руководства администратора и мастера регистрации группы
 * (php tests/admin_guide_wizard_test.php).
 *
 * Проверяет страницу руководства (разделы, картинки-SVG, ссылки), шаги мастера
 * на экране, а также создание группы мастером через group_setup_create():
 * группа, настройки, статьи казны и учётная запись Старшего.
 */

$tmpDir = sys_get_temp_dir() . '/cms-admin-guide-' . getmypid();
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

function has(string $html, string $needle): bool
{
    return strpos($html, $needle) !== false;
}

function render(string $controller, string $method, array $get = []): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new $controller())->$method();
    return (string)ob_get_clean();
}

echo "Подготовка\n";
install_schema();
$admin = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Админ', 'role' => 'Администратор', 'login' => 'admin',
    'email' => 'admin@example.com', 'password_hash' => password_hash('secret1', PASSWORD_DEFAULT),
    'is_active' => 1, 'is_approved' => 1, 'group_id' => null,
]);
$_SESSION = ['uid' => $admin];
Auth::reset();

echo "\nВалидация мастера (group_setup_create)\n";
$base = [
    'name' => 'Группа Тест', 'is_active' => true, 'registration_open' => true,
    'stream_url' => '', 'finance_enabled' => true, 'participants_count_mode' => 'present',
    'meetings_auto_enabled' => false, 'meetings_auto_schedule' => [],
    'senior_choice' => 'none',
];
$r = group_setup_create(['name' => 'А'] + $base);
check('короткое название отклонено', count($r['errors']) > 0 && $r['group_id'] === 0);
$r = group_setup_create(['stream_url' => 'javascript:alert(1)'] + $base);
check('плохая ссылка трансляции отклонена', count($r['errors']) > 0);
$r = group_setup_create(array_merge($base, [
    'senior_choice' => 'create', 'senior_address_term' => 'брат', 'senior_name' => 'Иван',
    'senior_email' => 'admin@example.com', 'senior_password' => 'secret1', 'senior_password_confirm' => 'secret1',
]));
check('занятый email Старшего отклонён', count($r['errors']) > 0 && !has(implode(' ', $r['errors']), 'exception'));
$r = group_setup_create(array_merge($base, [
    'name' => 'Группа Пароль', 'senior_choice' => 'create', 'senior_address_term' => 'брат', 'senior_name' => 'Иван',
    'senior_email' => 'ivan@example.com', 'senior_password' => 'secret1', 'senior_password_confirm' => 'secret2',
]));
check('несовпадение паролей Старшего отклонено', count($r['errors']) > 0);
eq('группы при ошибках не создаются', 1, (int)Db::value('SELECT COUNT(*) FROM groups'));

echo "\nСоздание группы мастером (со Старшим)\n";
$res = group_setup_create([
    'name' => 'Группа Казань', 'is_active' => true, 'registration_open' => true,
    'stream_url' => 'https://example.com/live', 'finance_enabled' => false,
    'participants_count_mode' => 'all', 'meetings_auto_enabled' => true,
    'meetings_auto_schedule' => [1 => '10:15', 3 => 'не время'],
    'senior_choice' => 'create', 'senior_address_term' => 'сестра', 'senior_name' => 'Анна',
    'senior_email' => 'anna@example.com', 'senior_password' => 'secret1', 'senior_password_confirm' => 'secret1',
]);
eq('ошибок нет', [], $res['errors']);
$gid = (int)$res['group_id'];
$sid = (int)$res['senior_id'];
check('группа создана', $gid > 0);
check('старший создан', $sid > 0);
$group = Db::fetch('SELECT * FROM groups WHERE id = ?', [$gid]);
eq('название группы', 'Группа Казань', (string)$group['name']);
eq('группа активна и регистрация открыта', 1, (int)$group['is_active'] * (int)$group['registration_open']);
eq('старший привязан к группе', $sid, (int)$group['senior_user_id']);
check('ссылка-приглашение содержит код', has((string)$res['join_url'], 'p=register') && has((string)$res['join_url'], (string)$group['join_code']));
$senior = Db::fetch('SELECT * FROM users WHERE id = ?', [$sid]);
eq('роль Старшего', 'Старший', (string)$senior['role']);
eq('Старший в своей группе', $gid, (int)$senior['group_id']);
check('Старший активен и подтверждён', (int)$senior['is_active'] === 1 && (int)$senior['is_approved'] === 1);
eq('логин Старшего из email', 'anna', (string)$senior['login']);
eq('email Старшего', 'anna@example.com', (string)$senior['email']);
check('пароль Старшего работает', password_verify('secret1', (string)$senior['password_hash']));

echo "\nНастройки, выбранные в мастере\n";
eq('ссылка на трансляцию', 'https://example.com/live', Setting::streamUrl($gid));
check('финансы выключены', !Setting::financeEnabled($gid));
eq('алгоритм подсчёта', 'all', Setting::participantsCountMode($gid));
$auto = auto_meetings_settings($gid);
check('автосоздание включено', $auto['enabled']);
eq('расписание: понедельник 10:15', '10:15', (string)($auto['schedule'][1] ?? ''));
eq('некорректное время заменено на 19:00', '19:00', (string)($auto['schedule'][3] ?? ''));
eq('статьи расходов созданы для новой группы', count(EXPENSE_ARTICLES), (int)Db::value(
    "SELECT COUNT(*) FROM treasury_articles WHERE group_id = ? AND kind = 'expense'",
    [$gid]
));

echo "\nСоздание группы мастером без Старшего\n";
$res2 = group_setup_create([
    'name' => 'Группа Без Старшего', 'is_active' => false, 'registration_open' => false,
    'stream_url' => '', 'finance_enabled' => true, 'participants_count_mode' => 'present',
    'meetings_auto_enabled' => false, 'meetings_auto_schedule' => [], 'senior_choice' => 'none',
]);
eq('ошибок нет', [], $res2['errors']);
$gid2 = (int)$res2['group_id'];
eq('Старший не создан', 0, (int)$res2['senior_id']);
$group2 = Db::fetch('SELECT * FROM groups WHERE id = ?', [$gid2]);
check('группа неактивна, регистрация закрыта, старшего нет',
    (int)$group2['is_active'] === 0 && (int)$group2['registration_open'] === 0 && empty($group2['senior_user_id']));
check('финансы по умолчанию включены', Setting::financeEnabled($gid2));
eq('алгоритм по умолчанию', 'present', Setting::participantsCountMode($gid2));
check('автосоздание по умолчанию выключено', !auto_meetings_settings($gid2)['enabled']);

echo "\nРуководство администратора\n";
$guide = render('AdminController', 'guide');
check('заголовок руководства', has($guide, 'Руководство администратора'));
foreach ([
    'Как устроен сайт', 'Быстрый старт', 'Мастер регистрации и настройки группы',
    'Регистрация участников по ссылке', 'Администраторы', 'Просмотр выбранной группы',
    'Перевод участников между группами', 'Что делает Старший группы', 'Статистика групп',
    'Важные правила',
] as $section) {
    check('раздел: ' . $section, has($guide, $section));
}
check('в руководстве не меньше 5 картинок', preg_match_all('~<svg~', $guide) >= 5);
$guideSvgs = glob(dirname(__DIR__) . '/cms/templates/default/partials/guide/*.php') ?: [];
check('файлы картинок руководства на месте', count($guideSvgs) >= 5);
foreach ($guideSvgs as $svgFile) {
    ob_start();
    require $svgFile;
    $svgCode = trim((string)ob_get_clean());
    $dom = new DOMDocument();
    check('корректный SVG: ' . basename($svgFile), $svgCode !== '' && @$dom->loadXML($svgCode));
}
check('ссылки на мастер, администрирование и справку',
    has($guide, 'admin_group_wizard') && has($guide, 'p=admin') && has($guide, 'p=help'));
check('рассказано про подтверждение заявок', has($guide, 'Ожидают подтверждения'));

echo "\nАдминистрирование: ссылки на руководство и мастер\n";
$admin = render('AdminController', 'index', ['tab' => 'groups']);
check('кнопка руководства в админке', has($admin, 'Руководство администратора'));
check('кнопка мастера в админке', has($admin, 'Мастер: зарегистрировать группу'));
check('мастер ведёт на admin_group_wizard', has($admin, 'admin_group_wizard'));

echo "\nШаги мастера на экране\n";
unset($_SESSION['admin_wizard'], $_SESSION['admin_wizard_errors'], $_SESSION['admin_wizard_result']);
$w1 = render('AdminController', 'wizard');
foreach (['О группе', 'Старший', 'Регистрация', 'Настройки', 'Проверка'] as $lbl) {
    check('шаги вверху: ' . $lbl, has($w1, $lbl));
}
check('шаг 1: поле названия и кнопка Далее', has($w1, 'Шаг 1. Название группы') && has($w1, 'name="name"') && has($w1, 'Далее'));

$_SESSION['admin_wizard'] = [
    'step' => 2, 'name' => 'Группа Казань', 'is_active' => 1, 'registration_open' => 1,
    'senior_choice' => 'create', 'senior_address_term' => 'сестра', 'senior_name' => 'Анна',
    'senior_email' => 'anna@example.com',
    'stream_url' => 'https://example.com/live', 'finance_enabled' => 0, 'participants_count_mode' => 'all',
    'meetings_auto_enabled' => 1, 'meetings_auto_schedule' => [1 => '10:15'],
];
$w2 = render('AdminController', 'wizard', ['step' => '2']);
check('шаг 2: выбор Старшего и поля', has($w2, 'Шаг 2. Старший группы') && has($w2, 'senior_choice')
    && has($w2, 'name="senior_name"') && has($w2, 'Анна'));
$w3 = render('AdminController', 'wizard', ['step' => '3']);
check('шаг 3: регистрация', has($w3, 'Шаг 3. Регистрация участников') && has($w3, 'name="registration_open"'));
$w4 = render('AdminController', 'wizard', ['step' => '4']);
check('шаг 4: настройки группы', has($w4, 'Шаг 4. Настройки группы') && has($w4, 'name="stream_url"')
    && has($w4, 'name="participants_count_mode"') && has($w4, 'meetings_auto_days[]'));
$w5 = render('AdminController', 'wizard', ['step' => '5']);
check('шаг 5: сводка и создание', has($w5, 'Шаг 5. Проверка') && has($w5, 'Группа Казань')
    && has($w5, 'Создать группу') && has($w5, 'Пн 10:15'));

$_SESSION['admin_wizard_result'] = $res;
$done = render('AdminController', 'wizard', ['step' => 'done']);
check('финальный экран: группа создана', has($done, 'Группа «Группа Казань» создана'));
check('финальный экран: ссылка и код', has($done, (string)$group['join_code']) && has($done, 'p=register'));
check('финальный экран: старший указан', has($done, 'сестра Анна'));
check('финальный экран: кнопки действий', has($done, 'Открыть группу') && has($done, 'Скопировать')
    && has($done, 'Создать ещё группу'));
check('результат мастера очищен из сессии', !isset($_SESSION['admin_wizard_result']));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
