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

        $dry = get_str('dry') === '1';
        $groups = Db::fetchAll('SELECT id, name FROM groups WHERE is_active = 1 ORDER BY id');
        if (!$groups) {
            echo json_encode(['ok' => true, 'status' => 'no_groups', 'message' => 'Нет активных групп', 'created' => []], JSON_UNESCAPED_UNICODE);
            return;
        }
        $allCreated = [];
        $messages = [];
        $details = [];
        foreach ($groups as $g) {
            $res = auto_meetings_run($dry, null, null, (int)$g['id']);
            $allCreated = array_merge($allCreated, (array)($res['created'] ?? []));
            $messages[] = $g['name'] . ': ' . ($res['message'] ?? '');
            $details[] = ['group_id' => (int)$g['id'], 'name' => $g['name']] + $res;
        }
        echo json_encode([
            'ok' => true,
            'status' => 'done',
            'message' => implode('; ', $messages),
            'created' => array_values(array_unique($allCreated)),
            'groups' => $details,
        ], JSON_UNESCAPED_UNICODE);
    }
}
