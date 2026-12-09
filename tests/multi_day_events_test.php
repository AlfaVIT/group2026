<?php

/**
 * Тест многодневных событий (php tests/multi_day_events_test.php).
 *
 * Проверяет период события: сохранение даты окончания, попадание события в
 * каждый день диапазона (главная и календарная полоса), запрет окончания
 * раньше начала, автосоздание встреч не срабатывает в день выезда (выезд =
 * «день занят»), ICS получает DTEND.
 */

$tmpDir = sys_get_temp_dir() . '/cms-multiday-' . getmypid();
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

function renderHome(array $get): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new HomeController())->index();
    return (string)ob_get_clean();
}

function stripDays(string $month): array
{
    $method = new ReflectionMethod(HomeController::class, 'stripData');
    $method->setAccessible(true);
    $data = $method->invoke(new HomeController(), $month, null);
    return $data['meetingDays'];
}

echo "Установка\n";
install_schema();
eq('версия схемы', '39', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
$cols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
check('колонка date_end есть', in_array('date_end', $cols, true), implode(',', $cols));

$uid = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $uid;

echo "\nПериод\n";
$trip = [
    'id' => 1, 'date' => '2026-12-27T09:00', 'date_end' => '2026-12-29T18:00',
    'kind' => 'trip', 'topic' => 'Коломна',
];
check('событие многодневное', meeting_is_multi_day($trip));
eq('дней в периоде', 3, meeting_days_count($trip));
check('идёт 28-го', meeting_occurs_on($trip, '2026-12-28'));
check('не идёт 30-го', !meeting_occurs_on($trip, '2026-12-30'));
check('пересекается с декабрём', meeting_occurs_in_month($trip, '2026-12'));
check('не пересекается с ноябрём', !meeting_occurs_in_month($trip, '2026-11'));
eq('окончание по умолчанию — начало', '2026-12-27T09:00',
    meeting_end_date(['date' => '2026-12-27T09:00', 'date_end' => '']));
eq('однодневное — не многодневное', false,
    meeting_is_multi_day(['date' => '2026-12-27T09:00', 'date_end' => '']));
check('окончание раньше начала — ошибка', meeting_dates_error('2026-12-27T09:00', '2026-12-26T09:00') !== null);
check('окончание позже начала — норма', meeting_dates_error('2026-12-27T09:00', '2026-12-29T18:00') === null);

echo "\nГлавная: событие видно в каждом дне периода\n";
$tripId = Db::insert('meetings', [
    'date' => '2026-12-27T09:00', 'date_end' => '2026-12-29T18:00',
    'kind' => 'trip', 'topic' => 'Коломна',
]);
foreach (['2026-12-27', '2026-12-28', '2026-12-29'] as $day) {
    $html = renderHome(['sel' => $day]);
    check('27–29: карточка в ' . $day, strpos($html, 'id="meeting-' . $tripId . '"') !== false);
}
$html = renderHome(['sel' => '2026-12-30']);
check('30-го карточки нет', strpos($html, 'id="meeting-' . $tripId . '"') === false);

echo "\nВыбор родителя по дате\n";
$janTripId = Db::insert('meetings', [
    'date' => '2027-01-10T09:00', 'kind' => 'trip', 'topic' => 'ЯнварьПоездка',
]);
$options = meeting_container_options(null, ['date' => '2026-12-28T19:00']);
check('покрывающий родитель предлагается', isset($options[$tripId]));
check('непокрывающий родитель скрыт', !isset($options[$janTripId]));

$options = meeting_container_options(null, ['date' => '2026-12-30T19:00']);
check('дата вне периода — родитель не предлагается', !isset($options[$tripId]));

$options = meeting_container_options(null, ['date' => '2026-12-30T19:00'], $tripId);
check('выбранный родитель остаётся с пометкой',
    isset($options[$tripId]) && strpos((string)$options[$tripId], 'вне периода') !== false);

$options = meeting_container_options(null, [
    'date' => '2026-12-28T19:00', 'date_end' => '2026-12-30T18:00',
]);
check('многодневный ребёнок не влезает в короткий период', !isset($options[$tripId]));

$child = Db::insert('meetings', ['date' => '2026-12-28T19:00', 'kind' => 'meeting', 'topic' => 'Дочерняя']);
$_GET = ['id' => (string)$child];
ob_start();
(new MeetingController())->edit();
$form = (string)ob_get_clean();
check('в форме только покрывающий родитель',
    strpos($form, 'Коломна') !== false && strpos($form, 'ЯнварьПоездка') === false);
Db::q('DELETE FROM meetings WHERE id = ?', [$child]);
Db::q('DELETE FROM meetings WHERE id = ?', [$janTripId]);

echo "\nКалендарная полоса\n";
Db::q('DELETE FROM meetings');
Db::insert('meetings', [
    'date' => '2026-12-27T09:00', 'date_end' => '2026-12-29T18:00', 'kind' => 'trip',
]);
$days = stripDays('2026-12');
check('27 отмечен', !empty($days['2026-12-27']));
check('28 отмечен', !empty($days['2026-12-28']));
check('29 отмечен', !empty($days['2026-12-29']));
check('30 не отмечен', empty($days['2026-12-30']));

echo "\nАвтосоздание встреч не дублирует день выезда\n";
Db::q('DELETE FROM meetings');
Db::insert('meetings', [
    'date' => '2026-12-27T00:00', 'date_end' => '2026-12-29T23:59', 'kind' => 'trip',
]);
$now = strtotime('2026-12-01 10:00:00');
$cfg = ['enabled' => true, 'schedule' => [7 => '19:00']]; // воскресенья
$res = auto_meetings_run(false, $now, $cfg);
// воскресенья декабря 2026: 6, 13, 20, 27 — 27-е попадает в выезд и пропускается
eq('создано 3 встречи (27-е занято выездом)', 3, count($res['created']));
check('27-е не создано', !in_array('2026-12-27', $res['created'], true));
eq('всего событий', 4, (int)Db::value('SELECT COUNT(*) FROM meetings'));

echo "\nICS и Google Календарь\n";
$full = [
    'id' => 5, 'date' => '2026-12-27T09:00', 'date_end' => '2026-12-29T18:00',
    'kind' => 'trip', 'topic' => 'Коломна',
    'street' => '', 'house' => '', 'house_letter' => '', 'locality' => '',
];
$ics = build_meeting_ics($full);
check('DTSTART начала', strpos($ics, 'DTSTART;TZID=Europe/Moscow:20261227T090000') !== false);
check('DTEND окончания', strpos($ics, 'DTEND;TZID=Europe/Moscow:20261229T180000') !== false);
check('в описании вид события', strpos($ics, 'Выезд') !== false);

parse_str((string)parse_url(google_calendar_link($full), PHP_URL_QUERY), $gq);
eq('Google: начало и окончание как на сайте', '20261227T090000/20261229T180000', $gq['dates'] ?? '');

$single = ['id' => 6, 'date' => '2026-12-27T09:00', 'date_end' => '', 'topic' => 'Встреча',
    'street' => '', 'house' => '', 'house_letter' => '', 'locality' => ''];
$ics = build_meeting_ics($single);
check('однодневное: прежние 2 часа', strpos($ics, 'DTEND;TZID=Europe/Moscow:20261227T110000') !== false);
parse_str((string)parse_url(google_calendar_link($single), PHP_URL_QUERY), $gq);
eq('Google: однодневное 2 часа', '20261227T090000/20261227T110000', $gq['dates'] ?? '');

$zero = ['id' => 7, 'date' => '2026-12-27T09:00', 'date_end' => '2026-12-29T00:00', 'topic' => 'Коломна',
    'street' => '', 'house' => '', 'house_letter' => '', 'locality' => ''];
eq('окончание в 00:00 трактуется как конец дня',
    '20261229T235900', date('Ymd\THis', meeting_calendar_end_ts($zero)));
$ics = build_meeting_ics($zero);
check('ICS: окончание 23:59', strpos($ics, 'DTEND;TZID=Europe/Moscow:20261229T235900') !== false);
eq('в карточке время до 23:59', '09:00 — 23:59', meeting_time_label($zero));

echo "\nНормализация даты окончания\n";
eq('00:00 → 23:59', '2026-12-29T23:59',
    meeting_normalize_date_end('2026-12-27T09:00', '2026-12-29T00:00'));
eq('тот же момент → без периода', '',
    meeting_normalize_date_end('2026-12-27T09:00', '2026-12-27T09:00'));
eq('обычное окончание не меняется', '2026-12-29T18:00',
    meeting_normalize_date_end('2026-12-27T09:00', '2026-12-29T18:00'));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
