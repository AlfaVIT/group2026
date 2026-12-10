<?php

/**
 * Тест: хозяином места встречи может быть гость (php tests/place_owner_test.php).
 *
 * В списке хозяев — все активные учётные записи, включая роль «Гость»
 * (с пометкой «(гость)»), неактивные не показываются. Сохранение принимает
 * гостя как хозяина. Работает на временной базе, прод не трогает.
 */

$tmpDir = sys_get_temp_dir() . '/cms-place-owner-' . getmypid();
@mkdir($tmpDir, 0777, true);
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}

putenv('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite');
putenv('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key');
putenv('CMS_CRYPTO=0');

require dirname(__DIR__) . '/cms/app/init.php';

// форма вызывает header(); в CLI это предупреждение, если уже что-то выведено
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

function renderPlaceForm(array $get): string
{
    $_GET = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new PlaceController())->edit();
    return (string)ob_get_clean();
}

echo "Подготовка\n";
install_schema();
$adminId = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$guestId = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Пётр', 'role' => 'Гость',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$inactiveGuestId = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'Ольга', 'role' => 'Гость',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 0,
]);
$_SESSION['uid'] = $adminId;

echo "\nСписок хозяев\n";
$ownerIds = array_map('intval', array_column(place_owner_options(), 'id'));
check('активный участник в списке', in_array($adminId, $ownerIds, true));
check('гость в списке', in_array($guestId, $ownerIds, true));
check('неактивный гость скрыт', !in_array($inactiveGuestId, $ownerIds, true));

echo "\nФорма места\n";
$form = renderPlaceForm([]);
check('гость есть в выборе хозяина', strpos($form, 'Пётр') !== false);
check('гость помечен', strpos($form, 'Пётр (гость)') !== false || strpos($form, '(гость)') !== false);
check('неактивный гость не предлагается', strpos($form, 'Ольга') === false);

$placeId = Db::insert('places', ['title' => 'Дом Петра', 'owner_id' => $guestId]);
$form = renderPlaceForm(['id' => (string)$placeId]);
check('сохранённый хозяин-гость выбран',
    (bool)preg_match('~value="' . $guestId . '"\s+selected~', $form));

echo "\nСохранение хозяина\n";
eq('гость принимается как хозяин', $guestId, place_owner_id((string)$guestId));
eq('несуществующий участник отбрасывается', null, place_owner_id('999999'));
eq('пустое значение — без хозяина', null, place_owner_id(''));

// то, что делает PlaceController::save(): значение формы пишется в places.owner_id
Db::update('places', ['owner_id' => place_owner_id((string)$guestId)], ['id' => $placeId]);
eq('хозяин-гость сохранён в месте',
    $guestId, (int)Db::value('SELECT owner_id FROM places WHERE id = ?', [$placeId]));

Db::update('places', ['owner_id' => place_owner_id('999999')], ['id' => $placeId]);
eq('несуществующий хозяин не сохраняется',
    null, Db::value('SELECT owner_id FROM places WHERE id = ?', [$placeId]));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
