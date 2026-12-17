<?php

/**
 * Тест: изолированные группы на одном сайте (php tests/groups_test.php).
 *
 * Проверяет: роль Администратора и его раздел «Администрирование», привязку
 * данных к группе (встречи, места, материалы, казна, пользователи, статистика),
 * невозможность открыть чужое по id, регистрацию по ссылке с подтверждением,
 * неактивную группу (запрет входа), одного Старшего, перевод участников,
 * групповые настройки и автосоздание встреч по группам.
 */

$tmpDir = sys_get_temp_dir() . '/cms-groups-' . getmypid();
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

function render(string $controller, string $method, array $get = [], string $reqMethod = 'GET'): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = $reqMethod;
    ob_start();
    (new $controller())->$method();
    return (string)ob_get_clean();
}

function loginAs(int $userId): void
{
    $_SESSION = ['uid' => $userId];
    Auth::reset();
}

function addUser(array $data): int
{
    return Db::insert('users', $data + [
        'address_term' => 'брат',
        'password_hash' => password_hash('secret1', PASSWORD_DEFAULT),
        'is_active' => 1,
        'is_approved' => 1,
    ]);
}

echo "Схема и группа по умолчанию\n";
install_schema();
eq('версия схемы', '40', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
eq('группа по умолчанию одна', 1, (int)Db::value('SELECT COUNT(*) FROM groups'));
eq('у группы есть код приглашения', 16, strlen((string)Db::value('SELECT join_code FROM groups WHERE id = 1')));
foreach (['users', 'places', 'meetings', 'materials', 'treasury_entries', 'treasury_expenses', 'treasury_articles'] as $table) {
    $cols = array_column(Db::fetchAll("PRAGMA table_info($table)"), 'name');
    check("group_id в $table", in_array('group_id', $cols, true));
}
$uCols = array_column(Db::fetchAll('PRAGMA table_info(users)'), 'name');
check('is_approved в users', in_array('is_approved', $uCols, true));

$admin = addUser([
    'name' => 'Админ', 'role' => 'Администратор', 'group_id' => null, 'email' => 'admin@example.com',
    'login' => 'admin',
]);
$senior1 = addUser([
    'name' => 'СтаршийПервый', 'role' => 'Старший', 'group_id' => 1, 'email' => 's1@example.com',
    'login' => 's1',
]);
$member1 = addUser([
    'name' => 'УчастникПервый', 'role' => 'СестраБрат', 'group_id' => 1, 'email' => 'm1@example.com',
    'login' => 'm1',
]);
$pending1 = addUser([
    'name' => 'ЗаявкаПервая', 'role' => 'СестраБрат', 'group_id' => 1, 'email' => 'p1@example.com',
    'login' => 'p1', 'is_approved' => 0,
]);
$g2 = group_create('Группа Казань');
$senior2 = addUser([
    'name' => 'СтаршийВторой', 'role' => 'Помощник', 'group_id' => $g2, 'email' => 's2@example.com',
    'login' => 's2',
]);
$member2 = addUser([
    'name' => 'УчастникВторой', 'role' => 'СестраБрат', 'group_id' => $g2, 'email' => 'm2@example.com',
    'login' => 'm2',
]);
group_assign_senior(1, $senior1);
group_assign_senior($g2, $senior2);
eq('старший группы 1 назначен', $senior1, (int)Db::value('SELECT senior_user_id FROM groups WHERE id = 1'));
eq('назначенный старший группы 2 получил роль', 'Старший', (string)Db::value('SELECT role FROM users WHERE id = ?', [$senior2]));
eq('в группе 2 ровно один Старший', 1, (int)Db::value("SELECT COUNT(*) FROM users WHERE group_id = ? AND role = 'Старший'", [$g2]));

echo "\nПрава ролей\n";
loginAs($admin);
check('Администратор — все права', Auth::can('manage_groups') && Auth::can('manage_site') && Auth::can('manage_settings'));
loginAs($senior1);
check('Старший управляет своей группой', Auth::can('manage_settings') && Auth::can('manage_users') && Auth::can('manage_meetings'));
check('Старший не управляет группами и платформой', !Auth::can('manage_groups') && !Auth::can('manage_site'));
loginAs($member1);
check('обычный участник не управляет настройками', !Auth::can('manage_settings') && !Auth::can('manage_users'));

echo "\nДанные по группам\n";
$p1 = Db::insert('places', ['title' => 'Место_Группы1', 'group_id' => 1]);
$p2 = Db::insert('places', ['title' => 'Место_Группы2', 'group_id' => $g2]);
$m1 = Db::insert('meetings', [
    'date' => '2026-12-25T19:00', 'topic' => 'Встреча_Группы1', 'place_id' => $p1, 'group_id' => 1,
]);
$m2 = Db::insert('meetings', [
    'date' => '2026-12-26T19:00', 'topic' => 'Встреча_Группы2', 'place_id' => $p2, 'group_id' => $g2,
]);
Db::insert('materials', [
    'user_id' => $member1, 'title' => 'Материал_Группы1', 'description' => 'описание', 'group_id' => 1,
]);
Db::insert('materials', [
    'user_id' => $member2, 'title' => 'Материал_Группы2', 'description' => 'описание', 'group_id' => $g2,
]);
Db::insert('treasury_entries', [
    'date' => '2026-12-10', 'purpose' => 'Взнос_Группы1', 'amount' => 100.0, 'group_id' => 1,
]);
Db::insert('treasury_entries', [
    'date' => '2026-12-11', 'purpose' => 'Взнос_Группы2', 'amount' => 200.0, 'group_id' => $g2,
]);
Db::insert('treasury_expenses', [
    'date' => '2026-12-10', 'type' => 'Трапеза', 'description' => 'Расход_Группы1', 'amount' => 10.0, 'group_id' => 1,
]);
Db::insert('treasury_expenses', [
    'date' => '2026-12-10', 'type' => 'Трапеза', 'description' => 'Расход_Группы2', 'amount' => 20.0, 'group_id' => $g2,
]);
Db::insert('treasury_articles', ['group_id' => 1, 'kind' => 'income', 'key' => 'statya_g1', 'name' => 'Статья_Группы1']);
Db::insert('treasury_articles', ['group_id' => $g2, 'kind' => 'income', 'key' => 'statya_g2', 'name' => 'Статья_Группы2']);
Db::insert('visits', [
    'user_id' => $member1, 'ip' => '1.1.1.1', 'user_agent' => 'ua', 'created_at' => date('Y-m-d H:i:s'),
]);
Db::insert('visits', [
    'user_id' => $member2, 'ip' => '2.2.2.2', 'user_agent' => 'ua', 'created_at' => date('Y-m-d H:i:s'),
]);

echo "\nИзоляция: Старший группы 1\n";
loginAs($senior1);
$home = render('HomeController', 'index');
check('главная: своя встреча есть', has($home, 'Встреча_Группы1'));
check('главная: чужая встреча скрыта', !has($home, 'Встреча_Группы2'));
check('в шапке название своей группы', has($home, 'Группа катехизации'));
check('в шапке нет чужой группы', !has($home, 'Группа Казань'));
check('нет пункта Администрирование', !has($home, 'Администрирование'));

$viewOwn = render('MeetingController', 'view', ['id' => (string)$m1]);
$viewAlien = render('MeetingController', 'view', ['id' => (string)$m2]);
check('своя встреча открывается', has($viewOwn, 'Встреча_Группы1'));
check('чужая встреча по id — 404', has($viewAlien, 'Встреча не найдена') && !has($viewAlien, 'Встреча_Группы2'));
$editAlien = render('MeetingController', 'edit', ['id' => (string)$m2]);
check('чужая встреча не редактируется', has($editAlien, 'Встреча не найдена'));

$placeAlien = render('PlaceController', 'edit', ['id' => (string)$p2]);
$placeOwn = render('PlaceController', 'edit', ['id' => (string)$p1]);
check('чужое место не редактируется', has($placeAlien, 'Место не найдено'));
check('своё место открывается', has($placeOwn, 'Место_Группы1'));

$materials = render('MaterialController', 'index');
check('материалы: свои видны', has($materials, 'Материал_Группы1'));
check('материалы: чужие скрыты', !has($materials, 'Материал_Группы2'));

$treasury = render('TreasuryController', 'index');
check('казна: свои записи видны', has($treasury, 'Взнос_Группы1'));
check('казна: чужие скрыты', !has($treasury, 'Взнос_Группы2') && !has($treasury, 'Расход_Группы2'));
$articleNames = array_column(Article::all(), 'name');
check('справочник статей своей группы', in_array('Статья_Группы1', $articleNames, true) && !in_array('Статья_Группы2', $articleNames, true));

$settingsMeetings = render('SettingsController', 'index', ['tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => '12', 'mt_tag' => '']);
check('настройки→встречи: свои видны', has($settingsMeetings, 'Встреча_Группы1'));
check('настройки→встречи: чужие скрыты', !has($settingsMeetings, 'Встреча_Группы2'));
$settingsPlaces = render('SettingsController', 'index', ['tab' => 'places']);
check('настройки→места: свои видны, чужие скрыты', has($settingsPlaces, 'Место_Группы1') && !has($settingsPlaces, 'Место_Группы2'));
$settingsUsers = render('SettingsController', 'index', ['tab' => 'users']);
check('настройки→пользователи: свои видны', has($settingsUsers, 'УчастникПервый') && has($settingsUsers, 'СтаршийПервый'));
check('настройки→пользователи: чужие скрыты', !has($settingsUsers, 'УчастникВторой') && !has($settingsUsers, 'СтаршийВторой'));
check('по умолчанию заявка не в списке активных', !has($settingsUsers, 'ЗаявкаПервая'));
$pendingList = render('SettingsController', 'index', ['tab' => 'users', 'u_active' => 'pending']);
check('заявки фильтруются', has($pendingList, 'ЗаявкаПервая') && !has($pendingList, 'УчастникПервый'));
check('у заявки кнопка подтверждения', has($pendingList, 'Подтвердить'));
$stats = render('SettingsController', 'index', ['tab' => 'stats']);
check('статистика: свой участник есть', has($stats, 'УчастникПервый'));
check('статистика: чужой скрыт', !has($stats, 'УчастникВторой'));

echo "\nАдминистратор и просмотр группы\n";
loginAs($admin);
check('у Администратора нет группы по умолчанию', current_group_id() === 0);
$adminHome = render('HomeController', 'index');
// контроллер покажет главную с пустой группой; в реальном запросе index.php уведёт в админку
$adminPage = render('AdminController', 'index', ['tab' => 'groups']);
check('в админке все группы', has($adminPage, 'Группа катехизации') && has($adminPage, 'Группа Казань'));
check('в админке старшие групп', has($adminPage, 'СтаршийПервый') && has($adminPage, 'СтаршийВторой'));
$pendingPage = render('AdminController', 'index', ['tab' => 'pending']);
check('заявки в админке', has($pendingPage, 'ЗаявкаПервая') && has($pendingPage, 'Группа катехизации'));
$movePage = render('AdminController', 'index', ['tab' => 'move']);
check('перевод участников: форма есть', has($movePage, 'admin_user_move') || has($movePage, 'Перевести отмеченных'));
check('перевод участников: список', has($movePage, 'УчастникПервый') && has($movePage, 'УчастникВторой'));

$_SESSION['admin_group'] = $g2;
Auth::reset();
eq('выбранная группа Администратора', $g2, current_group_id());
$home2 = render('HomeController', 'index');
check('Администратор видит выбранную группу', has($home2, 'Встреча_Группы2'));
check('и не видит первую', !has($home2, 'Встреча_Группы1'));
check('в шапке название выбранной группы', has($home2, 'Группа Казань'));
check('Администратор видит пункт Администрирование', has($home2, 'Администрирование'));
check('у Администратора есть переключатель группы', has($home2, 'admin_group_select'));
$alienView = render('MeetingController', 'view', ['id' => (string)$m1]);
check('чужая группа по id недоступна и Администратору в контексте', has($alienView, 'Встреча не найдена'));
$_SESSION['admin_group'] = 0;

echo "\nРегистрация по ссылке и подтверждение\n";
$g2row = Db::fetch('SELECT * FROM groups WHERE id = ?', [$g2]);
$form = render('AuthController', 'register', ['code' => $g2row['join_code']]);
check('форма регистрации показывает группу', has($form, 'Группа Казань'));
check('форма содержит поля', has($form, 'name="email"') && has($form, 'name="password"') && has($form, 'name="consent"'));
Db::update('groups', ['registration_open' => 0], ['id' => $g2]);
$closed = render('AuthController', 'register', ['code' => $g2row['join_code']]);
check('закрытая регистрация недоступна', has($closed, 'недоступна'));
Db::update('groups', ['registration_open' => 1], ['id' => $g2]);
$badCode = render('AuthController', 'register', ['code' => 'неттакого']);
check('неверный код недоступен', has($badCode, 'недоступна'));

$res = group_register_user($g2row, [
    'address_term' => 'сестра', 'name' => 'Новичок', 'email' => 'new@example.com', 'phone' => '+7 900 000-00-00',
    'password' => 'secret1', 'password_confirm' => 'secret1', 'consent' => true,
]);
eq('заявка создана без ошибок', [], $res['errors']);
$newId = (int)$res['id'];
check('новый участник привязан к группе регистрации', $newId > 0 && (int)Db::value('SELECT group_id FROM users WHERE id = ?', [$newId]) === $g2);
eq('роль новичка', 'СестраБрат', (string)Db::value('SELECT role FROM users WHERE id = ?', [$newId]));
eq('новый участник не подтверждён', 0, (int)Db::value('SELECT is_approved FROM users WHERE id = ?', [$newId]));
eq('согласие на ПД отмечено', 1, (int)Db::value('SELECT personal_consent FROM users WHERE id = ?', [$newId]));
$dup = group_register_user($g2row, [
    'address_term' => 'брат', 'name' => 'Дубль', 'email' => 'new@example.com',
    'password' => 'secret1', 'password_confirm' => 'secret1', 'consent' => true,
]);
check('повторный email отклонён', count($dup['errors']) > 0);
$badPass = group_register_user($g2row, [
    'address_term' => 'брат', 'name' => 'Короткий', 'email' => 'short@example.com',
    'password' => '123', 'password_confirm' => '123', 'consent' => true,
]);
check('короткий пароль отклонён', count($badPass['errors']) > 0);
$noConsent = group_register_user($g2row, [
    'address_term' => 'брат', 'name' => 'БезСогласия', 'email' => 'noconsent@example.com',
    'password' => 'secret1', 'password_confirm' => 'secret1', 'consent' => false,
]);
check('без согласия на ПД отклонено', count($noConsent['errors']) > 0);

loginAs(0);
check('до подтверждения вход запрещён', !Auth::attempt('new@example.com', 'secret1'));
check('сообщение про подтверждение', strpos(Auth::lastError(), 'не подтверждена') !== false, Auth::lastError());
Db::update('users', ['is_approved' => 1], ['id' => $newId]);
Auth::reset();
check('после подтверждения вход работает', Auth::attempt('new@example.com', 'secret1'));

echo "\nНеактивная группа\n";
Db::update('groups', ['is_active' => 0], ['id' => $g2]);
$_SESSION = [];
Auth::reset();
$blocked = !Auth::attempt('m2@example.com', 'secret1');
check('участник неактивной группы не входит', $blocked);
check('понятная причина', strpos(Auth::lastError(), 'не активна') !== false, Auth::lastError());
Auth::reset();
check('Администратор входит даже в неактивную группу', Auth::attempt('admin', 'secret1'));
Db::update('groups', ['is_active' => 1], ['id' => $g2]);

echo "\nГрупповые настройки\n";
group_setting_set($g2, 'finance_enabled', '0');
group_setting_set($g2, 'stream_url', 'https://g2.example/live');
group_setting_set($g2, 'participants_count_mode', 'all');
check('финансы выключены только у группы 2', Setting::financeEnabled(1) && !Setting::financeEnabled($g2));
eq('своя ссылка трансляции', 'https://g2.example/live', Setting::streamUrl($g2));
eq('алгоритм подсчёта у группы 2', 'all', Setting::participantsCountMode($g2));
eq('алгоритм подсчёта у группы 1 по умолчанию', 'present', Setting::participantsCountMode(1));

loginAs($senior2);
$general = render('SettingsController', 'index', ['tab' => 'general']);
check('форма настроек: группа 2', has($general, 'Группа Казань'));
check('форма настроек: ссылка группы', has($general, 'https://g2.example/live'));
check('форма настроек: ссылка приглашения', has($general, $g2row['join_code']));
check('Старший не видит платформенные поля', !has($general, 'name="site_name"') && !has($general, 'name="mail_from"'));
check('Старший не видит резервные копии', !has(render('SettingsController', 'index', ['tab' => 'maintenance']), 'Резервные копии базы'));
loginAs($admin);
$_SESSION['admin_group'] = 1;
Auth::reset();
$generalAdmin = render('SettingsController', 'index', ['tab' => 'general']);
check('Администратор видит и платформенные поля', has($generalAdmin, 'name="site_name"') && has($generalAdmin, 'name="stream_url"'));
$_SESSION['admin_group'] = 0;

echo "\nФорма пользователя: ограничения ролей и групп\n";
loginAs($admin);
$_SESSION['admin_group'] = $g2;
Auth::reset();
$userEditAdmin = render('UserController', 'edit', ['id' => (string)$member2]);
check('Администратор видит выбор группы', has($userEditAdmin, 'name="group_id"') && has($userEditAdmin, 'Группа Казань'));
check('Администратор может создать без группы', has($userEditAdmin, 'без группы'));
check('Администратор видит роль Администратор', has($userEditAdmin, 'value="Администратор"'));
$_SESSION['admin_group'] = 0;
loginAs($senior1);
$userEditSenior = render('UserController', 'edit', ['id' => (string)$member1]);
check('Старший не видит выбор группы', !has($userEditSenior, 'name="group_id"'));
check('Старший не может назначить Администратора/Старшего',
    !has($userEditSenior, 'value="Администратор"') && !has($userEditSenior, 'value="Старший"'));

echo "\nАвтосоздание встреч по группам\n";
group_setting_set($g2, 'meetings_auto_enabled', '1');
group_setting_set($g2, 'meetings_auto_schedule', json_encode([1 => '10:00'])); // понедельники
$now = strtotime('2026-12-07 08:00:00'); // понедельник
$g1Existing = Db::insert('meetings', [
    'date' => '2026-12-07T19:00', 'topic' => 'ЗанятаяДатаГруппы1', 'group_id' => 1,
]);
$res = auto_meetings_run(false, $now, null, $g2);
check('группа 2 получила свои встречи', !empty($res['ok']) && count($res['created']) === 4, json_encode($res, JSON_UNESCAPED_UNICODE));
eq('встречи созданы с group_id группы 2', 4, (int)Db::value("SELECT COUNT(*) FROM meetings WHERE group_id = ? AND date LIKE '2026-12-%'", [$g2]) - 1);
check('встреча группы 1 на тот же день не помешала', (bool)Db::value(
    'SELECT id FROM meetings WHERE group_id = ? AND date = ?',
    [$g2, '2026-12-07T10:00']
));
$res2 = auto_meetings_run(false, $now, null, $g2);
check('повторный запуск ничего не создаёт', empty($res2['created']));
eq('у группы 1 автосоздание не тронуто', 1, (int)Db::value('SELECT COUNT(*) FROM meetings WHERE group_id = 1 AND date LIKE ?', ['2026-12-07%']));
check('расписание группы 1 не включено', empty(auto_meetings_settings(1)['enabled']));

echo "\nОдин Старший и перевод участников\n";
$helper2 = addUser(['name' => 'ПомощникВторой', 'role' => 'Помощник', 'group_id' => $g2]);
group_assign_senior($g2, $helper2);
eq('новый старший получил роль', 'Старший', (string)Db::value('SELECT role FROM users WHERE id = ?', [$helper2]));
eq('прежний старший понижен', 'Помощник', (string)Db::value('SELECT role FROM users WHERE id = ?', [$senior2]));
eq('в группе 2 снова один Старший', 1, (int)Db::value("SELECT COUNT(*) FROM users WHERE group_id = ? AND role = 'Старший'", [$g2]));
eq('старший группы 2 в базе', $helper2, (int)Db::value('SELECT senior_user_id FROM groups WHERE id = ?', [$g2]));

$attId = Db::insert('attendance', ['meeting_id' => $m1, 'user_id' => $member1, 'status' => 'present']);
$move = group_move_users([$member1, $senior1, $admin], $g2);
eq('переведён один участник', 1, $move['moved']);
eq('Старший группы и Администратор пропущены', 2, $move['skipped']);
eq('участник теперь в группе 2', $g2, (int)Db::value('SELECT group_id FROM users WHERE id = ?', [$member1]));
check('история отметки осталась в старой группе', (bool)Db::value('SELECT id FROM attendance WHERE id = ? AND meeting_id = ?', [$attId, $m1]));
loginAs($member1);
$oldMeeting = render('MeetingController', 'view', ['id' => (string)$m1]);
check('переведённый не открывает встречи старой группы', has($oldMeeting, 'Встреча не найдена'));

echo "\nАдминистратор как участник своей группы\n";
$adminInGroup = addUser([
    'name' => 'АдминВГруппе', 'role' => 'Администратор', 'group_id' => 1,
    'login' => 'adm_g1', 'email' => 'admg1@example.com',
]);
loginAs($adminInGroup);
$eligibleIds = array_map('intval', array_column(attendance_eligible(), 'id'));
check('Администратор, входящий в группу, виден среди участников встречи', in_array($adminInGroup, $eligibleIds, true));
check('Старший группы тоже в списке', in_array($senior1, $eligibleIds, true));
check('Администратор без группы в участники не попадает', !in_array($admin, $eligibleIds, true));
$meetingView = render('MeetingController', 'view', ['id' => (string)$m1]);
check('на странице встречи Администратор-участник есть в списке явки', has($meetingView, 'АдминВГруппе'));

echo "\nРегистрация администратора и назначение из участников\n";
$g3 = group_create('Группа Админов');
$candActive = addUser([
    'name' => 'КандидатАктивный', 'role' => 'СестраБрат', 'group_id' => $g3,
    'login' => 'cand_active', 'email' => 'cand_active@example.com',
]);
$candPending = addUser([
    'name' => 'КандидатОжидает', 'role' => 'СестраБрат', 'group_id' => $g3,
    'login' => 'cand_pending', 'email' => 'cand_pending@example.com', 'is_approved' => 0,
]);
$candInactive = addUser([
    'name' => 'КандидатОтключён', 'role' => 'СестраБрат', 'group_id' => $g3,
    'login' => 'cand_inactive', 'email' => 'cand_inactive@example.com', 'is_active' => 0,
]);
$candGuest = addUser([
    'name' => 'КандидатГость', 'role' => 'Гость', 'group_id' => $g3,
    'login' => 'cand_guest', 'email' => 'cand_guest@example.com',
]);
$candSenior = addUser([
    'name' => 'КандидатСтарший', 'role' => 'Помощник', 'group_id' => $g3,
    'login' => 'cand_senior', 'email' => 'cand_senior@example.com',
]);
group_assign_senior($g3, $candSenior);
$inactiveGroup = group_create('Неактивная группа для назначения', false);
$candInactiveGroup = addUser([
    'name' => 'КандидатНеактГруппы', 'role' => 'СестраБрат', 'group_id' => $inactiveGroup,
    'login' => 'cand_group_off', 'email' => 'cand_group_off@example.com',
]);

loginAs($admin);
$adminsTab = render('AdminController', 'index', ['tab' => 'admins']);
check('вкладка администраторов: форма регистрации', has($adminsTab, 'admin_create') && has($adminsTab, 'name="login"'));
check('вкладка администраторов: назначение участника', has($adminsTab, 'admin_promote') && has($adminsTab, 'КандидатАктивный'));
check('кандидат с неподтверждённой заявкой скрыт', !has($adminsTab, 'КандидатОжидает'));
check('неактивный кандидат скрыт', !has($adminsTab, 'КандидатОтключён'));
check('гость не предлагается к назначению', !has($adminsTab, 'КандидатГость'));
check('участник неактивной группы скрыт', !has($adminsTab, 'КандидатНеактГруппы'));
check('действующие администраторы показаны', has($adminsTab, 'Админ') && has($adminsTab, 'это вы'));
check('есть отбор участников по группе', has($adminsTab, 'name="promote_group"') && has($adminsTab, 'Отбор по группе'));
$filteredAdminsTab = render('AdminController', 'index', ['tab' => 'admins', 'promote_group' => (string)$g3]);
check('отбор по группе оставляет участников выбранной группы', has($filteredAdminsTab, 'КандидатАктивный'));
check('отбор по группе скрывает участников других групп', !has($filteredAdminsTab, 'УчастникВторой'));
check('выбранная группа отмечена в отборе', has($filteredAdminsTab, 'option value="' . $g3 . '"') && has($filteredAdminsTab, 'selected'));

$newAdm = admin_register_user([
    'address_term' => 'брат', 'name' => 'НовыйАдминистратор', 'login' => 'NewAdmin',
    'email' => 'NewAdmin@Example.com', 'password' => 'secret1', 'password_confirm' => 'secret1',
    'group_id' => 0,
]);
eq('новый администратор создан без ошибок', [], $newAdm['errors']);
$newAdmId = (int)$newAdm['id'];
check('новый администратор создан', $newAdmId > 0);
eq('роль нового администратора', 'Администратор', (string)Db::value('SELECT role FROM users WHERE id = ?', [$newAdmId]));
eq('логин сохранён в нижнем регистре', 'newadmin', (string)Db::value('SELECT login FROM users WHERE id = ?', [$newAdmId]));
eq('email сохранён в нижнем регистре', 'newadmin@example.com', (string)Db::value('SELECT email FROM users WHERE id = ?', [$newAdmId]));
eq('новый администратор активен', 1, (int)Db::value('SELECT is_active FROM users WHERE id = ?', [$newAdmId]));
eq('новый администратор подтверждён', 1, (int)Db::value('SELECT is_approved FROM users WHERE id = ?', [$newAdmId]));
check('без группы — group_id пуст', Db::value('SELECT group_id FROM users WHERE id = ?', [$newAdmId]) === null);

$dupLogin = admin_register_user([
    'address_term' => 'брат', 'name' => 'Дубль', 'login' => 'NEWADMIN',
    'password' => 'secret1', 'password_confirm' => 'secret1',
]);
check('дубль логина без учёта регистра отклонён', count($dupLogin['errors']) > 0);
$dupEmail = admin_register_user([
    'address_term' => 'брат', 'name' => 'Дубль', 'login' => 'other_admin',
    'email' => 'newadmin@example.com', 'password' => 'secret1', 'password_confirm' => 'secret1',
]);
check('дубль email отклонён', count($dupEmail['errors']) > 0);
$badPass = admin_register_user([
    'address_term' => 'брат', 'name' => 'Короткий', 'login' => 'short_admin',
    'password' => '123', 'password_confirm' => '123',
]);
check('короткий пароль администратора отклонён', count($badPass['errors']) > 0);
$badGroup = admin_register_user([
    'address_term' => 'брат', 'name' => 'Группа', 'login' => 'bad_group_admin',
    'password' => 'secret1', 'password_confirm' => 'secret1', 'group_id' => 99999,
]);
check('несуществующая группа отклонена', count($badGroup['errors']) > 0);

$newAdmInGroup = admin_register_user([
    'address_term' => 'сестра', 'name' => 'АдминВНовойГруппе', 'login' => 'newgroupadmin',
    'password' => 'secret1', 'password_confirm' => 'secret1', 'group_id' => $g3,
]);
eq('администратор с группой создан без ошибок', [], $newAdmInGroup['errors']);
eq('группа нового администратора сохранена', $g3, (int)Db::value('SELECT group_id FROM users WHERE id = ?', [(int)$newAdmInGroup['id']]));

loginAs(0);
check('новый администратор входит по логину', Auth::attempt('newadmin', 'secret1'));
check('новый администратор получает права Администратора', Auth::can('manage_groups') && Auth::can('manage_site'));
check('администратор с группой входит', Auth::attempt('newgroupadmin', 'secret1'));
loginAs((int)$newAdmInGroup['id']);
eq('группа администратора становится текущей', $g3, current_group_id());
$eligibleForNewAdmin = array_map('intval', array_column(attendance_eligible(), 'id'));
check('новый администратор с группой участвует во встречах как участник', in_array((int)$newAdmInGroup['id'], $eligibleForNewAdmin, true));

loginAs($admin);
$promotePending = admin_promote_user($candPending);
check('неподтверждённого участника назначить нельзя', count($promotePending['errors']) > 0);
$promoteInactive = admin_promote_user($candInactive);
check('неактивного участника назначить нельзя', count($promoteInactive['errors']) > 0);
$promoteGuest = admin_promote_user($candGuest);
check('гостя назначить нельзя', count($promoteGuest['errors']) > 0);
$promoteInactiveGroup = admin_promote_user($candInactiveGroup);
check('участника неактивной группы назначить нельзя', count($promoteInactiveGroup['errors']) > 0);
$promoteAlready = admin_promote_user($admin);
check('действующего администратора повторно не назначить', count($promoteAlready['errors']) > 0);
$promoteMissing = admin_promote_user(999999);
check('несуществующий участник отклонён', count($promoteMissing['errors']) > 0);

$promoteActive = admin_promote_user($candActive);
eq('активный участник назначен без ошибок', [], $promoteActive['errors']);
eq('роль участника изменена на Администратор', 'Администратор', (string)Db::value('SELECT role FROM users WHERE id = ?', [$candActive]));
eq('группа участника сохранена при назначении', $g3, (int)Db::value('SELECT group_id FROM users WHERE id = ?', [$candActive]));
eq('логин участника сохранён', 'cand_active', (string)Db::value('SELECT login FROM users WHERE id = ?', [$candActive]));
check('назначенный администратор входит со старым паролем', (function () use ($candActive) {
    loginAs(0);
    return Auth::attempt('cand_active', 'secret1');
})());
check('назначенный администратор получает права Администратора', Auth::can('manage_site'));

loginAs($admin);
$promoteSenior = admin_promote_user($candSenior);
eq('Старший группы назначен без ошибок', [], $promoteSenior['errors']);
eq('Старший группы стал Администратором', 'Администратор', (string)Db::value('SELECT role FROM users WHERE id = ?', [$candSenior]));
check('группа без Старшего после назначения Старшего администратором',
    Db::value('SELECT senior_user_id FROM groups WHERE id = ?', [$g3]) === null);

$adminsAfter = render('AdminController', 'index', ['tab' => 'admins']);
check('назначенные администраторы есть в списке', has($adminsAfter, 'КандидатАктивный') && has($adminsAfter, 'КандидатСтарший'));
check('назначенные больше не предлагаются в кандидаты', !has($adminsAfter, 'value="' . $candActive . '"'));

echo "\nРегрессии: явка, вечерня, Telegram, гости и безопасность\n";
$g4 = group_create('Группа Регрессий');
$u4 = addUser([
    'name' => 'УчастникРегрессий', 'role' => 'СестраБрат', 'group_id' => $g4,
    'login' => 'regress_u4', 'email' => 'regress_u4@example.com',
]);
$guest4 = addUser([
    'name' => 'ГостьРегрессий', 'role' => 'Гость', 'group_id' => $g4,
    'login' => 'regress_guest', 'email' => 'regress_guest@example.com',
]);
$p4 = Db::insert('places', ['title' => 'Место_Регрессий', 'group_id' => $g4]);
$m4 = Db::insert('meetings', [
    'date' => '2027-01-15T19:00', 'topic' => 'Встреча_Регрессий', 'place_id' => $p4, 'group_id' => $g4,
]);
Db::insert('attendance', ['meeting_id' => $m4, 'user_id' => $u4, 'status' => 'present']);

loginAs($u4);
eq('present_count учитывает группу и встречу', 1, present_count($m4));
$vespersPresent = new ReflectionMethod('VespersController', 'presentUsers');
$vespersPresent->setAccessible(true);
$vespersIds = array_map('intval', array_column($vespersPresent->invoke(new VespersController(), $m4), 'id'));
check('вечерня находит очного участника своей группы', in_array($u4, $vespersIds, true));
$tgPresent = new ReflectionMethod('TelegramController', 'presentUsers');
$tgPresent->setAccessible(true);
$tgIds = array_map('intval', array_column($tgPresent->invoke(new TelegramController(), $m4), 'id'));
check('рассылка находит очного участника своей группы', in_array($u4, $tgIds, true));

$runChildPhp = static function (string $name, string $code) use ($tmpDir): array {
    $path = $tmpDir . '/' . $name;
    file_put_contents($path, $code);
    $proc = proc_open(
        [PHP_BINARY, $path],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($proc)) {
        return [1, '', 'proc_open failed'];
    }
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    return [$exit, $out, $err];
};
$bootstrap = 'putenv(' . var_export('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite', true) . ");\n"
    . 'putenv(' . var_export('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key', true) . ");\n"
    . "putenv('CMS_CRYPTO=0');\n"
    . 'require ' . var_export(dirname(__DIR__) . '/cms/app/init.php', true) . ";\n";

// Встреча с гостем должна сохраняться с group_id своей группы, а не гостя.
$meetingScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . ', \'admin_group\' => ' . (int)$g4 . "];\n"
    . "Auth::reset();\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export([
        'id' => '0', 'place_id' => (string)$p4, 'date' => '2027-01-16T19:00', 'date_end' => '',
        'topic' => 'ВстречаСГостемРегрессия', 'tag' => '', 'meeting_type' => '',
        'stream_url' => '', 'senior_user_id' => '', 'kind' => 'meeting', 'parent_id' => '0',
        'guests' => [(string)$guest4],
    ], true) . ";\n"
    . "(new MeetingController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('meeting_guest.php', $meetingScript);
check('встреча с гостем сохраняется без ошибок', $exitCode === 0 && trim($err) === '', $out . $err);
$meetingGuest = Db::fetch("SELECT * FROM meetings WHERE topic = 'ВстречаСГостемРегрессия'");
check('встреча с гостем создана', (bool)$meetingGuest);
$guestMeetingId = $meetingGuest ? (int)$meetingGuest['id'] : 0;
eq('встреча с гостем в своей группе', $g4, $meetingGuest ? (int)$meetingGuest['group_id'] : -1);
check('место встречи с гостем сохранено', $meetingGuest && (int)$meetingGuest['place_id'] === $p4);
if ($guestMeetingId > 0) {
    Db::delete('meetings', ['id' => $guestMeetingId]);
}

// Имя в flash при подтверждении заявки должно экранироваться.
$xssUser = addUser([
    'name' => '<script>alert(1)</script>', 'role' => 'СестраБрат', 'group_id' => $g4,
    'login' => 'xss_pending', 'email' => 'xss_pending@example.com', 'is_approved' => 0,
]);
$approveScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export(['id' => $xssUser, 'back' => 'settings'], true) . ";\n"
    . "(new UserController())->approve();\n";
[$exitCode, $out, $err] = $runChildPhp('approve_xss.php', $approveScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('flash подтверждения не содержит сырой script', $flashMessage !== '' && !has($flashMessage, '<script>'));
check('имя в flash экранировано', has($flashMessage, '&lt;script&gt;'));

// Нельзя отключить себя.
$adminRow = Db::fetch('SELECT * FROM users WHERE id = ?', [$admin]);
$adminPost = static function (array $changes) use ($adminRow, $admin): array {
    return array_merge([
        'id' => $admin,
        'address_term' => $adminRow['address_term'],
        'name' => $adminRow['name'],
        'phone' => (string)$adminRow['phone'],
        'birthday_day' => '', 'birthday_month' => '', 'birthday_year' => '', 'birthday_no_year' => '',
        'telegram' => (string)$adminRow['telegram'],
        'role' => $adminRow['role'],
        'login' => (string)$adminRow['login'],
        'email' => (string)$adminRow['email'],
        'group_id' => '0',
        'password' => '', 'password_confirm' => '',
    ], $changes);
};
$selfDisableScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export($adminPost([]), true) . ";\n"
    . "(new UserController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('self_disable.php', $selfDisableScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('нельзя отключить собственную учётную запись', has($flashMessage, 'Нельзя отключить собственную'));
eq('своя учётная запись осталась активной', 1, (int)Db::value('SELECT is_active FROM users WHERE id = ?', [$admin]));

// Нельзя разжаловать последнего активного администратора.
$otherActiveAdmins = array_map('intval', array_column(Db::fetchAll(
    "SELECT id FROM users WHERE role = 'Администратор' AND is_active = 1 AND id != ?",
    [$admin]
), 'id'));
Db::q("UPDATE users SET is_active = 0 WHERE role = 'Администратор' AND id != ?", [$admin]);
$lastAdminScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export($adminPost([
        'role' => 'СестраБрат', 'group_id' => (string)$g4, 'is_active' => '1',
    ]), true) . ";\n"
    . "(new UserController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('last_admin.php', $lastAdminScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('нельзя разжаловать последнего администратора', has($flashMessage, 'Должен остаться хотя бы один активный Администратор'));
eq('роль администратора не изменилась', 'Администратор', (string)Db::value('SELECT role FROM users WHERE id = ?', [$admin]));
if ($otherActiveAdmins) {
    $ph = implode(',', array_fill(0, count($otherActiveAdmins), '?'));
    Db::q("UPDATE users SET is_active = 1 WHERE id IN ($ph)", $otherActiveAdmins);
}

echo "\nСредние исправления и мелкие замечания\n";
// Поиск участника по ФИО работает через расшифрованные данные.
$u4Row = Db::fetch('SELECT id, address_term, name FROM users WHERE id = ?', [$u4]);
eq('поиск участника по ФИО', $u4, find_user_id_by_full_name(full_name($u4Row), $g4));
check('поиск по ФИО в чужой группе не находит', find_user_id_by_full_name(full_name($u4Row), $g3) === null);

// Пустая групповая ссылка на трансляцию берёт общую.
Setting::set('stream_url', 'https://global.example/live');
eq('пустая групповая ссылка падает на общую', 'https://global.example/live', Setting::streamUrl($g4));

// Неподтверждённый участник не открывается в карточке.
$pendingCardUser = addUser([
    'name' => 'ЕщёОжидаетКарточку', 'role' => 'СестраБрат', 'group_id' => $g4,
    'login' => 'pending_card', 'email' => 'pending_card@example.com', 'is_approved' => 0,
]);
loginAs($admin);
$_SESSION['admin_group'] = $g4;
Auth::reset();
$pendingCardHtml = render('UserController', 'card', ['id' => (string)$pendingCardUser]);
check('карточка неподтверждённого участника недоступна',
    has($pendingCardHtml, 'Участник не найден') && !has($pendingCardHtml, 'ЕщёОжидаетКарточку'));

// Фильтр по неактивной группе сбрасывается на «Все группы».
$inactiveFilterHtml = render('AdminController', 'index', ['tab' => 'admins', 'promote_group' => (string)$inactiveGroup]);
check('фильтр по неактивной группе сбрасывается на все', has($inactiveFilterHtml, 'УчастникВторой'));

// Follow без авторизации отвечает 401, а не 404.
loginAs(0);
$_POST = ['meeting_id' => (string)$m4];
ob_start();
(new FollowController())->sync();
$followOut = (string)ob_get_clean();
check('follow без входа отвечает «Нужно войти»', has($followOut, 'Нужно войти') && http_response_code() === 401);

// После серии неудачных попыток вход блокируется, после успеха — сбрасывается.
$_SERVER['REMOTE_ADDR'] = '10.0.0.1';
security_login_clear('throttle@example.com');
for ($i = 0; $i < 10; $i++) {
    security_log_failure('throttle@example.com', '10.0.0.1', 'test-agent');
}
check('после 10 неудачных попыток вход заблокирован', security_login_blocked('throttle@example.com') > 0);
security_login_clear('throttle@example.com');
eq('после успешного входа блокировка снята', 0, security_login_blocked('throttle@example.com'));

// Администратор с is_approved = 0 остаётся в системе (согласовано с login_block_reason).
$adminUnapproved = addUser([
    'name' => 'АдминБезПодтверждения', 'role' => 'Администратор', 'group_id' => null,
    'login' => 'admin_unapproved', 'email' => 'admin_unapproved@example.com', 'is_approved' => 0,
]);
loginAs($adminUnapproved);
check('администратор без is_approved не выпадает из сессии',
    Auth::user() !== null && Auth::id() === $adminUnapproved);

// Некорректный участник в отметке явки не должен молча отмечать себя.
$attendanceScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . ', \'admin_group\' => ' . (int)$g4 . "];\n"
    . "Auth::reset();\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export([
        'meeting_id' => (string)$m4, 'status' => 'present', 'user_id' => (string)$guest4,
    ], true) . ";\n"
    . "(new AttendanceController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('attendance_bad_target.php', $attendanceScript);
