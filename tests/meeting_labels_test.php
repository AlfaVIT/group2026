<?php

/**
 * Тест названия события и метки (php tests/meeting_labels_test.php).
 *
 * Поля не объединены: название — заголовок, метка — бейдж-отбор. Проверяем
 * чистку типовых расхождений (регистр, опечатки, старый «Выезд»), уникальные
 * подсказки без учёта регистра и обновлённые подписи в форме.
 */

$tmpDir = sys_get_temp_dir() . '/cms-meeting-labels-' . getmypid();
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

echo "Установка\n";
install_schema();
eq('версия схемы', '39', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));

echo "\nПодсказки без дублей\n";
$labels = unique_labels(['Агапа', 'агапа', ' Встреча группы ', '', 'Встреча Группы']);
eq('дубли по регистру убраны', 2, count($labels));
check('пробелы обрезаны и написания сохранены',
    in_array('Агапа', $labels, true) && in_array('Встреча группы', $labels, true), implode(',', $labels));
eq('пустые значения не попадают', [], unique_labels(['', '  ']));

echo "\nЧистка старых значений\n";
$badType = Db::insert('meetings', ['date' => '2026-12-01T19:00', 'meeting_type' => 'Встреча Группы']);
$typoTag = Db::insert('meetings', ['date' => '2026-12-02T19:00', 'tag' => 'Веченря']);
$typoTag2 = Db::insert('meetings', ['date' => '2026-12-03T19:00', 'tag' => 'Утрення + ИЗО']);
$tripType = Db::insert('meetings', ['date' => '2026-12-04T09:00', 'meeting_type' => 'Выезд']);
$spaces = Db::insert('meetings', ['date' => '2026-12-05T19:00', 'meeting_type' => '  Служба  ', 'tag' => '  регулярная  ']);

Db::q("UPDATE settings SET value = '38' WHERE key = 'schema_version'");
run_migrations();
eq('версия схемы после миграции', '39', (string)Db::value("SELECT value FROM settings WHERE key = 'schema_version'"));

eq('регистр названия приведён', 'Встреча группы', (string)Db::value('SELECT meeting_type FROM meetings WHERE id = ?', [$badType]));
eq('опечатка метки «Веченря»', 'Вечерня', (string)Db::value('SELECT tag FROM meetings WHERE id = ?', [$typoTag]));
eq('опечатка метки «Утрення»', 'Утреня + ИЗО', (string)Db::value('SELECT tag FROM meetings WHERE id = ?', [$typoTag2]));
eq('старый «Выезд» стал видом trip', 'trip', (string)Db::value('SELECT kind FROM meetings WHERE id = ?', [$tripType]));
eq('пробелы в названии убраны', 'Служба', (string)Db::value('SELECT meeting_type FROM meetings WHERE id = ?', [$spaces]));
eq('пробелы в метке убраны', 'регулярная', (string)Db::value('SELECT tag FROM meetings WHERE id = ?', [$spaces]));

echo "\nФорма события\n";
$uid = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $uid;
$_GET = ['id' => (string)$badType];
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
(new MeetingController())->edit();
$form = (string)ob_get_clean();

check('подпись «Название события»', strpos($form, 'Название события') !== false);
check('подпись «Метка (для отбора)»', strpos($form, 'Метка (для отбора)') !== false);
check('ограничение длины названия', strpos($form, 'id="meeting_type"') !== false
    && strpos($form, 'maxlength="60"') !== false);
check('подсказка про заголовок', strpos($form, 'Заголовок карточки') !== false);
check('подсказка про отбор по метке', strpos($form, 'по ней работает отбор') !== false);
check('старые подписи убраны',
    strpos($form, 'Тип встречи') === false && strpos($form, 'Метка встречи') === false);

echo "\nСоседние поля события\n";
$kindPos = strpos($form, 'id="kind"');
$typePos = strpos($form, 'id="meeting_type"');
$tagPos = strpos($form, 'id="tag"');
$seniorPos = strpos($form, 'id="senior_user_id"');
check('вид, название и метка идут подряд',
    $kindPos !== false && $typePos !== false && $tagPos !== false
    && $kindPos < $typePos && $typePos < $tagPos
    && $tagPos - $kindPos < 2500);
check('метка не отделена от названия', $seniorPos === false || $tagPos < $seniorPos);
check('вокруг полей нет плашки',
    strpos($form, 'rounded-3 p-3 bg-body-tertiary') === false
    && strpos($form, 'text-uppercase mb-3">Событие') === false);

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
