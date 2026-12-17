<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Администрирование</h1>
    <span class="small text-body-secondary">Группы, заявки на регистрацию и перевод участников</span>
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
</ul>

<?php if ($tab === 'groups'): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="text-body-secondary small">
            Каждая группа ведёт свои встречи, места, материалы и казну независимо от других.
        </div>
        <a class="btn btn-sm btn-primary" href="<?= url('admin_group_edit') ?>">Новая группа</a>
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
