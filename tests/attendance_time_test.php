<?php

/**
 * Тест: столбец «Время» в блоке «Явка участников» на странице встречи
 * (php tests/attendance_time_test.php).
 *
 * Время отметки видят только Старший, Помощник и Администратор; остальные
 * участники (и Казначей, и Гость) видят только имя и статус. Время хранится
 * в UTC (SQLite datetime('now')) и показывается по Москве.
 */

$tmpDir = sys_get_temp_dir() . '/cms-attendance-time-' . getmypid();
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

function renderMeetingAs(int $userId, int $meetingId): string
{
    $_SESSION = ['uid' => $userId];
    Auth::reset();
    $_GET = ['id' => (string)$meetingId];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new MeetingController())->view();
    return (string)ob_get_clean();
}

function addUser(array $data): int
{
    return Db::insert('users', $data + [
        'address_term' => 'брат',
        'password_hash' => password_hash('x', PASSWORD_DEFAULT),
        'is_active' => 1,
        'is_approved' => 1,
        'group_id' => 1,
    ]);
}

echo "Подготовка\n";
install_schema();
$admin = addUser(['name' => 'Админ', 'role' => 'Администратор', 'login' => 'adm']);
$senior = addUser(['name' => 'Старший', 'role' => 'Старший', 'login' => 'sen']);
$assistant = addUser(['name' => 'Помощник', 'role' => 'Помощник', 'login' => 'pom']);
$treasurer = addUser(['name' => 'Казначей', 'role' => 'Казначей', 'login' => 'kaz']);
$member = addUser(['name' => 'Участник', 'role' => 'СестраБрат', 'login' => 'uch']);
$guest = addUser(['name' => 'Гость', 'role' => 'Гость', 'login' => 'gost']);
$meetingId = Db::insert('meetings', [
    'date' => '2026-12-20T19:00', 'topic' => 'Встреча', 'group_id' => 1,
]);
Db::insert('attendance', [
    'meeting_id' => $meetingId, 'user_id' => $member, 'status' => 'present',
    'reason' => '', 'updated_at' => '2026-12-20 16:30:00',
]);
Db::insert('attendance', [
    'meeting_id' => $meetingId, 'user_id' => $assistant, 'status' => 'absent',
    'reason' => 'Болеет', 'updated_at' => '2026-12-21 08:05:00',
]);

echo "\nПреобразование времени\n";
eq('UTC → Москва: день и месяц', '20 дек', utc_date_short_display('2026-12-20 16:30:00'));
eq('переход через полночь по Москве', '21 дек', utc_date_short_display('2026-12-20 22:15:00'));
eq('пустое значение', '', utc_date_short_display(''));

echo "\nВидят Старший, Помощник, Администратор\n";
foreach ([
    'Старший' => $senior,
    'Помощник' => $assistant,
    'Администратор' => $admin,
] as $roleName => $uid) {
    $html = renderMeetingAs($uid, $meetingId);
    check($roleName . ': есть столбец «Время»', has($html, '<th class="text-end">Время</th>'));
    check($roleName . ': столбец «Время» справа от причины',
        has($html, '<th>Причина</th>') && strpos($html, '<th>Причина</th>') < strpos($html, '<th class="text-end">Время</th>'));
    check($roleName . ': дата отметки очно в формате «ДД ммм»', has($html, '>20 дек</td>'));
    check($roleName . ': дата отметки об отсутствии', has($html, '>21 дек</td>'));
    check($roleName . ': причина по-прежнему видна', has($html, 'Болеет'));
}

echo "\nНе видят остальные роли\n";
foreach ([
    'СестраБрат' => $member,
    'Казначей' => $treasurer,
    'Гость' => $guest,
] as $roleName => $uid) {
    $html = renderMeetingAs($uid, $meetingId);
    check($roleName . ': столбца «Время» нет', !has($html, 'Время</th>'));
    check($roleName . ': дат отметок нет',
        !has($html, '>20 дек</td>') && !has($html, '>21 дек</td>'));
    check($roleName . ': причина отметки скрыта', !has($html, 'Болеет'));
    check($roleName . ': отметившиеся в таблице есть', has($html, 'Участник') && has($html, 'Очно'));
}

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
