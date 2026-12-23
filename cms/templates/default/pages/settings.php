<?php
$canManage = $canManage ?? Auth::can('manage_settings');
$canSite = $canSite ?? Auth::can('manage_site');
$canAutoMeetings = $canAutoMeetings ?? Auth::can('manage_auto_meetings');
$gidNow = current_group_id();
$tabs = [];
if ($canManage || $canSite) {
    $tabs['general'] = 'Общее';
}
if ($gidNow > 0 && $canManage) {
    $tabs['users'] = 'Пользователи';
}
if ($gidNow > 0) {
    $tabs['places'] = 'Места встреч';
}
if ($gidNow > 0 && $canManage) {
    $tabs['meetings'] = 'Встречи';
}
if ($canManage || $canAutoMeetings || $canSite) {
    $tabs['maintenance'] = 'Обслуживание';
}
if ($gidNow > 0 && ($canViewStats ?? false)) {
    $tabs['stats'] = 'Статистика';
}
?>
<div class="mb-3">
    <h1 class="h3 mb-0">Настройки</h1>
    <?php if (($currentGroup['name'] ?? '') !== ''): ?>
        <div class="small text-body-secondary">Группа: <?= e($currentGroup['name']) ?></div>
    <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-4" role="tablist">
    <?php foreach ($tabs as $key => $label): ?>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= $tab === $key ? 'active' : '' ?>"
               href="<?= url('settings', ['tab' => $key]) ?>"><?= e($label) ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($tab === 'general'): ?>
    <form method="post" action="<?= url('settings_save') ?>" class="row g-3" data-no-ajax>
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="general">

        <?php if ($canSite): ?>
            <div class="col-12"><div class="fw-semibold small text-body-secondary">Общие настройки платформы</div></div>
            <div class="col-md-4">
                <label class="form-label" for="site_name">Название сайта</label>
                <input class="form-control" type="text" id="site_name" name="site_name" required
                       value="<?= e($siteName) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label" for="theme">Тема оформления</label>
                <select class="form-select" id="theme" name="theme">
                    <?php foreach ($themes as $themeName): ?>
                        <option value="<?= e($themeName) ?>" <?= $theme === $themeName ? 'selected' : '' ?>>
                            <?= e(THEME_LABELS[$themeName] ?? $themeName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Пользователи могут выбрать свою тему в профиле</div>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="mail_from">Email отправителя писем</label>
                <input class="form-control" type="email" id="mail_from" name="mail_from"
                       value="<?= e($mailFrom) ?>">
                <div class="form-text">Используется в письмах восстановления пароля</div>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="admin_email">Почта администратора</label>
                <input class="form-control" type="email" id="admin_email" name="admin_email"
                       value="<?= e($adminEmail ?? '') ?>" placeholder="admin@example.ru">
                <div class="form-text">Системные уведомления и резервные копии</div>
            </div>
        <?php endif; ?>

        <?php if ($currentGroup ?? null): ?>
            <div class="col-12">
                <div class="fw-semibold small text-body-secondary">Настройки группы «<?= e($currentGroup['name']) ?>»</div>
            </div>

            <div class="col-md-8">
                <label class="form-label" for="stream_url">Ссылка на трансляцию</label>
                <input class="form-control" type="url" id="stream_url" name="stream_url"
                       value="<?= e($streamUrl ?? '') ?>" placeholder="https://">
                <div class="form-text">
                    Общая ссылка на трансляцию группы. Предлагается во встречах, где не указана своя ссылка.
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="participants_count_mode">Подсчёт участников встреч</label>
                <?php $countMode = Setting::participantsCountMode((int)$currentGroup['id']); ?>
                <select class="form-select" id="participants_count_mode" name="participants_count_mode">
                    <option value="present" <?= $countMode === 'present' ? 'selected' : '' ?>>
                        Все отсутствуют: очно отметившиеся + гости
                    </option>
                    <option value="all" <?= $countMode === 'all' ? 'selected' : '' ?>>
                        Все присутствуют: все участники + гости − отсутствующие, онлайн и «Пока под вопросом»
                    </option>
                </select>
                <div class="form-text">
                    Вариант 1 (по умолчанию): считаются отметившиеся очно и гости. Вариант 2: все
                    активные участники и гости минус отметившиеся отсутствующими, онлайн и «Пока под вопросом».
                    Влияет на число участников в карточке встречи, на странице встречи и в списке встреч.
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="week_starts_on">Первый день недели</label>
                <?php $weekStartsOn = $weekStartsOn ?? Setting::weekStartsOn((int)$currentGroup['id']); ?>
                <select class="form-select" id="week_starts_on" name="week_starts_on">
                    <option value="mon" <?= $weekStartsOn === 'mon' ? 'selected' : '' ?>>Понедельник</option>
                    <option value="sun" <?= $weekStartsOn === 'sun' ? 'selected' : '' ?>>Воскресенье</option>
                </select>
                <div class="form-text">
                    С какого дня начинаются строки-недели в календаре на главной (в мобильной вёрстке
                    дни раскладываются по неделям). По умолчанию — понедельник.
                </div>
            </div>

            <div class="col-md-6">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="finance_enabled"
                           name="finance_enabled" value="1"
                           <?= ($financeEnabled ?? true) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="finance_enabled">Финансы</label>
                </div>
                <div class="form-text">
                    Раздел «Казна» и блок «Расходы по встрече» на странице встречи этой группы.
                    Если выключить, эти разделы скрыты для её участников.
                </div>
            </div>

            <?php if ($canManage): ?>
                <div class="col-12">
                    <label class="form-label" for="joinLink">Регистрация по ссылке</label>
                    <input class="form-control font-monospace" type="text" id="joinLink" readonly
                           value="<?= e($joinUrl ?? '') ?>">
                    <div class="form-text">
                        Отправьте ссылку новым участникам: они заполнят заявку, а Старший группы (или Администратор)
                        подтвердит её в «Пользователях». Код: <code><?= e((string)$currentGroup['join_code']) ?></code>.
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="registration_open"
                               name="registration_open" value="1"
                               <?= !empty($currentGroup['registration_open']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="registration_open">Разрешить регистрацию по ссылке</label>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="regenerate_join"
                               name="regenerate_join" value="1">
                        <label class="form-check-label" for="regenerate_join">
                            Перегенерировать ссылку (старая перестанет работать)
                        </label>
                    </div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="col-12">
                <div class="alert alert-secondary small mb-0">
                    Группа не выбрана: доступны только общие настройки платформы.
                    Выберите группу в меню пользователя или в «Администрировании», чтобы увидеть её настройки.
                </div>
            </div>
        <?php endif; ?>

        <div class="col-12">
            <button class="btn btn-primary" type="submit">Сохранить настройки</button>
        </div>
    </form>

<?php elseif ($tab === 'users'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="text-body-secondary small">
            Учётные записи участников группы<?= ($currentGroup['name'] ?? '') !== '' ? ' «' . e($currentGroup['name']) . '»' : '' ?>.
            Роли: Старший, Помощник, Казначей, СестраБрат, Гость.
        </div>
        <a class="btn btn-primary btn-sm" href="<?= url('user_edit') ?>">Добавить пользователя</a>
    </div>
    <form method="get" action="<?= e(url('settings')) ?>" class="row g-2 align-items-end mb-3">
        <input type="hidden" name="p" value="settings">
        <input type="hidden" name="tab" value="users">
        <div class="col-sm-4 col-md-3">
            <label class="form-label small" for="u_role">Роль</label>
            <select class="form-select form-select-sm" id="u_role" name="u_role">
                <option value="all">Все роли</option>
                <?php foreach (array_values(array_diff(ROLES, $canSite ? [] : ['Администратор'])) as $roleOption): ?>
                    <option value="<?= e($roleOption) ?>"
                        <?= ($filterRole ?? 'all') === $roleOption ? 'selected' : '' ?>>
                        <?= e($roleOption) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-4 col-md-3">
            <label class="form-label small" for="u_term">Брат / сестра</label>
            <select class="form-select form-select-sm" id="u_term" name="u_term">
                <option value="all">Все</option>
                <?php foreach (ADDRESS_TERMS as $termOption): ?>
                    <option value="<?= e($termOption) ?>"
                        <?= ($filterTerm ?? 'all') === $termOption ? 'selected' : '' ?>>
                        <?= e(ucfirst($termOption)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-4 col-md-3">
            <label class="form-label small" for="u_active">Активность</label>
            <select class="form-select form-select-sm" id="u_active" name="u_active">
                <option value="1" <?= ($filterActive ?? '1') === '1' ? 'selected' : '' ?>>Активные</option>
                <option value="pending" <?= ($filterActive ?? '') === 'pending' ? 'selected' : '' ?>>Ожидают подтверждения</option>
                <option value="0" <?= ($filterActive ?? '') === '0' ? 'selected' : '' ?>>Неактивные</option>
                <option value="all" <?= ($filterActive ?? '') === 'all' ? 'selected' : '' ?>>Все</option>
            </select>
        </div>
        <div class="col-auto">
            <button class="btn btn-sm btn-primary" type="submit">Показать</button>
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('settings', ['tab' => 'users']) ?>">Сбросить</a>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Участник</th>
                <th>Роль</th>
                <th>Телефон</th>
                <th>Telegram</th>
                <th>День рождения</th>
                <th>Активен</th>
                <th class="text-end">Действия</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <?php $userAvatar = user_avatar_url($u); ?>
                            <?php if ($userAvatar !== ''): ?>
                                <img class="cms-avatar" style="width:28px;height:28px;" src="<?= e($userAvatar) ?>" alt="">
                            <?php endif; ?>
                            <span><?= e(full_name($u)) ?></span>
                            <?php if (empty($u['is_approved'])): ?>
                                <span class="badge text-bg-warning">Ожидает подтверждения</span>
                            <?php endif; ?>
                            <?php if (isset($groupSeniorId) && (int)$groupSeniorId === (int)$u['id']): ?>
                                <span class="badge text-bg-primary">Старший группы</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-body-secondary"><?= e($u['email'] !== '' ? $u['email'] : $u['login']) ?></div>
                    </td>
                    <td><span class="badge <?= role_badge_class($u['role']) ?>"><?= e($u['role']) ?></span></td>
                    <td class="small"><?= (!empty($u['phone']) && empty($u['hide_phone'])) ? e($u['phone']) : '—' ?></td>
                    <td class="small">
                        <?php if (telegram_nick($u['telegram']) !== ''): ?>
                            <a href="<?= e(telegram_link($u['telegram'])) ?>" target="_blank" rel="noopener">@<?= e(telegram_nick($u['telegram'])) ?></a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                        <?php if (!empty($u['telegram_chat_id'])): ?>
                            <span class="badge text-bg-success ms-1">бот ✓</span>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= $u['birthday'] ? e(birthday_display($u['birthday'])) : '—' ?></td>
                    <td>
                        <?php if ($u['is_active']): ?>
                            <span class="badge text-bg-success">Да</span>
                        <?php else: ?>
                            <span class="badge text-bg-danger">Нет</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if (empty($u['is_approved'])): ?>
                            <form method="post" action="<?= url('user_approve') ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <input type="hidden" name="back" value="settings">
                                <button class="btn btn-sm btn-success" type="submit" title="Подтвердить регистрацию">
                                    Подтвердить
                                </button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canSite || ($u['role'] ?? '') !== 'Администратор'): ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('user_edit', ['id' => $u['id']]) ?>"
                               title="Изменить" aria-label="Изменить"><?= ui_icon('edit') ?></a>
                        <?php endif; ?>
                        <?php if ((int)$u['id'] !== Auth::id() && ($u['role'] ?? '') !== 'Администратор'): ?>
                            <form method="post" action="<?= url('user_delete') ?>" class="d-inline"
                                  onsubmit="return confirm('Удалить пользователя?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit"
                                        title="Удалить" aria-label="Удалить"><?= ui_icon('trash') ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'places'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="text-body-secondary small">Места проведения встреч</div>
        <a class="btn btn-primary btn-sm" href="<?= url('place_edit') ?>">Добавить место</a>
    </div>
    <form method="get" action="<?= e(url('settings')) ?>" class="row g-2 align-items-end mb-3">
        <input type="hidden" name="p" value="settings">
        <input type="hidden" name="tab" value="places">
        <div class="col-sm-6 col-md-4">
            <label class="form-label small" for="pl_owner">Хозяин</label>
            <select class="form-select form-select-sm" id="pl_owner" name="pl_owner">
                <option value="all" <?= ($filterOwner ?? 'all') === 'all' ? 'selected' : '' ?>>Все</option>
                <option value="yes" <?= ($filterOwner ?? '') === 'yes' ? 'selected' : '' ?>>С хозяином</option>
                <option value="none" <?= ($filterOwner ?? '') === 'none' ? 'selected' : '' ?>>Без хозяина</option>
                <?php foreach (($placeOwners ?? []) as $ownerOption): ?>
                    <option value="<?= (int)$ownerOption['id'] ?>"
                        <?= (string)($filterOwner ?? '') === (string)$ownerOption['id'] ? 'selected' : '' ?>>
                        <?= e(full_name($ownerOption)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-6 col-md-3">
            <label class="form-label small" for="pl_status">Статус</label>
            <select class="form-select form-select-sm" id="pl_status" name="pl_status">
                <option value="all" <?= ($filterPlaceStatus ?? 'all') === 'all' ? 'selected' : '' ?>>Все</option>
                <option value="1" <?= ($filterPlaceStatus ?? '') === '1' ? 'selected' : '' ?>>Активные</option>
                <option value="0" <?= ($filterPlaceStatus ?? '') === '0' ? 'selected' : '' ?>>Неактивные</option>
            </select>
        </div>
        <div class="col-auto">
            <button class="btn btn-sm btn-primary" type="submit">Показать</button>
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('settings', ['tab' => 'places']) ?>">Сбросить</a>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Наименование</th>
                <th>Хозяин</th>
                <th>Адрес</th>
                <th>Фото</th>
                <th>Статус</th>
                <th class="text-end">Действия</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($places as $p): ?>
                <tr>
                    <td class="fw-semibold">
                        <div class="d-flex align-items-center gap-2">
                            <?php $placeAvatar = place_avatar_url($p); ?>
                            <?php if ($placeAvatar !== ''): ?>
                                <img class="cms-place-avatar" src="<?= e($placeAvatar) ?>" alt=""
                                     loading="lazy">
                            <?php else: ?>
                                <span class="cms-place-avatar cms-place-avatar-empty" aria-hidden="true"><?= ui_icon('home', 18) ?></span>
                            <?php endif; ?>
                            <span><?= e($p['title']) ?></span>
                        </div>
                    </td>
                    <td class="small"><?= $p['owner_name'] ? e(full_name(['address_term' => $p['owner_term'], 'name' => $p['owner_name']])) : '—' ?></td>
                    <td class="small"><?= e((string)$p['locality']) . ($p['street'] ? ', ' . e($p['street']) . ' ' . e($p['house'] . $p['house_letter']) : '') ?></td>
                    <td class="small"><?= (int)$p['photos_count'] ?></td>
                    <td class="small">
                        <?php if (!empty($p['is_active'])): ?>
                            <span class="badge text-bg-success">Активно</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Неактивно</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="<?= url('place_edit', ['id' => $p['id']]) ?>"
                           title="Изменить" aria-label="Изменить"><?= ui_icon('edit') ?></a>
                        <form method="post" action="<?= url('place_delete') ?>" class="d-inline"
                              onsubmit="return confirm('Удалить место встречи?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit"
                                    title="Удалить" aria-label="Удалить"><?= ui_icon('trash') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'meetings'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="text-body-secondary small">Все встречи</div>
        <a class="btn btn-primary btn-sm" href="<?= url('meeting_edit') ?>">Добавить встречу</a>
    </div>
    <?php
    $monthLabels = [1 => 'Январь', 2 => 'Февраль', 3 => 'Март', 4 => 'Апрель',
        5 => 'Май', 6 => 'Июнь', 7 => 'Июль', 8 => 'Август', 9 => 'Сентябрь',
        10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'];
    ?>
    <form method="get" action="<?= e(url('settings')) ?>" class="row g-2 align-items-end mb-3">
        <input type="hidden" name="p" value="settings">
        <input type="hidden" name="tab" value="meetings">
        <div class="col-sm-3">
            <label class="form-label small" for="mt_year">Год</label>
            <select class="form-select form-select-sm" id="mt_year" name="mt_year">
                <?php foreach (($meetingYears ?? [date('Y')]) as $yearOption): ?>
                    <option value="<?= e((string)$yearOption) ?>"
                        <?= (string)($filterYear ?? date('Y')) === (string)$yearOption ? 'selected' : '' ?>>
                        <?= e((string)$yearOption) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label small" for="mt_month">Месяц</label>
            <select class="form-select form-select-sm" id="mt_month" name="mt_month">
                <option value="all" <?= ($filterMonth ?? '') === 'all' ? 'selected' : '' ?>>Все</option>
                <?php foreach ($monthLabels as $monthNum => $monthLabel): ?>
                    <option value="<?= (int)$monthNum ?>"
                        <?= (string)($filterMonth ?? date('n')) === (string)$monthNum ? 'selected' : '' ?>>
                        <?= e($monthLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label small" for="mt_tag">Метка</label>
            <select class="form-select form-select-sm" id="mt_tag" name="mt_tag">
                <option value="">Все</option>
                <?php foreach (($meetingTags ?? []) as $tagOption): ?>
                    <option value="<?= e($tagOption) ?>"
                        <?= ($filterTag ?? '') === $tagOption ? 'selected' : '' ?>>
                        <?= e($tagOption) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto">
            <button class="btn btn-sm btn-primary" type="submit">Показать</button>
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('settings', ['tab' => 'meetings']) ?>">Сбросить</a>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Дата</th>
                <th>Тема</th>
                <th>Метка</th>
                <th>Место</th>
                <th>Участников</th>
                <th class="text-end">Действия</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($meetings as $m): ?>
                <tr>
                    <td class="small"><?= meeting_period_label($m) ?></td>
                    <td><?= e($m['topic']) ?: '—' ?></td>
                    <td><?= $m['tag'] !== '' ? '<span class="tag-badge">' . e($m['tag']) . '</span>' : '—' ?></td>
                    <td class="small"><?= e($m['place_title']) ?: '—' ?></td>
                    <td class="small"><?= (int)($meetingParticipants[$m['id']] ?? 0) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" href="<?= url('meeting', ['id' => $m['id']]) ?>"
                           title="Открыть" aria-label="Открыть"><?= ui_icon('eye') ?></a>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= url('meeting_edit', ['id' => $m['id']]) ?>"
                           title="Изменить" aria-label="Изменить"><?= ui_icon('edit') ?></a>
                        <form method="post" action="<?= url('meeting_delete') ?>" class="d-inline"
                              onsubmit="return confirm('Удалить встречу?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit"
                                    title="Удалить" aria-label="Удалить"><?= ui_icon('trash') ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php elseif ($tab === 'maintenance'): ?>
    <?php
    $canAuto = ($canAutoMeetings ?? Auth::can('manage_auto_meetings')) && $gidNow > 0;
    $auto = $autoMeetings ?? [];
    $autoSchedule = is_array($auto['schedule'] ?? null) ? $auto['schedule'] : [];
    $weekdayLabels = [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];
    $backupOn = !empty($backup['enabled']);
    $lastSent = (string)($backup['last'] ?? '') !== ''
        ? date('d.m.Y H:i', strtotime((string)$backup['last']))
        : 'ещё не отправлялся';
    $lastError = (string)($backup['last_error'] ?? '');
    $noEmail = Setting::adminEmail() === '';
    ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <?php if ($canAuto): ?>
            <form method="post" action="<?= url('settings_save') ?>" class="card shadow-sm mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="maintenance">
                <input type="hidden" name="action" value="save_auto_meetings">
                <div class="card-header fw-semibold">Автоматическое создание встреч</div>
                <div class="card-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch"
                               id="meetings_auto_enabled" name="meetings_auto_enabled" value="1"
                               <?= !empty($auto['enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="meetings_auto_enabled">
                            Создавать встречи автоматически
                        </label>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-3 auto-meetings-table">
                            <thead>
                            <tr>
                                <th scope="col" style="width: 8rem;">День</th>
                                <th scope="col">Время встречи</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($weekdayLabels as $weekdayNum => $weekdayLabel): ?>
                                <?php $dayOn = isset($autoSchedule[$weekdayNum]); ?>
                                <tr>
                                    <td>
                                        <div class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox"
                                                   id="auto_day_<?= (int)$weekdayNum ?>" name="meetings_auto_days[]"
                                                   value="<?= (int)$weekdayNum ?>" <?= $dayOn ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="auto_day_<?= (int)$weekdayNum ?>">
                                                <?= e($weekdayLabel) ?>
                                            </label>
                                        </div>
                                    </td>
                                    <td>
                                        <input class="form-control form-control-sm auto-meetings-time" type="time"
                                               id="auto_time_<?= (int)$weekdayNum ?>"
                                               name="meetings_auto_time[<?= (int)$weekdayNum ?>]"
                                               value="<?= e($autoSchedule[$weekdayNum] ?? '19:00') ?>"
                                               <?= $dayOn ? '' : 'disabled' ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="form-text mt-3 mb-0">
                        При каждом запуске внешнего планировщика (команда или URL из блока справа)
                        механизм смотрит остаток текущего месяца и создаёт недостающие встречи
                        на отмеченные дни в указанное для каждого дня время. Запускать можно
                        несколько раз в день — лишних встреч не появится. Прошедшие дата и время
                        не создаются; если на день встреча уже есть (в любое время), вторая не
                        добавляется. Созданные встречи помечаются типом «Встреча группы», а текст
                        служения выбирается по времени: до 12:00 — литургия, позже — вечерня.
                    </p>
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary" type="submit">Сохранить</button>
                </div>
            </form>
            <?php endif; ?>

            <?php if ($canSite): ?>
            <form method="post" action="<?= url('settings_save') ?>" class="card shadow-sm mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="maintenance">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="part" value="backup">
                <div class="card-header fw-semibold">Резервные копии базы</div>
                <div class="card-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="backup_enabled"
                               name="backup_enabled" value="1"
                               <?= $backupOn ? 'checked' : '' ?>>
                        <label class="form-check-label" for="backup_enabled">Отправлять бекап базы на почту</label>
                        <div class="form-text">
                            Когда выключено, письма не уходят, даже если внешний планировщик вызывает URL.
                        </div>
                    </div>

                    <p class="mb-2">
                        Расписание задаётся не на сайте: бекап создаётся и отправляется по каждому
                        вызову внешнего планировщика (cron хостинга или внешний сервис) — командой
                        или URL из блока справа.
                    </p>
                    <div class="form-text mb-3">
                        Бекап уходит на «Почту администратора» (вкладка «Общее»).
                        <?php if ($noEmail): ?>
                            <span class="text-danger">Сейчас адрес не задан — отправка не сработает.</span>
                        <?php endif; ?>
                    </div>

                    <ul class="list-unstyled small text-body-secondary mb-0">
                        <li>Последняя отправка: <?= e($lastSent) ?></li>
                        <?php if ($lastError !== ''): ?>
                            <li class="text-danger">Последняя ошибка: <?= e($lastError) ?></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary" type="submit">Сохранить</button>
                </div>
            </form>

            <form method="post" action="<?= url('settings_save') ?>" class="card shadow-sm mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="maintenance">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="part" value="notify">
                <div class="card-header fw-semibold">Системные уведомления</div>
                <div class="card-body">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="notify_bruteforce"
                               name="notify_bruteforce" value="1"
                               <?= !empty($notifyBruteforce) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="notify_bruteforce">Попытка подбора пароля</label>
                        <div class="form-text">
                            Письмо, если за 10 минут было 5 и больше неудачных входов (не чаще раза в час).
                        </div>
                    </div>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" role="switch" id="notify_admin_login"
                               name="notify_admin_login" value="1"
                               <?= !empty($notifyAdminLogin) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="notify_admin_login">Попытка авторизации admin</label>
                        <div class="form-text">
                            Любая попытка входа с логином admin — удачная или нет (не чаще раза в 30 минут).
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary" type="submit">Сохранить</button>
                </div>
            </form>

            <form method="post" action="<?= url('settings_save') ?>" class="card shadow-sm mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="maintenance">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="part" value="smtp">
                <div class="card-header fw-semibold">Почта (SMTP)</div>
                <div class="card-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="smtp_enabled"
                               name="smtp_enabled" value="1"
                               <?= !empty($smtp['enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="smtp_enabled">
                            Отправлять письма через SMTP-сервер
                        </label>
                    </div>

                    <div class="row g-3">
                        <div class="col-sm-8">
                            <label class="form-label" for="smtp_host">Сервер</label>
                            <input class="form-control" type="text" id="smtp_host" name="smtp_host"
                                   value="<?= e($smtp['host'] ?? '') ?>" placeholder="smtp.mail.ru">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="smtp_port">Порт</label>
                            <input class="form-control" type="number" id="smtp_port" name="smtp_port"
                                   min="1" max="65535" value="<?= e($smtp['port'] ?? '465') ?>">
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label" for="smtp_secure">Шифрование</label>
                            <select class="form-select" id="smtp_secure" name="smtp_secure">
                                <option value="ssl" <?= ($smtp['secure'] ?? 'ssl') === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                                <option value="tls" <?= ($smtp['secure'] ?? '') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                                <option value="" <?= ($smtp['secure'] ?? '') === '' ? 'selected' : '' ?>>Без шифрования</option>
                            </select>
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label" for="smtp_user">Логин (адрес почты)</label>
                            <input class="form-control" type="email" id="smtp_user" name="smtp_user"
                                   value="<?= e($smtp['user'] ?? '') ?>" placeholder="noreply@opensite.su">
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label" for="smtp_pass">Пароль</label>
                            <input class="form-control" type="password" id="smtp_pass" name="smtp_pass"
                                   autocomplete="new-password"
                                   placeholder="<?= !empty($smtp['has_pass']) ? 'сохранён — оставьте пустым, чтобы не менять' : 'пароль почтового ящика' ?>">
                        </div>
                    </div>
                    <div class="form-text mt-2">
                        При включённом SMTP адрес отправителя совпадает с логином — иначе провайдер
                        отклонит письмо или испортит SPF. Для Mail.ru: smtp.mail.ru, 465, SSL,
                        пароль приложения (не основной пароль аккаунта).
                    </div>
                    <?php if (($mailLastError ?? '') !== ''): ?>
                        <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">
                            Последняя ошибка почты: <?= e($mailLastError) ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card-footer">
                    <button class="btn btn-primary" type="submit">Сохранить</button>
                </div>
            </form>
            <?php endif; ?>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">Внешний планировщик</div>
                <div class="card-body">
                    <p class="small text-body-secondary">
                        Расписание задаётся снаружи — в crontab хостинга или во внешнем сервисе.
                        Каждый запуск выполняет действие сразу.
                    </p>
                    <?php if ($canAuto): ?>
                        <div class="fw-semibold small mb-1">Встречи</div>
                        <label class="form-label small" for="meetingsCronCommand">Команда для cron</label>
                        <input class="form-control form-control-sm font-monospace" id="meetingsCronCommand" readonly
                               value="<?= e($meetingsCronCommand ?? '') ?>">
                        <label class="form-label small mt-2" for="meetingsCronUrl">Или URL для внешнего планировщика</label>
                        <input class="form-control form-control-sm font-monospace" id="meetingsCronUrl" readonly
                               value="<?= e($meetingsCronUrl ?? '') ?>">
                        <div class="form-text">Создаёт недостающие встречи до конца текущего месяца.</div>
                    <?php endif; ?>
                    <?php if ($canSite): ?>
                        <?php if ($canAuto): ?><hr class="my-3"><?php endif; ?>
                        <div class="fw-semibold small mb-1">Резервные копии</div>
                        <label class="form-label small" for="cronCommand">Команда для cron</label>
                        <input class="form-control form-control-sm font-monospace" id="cronCommand" readonly
                               value="<?= e($cronCommand) ?>">
                        <label class="form-label small mt-2" for="cronUrl">Или URL для внешнего планировщика</label>
                        <input class="form-control form-control-sm font-monospace" id="cronUrl" readonly
                               value="<?= e($cronUrl) ?>">
                        <div class="form-text">Создаёт и отправляет бекап базы на почту.</div>
                    <?php endif; ?>
                    <div class="form-text">В URL секретный токен — не пересылайте его.</div>
                </div>
            </div>

            <?php if ($canSite || $canAuto): ?>
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Действия</div>
                <div class="card-body d-flex flex-column gap-2">
                    <?php if ($canAuto): ?>
                    <form method="post" action="<?= url('settings_save') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="maintenance">
                        <input type="hidden" name="action" value="run_auto_meetings">
                        <button class="btn btn-outline-success w-100" type="submit"
                                onclick="return confirm('Создать недостающие встречи по текущим настройкам?');">
                            Создать встречи сейчас
                        </button>
                    </form>
                    <div class="form-text">Запускает автосоздание вручную — как внешний планировщик.</div>
                    <?php endif; ?>
                    <?php if ($canSite): ?>
                    <form method="post" action="<?= url('settings_save') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="maintenance">
                        <input type="hidden" name="action" value="backup_now">
                        <button class="btn btn-outline-primary w-100" type="submit"
                                <?= $backupOn ? '' : 'disabled' ?>
                                <?= $backupOn ? '' : 'title="Отправка выключена в настройках"' ?>
                                onclick="return confirm('Отправить бекап базы сейчас?');">
                            Отправить бекап сейчас
                        </button>
                    </form>
                    <?php if (!$backupOn): ?>
                        <div class="form-text">Отправка выключена — включите переключатель выше.</div>
                    <?php endif; ?>
                    <form method="post" action="<?= url('settings_save') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="maintenance">
                        <input type="hidden" name="action" value="rotate_token">
                        <button class="btn btn-outline-secondary w-100" type="submit"
                                onclick="return confirm('Старый URL перестанет работать. Обновить токен?');">
                            Обновить токен
                        </button>
                    </form>
                    <?php endif; ?>
                    <?php if ($canSite): ?>
                    <form method="post" action="<?= url('settings_save') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="maintenance">
                        <input type="hidden" name="action" value="mail_test">
                        <button class="btn btn-outline-success w-100" type="submit">
                            Отправить тестовое письмо
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($canSite && !empty($crypto)): ?>
            <div class="card shadow-sm mt-3">
                <div class="card-header fw-semibold">Шифрование персональных данных</div>
                <div class="card-body d-flex flex-column gap-2">
                    <div class="small">
                        <div>
                            Шифр:
                            <?php if ($crypto['available']): ?>
                                <span class="badge text-bg-success">AES-256-GCM</span>
                            <?php else: ?>
                                <span class="badge text-bg-danger">openssl недоступен</span>
                            <?php endif; ?>
                        </div>
                        <div>
                            Ключ:
                            <?php if ($crypto['key_valid']): ?>
                                <span class="badge text-bg-success">на месте</span>
                            <?php elseif ($crypto['key_exists']): ?>
                                <span class="badge text-bg-danger">повреждён</span>
                            <?php else: ?>
                                <span class="badge text-bg-danger">нет файла</span>
                            <?php endif; ?>
                        </div>
                        <div>
                            Режим:
                            <?php if ($crypto['enabled']): ?>
                                <span class="badge text-bg-success">включён</span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary">выключен</span>
                            <?php endif; ?>
                        </div>
                        <div>
                            Открытых значений:
                            <span class="badge text-bg-<?= $crypto['open'] > 0 ? 'warning' : 'success' ?>">
                                <?= (int)$crypto['open'] ?>
                            </span>
                        </div>
                    </div>
                    <?php if (!$crypto['enabled'] && $crypto['key_valid']): ?>
                        <div class="alert alert-secondary small mb-0">
                            Шифрование выключено: новые данные пишутся открыто. Чтобы включить,
                            создайте пустой файл <code>data/keys/enabled</code> рядом с ключом
                            и нажмите «Зашифровать оставшиеся данные».
                        </div>
                    <?php endif; ?>
                    <?php if (!$crypto['key_exists'] && $crypto['has_encrypted']): ?>
                        <div class="alert alert-danger small mb-0">
                            В базе есть зашифрованные данные, но файла ключа нет. Восстановите
                            <code>data/keys/master.key</code> из сохранённой копии — без него
                            персональные данные прочитать нельзя.
                        </div>
                    <?php elseif (!$crypto['key_exists']): ?>
                        <div class="alert alert-danger small mb-0">
                            Файла ключа нет. Пока он не создан, шифрование не включится.
                            Ключ создаётся при обновлении базы — обновите страницу после миграции.
                        </div>
                    <?php elseif ($crypto['key_valid']): ?>
                        <div class="alert alert-warning small mb-0">
                            Сохраните копию файла <code>data/keys/master.key</code> отдельно
                            от базы. Без ключа данные восстановить невозможно.
                        </div>
                    <?php endif; ?>
                    <?php if ($crypto['enabled'] && $crypto['open'] > 0): ?>
                        <form method="post" action="<?= url('settings_save') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="section" value="maintenance">
                            <input type="hidden" name="action" value="crypto_sweep">
                            <button class="btn btn-outline-warning w-100" type="submit"
                                    onclick="return confirm('Зашифровать оставшиеся персональные данные? Отменить это без копии базы нельзя.');">
                                Зашифровать оставшиеся данные
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php elseif ($tab === 'stats'): ?>
    <?php
    $sortLink = static function (string $key) use ($sort, $dir): string {
        $nextDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
        return url('settings', ['tab' => 'stats', 'sort' => $key, 'dir' => $nextDir]);
    };
    $sortArrow = static function (string $key) use ($sort, $dir): string {
        if ($sort !== $key) {
            return '';
        }
        return $dir === 'asc' ? ' ▲' : ' ▼';
    };
    $colspan = count($months) + 3;
    ?>
    <div class="mb-3">
        <h2 class="h5 mb-1">Входы по месяцам</h2>
        <p class="text-body-secondary small mb-0">
            Участники, которые заходили на сайт: число входов за последние 6 месяцев
        </p>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <?php partial('visits_chart', ['chart' => $statsChart ?? []]); ?>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header p-0">
            <button class="btn btn-link w-100 text-start text-decoration-none py-2 px-3 fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2"
                    type="button" data-bs-toggle="collapse" data-bs-target="#statsTable"
                    aria-expanded="false" aria-controls="statsTable">
                <span>Таблица по участникам</span>
                <span class="small text-body-secondary">число входов по месяцам и последний вход</span>
            </button>
        </div>
        <div class="collapse" id="statsTable">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th>
                                <a class="text-reset text-decoration-none"
                                   href="<?= e($sortLink('name')) ?>">Участник<?= $sortArrow('name') ?></a>
                            </th>
                            <?php foreach ($months as $month): ?>
                                <th class="text-end text-nowrap small"><?= e($monthLabels[$month] ?? $month) ?></th>
                            <?php endforeach; ?>
                            <th class="text-end">Всего</th>
                            <th class="text-end text-nowrap">
                                <a class="text-reset text-decoration-none"
                                   href="<?= e($sortLink('last')) ?>">Последний вход<?= $sortArrow('last') ?></a>
                            </th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!$statsUsers): ?>
                            <tr>
                                <td colspan="<?= $colspan ?>" class="text-body-secondary small">Входов пока не было</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($statsUsers as $u): ?>
                            <?php
                            $uid = (int)$u['id'];
                            $data = $statsByUser[$uid] ?? ['months' => [], 'total' => 0, 'last' => ''];
                            ?>
                            <tr>
                                <td class="small">
                                    <?= e(full_name($u)) ?>
                                    <?php if ((int)$u['is_active'] !== 1): ?>
                                        <span class="badge text-bg-secondary">отключён</span>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($months as $month): ?>
                                    <?php $count = (int)($data['months'][$month] ?? 0); ?>
                                    <td class="text-end small<?= $count === 0 ? ' text-body-tertiary' : '' ?>">
                                        <?= $count > 0 ? $count : '—' ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-end fw-semibold"><?= (int)$data['total'] > 0 ? (int)$data['total'] : '—' ?></td>
                                <td class="small text-nowrap text-end">
                                    <?= $data['last'] !== '' ? e(date('d.m.Y H:i', strtotime($data['last']))) : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="form-text mt-2">
                    Столбцы — месяцы, в ячейках — число входов. Прочерк означает, что входов в этом месяце не было.
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header p-0">
            <button class="btn btn-link w-100 text-start text-decoration-none py-2 px-3 fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2"
                    type="button" data-bs-toggle="collapse" data-bs-target="#visitsLog"
                    aria-expanded="false" aria-controls="visitsLog">
                <span>Входы</span>
                <span class="small text-body-secondary">последние <?= count($statsVisits) ?> записей</span>
            </button>
        </div>
        <div class="collapse" id="visitsLog">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Когда</th>
                            <th>Участник</th>
                            <th>IP</th>
                            <th>Устройство</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!$statsVisits): ?>
                            <tr><td colspan="4" class="text-body-secondary small">Записей пока нет</td></tr>
                        <?php endif; ?>
                        <?php foreach ($statsVisits as $v): ?>
                            <tr>
                                <td class="small text-nowrap"><?= e(date('d.m.Y H:i', strtotime($v['created_at']))) ?></td>
                                <td class="small"><?= e(full_name($v)) ?></td>
                                <td class="small"><?= e($v['ip'] !== '' ? $v['ip'] : '—') ?></td>
                                <td class="small" title="<?= e($v['user_agent']) ?>"><?= e(visitor_device($v['user_agent'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>