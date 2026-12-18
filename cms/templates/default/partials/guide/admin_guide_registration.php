<?php /** Рисунок для руководства: путь участника от ссылки до входа. */ ?>
<svg viewBox="0 0 820 230" role="img" aria-label="Регистрация по ссылке и подтверждение заявки"
     style="width:100%;height:auto;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;">
    <defs>
        <marker id="agRegArrow" markerWidth="9" markerHeight="9" refX="7" refY="4.5" orient="auto">
            <path d="M0,0 L9,4.5 L0,9 z" fill="#b08a2e"/>
        </marker>
    </defs>
    <rect x="0" y="0" width="820" height="230" rx="14" fill="#fffdf6" stroke="#e3d9bd"/>
    <?php
    $steps = [
        ['Ссылка-приглашение', 'index.php?p=register', '&amp;code=…', '#f7efd9', '#b08a2e'],
        ['Форма регистрации', 'имя, email, телефон,', 'пароль, согласие на ПД', '#ffffff', '#d8cba6'],
        ['Заявка ждёт', 'учётная запись создана,', 'но вход закрыт 🔒', '#fff3cd', '#e0c36a'],
        ['Подтверждение', 'Старший группы или', 'Администратор: «Подтвердить»', '#ffffff', '#d8cba6'],
        ['Вход на сайт', 'участник входит и видит', 'только свою группу', '#d1e7dd', '#8fbf9f'],
    ];
    $x = 18;
    foreach ($steps as $i => [$title, $l1, $l2, $fill, $stroke]):
        $cx = $x + 72;
        if ($i < 4) {
            echo '<line x1="' . ($x + 148) . '" y1="92" x2="' . ($x + 166) . '" y2="92" stroke="#b08a2e" stroke-width="2" marker-end="url(#agRegArrow)"/>';
        }
        ?>
        <rect x="<?= $x ?>" y="40" width="144" height="104" rx="10" fill="<?= $fill ?>" stroke="<?= $stroke ?>" stroke-width="1.6"/>
        <circle cx="<?= $cx ?>" cy="64" r="14" fill="#3a3a40"/>
        <text x="<?= $cx ?>" y="69" text-anchor="middle" fill="#f4e7b8" font-size="12" font-weight="700"><?= $i + 1 ?></text>
        <text x="<?= $cx ?>" y="94" text-anchor="middle" fill="#3a3a40" font-size="12" font-weight="700"><?= $title ?></text>
        <text x="<?= $cx ?>" y="112" text-anchor="middle" fill="#6f6a5c" font-size="9"><?= $l1 ?></text>
        <text x="<?= $cx ?>" y="126" text-anchor="middle" fill="#6f6a5c" font-size="9"><?= $l2 ?></text>
        <?php $x += 164; endforeach; ?>
    <text x="410" y="176" text-anchor="middle" fill="#8a7d4d" font-size="11">
        До подтверждения войти нельзя — при попытке входа сайт сообщает, что регистрация ещё не подтверждена
    </text>
    <text x="410" y="198" text-anchor="middle" fill="#8a7d4d" font-size="10">
        Заявки видны в «Администрирование → Заявки» и у Старшего группы в «Настройки → Пользователи → Ожидают подтверждения»
    </text>
    <text x="410" y="216" text-anchor="middle" fill="#8a7d4d" font-size="10">
        Ссылку можно закрыть или перегенерировать в карточке группы — старая ссылка перестанет работать
    </text>
</svg>