check('некорректный участник явки отклонён', has($out, 'Некорректный участник'));
eq('отметка за некорректного участника не создана', 0, (int)Db::value(
    'SELECT COUNT(*) FROM attendance WHERE meeting_id = ? AND user_id = ?',
    [$m4, $guest4]
));

// Нельзя назначить Старшим неактивного/неподтверждённого участника.
$inactiveSeniorUser = addUser([
    'name' => 'НеактивныйВСтаршие', 'role' => 'Помощник', 'group_id' => $g4,
    'login' => 'inactive_senior', 'email' => 'inactive_senior@example.com', 'is_active' => 0,
]);
$seniorAssignPost = [
    'id' => $inactiveSeniorUser, 'address_term' => 'брат', 'name' => 'НеактивныйВСтаршие',
    'phone' => '', 'birthday_day' => '', 'birthday_month' => '', 'birthday_year' => '',
    'birthday_no_year' => '', 'telegram' => '', 'role' => 'Старший',
    'login' => 'inactive_senior', 'email' => 'inactive_senior@example.com',
    'group_id' => (string)$g4, 'password' => '', 'password_confirm' => '',
];
$seniorUserScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export($seniorAssignPost, true) . ";\n"
    . "(new UserController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('inactive_senior_user.php', $seniorUserScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('нельзя назначить неактивного Старшего через пользователя',
    has($flashMessage, 'Старший группы должен быть активным'));
