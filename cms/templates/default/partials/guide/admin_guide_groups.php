<?php /** Рисунок для руководства: экран «Администрирование → Группы». */ ?>
<svg viewBox="0 0 820 330" role="img" aria-label="Макет экрана администрирования со списком групп"
     style="width:100%;height:auto;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;">
    <rect x="0" y="0" width="820" height="330" rx="14" fill="#fffdf6" stroke="#e3d9bd"/>
    <!-- окно -->
    <rect x="16" y="18" width="560" height="294" rx="10" fill="#ffffff" stroke="#d8cba6"/>
    <rect x="16" y="18" width="560" height="48" rx="10" fill="#3a3a40"/>
    <rect x="16" y="52" width="560" height="14" fill="#3a3a40"/>
    <text x="34" y="48" fill="#f4e7b8" font-size="15" font-weight="700">Администрирование</text>
    <text x="548" y="48" text-anchor="end" fill="#d8d3c4" font-size="10">роль: Администратор</text>
    <!-- вкладки -->
    <g font-size="11" fill="#6c5a28">
        <rect x="34" y="78" width="76" height="24" rx="5" fill="#f7efd9" stroke="#b08a2e"/>
        <text x="72" y="94" text-anchor="middle" font-weight="600">Группы</text>
        <text x="138" y="94" text-anchor="middle">Заявки</text>
        <text x="202" y="94" text-anchor="middle">Перевод</text>
        <text x="272" y="94" text-anchor="middle">Администраторы</text>
        <text x="365" y="94" text-anchor="middle">Статистика</text>
    </g>
    <line x1="34" y1="108" x2="558" y2="108" stroke="#eadfbe"/>
    <!-- строки таблицы -->
    <?php
    $rows = [
        ['Пустынники', 'брат Виталий', '24', 'Активна', true],
        ['Группа Казань', 'сестра Анна', '11', 'Активна', false],
        ['Новая группа', '— не назначен —', '3', 'Не активна', false],
    ];
    $y = 124;
    foreach ($rows as $i => [$name, $senior, $count, $status, $current]):
        $bg = $current ? '#f7efd9' : '#ffffff';
    ?>
        <rect x="28" y="<?= $y ?>" width="536" height="48" rx="7" fill="<?= $bg ?>" stroke="#efe6cc"/>
        <text x="40" y="<?= $y + 20 ?>" fill="#3a3a40" font-size="12" font-weight="600"><?= $name ?></text>
        <?php if ($current): ?>
            <rect x="118" y="<?= $y + 8 ?>" width="74" height="15" rx="7" fill="#cfe2ff"/>
            <text x="155" y="<?= $y + 19 ?>" text-anchor="middle" fill="#084298" font-size="8">открыта сейчас</text>
        <?php endif; ?>
        <text x="40" y="<?= $y + 37 ?>" fill="#6f6a5c" font-size="10">Старший: <?= $senior ?></text>
        <text x="225" y="<?= $y + 37 ?>" fill="#6f6a5c" font-size="10">Участников: <?= $count ?></text>
        <rect x="330" y="<?= $y + 10 ?>" width="70" height="18" rx="9" fill="<?= $status === 'Активна' ? '#d1e7dd' : '#e2e3e5' ?>"/>
        <text x="365" y="<?= $y + 23 ?>" text-anchor="middle" fill="<?= $status === 'Активна' ? '#0f5132' : '#41464b' ?>" font-size="9"><?= $status ?></text>
        <rect x="420" y="<?= $y + 10 ?>" width="66" height="24" rx="5" fill="#3d6ea5"/>
        <text x="453" y="<?= $y + 26 ?>" text-anchor="middle" fill="#ffffff" font-size="10">Открыть</text>
        <rect x="494" y="<?= $y + 10 ?>" width="56" height="24" rx="5" fill="#ffffff" stroke="#b6b6b6"/>
        <text x="522" y="<?= $y + 26 ?>" text-anchor="middle" fill="#444" font-size="10">✎</text>
        <?php $y += 56; endforeach; ?>
    <!-- аннотации справа -->
    <?php
    $notes = [
        [1, 'Название и метка «открыта сейчас» —', 'в какой группе вы работаете.'],
        [2, 'Старший группы и число участников;', '«ждут: N» — есть заявки на подтверждение.'],
        [3, 'Статус: неактивная группа не пускает', 'участников на сайт.'],
        [4, 'Ссылка-приглашение и кнопки:', '«Открыть» — смотреть группу, ✎ — настройки.'],
    ];
    $ny = 48;
    foreach ($notes as [$n, $l1, $l2]):
    ?>
        <circle cx="616" cy="<?= $ny ?>" r="11" fill="#b08a2e"/>
        <text x="616" y="<?= $ny + 4 ?>" text-anchor="middle" fill="#ffffff" font-size="11" font-weight="700"><?= $n ?></text>
        <text x="636" y="<?= $ny - 2 ?>" fill="#3a3a40" font-size="11"><?= $l1 ?></text>
        <text x="636" y="<?= $ny + 13 ?>" fill="#6f6a5c" font-size="10"><?= $l2 ?></text>
        <?php $ny += 68; endforeach; ?>
    <text x="34" y="306" fill="#8a7d4d" font-size="10">
        Кнопки над таблицей: «Мастер: зарегистрировать группу», «Новая группа» (форма) и «Руководство администратора»
    </text>
</svg>
