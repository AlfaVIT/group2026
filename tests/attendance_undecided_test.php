<?php

/**
 * Тест: вариант участия «Пока под вопросом» и сохранение причины при любом ответе
 * (php tests/attendance_undecided_test.php).
 *
 * Проверяет статус undecided (в константах, форме, миграции v41), сохранение
 * поля «Причина» при present/online/undecided/absent (обязательно только для
 * absent), отображение в блоке «Явка участников» и подсчёт участников.
 */

$tmpDir = sys_get_temp_dir() . '/cms-attendance-undecided-' . getmypid();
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

echo "Подготовка\n";
install_schema();
eq('версия схемы', '41', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
check('статус «Пока под вопросом» есть в константах',
    (ATTENDANCE_STATUSES['undecided'] ?? '') === 'Пока под вопросом');
check('для него задан цвет бейджа', attendance_badge_class('undecided') === 'text-bg-warning');

$senior = addUser(['name' => 'Старший', 'role' => 'Старший', 'login' => 'sen']);
$memberA = addUser(['name' => 'УчастникА', 'role' => 'СестраБрат', 'login' => 'ma']);
$memberB = addUser(['name' => 'УчастникБ', 'role' => 'СестраБрат', 'login' => 'mb']);
$meetingId = Db::insert('meetings', ['date' => '2026-12-25T19:00', 'topic' => 'Встреча', 'group_id' => 1]);

echo "\nСохранение отметки и причины (attendance_save_mark)\n";
$err = attendance_save_mark($meetingId, $memberA, 'unknown', 'текст');
check('неизвестный статус отклонён', $err !== '' && !Db::fetch('SELECT id FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]));
$err = attendance_save_mark($meetingId, $memberA, 'absent', '   ');
check('отсутствие без причины отклонено', $err !== '' && !Db::fetch('SELECT id FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]));

$err = attendance_save_mark($meetingId, $memberA, 'present', 'Приду с опозданием');
eq('очно с причиной — без ошибок', '', $err);
$row = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]);
eq('очно: статус сохранён', 'present', (string)$row['status']);
eq('очно: причина сохранена', 'Приду с опозданием', (string)$row['reason']);
check('время отметки заполнено', trim((string)$row['updated_at']) !== '');

$err = attendance_save_mark($meetingId, $memberA, 'online', 'Из другого города');
eq('онлайн с причиной — без ошибок', '', $err);
$row = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]);
eq('онлайн: причина сохранена', 'Из другого города', (string)$row['reason']);

$err = attendance_save_mark($meetingId, $memberA, 'undecided', 'Уточняю планы');
eq('«Пока под вопросом» с причиной — без ошибок', '', $err);
$row = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]);
eq('«Пока под вопросом»: статус сохранён', 'undecided', (string)$row['status']);
eq('«Пока под вопросом»: причина сохранена', 'Уточняю планы', (string)$row['reason']);

$err = attendance_save_mark($meetingId, $memberB, 'undecided', '');
eq('«Пока под вопросом» без причины разрешён', '', $err);
$row = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberB]);
eq('«Пока под вопросом»: пустая причина', '', (string)$row['reason']);

$err = attendance_save_mark($meetingId, $memberB, 'present', '');
eq('очно без причины разрешено', '', $err);
$row = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberB]);
eq('очно: причина очищена на пустую', '', (string)$row['reason']);

$err = attendance_save_mark($meetingId, $memberA, 'absent', 'Болею');
eq('отсутствие с причиной — без ошибок', '', $err);
$row = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]);
eq('отсутствие: статус и причина', 'absent|Болею', $row['status'] . '|' . $row['reason']);

echo "\nБлок «Явка участников» на странице встречи\n";
// для наглядного рендера: А — отсутствует с причиной, Б — не определился с причиной
attendance_save_mark($meetingId, $memberB, 'undecided', 'Уточняю планы');
$html = renderMeetingAs($senior, $meetingId);
check('в форме есть вариант «Пока под вопросом»', has($html, 'id="st-undecided"') && has($html, 'value="undecided"'));
check('в таблице явки показан статус «Пока под вопросом»', has($html, 'text-bg-warning">Пока под вопросом</span>'));
check('причина при статусе «Пока под вопросом» видна Старшему', has($html, 'Уточняю планы'));
check('причина при отсутствии видна Старшему', has($html, 'Болею'));
check('столбец «Время» виден Старшему', has($html, '<th class="text-end">Время</th>'));

$htmlMember = renderMeetingAs($memberB, $meetingId);
check('обычный участник видит вариант в форме', has($htmlMember, 'id="st-undecided"'));
check('обычный участник видит статус в таблице', has($htmlMember, 'Пока под вопросом'));
check('обычный участник не видит столбец «Причина»', !has($htmlMember, '<th>Причина</th>'));
check('обычный участник не видит чужую причину', !has($htmlMember, 'Болею'));
check('обычный участник не видит столбец «Время»', !has($htmlMember, '<th class="text-end">Время</th>'));

echo "\nПодсчёт участников (алгоритм 2)\n";
$total = attendance_total();
eq('всего активных участников группы — 3', 3, $total);
group_setting_set(1, 'participants_count_mode', 'all');
// А отсутствует, Б «не определился» → оба исключены: остаётся только Старший
eq('алгоритм 2: отсутствующий и не определившийся не считаются', 1, meeting_participants_count($meetingId));
group_setting_set(1, 'participants_count_mode', 'present');
eq('алгоритм 1: очно отметившихся нет — 0', 0, meeting_participants_count($meetingId));
attendance_save_mark($meetingId, $memberB, 'present', 'Буду');
eq('алгоритм 1: очно отметился один — 1', 1, meeting_participants_count($meetingId));
group_setting_set(1, 'participants_count_mode', 'present');

echo "\nМиграция v40 → v41 (старое CHECK-ограничение)\n";
$beforeCount = (int)Db::value('SELECT COUNT(*) FROM attendance');
Db::q('DROP TABLE attendance');
Db::q("CREATE TABLE attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    meeting_id INTEGER NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    status TEXT NOT NULL CHECK (status IN ('present','online','absent')),
    reason TEXT DEFAULT '',
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (meeting_id, user_id)
)");
Db::insert('attendance', [
    'meeting_id' => $meetingId, 'user_id' => $memberA, 'status' => 'absent',
    'reason' => 'Старая причина', 'updated_at' => '2026-12-20 10:00:00',
]);
Db::q("UPDATE settings SET value = '40' WHERE key = 'schema_version'");
$oldFails = false;
try {
    Db::insert('attendance', [
        'meeting_id' => $meetingId, 'user_id' => $memberB, 'status' => 'undecided',
        'reason' => '', 'updated_at' => '2026-12-20 10:00:00',
    ]);
} catch (Throwable $e) {
    $oldFails = true;
}
check('до миграции статус «Пока под вопросом» запрещён схемой', $oldFails);

run_migrations();
eq('версия схемы после миграции', '41', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
eq('старые отметки сохранены', 1, (int)Db::value('SELECT COUNT(*) FROM attendance WHERE meeting_id = ?', [$meetingId]));
$oldRow = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberA]);
eq('старая причина сохранена', 'Старая причина', (string)$oldRow['reason']);
$err = attendance_save_mark($meetingId, $memberB, 'undecided', 'После миграции');
eq('после миграции «Пока под вопросом» сохраняется', '', $err);
$newRow = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$meetingId, $memberB]);
eq('новый статус и причина', 'undecided|После миграции', $newRow['status'] . '|' . $newRow['reason']);
run_migrations();
eq('повторная миграция безопасна', '41', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