eq('роль неактивного участника не изменилась', 'Помощник',
    (string)Db::value('SELECT role FROM users WHERE id = ?', [$inactiveSeniorUser]));

$seniorGroupScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . '$_SERVER[\'REQUEST_METHOD\'] = \'POST\';' . "\n"
    . '$_POST = ' . var_export([
        'id' => (string)$g4, 'name' => 'Группа Регрессий', 'is_active' => '1',
        'registration_open' => '1', 'senior_user_id' => (string)$inactiveSeniorUser,
    ], true) . ";\n"
    . "(new AdminController())->groupSave();\n";
[$exitCode, $out, $err] = $runChildPhp('inactive_senior_group.php', $seniorGroupScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('нельзя назначить неактивного Старшего через группу',
    has($flashMessage, 'Старший должен быть активным'));
check('группа не получила неактивного Старшего',
    Db::value('SELECT senior_user_id FROM groups WHERE id = ?', [$g4]) === null);

// В консолидированный отчёт попадает переведённый участник со старыми движениями.
Db::insert('treasury_entries', [
    'date' => '2027-01-10', 'purpose' => 'Взнос_Переведённого', 'amount' => 100.0,
    'from_user_id' => $u4, 'group_id' => $g4,
]);
Db::update('users', ['group_id' => $g3], ['id' => $u4]);
loginAs($admin);
$_SESSION['admin_group'] = $g4;
Auth::reset();
$reportMethod = new ReflectionMethod('TreasuryController', 'reportData');
$reportMethod->setAccessible(true);
$reportData = $reportMethod->invoke(new TreasuryController(), '2027-01-01', '2027-01-31', 'cash');
$reportUserIds = array_map('intval', array_column($reportData['users'], 'id'));
check('переведённый участник есть в отчёте старой группы', in_array($u4, $reportUserIds, true));
check('его взнос учтён в отчёте',
    abs((float)($reportData['contrib'][$u4]['Взнос_Переведённого'] ?? 0) - 100.0) < 0.001);

echo "\nПовторная проверка: POST-only настройки, Telegram-код, гости\n";
group_setting_set($g4, 'stream_url', 'https://keep.example/live');
group_setting_set($g4, 'finance_enabled', '1');
group_setting_set($g4, 'participants_count_mode', 'all');
Db::update('groups', ['registration_open' => 1], ['id' => $g4]);

// GET на settings_save не должен ничего менять.
$settingsGetScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . ', \'admin_group\' => ' . (int)$g4 . "];\n"
    . "Auth::reset();\n"
    . "\$_SERVER['REQUEST_METHOD'] = 'GET';\n"
    . "\$_POST = [];\n"
    . "(new SettingsController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('settings_get.php', $settingsGetScript);
check('GET settings_save возвращает 405', has($out, 'Метод не поддерживается'));
eq('GET settings_save не сбросил ссылку трансляции', 'https://keep.example/live', group_setting_get($g4, 'stream_url'));
eq('GET settings_save не выключил финансы', '1', group_setting_get($g4, 'finance_enabled'));
eq('GET settings_save не изменил подсчёт участников', 'all', group_setting_get($g4, 'participants_count_mode'));
eq('GET settings_save не закрыл регистрацию', 1, (int)Db::value('SELECT registration_open FROM groups WHERE id = ?', [$g4]));

// Ошибка валидации глобальных полей не должна сохранять частичные групповые изменения.
$settingsInvalidScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . ', \'admin_group\' => ' . (int)$g4 . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
    . '$_POST = ' . var_export([
        'section' => 'general', 'stream_url' => 'https://new.example/live', 'finance_enabled' => '0',
        'participants_count_mode' => 'present', 'registration_open' => '0',
        'site_name' => '', 'theme' => 'default', 'mail_from' => 'noreply@example.com', 'admin_email' => '',
    ], true) . ";\n"
    . "(new SettingsController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('settings_invalid.php', $settingsInvalidScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('ошибка глобальных настроек показана', has($flashMessage, 'Укажите название сайта'));
eq('при ошибке настройки группы не изменены', 'https://keep.example/live', group_setting_get($g4, 'stream_url'));
eq('при ошибке финансы группы не выключены', '1', group_setting_get($g4, 'finance_enabled'));

// Код привязки Telegram одноразовый.
$tgCode = 'abcdef0123456789';
$tgUser = addUser([
    'name' => 'ТелеграмПользователь', 'role' => 'СестраБрат', 'group_id' => $g4,
    'login' => 'tg_once', 'email' => 'tg_once@example.com', 'telegram_code' => $tgCode,
]);
$tgPayload = 'tg' . $tgUser . '_' . $tgCode;
$tgFirst = telegram_handle_update(['message' => [
    'chat' => ['id' => 555001], 'text' => '/start ' . $tgPayload, 'from' => ['username' => 'first_user'],
]]);
check('Telegram-код принимает первую привязку', count($tgFirst) === 1);
eq('Telegram-чат привязан', 555001, (int)Db::value('SELECT telegram_chat_id FROM users WHERE id = ?', [$tgUser]));
eq('код привязки Telegram очищен', '', (string)Db::value('SELECT telegram_code FROM users WHERE id = ?', [$tgUser]));
telegram_handle_update(['message' => [
    'chat' => ['id' => 555002], 'text' => '/start ' . $tgPayload, 'from' => ['username' => 'second_user'],
]]);
eq('повторная привязка по старому коду не сработала', 555001, (int)Db::value('SELECT telegram_chat_id FROM users WHERE id = ?', [$tgUser]));

// Неактивный гость не привязывается к встрече даже через ручной POST.
$inactiveGuest = addUser([
    'name' => 'НеактивныйГость', 'role' => 'Гость', 'group_id' => $g4,
    'login' => 'inactive_guest', 'email' => 'inactive_guest@example.com', 'is_active' => 0,
]);
$guestScript = "<?php\n" . $bootstrap
    . '$_SESSION = [\'uid\' => ' . (int)$admin . ', \'admin_group\' => ' . (int)$g4 . "];\n"
    . "Auth::reset();\n"
    . "register_shutdown_function(function () { echo json_encode(\$_SESSION['flash'] ?? null, JSON_UNESCAPED_UNICODE); });\n"
    . "\$_SERVER['REQUEST_METHOD'] = 'POST';\n"
    . '$_POST = ' . var_export([
        'id' => '0', 'place_id' => '', 'date' => '2027-01-17T19:00', 'date_end' => '',
        'topic' => 'ВстречаСНеактивнымГостем', 'tag' => '', 'meeting_type' => '',
        'stream_url' => '', 'senior_user_id' => '', 'kind' => 'meeting', 'parent_id' => '0',
        'guests' => [(string)$inactiveGuest],
    ], true) . ";\n"
    . "(new MeetingController())->save();\n";
[$exitCode, $out, $err] = $runChildPhp('meeting_inactive_guest.php', $guestScript);
$flashData = json_decode($out, true);
$flashMessage = is_array($flashData) ? (string)($flashData['message'] ?? '') : '';
check('неактивный гость отклонён', has($flashMessage, 'некорректный гость'));
eq('встреча с неактивным гостем не создана', 0, (int)Db::value(
    "SELECT COUNT(*) FROM meetings WHERE topic = 'ВстречаСНеактивнымГостем'"
));

echo "\nСправка: видеоинструкции\n";
// Статистика по группам на странице администратора.
echo "\nСтатистика по группам\n";
$gStats = group_create('Группа Статистики');
Db::update('groups', ['created_at' => '2026-07-01 10:00:00'], ['id' => $gStats]);
$stUser1 = addUser(['name' => 'СтатУчастник1', 'role' => 'СестраБрат', 'group_id' => $gStats, 'login' => 'st1', 'email' => 'st1@example.com']);
$stUser2 = addUser(['name' => 'СтатУчастник2', 'role' => 'СестраБрат', 'group_id' => $gStats, 'login' => 'st2', 'email' => 'st2@example.com']);
$stM1 = Db::insert('meetings', ['date' => '2026-12-05T19:00', 'group_id' => $gStats, 'topic' => 'СтатДекабрь1']);
$stM2 = Db::insert('meetings', ['date' => '2026-12-12T19:00', 'group_id' => $gStats, 'topic' => 'СтатДекабрь2']);
$stM3 = Db::insert('meetings', ['date' => '2026-09-10T19:00', 'group_id' => $gStats, 'topic' => 'СтатСентябрь']);
$stM4 = Db::insert('meetings', ['date' => '2026-11-10T19:00', 'group_id' => $gStats, 'topic' => 'СтатНоябрь']);
$stMOld = Db::insert('meetings', ['date' => '2026-01-10T19:00', 'group_id' => $gStats, 'topic' => 'СтатСтарьё']);
$stOther = Db::insert('meetings', ['date' => '2026-12-03T19:00', 'group_id' => $g2, 'topic' => 'СтатЧужая']);
foreach ([
    [$stM1, $stUser1, 'present'], [$stM1, $stUser2, 'online'],
    [$stM2, $stUser1, 'absent'], [$stM2, $stUser2, 'present'],
    [$stM3, $stUser1, 'present'], [$stM4, $stUser2, 'online'],
    [$stMOld, $stUser1, 'present'], [$stOther, $stUser1, 'present'],
] as [$mid, $uid, $status]) {
    Db::insert('attendance', ['meeting_id' => $mid, 'user_id' => $uid, 'status' => $status]);
}
$stResult = group_activity_stats($gStats, '2026-12-17');
eq('статистика: период с начала 6-го месяца', '2026-07-01', $stResult['period_from']);
eq('статистика: months_count', 6, $stResult['months_count']);
eq('статистика: встреч всего за период', 4, $stResult['meetings_total']);
eq('статистика: встреч в текущем месяце', 2, $stResult['meetings_current_month']);
check('статистика: встреч в месяц (4/6)', abs($stResult['meetings_per_month'] - 0.6667) < 0.001);
eq('статистика: всего отметок', 6, $stResult['marks_total']);
eq('статистика: очно', 3, $stResult['present']);
eq('статистика: заочно', 2, $stResult['online']);
eq('статистика: отсутствуют', 1, $stResult['absent']);
eq('статистика: процент очно', 50.0, $stResult['present_percent']);
eq('статистика: процент заочно', 33.3, $stResult['online_percent']);
eq('статистика: процент отсутствующих', 16.7, $stResult['absent_percent']);
$gStatsEmpty = group_create('Пустая Статистики');
$stEmpty = group_activity_stats($gStatsEmpty, '2026-12-17');
eq('статистика: пустая группа — нет отметок', 0, $stEmpty['marks_total']);
eq('статистика: пустая группа — процент null', null, $stEmpty['present_percent']);
loginAs($admin);
$statsTab = render('AdminController', 'index', ['tab' => 'stats']);
check('вкладка статистики в админке есть', has($statsTab, 'tab=stats') || has($statsTab, 'Статистика'));
check('статистика: группа показана', has($statsTab, 'Группа Статистики'));
check('статистика: среднее встреч в месяц', has($statsTab, '0,7'));
check('статистика: проценты очно/заочно/отсутствуют', has($statsTab, '50%') && has($statsTab, '33,3%') && has($statsTab, '16,7%'));
check('статистика: встречи текущего месяца', has($statsTab, 'в текущем месяце: 2'));

$helpHtml = render('HelpController', 'index');
check('в содержании справки есть видеоинструкции', has($helpHtml, 'data-help="videos"'));
check('в справке есть раздел видеоинструкций', has($helpHtml, 'id="help-videos"'));
check('в справке есть горизонтальные видео',
    has($helpHtml, 'videos/01_glavnaya_i_kalendar.mp4') && has($helpHtml, 'videos/06_profil.mp4'));
check('в справке есть вертикальные видео',
    has($helpHtml, 'videos/01_glavnaya_i_kalendar_vertical.mp4') && has($helpHtml, 'videos/06_profil_vertical.mp4'));
check('в справке есть постеры видео', has($helpHtml, 'videos/posters/01_glavnaya_i_kalendar.jpg'));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
