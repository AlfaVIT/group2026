<?php

/**
 * Тест главной страницы: все встречи дня в хронологическом порядке
 * (php tests/home_multi_meetings_test.php).
 *
 * В один день может быть несколько встреч — на главной должны выводиться все,
 * от ранней к поздней, независимо от порядка добавления в базу.
 */

$tmpDir = sys_get_temp_dir() . '/cms-home-multi-' . getmypid();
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

echo "Подготовка\n";
install_schema();
$uid = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $uid;

$placeId = Db::insert('places', ['title' => 'Дом', 'street' => 'ул. Ленина', 'house' => '5']);

// 27 декабря: вечерняя встреча добавлена раньше утренней — порядок должен
// восстановиться по времени, а не по id.
$evening = Db::insert('meetings', ['date' => '2026-12-27T18:00', 'place_id' => $placeId, 'topic' => 'Вечерняя']);
$morning = Db::insert('meetings', ['date' => '2026-12-27T09:00', 'place_id' => $placeId, 'topic' => 'Утренняя']);
$nextDay = Db::insert('meetings', ['date' => '2026-12-28T19:00', 'place_id' => $placeId, 'topic' => 'Следующий день']);

// Завтрашний день — для проверки выбора по умолчанию (без параметров).
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$tEvening = Db::insert('meetings', ['date' => $tomorrow . 'T20:00', 'place_id' => $placeId, 'topic' => 'Завтра вечером']);
$tMorning = Db::insert('meetings', ['date' => $tomorrow . 'T08:00', 'place_id' => $placeId, 'topic' => 'Завтра утром']);

echo "\nВыбранный день с двумя встречами (27.12.2026)\n";
$html = renderHome(['sel' => '2026-12-27']);
eq('карточек две', 2, substr_count($html, 'meeting-card'));
check('утренняя встреча есть', strpos($html, 'id="meeting-' . $morning . '"') !== false);
check('вечерняя встреча есть', strpos($html, 'id="meeting-' . $evening . '"') !== false);
check('встреча другого дня не попала', strpos($html, 'id="meeting-' . $nextDay . '"') === false);
$morningPos = strpos($html, 'id="meeting-' . $morning . '"');
$eveningPos = strpos($html, 'id="meeting-' . $evening . '"');
check('утренняя выше вечерней', $morningPos !== false && $eveningPos !== false && $morningPos < $eveningPos);
check('заголовок про встречи дня', strpos($html, 'Встречи этого дня') !== false);

echo "\nДень с одной встречей (28.12.2026)\n";
$html = renderHome(['sel' => '2026-12-28']);
eq('карточка одна', 1, substr_count($html, 'meeting-card'));
check('выбрана нужная встреча', strpos($html, 'id="meeting-' . $nextDay . '"') !== false);
check('заголовок про выбранную встречу', strpos($html, 'Выбранная встреча') !== false);

echo "\nВыбор по умолчанию (ближайший день)\n";
$html = renderHome([]);
eq('обе встречи завтрашнего дня', 2,
    (strpos($html, 'id="meeting-' . $tMorning . '"') !== false ? 1 : 0)
    + (strpos($html, 'id="meeting-' . $tEvening . '"') !== false ? 1 : 0));
check('утренняя завтра выше вечерней',
    strpos($html, 'id="meeting-' . $tMorning . '"') < strpos($html, 'id="meeting-' . $tEvening . '"'));

echo "\nДень без встреч\n";
$html = renderHome(['sel' => '2026-12-25']);
eq('карточек нет', 0, substr_count($html, 'meeting-card'));
check('показано сообщение', strpos($html, 'встреч нет') !== false || strpos($html, 'Встреч пока нет') !== false);

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
