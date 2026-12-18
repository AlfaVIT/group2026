<?php /** Рисунок для руководства: шаги мастера регистрации и настройки группы. */ ?>
<svg viewBox="0 0 820 260" role="img" aria-label="Мастер регистрации и настройки группы: пять шагов"
     style="width:100%;height:auto;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;">
    <rect x="0" y="0" width="820" height="260" rx="14" fill="#fffdf6" stroke="#e3d9bd"/>
    <text x="28" y="36" fill="#3a3a40" font-size="15" font-weight="700">Мастер: регистрация и настройка группы</text>
    <text x="792" y="36" text-anchor="end" fill="#6f6a5c" font-size="11">кнопка «Мастер: зарегистрировать группу»</text>
    <?php
    $steps = [
        [1, 'О группе', 'название и статус', 'done'],
        [2, 'Старший', 'создать или позже', 'active'],
        [3, 'Регистрация', 'ссылка-приглашение', 'todo'],
        [4, 'Настройки', 'трансляция, казна,', 'todo'],
        [5, 'Проверка', 'сводка и создание', 'todo'],
    ];
    $x = 40;
    foreach ($steps as $i => [$n, $title, $sub, $state]):
        $cx = $x + 70;
        $lineColor = $state === 'todo' ? '#d8cba6' : '#b08a2e';
        if ($i < 4) {
            echo '<line x1="' . ($cx + 20) . '" y1="72" x2="' . ($x + 140 - 20) . '" y2="72" stroke="' . $lineColor . '" stroke-width="2"/>';
        }
        $fill = $state === 'done' ? '#6b8e4e' : ($state === 'active' ? '#b08a2e' : '#ffffff');
        $stroke = $state === 'todo' ? '#d8cba6' : 'none';
        $txt = $state === 'done' ? '#ffffff' : ($state === 'active' ? '#ffffff' : '#8a7d4d');
        ?>
        <circle cx="<?= $cx ?>" cy="72" r="18" fill="<?= $fill ?>" stroke="<?= $stroke ?>" stroke-width="2"/>
        <text x="<?= $cx ?>" y="77" text-anchor="middle" fill="<?= $txt ?>" font-size="14" font-weight="700">
            <?= $state === 'done' ? '✓' : $n ?>
        </text>
        <text x="<?= $cx ?>" y="106" text-anchor="middle" fill="<?= $state === 'todo' ? '#8f8874' : '#3a3a40' ?>"
              font-size="11" font-weight="<?= $state === 'active' ? '700' : '500' ?>"><?= $title ?></text>
        <text x="<?= $cx ?>" y="122" text-anchor="middle" fill="#8f8874" font-size="9"><?= $sub ?></text>
        <?php $x += 148; endforeach; ?>

    <!-- карточка шага -->
    <rect x="40" y="146" width="740" height="86" rx="10" fill="#ffffff" stroke="#d8cba6"/>
    <text x="60" y="172" fill="#3a3a40" font-size="13" font-weight="700">Шаг 2. Старший группы</text>
    <circle cx="68" cy="194" r="6" fill="#b08a2e"/>
    <text x="82" y="198" fill="#3a3a40" font-size="11">Создать учётную запись Старшего сейчас</text>
    <circle cx="68" cy="214" r="6" fill="#ffffff" stroke="#b6a77d" stroke-width="1.5"/>
    <text x="82" y="218" fill="#6f6a5c" font-size="11">Пропустить — назначу позже</text>
    <rect x="360" y="170" width="170" height="16" rx="4" fill="#f4efe0"/>
    <rect x="360" y="194" width="170" height="16" rx="4" fill="#f4efe0"/>
    <rect x="548" y="170" width="90" height="16" rx="4" fill="#f4efe0"/>
    <rect x="548" y="194" width="90" height="16" rx="4" fill="#f4efe0"/>
    <rect x="652" y="190" width="110" height="28" rx="6" fill="#b08a2e"/>
    <text x="707" y="208" text-anchor="middle" fill="#ffffff" font-size="11" font-weight="600">Далее →</text>
    <text x="40" y="248" fill="#8a7d4d" font-size="10">
        На каждом шаге можно вернуться назад; после проверки создаются группа, её настройки и (если выбрано) учётная запись Старшего
    </text>
</svg>
