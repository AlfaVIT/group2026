<?php /** Рисунок для руководства: как устроены группы на сайте. */ ?>
<svg viewBox="0 0 820 310" role="img" aria-label="Схема: Администратор управляет группами, у каждой группы свои данные"
     style="width:100%;height:auto;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;">
    <defs>
        <marker id="agFlowArrow" markerWidth="9" markerHeight="9" refX="7" refY="4.5" orient="auto">
            <path d="M0,0 L9,4.5 L0,9 z" fill="#b08a2e"/>
        </marker>
    </defs>
    <rect x="0" y="0" width="820" height="310" rx="14" fill="#fffdf6" stroke="#e3d9bd"/>
    <!-- Администратор -->
    <rect x="280" y="18" width="260" height="52" rx="10" fill="#3a3a40"/>
    <text x="410" y="40" text-anchor="middle" fill="#f4e7b8" font-size="14" font-weight="600">Администратор</text>
    <text x="410" y="58" text-anchor="middle" fill="#d8d3c4" font-size="11">раздел «Администрирование»</text>
    <line x1="410" y1="70" x2="410" y2="94" stroke="#b08a2e" stroke-width="2" marker-end="url(#agFlowArrow)"/>
    <!-- Группа -->
    <rect x="230" y="98" width="360" height="64" rx="12" fill="#f7efd9" stroke="#b08a2e" stroke-width="1.6"/>
    <text x="410" y="124" text-anchor="middle" fill="#4a3c16" font-size="14" font-weight="700">Группа «Название»</text>
    <text x="410" y="143" text-anchor="middle" fill="#6c5a28" font-size="11">один Старший · название в шапке · ссылка-приглашение</text>
    <!-- стрелки к сущностям -->
    <g stroke="#b08a2e" stroke-width="1.6" fill="none">
        <path d="M250 162 C170 184, 110 184, 82 204" marker-end="url(#agFlowArrow)"/>
        <path d="M315 162 C280 184, 240 188, 225 204" marker-end="url(#agFlowArrow)"/>
        <path d="M410 162 L410 204" marker-end="url(#agFlowArrow)"/>
        <path d="M505 162 C540 184, 580 188, 595 204" marker-end="url(#agFlowArrow)"/>
        <path d="M570 162 C650 184, 710 184, 738 204" marker-end="url(#agFlowArrow)"/>
    </g>
    <?php
    $boxes = [
        [22, 'Участники', 'личные данные, роли', 'подтверждение заявок'],
        [172, 'Встречи и места', 'календарь, явка, гости', 'чек-лист, роли, вечерня'],
        [334, 'Материалы', 'ссылки, тексты, фото', 'поиск и отборы'],
        [496, 'Казна', 'взносы и расходы', 'статьи, отчёты, график'],
        [656, 'Настройки', 'трансляция, финансы,', 'подсчёт, автосоздание'],
    ];
    foreach ($boxes as [$x, $t1, $t2, $t3]): ?>
        <rect x="<?= $x ?>" y="208" width="142" height="62" rx="9" fill="#ffffff" stroke="#d8cba6"/>
        <text x="<?= $x + 71 ?>" y="229" text-anchor="middle" fill="#3a3a40" font-size="12" font-weight="600"><?= $t1 ?></text>
        <text x="<?= $x + 71 ?>" y="246" text-anchor="middle" fill="#6f6a5c" font-size="10"><?= $t2 ?></text>
        <text x="<?= $x + 71 ?>" y="260" text-anchor="middle" fill="#6f6a5c" font-size="10"><?= $t3 ?></text>
    <?php endforeach; ?>
    <text x="410" y="292" text-anchor="middle" fill="#8a7d4d" font-size="11">
        Данные групп не пересекаются: участник, места, встречи, материалы и казна принадлежат своей группе
    </text>
</svg>
