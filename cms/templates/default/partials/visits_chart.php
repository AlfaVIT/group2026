<?php
/**
 * График входов на сайт по месяцам (последние 6 месяцев):
 * столбцы — число входов за месяц, подсказка при наведении — входы и участники.
 */
$months = $chart['months'] ?? [];
$labels = $chart['labels'] ?? [];
$totals = $chart['totals'] ?? [];
$users = $chart['users'] ?? [];

$max = 0;
$grandTotal = 0;
foreach ($months as $m) {
    $v = (int)($totals[$m] ?? 0);
    $max = max($max, $v);
    $grandTotal += $v;
}
?>
<?php if ($max <= 0): ?>
    <div class="text-center text-body-secondary small py-4">
        Входов пока не было — график появится после первых входов
    </div>
<?php else: ?>
    <?php
    $W = 820;
    $H = 240;
    $pl = 34;
    $pr = 14;
    $pt = 24;
    $pb = 30;
    $innerW = $W - $pl - $pr;
    $innerH = $H - $pt - $pb;
    $count = max(1, count($months));
    $slot = $innerW / $count;
    $barW = min(70, $slot * 0.55);
    $baseY = $pt + $innerH;
    $barH = static fn(int $v): float => $innerH * $v / $max;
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
            <text x="<?= $pl - 6 ?>" y="<?= $pt - 8 ?>" text-anchor="end" fill="#8a7d4d" font-size="11"><?= $max ?></text>
            <?php if ($max > 1): ?>
                <text x="<?= $pl - 6 ?>" y="<?= sprintf('%.1f', $pt + $innerH / 2 + 4) ?>" text-anchor="end"
                      fill="#8a7d4d" font-size="11"><?= (int)round($max / 2) ?></text>
            <?php endif; ?>
            <line x1="<?= $pl ?>" y1="<?= $baseY ?>" x2="<?= $W - $pr ?>" y2="<?= $baseY ?>"
                  stroke="#b08a2e" stroke-width="1" opacity="0.6"/>

            <?php foreach ($months as $i => $m): ?>
                <?php
                $total = (int)($totals[$m] ?? 0);
                $uniq = (int)($users[$m] ?? 0);
                $cx = $pl + $slot * ($i + 0.5);
                $h = $barH($total);
                $y = $baseY - $h;
                $label = $labels[$m] ?? $m;
                ?>
                <?php if ($total > 0): ?>
                    <rect x="<?= sprintf('%.1f', $cx - $barW / 2) ?>" y="<?= sprintf('%.1f', $y) ?>"
                          width="<?= sprintf('%.1f', $barW) ?>" height="<?= sprintf('%.1f', $h) ?>"
                          rx="4" fill="#b08a2e" opacity="0.8">
                        <title><?= e($label) ?>: <?= $total ?> <?= plural_ru($total, 'вход', 'входа', 'входов') ?>, участников: <?= $uniq ?></title>
                    </rect>
                <?php endif; ?>
                <text x="<?= sprintf('%.1f', $cx) ?>" y="<?= sprintf('%.1f', $y - 6) ?>" text-anchor="middle"
                      fill="<?= $total > 0 ? '#6c5a28' : '#8d99ae' ?>" font-size="11"><?= $total ?></text>
                <text x="<?= sprintf('%.1f', $cx) ?>" y="<?= $H - 8 ?>" text-anchor="middle"
                      fill="#8a7d4d" font-size="11"><?= e($label) ?></text>
            <?php endforeach; ?>
        </svg>
        <div class="small text-body-secondary mt-1">
            Всего за 6 месяцев: <?= $grandTotal ?> <?= plural_ru($grandTotal, 'вход', 'входа', 'входов') ?>.
            Наведите на столбец, чтобы увидеть число участников за месяц.
        </div>
    </div>
<?php endif; ?>
