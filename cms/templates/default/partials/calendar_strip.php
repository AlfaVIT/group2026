<?php
// $strip: year, month, days, firstDow, label, weekdays, meetingDays, prev, next, today, selected, weekStartsOn
$page = $strip['page'] ?? 'home';
$monthKey = $strip['year'] . '-' . str_pad((string)$strip['month'], 2, '0', STR_PAD_LEFT);
$weekStartsOn = ($strip['weekStartsOn'] ?? 'mon') === 'sun' ? 'sun' : 'mon';
$weekdayOrder = $weekStartsOn === 'sun' ? [7, 1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5, 6, 7];
$firstDow = (int)$strip['firstDow'];
$leading = $weekStartsOn === 'sun' ? $firstDow % 7 : $firstDow - 1;
$trailing = (7 - (($leading + (int)$strip['days']) % 7)) % 7;

/** Ячейка дня — одинаковая для десктопной полосы и мобильной сетки по неделям. */
$cellHtml = static function (int $d) use ($strip, $monthKey, $page): string {
    $dow = ((int)$strip['firstDow'] + $d - 2) % 7 + 1;
    $date = $monthKey . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
    $cls = 'cms-cal-cell';
    $hasMeeting = isset($strip['meetingDays'][$date]);
    if ($hasMeeting) {
        $cls .= ' has-meeting';
    }
    if ($date === $strip['today']) {
        $cls .= ' today';
    }
    if (($strip['selected'] ?? null) === $date) {
        $cls .= ' selected';
    }
    $href = $hasMeeting ? e(url($page, ['m' => $monthKey, 'sel' => $date])) : '';
    $inner = '<span class="cms-cal-d">' . $d . '</span>'
        . '<span class="cms-cal-w">' . e((string)$strip['weekdays'][$dow]) . '</span>';
    if ($href !== '') {
        return '<a class="' . e($cls) . '" href="' . $href . '" title="' . e($date) . '">' . $inner . '</a>';
    }
    return '<div class="' . e($cls) . '" title="' . e($date) . '">' . $inner . '</div>';
};
?>
<div class="card shadow-sm mb-4 cms-cal-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($page, ['m' => $strip['prev']])) ?>"
               title="Предыдущий месяц">&laquo;</a>
            <span class="fw-semibold"><?= e($strip['label']) ?></span>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url($page, ['m' => $strip['next']])) ?>"
               title="Следующий месяц">&raquo;</a>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="small text-body-secondary d-none d-md-inline">нажмите на дату со встречей — сведения ниже</span>
            <button class="btn btn-sm btn-outline-secondary d-md-none cms-cal-toggle" type="button"
                    data-bs-toggle="collapse" data-bs-target="#homeCalDays" aria-expanded="false"
                    aria-controls="homeCalDays">
                <span class="when-closed">Показать календарь</span><span class="when-open">Скрыть календарь</span>
            </button>
        </div>
    </div>
    <div class="card-body cms-cal-body">
        <div class="collapse d-md-block" id="homeCalDays">
            <div class="cms-cal-strip-conteiner">
                <div class="cms-cal-strip">
                    <?php for ($d = 1; $d <= $strip['days']; $d++) { echo $cellHtml($d); } ?>
                </div>
            </div>
            <div class="cms-cal-weeks" aria-label="Календарь по неделям: <?= e($strip['label']) ?>">
                <?php foreach ($weekdayOrder as $wd): ?>
                    <div class="cms-cal-weekday"><?= e((string)$strip['weekdays'][$wd]) ?></div>
                <?php endforeach; ?>
                <?php for ($i = 0; $i < $leading; $i++): ?>
                    <div class="cms-cal-cell cms-cal-blank" aria-hidden="true"></div>
                <?php endfor; ?>
                <?php for ($d = 1; $d <= $strip['days']; $d++) { echo $cellHtml($d); } ?>
                <?php for ($i = 0; $i < $trailing; $i++): ?>
                    <div class="cms-cal-cell cms-cal-blank" aria-hidden="true"></div>
                <?php endfor; ?>
            </div>
        </div>
    </div>
</div>
