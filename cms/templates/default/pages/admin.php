<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Администрирование</h1>
        <span class="small text-body-secondary">Группы, заявки на регистрацию, перевод участников, администраторы и статистика</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-outline-info" href="<?= url('admin_guide') ?>">Руководство администратора</a>
        <a class="btn btn-sm btn-primary" href="<?= url('admin_group_wizard') ?>">Мастер: зарегистрировать группу</a>
    </div>
</div>

<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'groups' ? 'active' : '' ?>"
           href="<?= url('admin', ['tab' => 'groups']) ?>">
            Группы <span class="badge text-bg-secondary"><?= count($groups) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'pending' ? 'active' : '' ?>"
           href="<?= url('admin', ['tab' => 'pending']) ?>">
            Заявки
            <?php if ($pending): ?>
                <span class="badge text-bg-danger"><?= count($pending) ?></span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'move' ? 'active' : '' ?>"
           href="<?= url('admin', ['tab' => 'move']) ?>">Перевод участников</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'admins' ? 'active' : '' ?>"
           href="<?= url('admin', ['tab' => 'admins']) ?>">
            Администраторы <span class="badge text-bg-secondary"><?= count($admins) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'stats' ? 'active' : '' ?>"
           href="<?= url('admin', ['tab' => 'stats']) ?>">Статистика</a>
    </li>
</ul>

