<?php

/**
 * Тест автосоздания встреч (php tests/auto_meetings_test.php).
 *
 * Проверяет таблицу «день недели → время»: создание недостающих встреч до
 * конца месяца, своё время у каждого дня, отсутствие дублей, пропуск
 * прошедшего времени и dry-режим.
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
eq('версия схемы', '37', settingsValue('schema_version'));
eq('автосоздание выключено по умолчанию', '0', settingsValue('meetings_auto_enabled'));
eq('расписание пустое', '{}', settingsValue('meetings_auto_schedule'));
eq('настройки читаются', ['enabled' => false, 'schedule' => []], auto_meetings_settings());

echo "\nМиграция со старой схемы (дни + одно время)\n";
Db::q("DELETE FROM settings WHERE key = 'meetings_auto_schedule'");
Db::q("INSERT OR REPLACE INTO settings (key, value) VALUES ('meetings_auto_days', '[1,4]'), ('meetings_auto_time', '18:00')");
Db::q("UPDATE settings SET value = '35' WHERE key = 'schema_version'");
run_migrations();
eq('версия схемы после миграции', '37', settingsValue('schema_version'));
eq('расписание перенесено', '{"1":"18:00","4":"18:00"}', settingsValue('meetings_auto_schedule'));
check('старые ключи удалены', settingsValue('meetings_auto_days') === null && settingsValue('meetings_auto_time') === null);

echo "\nВыключенный механизм\n";
clearMeetings();
$res = auto_meetings_run(false, strtotime('2026-12-02 12:00:00'));
eq('статус — выключено', 'disabled', $res['status']);
eq('встреч не создано', 0, count(meetingDates()));

echo "\nСоздание до конца месяца (Пн 19:00, Чт 18:30)\n";
$cfg = ['enabled' => true, 'schedule' => [1 => '19:00', 4 => '18:30']];
$now = strtotime('2026-12-02 12:00:00'); // среда
$res = auto_meetings_run(false, $now, $cfg);
eq('статус — создано', 'created', $res['status']);
eq('создано 9 встреч', 9, count($res['created']));
eq('даты созданы', [
    '2026-12-03T18:30', '2026-12-07T19:00', '2026-12-10T18:30',
    '2026-12-14T19:00', '2026-12-17T18:30', '2026-12-21T19:00',
    '2026-12-24T18:30', '2026-12-28T19:00', '2026-12-31T18:30',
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
$res = auto_meetings_run(false, strtotime('2026-12-02 12:00:00'), ['enabled' => true, 'schedule' => [1 => '09:00']]);
eq('утренние встречи — литургия', 'liturgy', (string)Db::value('SELECT service_type FROM meetings ORDER BY date LIMIT 1'));
eq('понедельники декабря', ['2026-12-07', '2026-12-14', '2026-12-21', '2026-12-28'], $res['created']);

echo "\nНеверные настройки\n";
Setting::set('meetings_auto_enabled', '1');
Setting::set('meetings_auto_schedule', '{"0":"10:00","3":"25:99","9":"19:00"}');
$s = auto_meetings_settings();
eq('расписание отфильтровано', [3 => '19:00'], $s['schedule']);
Setting::set('meetings_auto_schedule', '[]');
eq('пустой список дней', [], auto_meetings_settings()['schedule']);

Db::q('DELETE FROM meetings');
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
