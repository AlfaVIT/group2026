<?php

/**
 * Тест: алгоритм подсчёта участников встреч (php tests/participants_count_test.php).
 *
 * Настройки → Общее → «Подсчёт участников встреч»:
 *  1 (present, по умолчанию) — все отсутствуют: очно отметившиеся + гости;
 *  2 (all) — все присутствуют: все активные участники + гости − отметившиеся
 *    отсутствующими и онлайн.
 * Проверяем значение по умолчанию, оба алгоритма в помощниках и на страницах
 * (встреча, главная, настройки → встречи) и выбор в форме настроек.
 */

$tmpDir = sys_get_temp_dir() . '/cms-participants-count-' . getmypid();
@mkdir($tmpDir, 0777, true);
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}

putenv('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite');
putenv('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key');
putenv('CMS_CRYPTO=0');

require dirname(__DIR__) . '/cms/app/init.php';

// страницы вызывают header(); в CLI это предупреждение, если уже что-то выведено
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

function renderForm(string $controller, string $method, array $get): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new $controller())->$method();
    return (string)ob_get_clean();
}

function has(string $html, string $needle): bool
{
    return strpos($html, $needle) !== false;
}

echo "Подготовка\n";
install_schema();
eq('по умолчанию алгоритм 1 (все отсутствуют)', 'present', Setting::participantsCountMode());

$admin = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$assistant = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Пётр', 'role' => 'Помощник',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$treasurer = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'Мария', 'role' => 'Казначей',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$member1 = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Алексей', 'role' => 'СестраБрат',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$member2 = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'Анна', 'role' => 'СестраБрат',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$inactive = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Старый', 'role' => 'Помощник',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 0,
]);
$guest1 = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'ГостьОдин', 'role' => 'Гость',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$guest2 = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'ГостьДва', 'role' => 'Гость',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
// активный гость, не приглашённый на встречу — в счёт не попадает
Db::insert('users', [
    'address_term' => 'брат', 'name' => 'ГостьНеПриглашён', 'role' => 'Гость',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $admin;

$meetingId = Db::insert('meetings', [
    'date' => '2026-12-20T19:00', 'topic' => 'ТестоваяВстреча',
    'meeting_type' => 'Встреча группы', 'guests' => $guest1 . ',' . $guest2,
]);
$mark = static function (int $userId, string $status) use ($meetingId): void {
    Db::insert('attendance', [
        'meeting_id' => $meetingId, 'user_id' => $userId, 'status' => $status,
        'reason' => '', 'updated_at' => date('Y-m-d H:i:s'),
    ]);
};
$mark($admin, 'present');      // очно
$mark($assistant, 'absent');   // отсутствует
$mark($treasurer, 'online');   // онлайн
$mark($inactive, 'present');   // историческая отметка неактивного

echo "\nАлгоритм 1 (по умолчанию): очно + гости\n";
eq('очно отметившихся (с исторической) — 2', 2, present_count($meetingId));
eq('участников: 2 очно + 2 гостя = 4', 4, meeting_participants_count($meetingId));
eq('без передачи строки встречи — тоже 4', 4,
    meeting_participants_count($meetingId, ['guests' => $guest1 . ',' . $guest2]));
eq('пакетный расчёт', [$meetingId => 4], meeting_participants_counts([[
    'id' => $meetingId, 'guests' => $guest1 . ',' . $guest2,
]]));

echo "\nАлгоритм 2: все участники + гости − отсутствующие и онлайн\n";
group_setting_set(1, 'participants_count_mode', 'all');
eq('настройка применена', 'all', Setting::participantsCountMode());
eq('активных участников — 5', 5, attendance_total());
// 5 активных (Иван, Пётр, Мария, Алексей, Анна) − Пётр (отсутствует) и Мария (онлайн) = 3 + 2 гостя = 5
eq('участников: 3 + 2 гостя = 5', 5, meeting_participants_count($meetingId));
eq('пакетный расчёт', [$meetingId => 5], meeting_participants_counts([[
    'id' => $meetingId, 'guests' => $guest1 . ',' . $guest2,
]]));
check('неактивный и неприглашённый гость не учитываются',
    5 === meeting_participants_count($meetingId));
eq('очно по-прежнему 2', 2, present_count($meetingId));

echo "\nСтраница встречи\n";
$html = renderForm('MeetingController', 'view', ['id' => (string)$meetingId]);
check('алгоритм 2: участников 5', (bool)preg_match('~Участников:</span>\s*5\b~u', $html));
check('очно показано отдельно (2)', (bool)preg_match('~Очно:\s*2~u', $html));

group_setting_set(1, 'participants_count_mode', 'present');
$html = renderForm('MeetingController', 'view', ['id' => (string)$meetingId]);
check('алгоритм 1: участников 4', (bool)preg_match('~Участников:</span>\s*4\b~u', $html));
check('очно показано отдельно (2)', (bool)preg_match('~Очно:\s*2~u', $html));

echo "\nГлавная страница\n";
$home = renderForm('HomeController', 'index', ['sel' => '2026-12-20']);
check('алгоритм 1: в карточке 4', (bool)preg_match('~Участников:</span>\s*4\b~u', $home));

group_setting_set(1, 'participants_count_mode', 'all');
$home = renderForm('HomeController', 'index', ['sel' => '2026-12-20']);
check('алгоритм 2: в карточке 5', (bool)preg_match('~Участников:</span>\s*5\b~u', $home));

echo "\nНастройки → Встречи\n";
$settings = renderForm('SettingsController', 'index', [
    'tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => '12', 'mt_tag' => '',
]);
$row = preg_match('~<tr>(?:(?!</tr>).)*ТестоваяВстреча.*?</tr>~su', $settings, $m) ? $m[0] : '';
check('строка встречи найдена', $row !== '');
check('алгоритм 2: в списке 5', (bool)preg_match('~<td class="small">5</td>~u', $row), $row);

group_setting_set(1, 'participants_count_mode', 'present');
$settings = renderForm('SettingsController', 'index', [
    'tab' => 'meetings', 'mt_year' => '2026', 'mt_month' => '12', 'mt_tag' => '',
]);
$row = preg_match('~<tr>(?:(?!</tr>).)*ТестоваяВстреча.*?</tr>~su', $settings, $m) ? $m[0] : '';
check('алгоритм 1: в списке 4', (bool)preg_match('~<td class="small">4</td>~u', $row), $row);

echo "\nФорма настроек\n";
$form = renderForm('SettingsController', 'index', ['tab' => 'general']);
check('выбор алгоритма есть в форме', has($form, 'name="participants_count_mode"'));
check('по умолчанию выбран вариант 1', (bool)preg_match('~value="present"\s+selected~u', $form));
check('в вариантах нет нумерации',
    !has($form, '1 —') && !has($form, '2 —'));

group_setting_set(1, 'participants_count_mode', 'all');
$form = renderForm('SettingsController', 'index', ['tab' => 'general']);
check('выбран вариант 2', (bool)preg_match('~value="all"\s+selected~u', $form));

echo "\nНекорректное значение настройки\n";
group_setting_set(1, 'participants_count_mode', 'unknown');
eq('сбрасывается к алгоритму 1', 'present', Setting::participantsCountMode());
eq('участников снова 4', 4, meeting_participants_count($meetingId));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
