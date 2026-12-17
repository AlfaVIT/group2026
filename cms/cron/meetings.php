<?php
/**
 * Автосоздание встреч внешним планировщиком (cron хостинга).
 *
 * Каждый запуск проверяет остаток текущего месяца и создаёт недостающие
 * встречи на отмеченные в настройках дни недели. Расписание запуска задаётся
 * в crontab, например — раз в день утром:
 *
 *   0 6 * * * /usr/bin/php /путь/к/сайту/cms/cron/meetings.php >> /tmp/cms-meetings.log 2>&1
 *
 * Из браузера скрипт недоступен: каталог cron/ лежит вне index.php, а этот
 * файл отказывается работать не в CLI.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require dirname(__DIR__) . '/app/init.php';

$ok = true;
$groups = Db::fetchAll('SELECT id, name FROM groups WHERE is_active = 1 ORDER BY id');
foreach ($groups as $g) {
    $res = auto_meetings_run(false, null, null, (int)$g['id']);
    fwrite(STDOUT, date('Y-m-d H:i:s') . ' [' . $g['name'] . '] ' . ($res['status'] ?? 'error') . ': ' . ($res['message'] ?? '') . PHP_EOL);
    if (empty($res['ok'])) {
        $ok = false;
    }
}
exit($ok ? 0 : 1);
