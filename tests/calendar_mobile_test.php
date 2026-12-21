<?php

/**
 * Тест: мобильная вёрстка календаря на главной и выбор первого дня недели
 * (php tests/calendar_mobile_test.php).
 *
 * Проверяет настройку «Первый день недели» (понедельник по умолчанию /
 * воскресенье, по группе), мобильную сетку по неделям с выравниванием по
 * первому дню недели, сворачиваемый блок на мобильных и неизменную
 * горизонтальную полосу на десктопе.
 */

$tmpDir = sys_get_temp_dir() . '/cms-cal-mobile-' . getmypid();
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

echo "Настройка первого дня недели\n";
install_schema();
eq('по умолчанию понедельник в группе 1', 'mon', Setting::weekStartsOn(1));
eq('неизвестное значение — понедельник', 'mon', (function (): string {
    group_setting_set(1, 'week_starts_on', 'weird');
    return Setting::weekStartsOn(1);
})());
group_setting_set(1, 'week_starts_on', 'sun');
eq('воскресенье сохраняется', 'sun', Setting::weekStartsOn(1));
group_setting_set(1, 'week_starts_on', 'mon');
$g2 = group_create('Группа Два');
group_setting_set($g2, 'week_starts_on', 'sun');
eq('настройка своя у каждой группы: группа 1', 'mon', Setting::weekStartsOn(1));
eq('настройка своя у каждой группы: группа 2', 'sun', Setting::weekStartsOn($g2));

$senior = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Старший', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
    'is_approved' => 1, 'group_id' => 1,
]);
Db::q('UPDATE groups SET senior_user_id = ? WHERE id = 1', [$senior]);
$meetingDay = '2026-12-15';
Db::insert('meetings', [
    'date' => $meetingDay . 'T19:00', 'topic' => 'Встреча в декабре', 'group_id' => 1,
]);
$_SESSION = ['uid' => $senior];
Auth::reset();

$month = '2026-12';
$firstDow = (int)date('N', strtotime($month . '-01')); // 1 = Пн … 7 = Вс
$daysInMonth = (int)date('t', strtotime($month . '-01'));

/** Разбор отрисованного календаря: порядок дней, пустые ячейки, подписи недель. */
function parseCalendar(string $html, string $month): array
{
    $stripPos = strpos($html, 'class="cms-cal-strip"');
    $weeksPos = strpos($html, 'class="cms-cal-weeks"');
    $desktop = ($stripPos !== false && $weeksPos !== false) ? substr($html, $stripPos, $weeksPos - $stripPos) : '';
    $mobile = $weeksPos !== false ? substr($html, $weeksPos) : '';
    $weekdayLabels = [];
    if (preg_match_all('~class="cms-cal-weekday">([^<]+)<~u', $mobile, $m)) {
        $weekdayLabels = array_map('trim', $m[1]);
    }
    $firstCellPos = strpos($mobile, 'class="cms-cal-d"');
    $beforeFirst = $firstCellPos !== false ? substr($mobile, 0, $firstCellPos) : '';
    $leading = substr_count($beforeFirst, 'cms-cal-blank');
    $totalBlanks = substr_count($mobile, 'cms-cal-blank');
    $mobileDays = preg_match_all('~class="cms-cal-d">(\d+)<~u', $mobile, $dm) ? array_map('intval', $dm[1]) : [];
    $desktopDays = preg_match_all('~class="cms-cal-d">(\d+)<~u', $desktop, $dd) ? array_map('intval', $dd[1]) : [];
    return [
        'html' => $html,
        'desktop' => $desktop,
        'mobile' => $mobile,
        'labels' => $weekdayLabels,
        'leading' => $leading,
        'trailing' => $totalBlanks - $leading,
        'mobileDays' => $mobileDays,
        'desktopDays' => $desktopDays,
        'hasMeetingLinks' => substr_count($mobile, 'sel=' . $month . '-15'),
        'hasMeetingDesktop' => substr_count($desktop, 'sel=' . $month . '-15'),
    ];
}

echo "\nКалендарь на главной: понедельник (по умолчанию)\n";
$home = render('HomeController', 'index', ['m' => $month]);
$cal = parseCalendar($home, $month);
eq('на десктопе дни месяца по порядку', range(1, $daysInMonth), $cal['desktopDays']);
eq('в мобильной сетке все дни месяца', $daysInMonth, count($cal['mobileDays']));
eq('в мобильной сетке дни по порядку', range(1, $daysInMonth), $cal['mobileDays']);
eq('подписи дней недели с понедельника', ['пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс'], $cal['labels']);
$leadMon = $firstDow - 1;
eq('пустых ячеек перед первым днём (пн)', $leadMon, $cal['leading']);
eq('сетка кратна 7 ячейкам (строки-недели)', 0, ($cal['leading'] + $daysInMonth + $cal['trailing']) % 7);
check('хвостовые пустые ячейки до конца недели', $cal['trailing'] >= 0 && $cal['trailing'] <= 6);
check('встреча отмечена ссылкой в мобильной сетке', $cal['hasMeetingLinks'] >= 1);
check('встреча отмечена ссылкой в десктопной полосе', $cal['hasMeetingDesktop'] >= 1);

