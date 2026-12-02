<?php

/**
 * Автоматическое создание встреч группы.
 *
 * Механизм сам расписание не запускает: его дёргает внешний планировщик
 * (cms/cron/meetings.php или ?p=meetings_cron&token=...). При каждом запуске
 * проверяется остаток текущего месяца: на отмеченные дни недели создаются
 * недостающие встречи в выбранное время.
 *
 * Правила:
 *  - прошедшие дата и время не создаются;
 *  - если на календарный день встреча уже есть (в любое время), вторая не
 *    появляется — ручные переносы и изменения не дублируются;
 *  - созданные встречи помечаются типом «Встреча группы», текст служения
 *    выбирается по времени (до 12:00 — литургия, позже — вечерня).
 */

const AUTO_MEETINGS_DEFAULT_TIME = '18:00';

/** Настройки механизма: включён, дни недели (1=Пн … 7=Вс), время. */
function auto_meetings_settings(): array
{
    $days = json_decode((string)Setting::get('meetings_auto_days', '[]'), true);
    if (!is_array($days)) {
        $days = [];
    }
    $days = array_values(array_unique(array_filter(
        array_map('intval', $days),
        static fn(int $d): bool => $d >= 1 && $d <= 7
    )));
    sort($days);

    $time = trim((string)Setting::get('meetings_auto_time', AUTO_MEETINGS_DEFAULT_TIME));
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
        $time = AUTO_MEETINGS_DEFAULT_TIME;
    }

    return [
        'enabled' => (string)Setting::get('meetings_auto_enabled', '0') === '1',
        'days'    => $days,
        'time'    => $time,
    ];
}

/** Есть ли уже встреча на этот календарный день (время не важно). */
function auto_meetings_day_taken(string $ymd): bool
{
    return (int)(Db::value(
        'SELECT COUNT(*) FROM meetings WHERE substr(date, 1, 10) = ?',
        [$ymd]
    ) ?? 0) > 0;
}

/**
 * Создаёт недостающие встречи до конца текущего месяца.
 *
 * $dry — только показать, что было бы создано; $now — момент «сейчас»
 * (для тестов); $settings — настройки вместо сохранённых.
 *
 * @return array{ok: bool, status: string, message: string, created: string[]}
 */
function auto_meetings_run(bool $dry = false, ?int $now = null, ?array $settings = null): array
{
    $s = $settings ?? auto_meetings_settings();
    if (empty($s['enabled'])) {
        return ['ok' => true, 'status' => 'disabled', 'message' => 'Автосоздание встреч выключено', 'created' => []];
    }
    if (empty($s['days'])) {
        return ['ok' => true, 'status' => 'no_days', 'message' => 'Не выбраны дни недели', 'created' => []];
    }

    $now = $now ?? time();
    $year = (int)date('Y', $now);
    $month = (int)date('n', $now);
    $lastDay = (int)date('t', $now);
    $fromDay = (int)date('j', $now);
    $time = (string)$s['time'];
    $days = array_map('intval', (array)$s['days']);
    $created = [];

    for ($day = $fromDay; $day <= $lastDay; $day++) {
        // полдень, чтобы переводы времени не сдвигали дату
        $ts = mktime(12, 0, 0, $month, $day, $year);
        if ($ts === false) {
            continue;
        }
        $ymd = date('Y-m-d', $ts);
        if (!in_array((int)date('N', $ts), $days, true)) {
            continue;
        }
        $meetingTs = strtotime($ymd . ' ' . $time);
        if ($meetingTs === false || $meetingTs <= $now) {
            continue; // время уже прошло — создавать нечего
        }
        if (auto_meetings_day_taken($ymd)) {
            continue; // на этот день встреча уже есть
        }

        $date = $ymd . 'T' . $time;
        if (!$dry) {
            Db::insert('meetings', [
                'date' => $date,
                'meeting_type' => 'Встреча группы',
                'service_type' => meeting_default_service_type($date),
            ]);
        }
        $created[] = $ymd;
    }

    if (!$created) {
        return ['ok' => true, 'status' => 'nothing', 'message' => 'Новых встреч нет', 'created' => []];
    }
    $message = ($dry ? 'Будет создано встреч: ' : 'Создано встреч: ') . count($created);
    return ['ok' => true, 'status' => $dry ? 'dry' : 'created', 'message' => $message, 'created' => $created];
}
