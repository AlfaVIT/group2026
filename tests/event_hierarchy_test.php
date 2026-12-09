<?php

/**
 * Тест иерархии событий (php tests/event_hierarchy_test.php).
 *
 * Проверяет: виды событий (встреча/выезд/событие), вложенность любой глубины,
 * запрет циклов и встречи-родителя, удаление родителя с сохранением детей как
 * самостоятельных событий, отображение крошек и вложенных на странице события.
 */

$tmpDir = sys_get_temp_dir() . '/cms-events-' . getmypid();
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

function renderEvent(int $id): string
{
    $_GET = ['id' => $id];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new MeetingController())->view();
    return (string)ob_get_clean();
}

echo "Установка\n";
install_schema();
eq('версия схемы', '39', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));
$cols = array_column(Db::fetchAll('PRAGMA table_info(meetings)'), 'name');
check('колонки иерархии есть', in_array('parent_id', $cols, true) && in_array('kind', $cols, true), implode(',', $cols));

$uid = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $uid;

$trip = Db::insert('meetings', [
    'date' => '2026-12-27T09:00', 'kind' => 'trip', 'topic' => 'Выезд в Коломну',
]);
$event = Db::insert('meetings', [
    'date' => '2026-12-27T12:00', 'kind' => 'event', 'parent_id' => $trip, 'topic' => 'День первый',
]);
$meeting = Db::insert('meetings', [
    'date' => '2026-12-27T19:00', 'kind' => 'meeting', 'parent_id' => $event, 'topic' => 'Вечерня',
]);
$deep = Db::insert('meetings', [
    'date' => '2026-12-28T09:00', 'kind' => 'event', 'parent_id' => $event, 'topic' => 'Утро',
]);
$defaultKind = Db::insert('meetings', ['date' => '2026-12-29T09:00']);
eq('вид по умолчанию', 'meeting', (string)Db::value('SELECT kind FROM meetings WHERE id = ?', [$defaultKind]));

echo "\nСвязи\n";
eq('предки от корня к родителю', [$trip, $event],
    array_map('intval', array_column(meeting_ancestors($meeting), 'id')));
eq('у корня предков нет', [], meeting_ancestors($trip));
$desc = meeting_descendant_ids($trip);
sort($desc);
$expected = [$event, $meeting, $deep];
sort($expected);
eq('все потомки', $expected, $desc);
eq('прямые дети', [$event], array_map('intval', array_column(meeting_children($trip), 'id')));
check('у встречи детей нет', !meeting_has_children($meeting));

echo "\nВыбор родителя\n";
$options = meeting_container_options();
check('в списке только выезды и события', isset($options[$trip]) && isset($options[$event]) && !isset($options[$meeting]));
check('подпись содержит путь', strpos((string)($options[$event] ?? ''), 'Выезд') !== false);
$excluded = meeting_container_options($trip);
check('себя и потомков в списке нет',
    !isset($excluded[$trip]) && !isset($excluded[$event]) && !isset($excluded[$deep]));

echo "\nПроверки\n";
check('встреча не может быть родителем', meeting_parent_error($deep, $meeting) !== null);
check('сам себе родителем быть не может', meeting_parent_error($trip, $trip) !== null);
check('потомок не может быть родителем', meeting_parent_error($trip, $deep) !== null);
check('выезд — корректный родитель', meeting_parent_error($meeting, $trip) === null);
check('без родителя — корректно', meeting_parent_error($meeting, 0) === null);
check('у события с детьми нельзя сменить вид на встречу', meeting_kind_error($trip, 'meeting') !== null);
check('выезд можно превратить в событие', meeting_kind_error($trip, 'event') === null);
check('неизвестный вид отклоняется', meeting_kind_error($meeting, 'unknown') !== null);

echo "\nСтраница события\n";
$html = renderEvent($trip);
check('заголовок с видом', strpos($html, 'Выезд') !== false);
check('блок вложенных событий', strpos($html, 'Вложенные события') !== false);
check('вложенное событие в списке', strpos($html, 'День первый') !== false);
check('кнопка добавления вложенного', strpos($html, 'Добавить вложенное') !== false);
$html = renderEvent($meeting);
check('крошки ведут к родителю', strpos($html, 'Выезд:') !== false && strpos($html, 'День первый') !== false);
check('у встречи нет блока вложенных', strpos($html, 'Вложенные события') === false);

echo "\nФорма события\n";
$_GET = ['parent_id' => (string)$trip];
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
(new MeetingController())->edit();
$form = (string)ob_get_clean();
check('поле вида есть', strpos($form, 'name="kind"') !== false);
check('поле родителя есть', strpos($form, 'name="parent_id"') !== false);
check('родитель предвыбран', preg_match('~value="' . $trip . '"\s+selected~', $form) === 1, 'option не выбран');
check('в списке есть подпись выезда', strpos($form, 'Выезд') !== false);

echo "\nУдаление родителя\n";
Db::delete('meetings', ['id' => $trip]);
eq('ребёнок остался', 1, (int)(Db::value('SELECT COUNT(*) FROM meetings WHERE id = ?', [$event]) ?? 0));
eq('у ребёнка parent_id пуст', null, Db::value('SELECT parent_id FROM meetings WHERE id = ?', [$event]));
eq('внук остался в своей ветке', $event, (int)(Db::value('SELECT parent_id FROM meetings WHERE id = ?', [$meeting]) ?? 0));
eq('внук второго уровня не тронут', $event, (int)(Db::value('SELECT parent_id FROM meetings WHERE id = ?', [$deep]) ?? 0));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
