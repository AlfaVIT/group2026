<?php

/**
 * Тест: статистика входов за 6 месяцев и график
 * (php tests/visits_stats_test.php).
 *
 * Проверяет:
 *  - хранение входов только за 6 календарных месяцев (включая текущий):
 *    старые записи удаляются при входе (log_visit) и при открытии статистики;
 *  - в таблице и на графике всегда ровно 6 месяцев;
 *  - на вкладке «Статистика» есть SVG-график входов, а таблица по участникам
 *    ниже и свёрнута.
 */

$tmpDir = sys_get_temp_dir() . '/cms-visits-stats-' . getmypid();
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

function renderStats(): string
{
    $_GET = ['tab' => 'stats'];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    ob_start();
    (new SettingsController())->index();
    return (string)ob_get_clean();
}

function addVisit(int $userId, string $at): int
{
    return Db::insert('visits', [
        'user_id' => $userId, 'ip' => '10.0.0.1', 'user_agent' => 'Test UA', 'created_at' => $at,
    ]);
}

echo "Подготовка\n";
install_schema();
$admin = Db::insert('users', [
    'address_term' => 'брат', 'name' => 'Иван', 'role' => 'Старший',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$helper = Db::insert('users', [
    'address_term' => 'сестра', 'name' => 'Анна', 'role' => 'Помощник',
    'password_hash' => password_hash('x', PASSWORD_DEFAULT), 'is_active' => 1,
]);
$_SESSION['uid'] = $admin;

$cutoff = visits_cutoff();
eq('начало хранения — 1-е число 5 месяцев назад', date('Y-m-01', strtotime('-5 months')), $cutoff);

echo "\nХранение при входе (log_visit)\n";
$staleId = addVisit($admin, date('Y-m-d H:i:s', strtotime($cutoff . ' -1 day')));
$edgeId = addVisit($admin, $cutoff . ' 00:00:00');
$_SERVER['REMOTE_ADDR'] = '10.9.8.7';
$_SERVER['HTTP_USER_AGENT'] = 'Test browser';
log_visit($admin);
check('старый вход удалён при новом входе', !Db::fetch('SELECT id FROM visits WHERE id = ?', [$staleId]));
check('вход на границе 6 месяцев сохранён', (bool)Db::fetch('SELECT id FROM visits WHERE id = ?', [$edgeId]));
eq('новый вход записан', 1, (int)Db::value('SELECT COUNT(*) FROM visits WHERE user_id = ? AND ip = ?', [$admin, '10.9.8.7']));

echo "\nПустая статистика\n";
Db::q('DELETE FROM visits');
$html = renderStats();
check('без входов график сообщает об этом', has($html, 'Входов пока не было — график появится после первых входов'));
check('раздел «Входы по месяцам» есть', has($html, 'Входы по месяцам'));

echo "\nДанные за 6 месяцев\n";
$old1 = addVisit($admin, date('Y-m-d H:i:s', strtotime($cutoff . ' -2 days')));
$old2 = addVisit($helper, date('Y-m-d H:i:s', strtotime($cutoff . ' -1 month')));
$month0 = addVisit($admin, $cutoff . ' 09:15:00');                    // месяц −5: 1 вход, 1 участник
$month1 = date('Y-m-15 12:00:00', strtotime($cutoff . ' +1 month'));  // месяц −4: 2 входа, 1 участник
addVisit($helper, $month1);
addVisit($helper, $month1);
$now = date('Y-m-d H:i:s');                                          // текущий месяц: 3 входа, 2 участника
addVisit($admin, $now);
addVisit($helper, $now);
addVisit($helper, $now);

$html = renderStats();

check('старые входы удалены при открытии статистики', !Db::fetch('SELECT id FROM visits WHERE id IN (?, ?)', [$old1, $old2]));
eq('остались только входы за 6 месяцев', 6, (int)Db::value('SELECT COUNT(*) FROM visits'));

echo "\nТаблица\n";
eq('в таблице ровно 6 месяцев', 6, preg_match_all('~<th class="text-end text-nowrap small">~u', $html));
check('участники в таблице', has($html, 'Иван') && has($html, 'Анна'));
check('таблица находится в свёрнутом блоке',
    has($html, 'data-bs-target="#statsTable"')
    && has($html, 'aria-expanded="false"')
    && has($html, 'id="statsTable"')
    && (bool)preg_match('~<div class="collapse" id="statsTable">.*?<table~su', $html));
check('журнал входов остался свёрнутым', has($html, 'data-bs-target="#visitsLog"'));

echo "\nГрафик\n";
check('график входов выведен', has($html, 'class="visits-chart"'));
check('это SVG с подписью', has($html, 'График входов на сайт по месяцам') && has($html, '<svg'));
check('итог за 6 месяцев', has($html, 'Всего за 6 месяцев: 6 входов'));
check('на графике 6 подписей месяцев', 6, preg_match_all('~text-anchor="middle"~u', $html));
$chartHtml = preg_match('~<div class="visits-chart">.*?</svg>~su', $html, $cm) ? $cm[0] : '';
check('блок графика найден', $chartHtml !== '');
check('линия для каждого участника', 2 === preg_match_all('~<path~', $chartHtml));
preg_match_all('~<path[^>]*stroke="([^"]+)"~u', $chartHtml, $lineColors);
eq('у участников разные цвета линий', 2, count(array_unique($lineColors[1] ?? [])));
check('линии сглажены (кривые Безье)', (bool)preg_match('~<path d="[^"]* C ~u', $chartHtml));
check('в координатах нет NaN/INF', stripos($chartHtml, 'NAN') === false && stripos($chartHtml, 'INF') === false);
check('подсказка: Иван — 1 вход', (bool)preg_match('~<title>брат Иван — [^<]+: 1 вход</title>~u', $html));
check('подсказка: Анна — 2 входа', (bool)preg_match('~<title>сестра Анна — [^<]+: 2 входа</title>~u', $html));
check('нулевой месяц тоже на линии', (bool)preg_match('~<title>брат Иван — [^<]+: 0 входов</title>~u', $html));
check('легенда с итогами', has($html, 'Иван — 2') && has($html, 'Анна — 4'));
check('график выше таблицы',
    strpos($html, 'class="visits-chart"') < strpos($html, 'data-bs-target="#statsTable"'));

foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir . '/keys');
@rmdir($tmpDir);

echo "\n" . ($failures === 0 ? "Все проверки пройдены ($checks)" : "Провалено $failures из $checks") . "\n";
exit($failures === 0 ? 0 : 1);
