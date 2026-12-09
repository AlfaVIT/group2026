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

/** Человекочитаемый заголовок события для списков и крошек. */
function meeting_title_text(array $meeting): string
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
    return (int)(Db::value('SELECT COUNT(*) FROM meetings WHERE parent_id = ?', [$id]) ?? 0) > 0;
}

/** Прямые дочерние события (для списка на странице события). */
function meeting_children(int $id): array
{
    return Db::fetchAll(
        'SELECT id, kind, date, topic, meeting_type, tag, parent_id
         FROM meetings WHERE parent_id = ? ORDER BY date ASC, id ASC',
        [$id]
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

/**
 * Варианты для выбора родителя: «Выезд 27.12.2026 09:00 — Коломна → День 2 …».
 * Исключает само событие и всех его потомков (иначе получится цикл).
 *
 * @return array<int, string> id => подпись с путём
 */
function meeting_container_options(?int $excludeId = null): array
{
    $rows = Db::fetchAll(
        "SELECT id, kind, date, topic, meeting_type, parent_id
         FROM meetings WHERE kind IN ('trip', 'event') ORDER BY date ASC, id ASC"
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
        $options[$id] = $build($id);
    }
    return $options;
}

/** Ошибка выбора родителя (или null, если всё корректно). */
function meeting_parent_error(?int $id, int $parentId): ?string
{
    if ($parentId <= 0) {
        return null;
    }
    $parent = Db::fetch('SELECT id, kind FROM meetings WHERE id = ?', [$parentId]);
    if (!$parent) {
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
