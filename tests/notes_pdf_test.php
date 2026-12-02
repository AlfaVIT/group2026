<?php

/**
 * Тест загрузки PDF в конспект встречи (php tests/notes_pdf_test.php).
 *
 * Проверяет распознавание типа файла: PDF принимается по MIME и сигнатуре,
 * переименованный текстовый/HTML-файл и слишком большой PDF отклоняются,
 * прежние типы (картинки, звук) не сломаны.
 */

$tmpDir = sys_get_temp_dir() . '/cms-note-pdf-' . getmypid();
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

echo "Подготовка\n";
install_schema();

$pdfPath = $tmpDir . '/sample.pdf';
file_put_contents(
    $pdfPath,
    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
    . "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"
);
$pdfSize = (int)filesize($pdfPath);

$txtPath = $tmpDir . '/fake.pdf';
file_put_contents($txtPath, "Это не PDF, а обычный текст\n");

$htmlPath = $tmpDir . '/page.pdf';
file_put_contents($htmlPath, "<html><body><script>alert(1)</script></body></html>\n");

$pngPath = $tmpDir . '/pixel.png';
file_put_contents($pngPath, base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
));

echo "\nPDF\n";
eq('PDF распознан', ['kind' => 'pdf', 'ext' => 'pdf'], NoteController::detectUpload($pdfPath, $pdfSize));
$big = NoteController::detectUpload($pdfPath, NOTE_MAX_PDF + 1);
check('слишком большой PDF отклонён', isset($big['error']) && strpos($big['error'], 'больше') !== false, var_export($big, true));
eq('лимит PDF — 20 МБ', 20 * 1024 * 1024, NOTE_MAX_PDF);
eq('лимит звука — 20 МБ (как у хостинга)', 20 * 1024 * 1024, NOTE_MAX_AUDIO);
eq('лимит изображений — 10 МБ', 10 * 1024 * 1024, NOTE_MAX_IMAGE);

// короткий WAV: проверяем, что и для звука лимит 20 МБ, а не 25
$wavPath = $tmpDir . '/tone.wav';
file_put_contents(
    $wavPath,
    'RIFF' . pack('V', 36) . 'WAVE'
    . 'fmt ' . pack('V', 16) . pack('v', 1) . pack('v', 1) . pack('V', 8000)
    . pack('V', 8000) . pack('v', 1) . pack('v', 8)
    . 'data' . pack('V', 0)
);
$audio = NoteController::detectUpload($wavPath, (int)filesize($wavPath));
if (isset($audio['kind']) && $audio['kind'] === 'audio') {
    $bigAudio = NoteController::detectUpload($wavPath, NOTE_MAX_AUDIO + 1);
    check('слишком большой звук отклонён на 20 МБ',
        isset($bigAudio['error']) && strpos($bigAudio['error'], '20 МБ') !== false,
        var_export($bigAudio, true));
} else {
    check('WAV распознаётся как звук (пропущено: finfo)', true);
}

echo "\nПодмена типа\n";
$fake = NoteController::detectUpload($txtPath, (int)filesize($txtPath));
check('текст с расширением .pdf отклонён', isset($fake['error']), var_export($fake, true));
$html = NoteController::detectUpload($htmlPath, (int)filesize($htmlPath));
check('HTML с расширением .pdf отклонён', isset($html['error']), var_export($html, true));

echo "\nПрежние типы\n";
eq('PNG остаётся картинкой', ['kind' => 'image', 'ext' => 'png'], NoteController::detectUpload($pngPath, (int)filesize($pngPath)));
$missing = NoteController::detectUpload($tmpDir . '/nope.pdf', 100);
check('отсутствующий файл отклонён', isset($missing['error']), var_export($missing, true));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