<?php if ($tab === 'groups'): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="text-body-secondary small">
            Каждая группа ведёт свои встречи, места, материалы и казну независимо от других.
            Новую группу проще всего создать мастером (кнопка вверху).
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin_group_edit') ?>">Новая группа (форма)</a>
            <a class="btn btn-sm btn-primary" href="<?= url('admin_group_wizard') ?>">Мастер: зарегистрировать группу</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Название</th>
                <th>Старший</th>
                <th>Участников</th>
                <th>Статус</th>
                <th>Регистрация по ссылке</th>
                <th class="text-end">Действия</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($groups as $g): ?>
                <tr>
                    <td class="fw-semibold">
                        <?= e($g['name']) ?>
                        <?php if ($currentGroupId === (int)$g['id']): ?>
                            <span class="badge text-bg-info ms-1">открыта сейчас</span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?= $g['senior_name'] ? e(full_name(['address_term' => $g['senior_term'], 'name' => $g['senior_name']])) : '—' ?>
                    </td>
                    <td class="small">
                        <?= (int)$g['users_count'] ?>
                        <?php if ((int)$g['pending_count'] > 0): ?>
                            <a class="badge text-bg-warning text-decoration-none"
                               href="<?= url('admin', ['tab' => 'pending']) ?>">
                                ждут: <?= (int)$g['pending_count'] ?>
                            </a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($g['is_active'])): ?>
                            <span class="badge text-bg-success">Активна</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Не активна</span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?php if (!empty($g['registration_open'])): ?>
                            <span class="badge text-bg-success">открыта</span>
                            <div class="text-body-secondary text-break mt-1"><?= e(group_join_url($g)) ?></div>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">закрыта</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <form method="post" action="<?= url('admin_group_select') ?>" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
                            <button class="btn btn-sm btn-outline-primary" type="submit" title="Открыть группу">Открыть</button>
                        </form>
                        <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin_group_edit', ['id' => $g['id']]) ?>"
                           title="Изменить" aria-label="Изменить"><?= ui_icon('edit') ?></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'pending'): ?>
    <div class="text-body-secondary small mb-3">
        Участники, зарегистрировавшиеся по ссылке группы. До подтверждения войти на сайт нельзя.
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Участник</th>
                <th>Группа</th>
                <th>Логин / email</th>
                <th>Телефон</th>
                <th>Заявка</th>
                <th class="text-end">Действия</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$pending): ?>
                <tr>
                    <td colspan="6" class="text-body-secondary small">Заявок на подтверждение нет</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($pending as $u): ?>
                <tr>
                    <td><?= e(full_name($u)) ?></td>
                    <td class="small"><?= e((string)($u['group_name'] ?? '—')) ?></td>
                    <td class="small">
                        <?= e((string)$u['email']) ?>
                        <?php if ((string)$u['login'] !== ''): ?>
                            <div class="text-body-secondary">логин: <?= e((string)$u['login']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= e((string)($u['phone'] ?: '—')) ?></td>
                    <td class="small text-nowrap">
                        <?= e(date('d.m.Y H:i', strtotime((string)$u['created_at']))) ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <form method="post" action="<?= url('user_approve') ?>" class="d-inline"
                              onsubmit="return confirm('Подтвердить регистрацию?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <input type="hidden" name="back" value="admin">
                            <button class="btn btn-sm btn-success" type="submit">Подтвердить</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'admins'): ?>
    <div class="text-body-secondary small mb-4">
        Администратор имеет полный доступ к сайту, видит все группы и может управлять ими.
        Если указать группу, администратор остаётся её участником и учитывается во встречах этой группы.
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 mb-3">Новый администратор</h2>
                    <form method="post" action="<?= url('admin_create') ?>" class="row g-3" data-no-ajax>
                        <?= csrf_field() ?>
                        <div class="col-12">
                            <label class="form-label small" for="adm_term">Обращение</label>
                            <div class="input-group">
                                <select class="form-select" id="adm_term" name="address_term">
                                    <?php foreach (ADDRESS_TERMS as $term): ?>
                                        <option value="<?= e($term) ?>"><?= e(ucfirst($term)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input class="form-control" type="text" name="name" required minlength="2"
                                       placeholder="Имя" aria-label="Имя">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small" for="adm_login">Логин</label>
                            <input class="form-control" type="text" id="adm_login" name="login" required
                                   minlength="3" maxlength="64" autocomplete="off">
                            <div class="form-text">По логину или email администратор входит на сайт.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small" for="adm_email">Email <span class="text-body-secondary">(необязательно)</span></label>
                            <input class="form-control" type="email" id="adm_email" name="email" maxlength="128"
                                   autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="adm_password">Пароль</label>
                            <input class="form-control" type="password" id="adm_password" name="password" required
                                   minlength="6" autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="adm_password_confirm">Повторите пароль</label>
                            <input class="form-control" type="password" id="adm_password_confirm" name="password_confirm"
                                   required minlength="6" autocomplete="new-password">
                        </div>
                        <div class="col-12">
                            <label class="form-label small" for="adm_group">Группа <span class="text-body-secondary">(необязательно)</span></label>
                            <select class="form-select" id="adm_group" name="group_id">
                                <option value="0">— без группы —</option>
                                <?php foreach (($formGroups ?? []) as $g): ?>
                                    <option value="<?= (int)$g['id'] ?>">
                                        <?= e($g['name']) ?><?= empty($g['is_active']) ? ' (не активна)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                Без группы администратор не участвует во встречах. С группой — участвует как её участник.
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-primary" type="submit">Зарегистрировать администратора</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 mb-3">Из активных участников групп</h2>
                    <p class="small text-body-secondary">
                        Активному подтверждённому участнику назначается роль «Администратор».
                        Его группа, логин, пароль и данные сохраняются; в группе он остаётся участником.
                        Если назначить Старшего группы, группа останется без Старшего до назначения нового.
                    </p>
                    <form method="get" action="<?= e(url('admin')) ?>" class="row g-2 align-items-end mb-3">
                        <input type="hidden" name="p" value="admin">
                        <input type="hidden" name="tab" value="admins">
                        <div class="col-sm-8">
                            <label class="form-label small" for="promote_group">Отбор по группе</label>
                            <select class="form-select form-select-sm" id="promote_group" name="promote_group"
                                    onchange="this.form.submit()">
                                <option value="all" <?= $promoteGroup === 'all' ? 'selected' : '' ?>>Все группы</option>
                                <?php foreach (($formGroups ?? []) as $g): ?>
                                    <?php if (empty($g['is_active'])) { continue; } ?>
                                    <option value="<?= (int)$g['id'] ?>"
                                        <?= $promoteGroup === (string)$g['id'] ? 'selected' : '' ?>>
                                        <?= e($g['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <button class="btn btn-sm btn-outline-secondary w-100" type="submit">Показать</button>
                        </div>
                    </form>
                    <?php if ($promoteCandidates): ?>
                    <form method="post" action="<?= url('admin_promote') ?>" class="row g-3"
                          onsubmit="return confirm('Назначить выбранного участника Администратором?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="promote_group" value="<?= e((string)$promoteGroup) ?>">
                        <div class="col-12">
                            <label class="form-label small" for="promote_user_id">Участник</label>
                            <select class="form-select" id="promote_user_id" name="user_id" required>
                                <option value="">— выберите участника —</option>
                                <?php foreach ($promoteCandidates as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>">
                                        <?= e((string)$c['group_name']) ?> —
                                        <?= e(full_name($c)) ?>
                                        (<?= e((string)$c['role']) ?><?= (string)$c['login'] !== '' ? ', ' . e((string)$c['login']) : '' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-outline-primary" type="submit">Назначить администратором</button>
                        </div>
                    </form>
                    <?php else: ?>
                        <div class="text-body-secondary small">
                            <?= $promoteGroup === 'all'
                                ? 'Нет активных подтверждённых участников активных групп, которых можно назначить администратором.'
                                : 'В выбранной группе нет активных подтверждённых участников, которых можно назначить администратором.' ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <h2 class="h5 mt-4 mb-2">Действующие администраторы</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Администратор</th>
                <th>Логин / email</th>
                <th>Группа</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$admins): ?>
                <tr><td colspan="3" class="text-body-secondary small">Администраторов нет</td></tr>
            <?php endif; ?>
            <?php foreach ($admins as $a): ?>
                <tr>
                    <td class="small fw-semibold">
                        <?= e(full_name($a)) ?>
                        <?php if ((int)$a['id'] === Auth::id()): ?>
                            <span class="badge text-bg-info ms-1">это вы</span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?= e((string)$a['login']) ?>
                        <?php if ((string)$a['email'] !== ''): ?>
                            <div class="text-body-secondary"><?= e((string)$a['email']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?php if (!empty($a['group_name'])): ?>
                            <?= e((string)$a['group_name']) ?>
                            <?php if (empty($a['group_is_active'])): ?>
                                <span class="badge text-bg-secondary ms-1">не активна</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-body-secondary">— без группы —</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'stats'): ?>
    <?php
    $fmtNum = static function (float $value): string {
        $s = number_format($value, 1, ',', '');
        return rtrim(rtrim($s, '0'), ',');
    };
    $fmtPct = static function (?float $value): string {
        if ($value === null) {
            return '—';
        }
        $s = number_format($value, 1, ',', '');
        return rtrim(rtrim($s, '0'), ',') . '%';
    };
    ?>
    <div class="text-body-secondary small mb-3">
        Период: последние 6 календарных месяцев (включая текущий). «Встреч в месяц» — среднее число
        встреч и событий группы за месяц. Проценты рассчитаны по всем отметкам явки участников
        на встречах группы: «Очно» — «Буду присутствовать», «Заочно» — «Буду онлайн»,
        «Отсутствуют» — «Буду отсутствовать».
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
            <tr>
                <th>Группа</th>
                <th>Встреч в месяц</th>
                <th>Очно</th>
                <th>Заочно</th>
                <th>Отсутствуют</th>
                <th class="text-end">Отметок</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$groupStats): ?>
                <tr><td colspan="6" class="text-body-secondary small">Групп нет</td></tr>
            <?php endif; ?>
            <?php foreach ($groupStats as $row): ?>
                <?php
                $g = $row['group'];
                $s = $row['stats'];
                $totalMarks = (int)$s['marks_total'];
                ?>
                <tr>
                    <td style="min-width: 230px;">
                        <div class="fw-semibold">
                            <?= e($g['name']) ?>
                            <?php if (empty($g['is_active'])): ?>
                                <span class="badge text-bg-secondary ms-1">не активна</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($totalMarks > 0): ?>
                            <div class="progress mt-2" style="height: 8px;" role="progressbar"
                                 aria-label="Распределение явки группы <?= e($g['name']) ?>">
                                <?php if ((int)$s['present'] > 0): ?>
                                    <div class="progress-bar bg-success"
                                         style="width: <?= e((string)$s['present_percent']) ?>%"></div>
                                <?php endif; ?>
                                <?php if ((int)$s['online'] > 0): ?>
                                    <div class="progress-bar bg-info"
                                         style="width: <?= e((string)$s['online_percent']) ?>%"></div>
                                <?php endif; ?>
                                <?php if ((int)$s['absent'] > 0): ?>
                                    <div class="progress-bar bg-danger"
                                         style="width: <?= e((string)$s['absent_percent']) ?>%"></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <div class="fw-semibold">
                            <?= e($fmtNum((float)$s['meetings_per_month'])) ?>
                            <span class="fw-normal text-body-secondary">/ мес.</span>
                        </div>
                        <div class="text-body-secondary">
                            в текущем месяце: <?= (int)$s['meetings_current_month'] ?>
                            · всего за <?= (int)$s['months_count'] ?> мес.: <?= (int)$s['meetings_total'] ?>
                        </div>
                    </td>
                    <td class="small">
                        <?php if ($totalMarks > 0): ?>
                            <span class="badge text-bg-success"><?= e($fmtPct($s['present_percent'])) ?></span>
                            <div class="text-body-secondary mt-1"><?= (int)$s['present'] ?> из <?= $totalMarks ?></div>
                        <?php else: ?>
                            <span class="text-body-secondary">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?php if ($totalMarks > 0): ?>
                            <span class="badge text-bg-info text-dark"><?= e($fmtPct($s['online_percent'])) ?></span>
                            <div class="text-body-secondary mt-1"><?= (int)$s['online'] ?> из <?= $totalMarks ?></div>
                        <?php else: ?>
                            <span class="text-body-secondary">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?php if ($totalMarks > 0): ?>
                            <span class="badge text-bg-danger"><?= e($fmtPct($s['absent_percent'])) ?></span>
                            <div class="text-body-secondary mt-1"><?= (int)$s['absent'] ?> из <?= $totalMarks ?></div>
                        <?php else: ?>
                            <span class="text-body-secondary">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="small text-end">
                        <?= $totalMarks > 0 ? $totalMarks : '—' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php else: ?>
    <div class="text-body-secondary small mb-3">
        Перевод участника в другую группу: логин и пароль сохраняются, отметки, конспекты и расходы
        остаются в старой группе как история. Старшего группы перевести нельзя — сначала назначьте
        другого старшего в редактировании группы.
    </div>
    <form method="post" action="<?= url('admin_user_move') ?>" class="row g-3"
          onsubmit="return confirm('Перевести отмеченных участников в выбранную группу?');">
        <?= csrf_field() ?>
        <div class="col-12">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead>
                    <tr>
                        <th style="width:2rem;"></th>
                        <th>Участник</th>
                        <th>Роль</th>
                        <th>Группа</th>
                        <th>Статус</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (!$moveUsers): ?>
                        <tr><td colspan="5" class="text-body-secondary small">Участников нет</td></tr>
                    <?php endif; ?>
                    <?php foreach ($moveUsers as $u): ?>
                        <tr>
                            <td>
                                <input class="form-check-input" type="checkbox" name="user_ids[]"
                                       id="mv_<?= (int)$u['id'] ?>" value="<?= (int)$u['id'] ?>">
                            </td>
                            <td class="small"><label for="mv_<?= (int)$u['id'] ?>"><?= e(full_name($u)) ?></label></td>
                            <td class="small"><?= e((string)$u['role']) ?></td>
                            <td class="small"><?= e((string)($u['group_name'] ?? '—')) ?></td>
                            <td class="small">
                                <?php if (empty($u['is_approved'])): ?>
                                    <span class="badge text-bg-warning">ждёт подтверждения</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">подтверждён</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="target_group_id">Перевести в группу</label>
            <select class="form-select" id="target_group_id" name="target_group_id" required>
                <option value="">— выберите группу —</option>
                <?php foreach ($moveGroups as $g): ?>
                    <option value="<?= (int)$g['id'] ?>">
                        <?= e($g['name']) ?><?= empty($g['is_active']) ? ' (не активна)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-7 align-self-end">
            <button class="btn btn-primary" type="submit">Перевести отмеченных</button>
        </div>
    </form>
<?php endif; ?>
