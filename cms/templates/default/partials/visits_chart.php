<?php
/**
 * Линейный график входов на сайт по месяцам (последние 6 месяцев):
 * одна линия на участника, у каждого — свой цвет; подсказка при наведении
 * на точку — имя, месяц и число входов.
 */
$months = $chart['months'] ?? [];
$labels = $chart['labels'] ?? [];
$chartUsers = $chart['users'] ?? [];

$max = 0;
$grandTotal = 0;
foreach ($chartUsers as $cu) {
    foreach ($months as $m) {
        $v = (int)($cu['values'][$m] ?? 0);
        $max = max($max, $v);
        $grandTotal += $v;
    }
}

// цвет линии: стабильный «случайный» оттенок по участнику; шаг 137.5° гарантирует,
// что линии разных участников не сольются
$colors = [];
foreach ($chartUsers as $i => $cu) {
    $base = crc32((string)($cu['id'] ?? $i)) % 360;
    $hue = (int)round(fmod($base + $i * 137.508, 360));
    $colors[$i] = 'hsl(' . $hue . ', 62%, 42%)';
}
?>
<?php if (!$chartUsers || $max <= 0): ?>
    <div class="text-center text-body-secondary small py-4">
        Входов пока не было — график появится после первых входов
    </div>
<?php else: ?>
    <?php
    $W = 820;
    $H = 270;
    $pl = 36;
    $pr = 26;
    $pt = 22;
    $pb = 30;
    $innerW = $W - $pl - $pr;
    $innerH = $H - $pt - $pb;
    $count = max(1, count($months));
    $px = static fn(int $i): float => $pl + ($count > 1 ? $innerW * $i / ($count - 1) : $innerW / 2);
    $py = static fn(int $v): float => $pt + $innerH * (1 - $v / $max);
    $baseY = $pt + $innerH;
    ?>
    <div class="visits-chart">
        <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img"
             aria-label="График входов на сайт по месяцам" style="width:100%;height:auto;">
            <g stroke="#b08a2e" stroke-width="1" opacity="0.45" stroke-dasharray="4 6">
                <line x1="<?= $pl ?>" y1="<?= $pt ?>" x2="<?= $W - $pr ?>" y2="<?= $pt ?>"/>
                <?php if ($max > 1): ?>
                    <line x1="<?= $pl ?>" y1="<?= sprintf('%.1f', $pt + $innerH / 2) ?>"
                          x2="<?= $W - $pr ?>" y2="<?= sprintf('%.1f', $pt + $innerH / 2) ?>"/>
                <?php endif; ?>
            </g>
            <text x="<?= $pl - 6 ?>" y="<?= $pt + 4 ?>" text-anchor="end" fill="#8a7d4d" font-size="11"><?= $max ?></text>
            <?php if ($max > 1): ?>
                <text x="<?= $pl - 6 ?>" y="<?= sprintf('%.1f', $pt + $innerH / 2 + 4) ?>" text-anchor="end"
                      fill="#8a7d4d" font-size="11"><?= (int)round($max / 2) ?></text>
            <?php endif; ?>
            <text x="<?= $pl - 6 ?>" y="<?= $baseY + 4 ?>" text-anchor="end" fill="#8a7d4d" font-size="11">0</text>
            <line x1="<?= $pl ?>" y1="<?= $baseY ?>" x2="<?= $W - $pr ?>" y2="<?= $baseY ?>"
                  stroke="#b08a2e" stroke-width="1" opacity="0.6"/>

            <?php foreach ($months as $i => $m): ?>
                <text x="<?= sprintf('%.1f', $px($i)) ?>" y="<?= $H - 8 ?>" text-anchor="middle"
                      fill="#8a7d4d" font-size="11"><?= e($labels[$m] ?? $m) ?></text>
            <?php endforeach; ?>

            <?php foreach ($chartUsers as $ui => $cu): ?>
                <?php
                $color = $colors[$ui];
                $pts = [];
                foreach ($months as $i => $m) {
                    $v = (int)($cu['values'][$m] ?? 0);
                    $pts[] = [$px($i), $py($v), $v, $i];
                }
                // сглаженная кривая (монотонный кубический Эрмит): проходит через все точки
                // и не перехлёстывает соседние значения, оставаясь в пределах 0…max
                $n = count($pts);
                $deltas = [];
                for ($j = 0; $j < $n - 1; $j++) {
                    $dx = $pts[$j + 1][0] - $pts[$j][0];
                    $deltas[$j] = $dx != 0.0 ? ($pts[$j + 1][1] - $pts[$j][1]) / $dx : 0.0;
                }
                $slopes = [];
                for ($j = 0; $j < $n; $j++) {
                    if ($j === 0) {
                        $slopes[$j] = $deltas[0] ?? 0.0;
                    } elseif ($j === $n - 1) {
                        $slopes[$j] = $deltas[$n - 2] ?? 0.0;
                    } elseif ($deltas[$j - 1] * $deltas[$j] <= 0) {
                        $slopes[$j] = 0.0;
                    } else {
                        $slopes[$j] = ($deltas[$j - 1] + $deltas[$j]) / 2;
                    }
                }
                for ($j = 0; $j < $n - 1; $j++) {
                    $delta = $deltas[$j];
                    if ($delta == 0.0) {
                        $slopes[$j] = 0.0;
                        $slopes[$j + 1] = 0.0;
                        continue;
                    }
                    $a = $slopes[$j] / $delta;
                    $b = $slopes[$j + 1] / $delta;
                    $sq = $a * $a + $b * $b;
                    if ($sq > 9) {
                        $t = 3 / sqrt($sq);
                        $slopes[$j] = $t * $a * $delta;
                        $slopes[$j + 1] = $t * $b * $delta;
                    }
                }
                $d = $n > 0 ? sprintf('M %.1f %.1f', $pts[0][0], $pts[0][1]) : '';
                for ($j = 0; $j < $n - 1; $j++) {
                    $dx = ($pts[$j + 1][0] - $pts[$j][0]) / 3;
                    $d .= sprintf(
                        ' C %.1f %.1f, %.1f %.1f, %.1f %.1f',
                        $pts[$j][0] + $dx,
                        $pts[$j][1] + $slopes[$j] * $dx,
                        $pts[$j + 1][0] - $dx,
                        $pts[$j + 1][1] - $slopes[$j + 1] * $dx,
                        $pts[$j + 1][0],
                        $pts[$j + 1][1]
                    );
                }
                ?>
                <path d="<?= $d ?>" fill="none" stroke="<?= $color ?>"
                      stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/>
                <?php foreach ($pts as [$x, $y, $v, $i]): ?>
                    <?php $label = $labels[$months[$i]] ?? $months[$i]; ?>
                    <circle cx="<?= sprintf('%.1f', $x) ?>" cy="<?= sprintf('%.1f', $y) ?>" r="3"
                            fill="#fffdf6" stroke="<?= $color ?>" stroke-width="1.6">
                        <title><?= e($cu['name']) ?> — <?= e($label) ?>: <?= $v ?> <?= plural_ru($v, 'вход', 'входа', 'входов') ?></title>
                    </circle>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </svg>
        <div class="d-flex flex-wrap gap-2 mt-2">
            <?php foreach ($chartUsers as $ui => $cu): ?>
                <?php
                $sum = 0;
                foreach ($months as $m) {
                    $sum += (int)($cu['values'][$m] ?? 0);
                }
                ?>
                <span class="badge text-bg-light border fw-normal">
                    <span class="d-inline-block me-1" style="width:16px;height:3px;vertical-align:middle;background:<?= $colors[$ui] ?>;"></span>
                    <?= e($cu['name']) ?> — <?= $sum ?>
                </span>
            <?php endforeach; ?>
        </div>
        <div class="small text-body-secondary mt-1">
            Всего за 6 месяцев: <?= $grandTotal ?> <?= plural_ru($grandTotal, 'вход', 'входа', 'входов') ?>.
            Наведите на точку, чтобы увидеть число входов участника за месяц.
        </div>
    </div>
<?php endif; ?>
