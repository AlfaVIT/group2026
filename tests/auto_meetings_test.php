<?php

/**
 * Тест автосоздания встреч (php tests/auto_meetings_test.php).
 *
 * Проверяет, что механизм создаёт недостающие встречи на отмеченные дни
 * недели до конца текущего месяца, не дублирует уже существующие, пропускает
 * прошедшее время и работает в dry-режиме.
 */

$tmpDir = sys_get_temp_dir() . '/cms-auto-meetings-' . getmypid();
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

function eq(string $name, $expected, $actual): void
{
    check($name, $expected === $actual, 'ожидалось ' . var_export($expected, true) . ', получено ' . var_export($actual, true));
}

function meetingDates(): array
{
    return array_column(Db::fetchAll('SELECT date FROM meetings ORDER BY date'), 'date');
}

function clearMeetings(): void
{
    Db::q('DELETE FROM meetings');
}

function settingsValue(string $key): ?string
{
    $value = Db::value('SELECT value FROM settings WHERE key = ?', [$key]);
    return $value === null ? null : (string)$value;
}

echo "Установка\n";
install_schema();
eq('версия схемы', '35', settingsValue('schema_version'));
eq('автосоздание выключено по умолчанию', '0', settingsValue('meetings_auto_enabled'));
eq('дни недели пусты', '[]', settingsValue('meetings_auto_days'));
eq('время по умолчанию', '18:00', settingsValue('meetings_auto_time'));

$settings = auto_meetings_settings();
eq('настройки читаются', ['enabled' => false, 'days' => [], 'time' => '18:00'], $settings);

echo "\nВыключенный механизм\n";
$res = auto_meetings_run(false, strtotime('2026-12-02 12:00:00'));
eq('статус — выключено', 'disabled', $res['status']);
eq('встреч не создано', 0, count(meetingDates()));

echo "\nСоздание до конца месяца (Пн и Чт)\n";
$cfg = ['enabled' => true, 'days' => [1, 4], 'time' => '18:00'];
$now = strtotime('2026-12-02 12:00:00'); // среда
$res = auto_meetings_run(false, $now, $cfg);
eq('статус — создано', 'created', $res['status']);
eq('создано 9 встреч', 9, count($res['created']));
eq('даты созданы', [
    '2026-12-03T18:00', '2026-12-07T18:00', '2026-12-10T18:00',
    '2026-12-14T18:00', '2026-12-17T18:00', '2026-12-21T18:00',
    '2026-12-24T18:00', '2026-12-28T18:00', '2026-12-31T18:00',
], meetingDates());

$first = Db::fetch('SELECT * FROM meetings ORDER BY date LIMIT 1');
eq('тип встречи', 'Встреча группы', $first['meeting_type'] ?? '');
eq('текст служения по времени', 'vespers', $first['service_type'] ?? '');

echo "\nПовторный запуск\n";
$res = auto_meetings_run(false, $now, $cfg);
eq('статус — новых нет', 'nothing', $res['status']);
eq('встреч по-прежнему 9', 9, count(meetingDates()));

echo "\nУже существующая встреча в этот день\n";
clearMeetings();
Db::insert('meetings', ['date' => '2026-12-10T17:00']);
$res = auto_meetings_run(false, $now, $cfg);
eq('создано 8 встреч', 8, count($res['created']));
check('день с ручной встречей не тронут', !in_array('2026-12-10', $res['created'], true));
eq('всего встреч 9', 9, count(meetingDates()));

echo "\nDry-режим\n";
clearMeetings();
$res = auto_meetings_run(true, $now, $cfg);
eq('статус — dry', 'dry', $res['status']);
eq('показано 9 дат', 9, count($res['created']));
eq('в базу ничего не записано', 0, count(meetingDates()));

echo "\nПрошедшее время и граница месяца\n";
clearMeetings();
$res = auto_meetings_run(false, strtotime('2026-12-31 19:00:00'), $cfg);
eq('вечер 31-го уже прошёл — новых нет', 'nothing', $res['status']);
$res = auto_meetings_run(false, strtotime('2026-12-30 12:00:00'), $cfg);
eq('30-го создаётся только 31-е', ['2026-12-31'], $res['created']);
clearMeetings();
$res = auto_meetings_run(false, strtotime('2026-12-02 12:00:00'), ['enabled' => true, 'days' => [1], 'time' => '09:00']);
eq('утренние встречи — литургия', 'liturgy', (string)Db::value('SELECT service_type FROM meetings ORDER BY date LIMIT 1'));
eq('понедельники декабря', ['2026-12-07', '2026-12-14', '2026-12-21', '2026-12-28'], $res['created']);

echo "\nНеверные настройки\n";
Setting::set('meetings_auto_enabled', '1');
Setting::set('meetings_auto_days', json_encode([0, 3, 9, 3, 'x']));
Setting::set('meetings_auto_time', '25:99');
$s = auto_meetings_settings();
eq('дни отфильтрованы', [3], $s['days']);
eq('время заменено на значение по умолчанию', '18:00', $s['time']);

Db::q('DELETE FROM meetings');
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
