<?php

/**
 * Точка запуска автосоздания встреч внешним планировщиком:
 * ?p=meetings_cron&token=...&dry=1.
 *
 * Токен тот же, что у резервных копий (настройки → «Обслуживание»), и его
 * можно обновить той же кнопкой. Каждый вызов (кроме dry) создаёт недостающие
 * встречи до конца текущего месяца.
 */
class AutoMeetingsController
{
    public function cron(): void
    {
        header('Content-Type: application/json; charset=UTF-8');

        $expected = (string)Setting::get('cron_token', '');
        $token = get_str('token');
        if ($expected === '' || !hash_equals($expected, $token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Неверный токен'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $res = auto_meetings_run(get_str('dry') === '1');
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
    }
}
