<?php

/**
 * Иерархия событий: встреча, выезд, событие.
 *
 * События хранятся в той же таблице meetings, что и встречи. parent_id —
 * родительское событие (может быть любой глубины), kind — вид события:
 *  - meeting — встреча (лист: детей иметь не может);
 *  - trip    — выезд (может содержать встречи и другие события);
 *  - event   — событие/мероприятие (тоже может содержать вложенные).
 *
 * При удалении родителя дети остаются самостоятельными: FK объявлен как
 * ON DELETE SET NULL.
 */

const MEETING_KINDS = [
    'meeting' => 'Встреча',
    'trip'    => 'Выезд',
    'event'   => 'Событие',
];

/** Вид события с защитой от мусора в базе. */
function meeting_kind(array $meeting): string
{
    $kind = (string)($meeting['kind'] ?? 'meeting');
    return isset(MEETING_KINDS[$kind]) ? $kind : 'meeting';
}

function meeting_kind_label(string $kind): string
{
    return MEETING_KINDS[$kind] ?? MEETING_KINDS['meeting'];
}

/** Может ли событие этого вида содержать вложенные. */
function meeting_can_have_children(string $kind): bool
{
    return in_array($kind, ['trip', 'event'], true);
}

/* ------------------------------------------------------------------ */
/* Период события                                                     */
/* ------------------------------------------------------------------ */

/** Начало события: календарный день (Y-m-d). */
function meeting_day_start(array $meeting): string
{
    return substr((string)($meeting['date'] ?? ''), 0, 10);
}

/** Окончание события (datetime или date начала, если период не задан). */
function meeting_end_date(array $meeting): string
{
    $end = trim((string)($meeting['date_end'] ?? ''));
    return $end !== '' ? $end : (string)($meeting['date'] ?? '');
}

/** Последний календарный день события (Y-m-d). */
function meeting_day_end(array $meeting): string
{
    return substr(meeting_end_date($meeting), 0, 10);
}

/** Занимает ли событие несколько календарных дней. */
function meeting_is_multi_day(array $meeting): bool
{
    $start = meeting_day_start($meeting);
    $end = meeting_day_end($meeting);
    return $start !== '' && $end !== '' && $end > $start;
}

/** Количество календарных дней события (минимум 1). */
function meeting_days_count(array $meeting): int
{
    $start = meeting_day_start($meeting);
    $end = meeting_day_end($meeting);
    if ($start === '' || $end === '') {
        return 1;
    }
    $a = strtotime($start);
    $b = strtotime($end);
    if ($a === false || $b === false || $b < $a) {
        return 1;
    }
    return (int)round(($b - $a) / 86400) + 1;
}

/** Идёт ли событие в этот календарный день (Y-m-d). */
function meeting_occurs_on(array $meeting, string $day): bool
{
    $start = meeting_day_start($meeting);
    $end = meeting_day_end($meeting);
    return $start !== '' && $start <= $day && $end >= $day;
}

/** Пересекается ли событие с месяцем (YYYY-MM). */
function meeting_occurs_in_month(array $meeting, string $month): bool
{
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        return false;
    }
    $start = meeting_day_start($meeting);
    $end = meeting_day_end($meeting);
    if ($start === '') {
        return false;
    }
    return substr($start, 0, 7) <= $month && substr($end, 0, 7) >= $month;
}

/** SQL-выражение «дата окончания или дата начала» для выборок. */
function meeting_end_sql(string $alias = 'm'): string
{
    return "COALESCE(NULLIF($alias.date_end, ''), $alias.date)";
}

/** Подпись периода: «пятница, 27 декабря» или «27–29 декабря 2026 года». */
function meeting_period_label(array $meeting): string
{
    if (!meeting_is_multi_day($meeting)) {
        return rdate((string)($meeting['date'] ?? ''));
    }
    static $months = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
        'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    $a = strtotime(meeting_day_start($meeting));
    $b = strtotime(meeting_day_end($meeting));
    if ($a === false || $b === false) {
        return rdate((string)($meeting['date'] ?? ''));
    }
    if (date('Y-n', $a) === date('Y-n', $b)) {
        $text = date('j', $a) . '–' . date('j', $b) . ' ' . $months[(int)date('n', $b)];
    } else {
        $text = date('j', $a) . ' ' . $months[(int)date('n', $a)]
            . ' — ' . date('j', $b) . ' ' . $months[(int)date('n', $b)];
    }
    if ((int)date('Y', $b) !== (int)date('Y')) {
        $text .= ' ' . date('Y', $b) . ' года';
    }
    return $text;
}

