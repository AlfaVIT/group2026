<?php

/**
 * Тест вывода примечания места на странице встречи
 * (php tests/meeting_place_note_test.php).
 *
 * Примечание места хранится зашифрованным (places.note), а на страницу должно
 * попадать открытым текстом — ниже строки адреса. Проверяем это на реальном
 * рендере страницы встречи.
 */

$tmpDir = sys_get_temp_dir() . '/cms-place-note-' . getmypid();
@mkdir($tmpDir, 0777, true);
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}

putenv('CMS_DB_PATH=' . $tmpDir . '/cms.sqlite');
putenv('CMS_CRYPTO_KEY_FILE=' . $tmpDir . '/keys/master.key');
putenv('CMS_CRYPTO=1');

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

echo "Подготовка\n";
install_schema();
check('шифрование включено', Crypto::enabled());

$uid = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'СестраБрат',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$placeId = Db::insert('places', [
    'title' => 'Дом Ивана', 'street' => 'ул. Ленина', 'house' => '5',
    'note' => "Домофон 45#\nЗвонить заранее",
]);
$meetingId = Db::insert('meetings', ['date' => '2026-12-20T19:00', 'place_id' => $placeId]);

$raw = Db::fetchAllRaw('SELECT note FROM places WHERE id = ?', [$placeId])[0]['note'] ?? '';
check('примечание в базе зашифровано', Crypto::isEncrypted($raw));

echo "\nСтраница встречи\n";
$_SESSION['uid'] = $uid;
$_GET = ['id' => $meetingId];
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
(new MeetingController())->view();
$html = (string)ob_get_clean();

check('страница отрисована', $html !== '' && strpos($html, 'Место проведения') !== false);
$addrPos = mb_strpos($html, 'ул. Ленина');
$notePos = mb_strpos($html, 'Домофон 45#');
check('адрес выведен', $addrPos !== false);
check('примечание выведено открытым текстом', $notePos !== false);
check('примечание ниже адреса', $addrPos !== false && $notePos !== false && $notePos > $addrPos);
check('перенос строки в примечании сохранён', strpos($html, 'Домофон 45#<br') !== false);
check('шифртекст не попал на страницу', strpos($html, 'e1:') === false);

echo "\nГлавная страница\n";
$_GET = ['sel' => '2026-12-20'];
ob_start();
(new HomeController())->index();
$home = (string)ob_get_clean();
$hAddrPos = mb_strpos($home, 'ул. Ленина');
$hNotePos = mb_strpos($home, 'Домофон 45#');
check('в карточке встречи на главной есть примечание', $hNotePos !== false);
check('в карточке примечание ниже адреса',
    $hAddrPos !== false && $hNotePos !== false && $hNotePos > $hAddrPos);
check('в карточке примечание с классом места', strpos($home, 'cms-place-note') !== false);

echo "\nСтраница без примечания\n";
Db::q("UPDATE places SET note = '' WHERE id = ?", [$placeId]);
$_GET = ['id' => $meetingId];
ob_start();
(new MeetingController())->view();
$html = (string)ob_get_clean();
check('пустое примечание не выводится на встрече', strpos($html, 'cms-place-note') === false);
$_GET = ['sel' => '2026-12-20'];
ob_start();
(new HomeController())->index();
$home = (string)ob_get_clean();
check('пустое примечание не выводится в карточке', strpos($home, 'cms-place-note') === false);

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
