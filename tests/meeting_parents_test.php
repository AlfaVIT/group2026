<?php

/**
 * Тест выбора родителя по дате (php tests/meeting_parents_test.php).
 *
 * При отрисовке формы список родителей ограничен датой события; при смене
 * даты он пересчитывается AJAX-запросом (?p=meeting_parents). Уже выбранный
 * родитель не исчезает из списка — показывается с пометкой «дата вне периода».
 */

$tmpDir = sys_get_temp_dir() . '/cms-meeting-parents-' . getmypid();
@mkdir($tmpDir, 0777, true);
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}

putenv('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite');
putenv('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key');
putenv('CMS_CRYPTO=0');

require dirname(__DIR__) . '/cms/app/init.php';

// форма и AJAX-метод вызывают header(); в CLI это предупреждение, если уже
// что-то выведено — буферизуем вывод теста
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

function parentsJson(array $get): array
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new MeetingController())->parents();
    $raw = (string)ob_get_clean();
    $brace = strpos($raw, '{');
    if ($brace !== false) {
        $raw = substr($raw, $brace);
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : ['ok' => false, 'raw' => $raw];
}

function renderForm(array $get): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new MeetingController())->edit();
    return (string)ob_get_clean();
}

echo "Подготовка\n";
install_schema();
$uid = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $uid;

$cover = Db::insert('meetings', [
    'date' => '2026-12-27T09:00', 'date_end' => '2026-12-29T18:00',
    'kind' => 'trip', 'topic' => 'Коломна',
]);
$far = Db::insert('meetings', [
    'date' => '2035-01-10T09:00', 'kind' => 'trip', 'topic' => 'Далеко',
]);

echo "\nAJAX: список по дате\n";
$res = parentsJson(['date' => '2026-12-28T19:00']);
$ids = array_column($res['options'] ?? [], 'id');
check('покрывающий родитель есть', in_array($cover, $ids, true));
check('непокрывающий родитель скрыт', !in_array($far, $ids, true));

$res = parentsJson(['date' => '2026-12-30T19:00', 'keep' => (string)$cover]);
$labels = [];
foreach ($res['options'] ?? [] as $option) {
    $labels[(int)$option['id']] = (string)$option['label'];
}
check('выбранный родитель остаётся', isset($labels[$cover]));
check('с пометкой «вне периода»', strpos($labels[$cover] ?? '', 'вне периода') !== false);

$res = parentsJson(['date' => '']);
$ids = array_column($res['options'] ?? [], 'id');
check('без даты — все родители', in_array($cover, $ids, true) && in_array($far, $ids, true));

$res = parentsJson(['date' => '2026-12-28T19:00', 'id' => (string)$cover]);
$ids = array_column($res['options'] ?? [], 'id');
check('событие не предлагается само себе', !in_array($cover, $ids, true));

echo "\nФорма нового события\n";
$defaultDay = date('Y-m-d', strtotime('+1 week'));
$near = Db::insert('meetings', [
    'date' => $defaultDay . 'T00:00', 'date_end' => $defaultDay . 'T23:59',
    'kind' => 'trip', 'topic' => 'БлижнийВыезд',
]);
$form = renderForm([]);
check('поле родителя подключено к AJAX', strpos($form, 'data-parents-url') !== false);
check('покрывающий родитель в списке', strpos($form, 'БлижнийВыезд') !== false);
check('непокрывающий родитель не в списке', strpos($form, 'Далеко') === false);

echo "\nФорма с уже выбранным родителем\n";
$outside = Db::insert('meetings', [
    'date' => '2026-12-30T19:00', 'kind' => 'meeting', 'parent_id' => $cover, 'topic' => 'ВнеПериода',
]);
$form = renderForm(['id' => (string)$outside]);
check('сохранённый родитель остаётся в списке', strpos($form, 'Коломна') !== false);
check('пометка о несоответствии даты', strpos($form, 'вне периода') !== false);
check('родитель выбран', (bool)preg_match('~value="' . $cover . '"\s+selected~', $form));

echo "\nJS\n";
$js = (string)file_get_contents(dirname(__DIR__) . '/cms/assets/js/app.js');
check('скрипт пересчёта есть', strpos($js, "data('parents-url')") !== false);
check('автовыбор единственного родителя', strpos($js, 'options.length === 1') !== false);

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