/** Подпись времени: «19:00» или «09:00 — 18:00» для многодневного события. */
function meeting_time_label(array $meeting): string
{
    $start = strtotime((string)($meeting['date'] ?? ''));
    if ($start === false) {
        return '';
    }
    $startTime = date('H:i', $start);
    if (!meeting_is_multi_day($meeting)) {
        return $startTime;
    }
    $end = meeting_calendar_end_ts($meeting);
    $endTime = date('H:i', $end);
    return $endTime !== $startTime ? $startTime . ' — ' . $endTime : $startTime;
}

/** Ошибка периода (окончание раньше начала) или null. */
function meeting_dates_error(string $date, string $dateEnd): ?string
{
    if ($dateEnd === '' || $date === '') {
        return null;
    }
    if ($dateEnd < $date) {
        return 'Дата окончания не может быть раньше даты начала';
    }
    return null;
}

/**
 * Нормализация даты окончания при сохранении.
 *
 * - тот же момент, что и начало → «без периода» (''),
 * - время 00:00 означает «по этот день включительно» → 23:59,
 *   иначе календарь закончил бы событие в начале последнего дня.
 */
function meeting_normalize_date_end(string $date, string $dateEnd): string
{
    if ($dateEnd === '') {
        return '';
    }
    if ($date !== '' && $dateEnd === $date) {
        return '';
    }
    if (substr($dateEnd, 11, 5) === '00:00') {
        return substr($dateEnd, 0, 10) . 'T23:59';
    }
    return $dateEnd;
}

/**
 * Момент окончания события для календаря (ICS, Google).
 *
 * Если дата окончания не задана — как раньше, два часа после начала.
 * Если окончание стоит на 00:00, событие занимает последний день целиком:
 * в календарь ставим 23:59, чтобы границы совпадали со страницей сайта.
 */
function meeting_calendar_end_ts(array $meeting): int
{
    $start = strtotime((string)($meeting['date'] ?? ''));
    if ($start === false) {
        $start = time();
    }
    $endRaw = trim((string)($meeting['date_end'] ?? ''));
    $end = $endRaw !== '' ? strtotime($endRaw) : false;
    if ($end === false || $end <= $start) {
        return $start + 2 * 3600;
    }
    if (date('H:i', $end) === '00:00') {
        $end = strtotime(date('Y-m-d', $end) . ' 23:59:00');
    }
    return $end !== false ? $end : $start + 2 * 3600;
}

/** Человекочитаемый заголовок события для списков и крошек. */function meeting_title_text(array $meeting): string
{
    $title = trim((string)($meeting['topic'] ?? ''));
    if ($title === '') {
        $title = trim((string)($meeting['meeting_type'] ?? ''));
    }
    if ($title === '') {
        $title = meeting_kind_label(meeting_kind($meeting));
    }
    return $title;
}

/** Подпись события: «Выезд 27.12.2026 09:00 — Коломна». */
function meeting_label(array $meeting): string
{
    $date = (string)($meeting['date'] ?? '');
    $ts = $date !== '' ? strtotime($date) : false;
    $when = $ts !== false ? date('d.m.Y H:i', $ts) : '';
    return trim(meeting_kind_label(meeting_kind($meeting)) . ' ' . $when . ' — ' . meeting_title_text($meeting));
}

function meeting_has_children(int $id): bool
{
    $gid = current_group_id();
    $params = [$id];
    $groupSql = '';
    if ($gid > 0) {
        $groupSql = ' AND group_id = ?';
        $params[] = $gid;
    }
    return (int)(Db::value("SELECT COUNT(*) FROM meetings WHERE parent_id = ?$groupSql", $params) ?? 0) > 0;
}

/** Прямые дочерние события (для списка на странице события). */
function meeting_children(int $id): array
{
    $gid = current_group_id();
    $params = [$id];
    $groupSql = '';
    if ($gid > 0) {
        $groupSql = ' AND group_id = ?';
        $params[] = $gid;
    }
    return Db::fetchAll(
        "SELECT id, kind, date, topic, meeting_type, tag, parent_id
         FROM meetings WHERE parent_id = ?$groupSql ORDER BY date ASC, id ASC",
        $params
    );
}

/** Все потомки (для проверки циклов и подсчёта при удалении). */
function meeting_descendant_ids(int $id): array
{
    if ($id <= 0) {
        return [];
    }
    $rows = Db::fetchAll(
        'WITH RECURSIVE sub(id) AS (
             SELECT id FROM meetings WHERE parent_id = ?
             UNION ALL
             SELECT m.id FROM meetings m JOIN sub ON m.parent_id = sub.id
         ) SELECT id FROM sub',
        [$id]
    );
    return array_map('intval', array_column($rows, 'id'));
}