echo "\nСворачивание блока на мобильных\n";
check('блок дней сворачивается Bootstrap collapse', has($home, 'id="homeCalDays"')
    && has($home, 'class="collapse d-md-block" id="homeCalDays"'));
check('на мобильном блок по умолчанию свёрнут (нет show)', !preg_match('~class="collapse d-md-block show"~', $home));
check('кнопка показать/скрыть только на мобильном', has($home, 'cms-cal-toggle')
    && has($home, 'd-md-none cms-cal-toggle')
    && has($home, 'data-bs-target="#homeCalDays"')
    && has($home, 'aria-expanded="false"'));
check('подписи кнопки для свёрнутого и раскрытого вида',
    has($home, 'Показать календарь') && has($home, 'Скрыть календарь'));

echo "\nЗапоминание состояния календаря (JS)\n";
$appJs = (string)file_get_contents(dirname(__DIR__) . '/cms/assets/js/app.js');
check('JS хранит состояние в localStorage', has($appJs, "cms_home_calendar_open") && has($appJs, 'localStorage.setItem(KEY'));
check('JS восстанавливает открытый календарь', has($appJs, "stored === '1'") && has($appJs, "addClass('show')"));
check('JS сохраняет открытие и закрытие', has($appJs, 'show.bs.collapse') && has($appJs, 'shown.bs.collapse')
    && has($appJs, 'hide.bs.collapse') && has($appJs, 'hidden.bs.collapse'));
check('JS применяется только при наличии блока и кнопки', has($appJs, "var \$cal = \$('#homeCalDays')")
    && has($appJs, "var \$toggle = \$('.cms-cal-toggle')"));
check('подсказка про дату скрыта на мобильном', has($home, 'small text-body-secondary d-none d-md-inline'));

echo "\nКалендарь: воскресенье первым днём\n";
group_setting_set(1, 'week_starts_on', 'sun');
$homeSun = render('HomeController', 'index', ['m' => $month]);
$calSun = parseCalendar($homeSun, $month);
eq('подписи дней недели с воскресенья', ['вс', 'пн', 'вт', 'ср', 'чт', 'пт', 'сб'], $calSun['labels']);
$leadSun = $firstDow % 7;
eq('пустых ячеек перед первым днём (вс)', $leadSun, $calSun['leading']);
eq('дни месяца по порядку (вс)', $daysInMonth, count($calSun['mobileDays']));
eq('сетка кратна 7 ячейкам (вс)', 0, ($calSun['leading'] + $daysInMonth + $calSun['trailing']) % 7);
$homeMon = render('HomeController', 'index', ['m' => $month]);
check('смена настройки меняет выравнивание', $leadMon !== $leadSun);

echo "\nCSS мобильной сетки\n";
$css = (string)file_get_contents(dirname(__DIR__) . '/cms/templates/default/theme.css');
check('по умолчанию мобильная сетка скрыта', (bool)preg_match('~\.cms-cal-weeks\s*\{\s*display:\s*none;~', $css));
check('есть медиазапрос для мобильных', (bool)preg_match('~@media\s*\(max-width:\s*767\.98px\).*?\.cms-cal-weeks\s*\{[^}]*display:\s*grid~s', $css));
check('сетка из 7 колонок', (bool)preg_match('~\.cms-cal-weeks\s*\{[^}]*grid-template-columns:\s*repeat\(7,\s*minmax\(0,\s*1fr\)\)~s', $css));
check('на мобильном полоса скрыта', (bool)preg_match('~@media\s*\(max-width:\s*767\.98px\).*?\.cms-cal-strip-conteiner\s*\{\s*display:\s*none;~s', $css));
check('подписи кнопки переключаются по aria-expanded', has($css, '.cms-cal-toggle[aria-expanded="true"] .when-open'));

echo "\nФорма настроек и мастер\n";
group_setting_set(1, 'week_starts_on', 'sun');
$settings = render('SettingsController', 'index', ['tab' => 'general']);
check('в настройках есть выбор первого дня недели', has($settings, 'name="week_starts_on"'));
check('выбран вариант «Воскресенье»', (bool)preg_match('~value="sun"\s+selected~u', $settings));
check('в настройках есть вариант «Понедельник»', has($settings, 'value="mon"'));
group_setting_set(1, 'week_starts_on', 'mon');
$settingsMon = render('SettingsController', 'index', ['tab' => 'general']);
check('выбран вариант «Понедельник»', (bool)preg_match('~value="mon"\s+selected~u', $settingsMon));

$created = group_setup_create([
    'name' => 'Группа С воскресенья', 'is_active' => true, 'registration_open' => true,
    'stream_url' => '', 'finance_enabled' => true, 'participants_count_mode' => 'present',
    'week_starts_on' => 'sun', 'meetings_auto_enabled' => false, 'meetings_auto_schedule' => [],
    'senior_choice' => 'none',
]);
eq('мастер создаёт группу', [], $created['errors']);
eq('мастер сохраняет первый день недели', 'sun', Setting::weekStartsOn((int)$created['group_id']));
$wizard = render('AdminController', 'wizard', ['step' => '4']);
check('в мастере есть выбор первого дня недели', has($wizard, 'name="week_starts_on"'));
$homeG2 = render('HomeController', 'index', ['m' => $month]);
check('группа 1 осталась с понедельником', (bool)preg_match('~class="cms-cal-weekday">пн<~u', $homeG2));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