/** Цепочка родителей от корня к непосредственному родителю. */
function meeting_ancestors(int $id): array
{
    $chain = [];
    if ($id <= 0) {
        return $chain;
    }
    $parentId = (int)(Db::value('SELECT parent_id FROM meetings WHERE id = ?', [$id]) ?? 0);
    $guard = 0;
    while ($parentId > 0 && $guard++ < 100) {
        $row = Db::fetch(
            'SELECT id, kind, date, topic, meeting_type, parent_id FROM meetings WHERE id = ?',
            [$parentId]
        );
        if (!$row) {
            break;
        }
        array_unshift($chain, $row);
        $parentId = (int)($row['parent_id'] ?? 0);
    }
    return $chain;
}

/** Содержит ли родитель период дочернего события (по календарным дням). */
function meeting_parent_covers(array $parent, array $child): bool
{
    $childStart = meeting_day_start($child);
    if ($childStart === '') {
        return true;
    }
    $childEnd = meeting_day_end($child);
    $parentStart = meeting_day_start($parent);
    $parentEnd = meeting_day_end($parent);
    return $parentStart !== '' && $parentEnd !== ''
        && $parentStart <= $childStart && $parentEnd >= $childEnd;
}

/**
 * Варианты для выбора родителя: «Выезд 27.12.2026 09:00 — Коломна → День 2 …».
 * Исключает само событие и всех его потомков (иначе получится цикл).
 *
 * $current — данные редактируемого события: показываем только те выезды и
 * события, период которых содержит дату (и окончание) этого события.
 * $keepId — уже выбранный родитель: его оставляем в списке даже если период
 * не подходит, чтобы не потерять связь молча (в подписи будет пометка).
 *
 * @return array<int, string> id => подпись с путём
 */
function meeting_container_options(?int $excludeId = null, ?array $current = null, ?int $keepId = null): array
{
    $gid = current_group_id();
    $params = [];
    $groupSql = '';
    if ($gid > 0) {
        $groupSql = ' AND group_id = ?';
        $params[] = $gid;
    }
    $rows = Db::fetchAll(
        "SELECT id, kind, date, date_end, topic, meeting_type, parent_id
         FROM meetings WHERE kind IN ('trip', 'event')$groupSql ORDER BY date ASC, id ASC",
        $params
    );
    $byId = [];
    foreach ($rows as $row) {
        $byId[(int)$row['id']] = $row;
    }

    $labels = [];
    $build = function (int $id) use (&$build, &$labels, $byId): string {
        if (isset($labels[$id])) {
            return $labels[$id];
        }
        $row = $byId[$id] ?? null;
        if ($row === null) {
            return '';
        }
        $own = meeting_label($row);
        $parentId = (int)($row['parent_id'] ?? 0);
        $parentLabel = $parentId > 0 && isset($byId[$parentId]) ? $build($parentId) : '';
        $labels[$id] = $parentLabel !== '' ? $parentLabel . ' → ' . $own : $own;
        return $labels[$id];
    };

    $skip = [];
    if ($excludeId !== null && $excludeId > 0) {
        $skip[$excludeId] = true;
        foreach (meeting_descendant_ids($excludeId) as $descendantId) {
            $skip[$descendantId] = true;
        }
    }

    $options = [];
    foreach ($byId as $id => $row) {
        if (isset($skip[$id])) {
            continue;
        }
        $covered = $current === null ? true : meeting_parent_covers($row, $current);
        if (!$covered && $id !== $keepId) {
            continue;
        }
        $options[$id] = $build($id) . ($covered ? '' : ' — дата вне периода');
    }
    return $options;
}

/** Ошибка выбора родителя (или null, если всё корректно). */
function meeting_parent_error(?int $id, int $parentId): ?string
{
    if ($parentId <= 0) {
        return null;
    }
    $parent = Db::fetch('SELECT id, kind, group_id FROM meetings WHERE id = ?', [$parentId]);
    $gid = current_group_id();
    if (!$parent || ($gid > 0 && (int)$parent['group_id'] !== $gid)) {
        return 'Родительское событие не найдено';
    }
    if (!meeting_can_have_children(meeting_kind($parent))) {
        return 'Родителем может быть только выезд или событие — у встречи не бывает вложенных';
    }
    if ($id !== null && $parentId === $id) {
        return 'Событие не может быть родителем само себе';
    }
    if ($id !== null && in_array($parentId, meeting_descendant_ids($id), true)) {
        return 'Нельзя выбрать потомка: получится цикл вложенности';
    }
    return null;
}

/** Ошибка смены вида события (нельзя сделать встречей то, у чего есть дети). */
function meeting_kind_error(int $id, string $kind): ?string
{
    if (!isset(MEETING_KINDS[$kind])) {
        return 'Неизвестный вид события';
    }
    if ($id > 0 && !meeting_can_have_children($kind) && meeting_has_children($id)) {
        return 'У события есть вложенные — сначала отсоедините их или выберите вид «Выезд»/«Событие»';
    }
    return null;
}
