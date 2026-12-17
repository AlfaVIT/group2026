<?php
$isEdit = (bool)$group;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0"><?= e($title) ?></h1>
    <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin', ['tab' => 'groups']) ?>">← К группам</a>
</div>

<form method="post" action="<?= url('admin_group_save') ?>" class="row g-3" data-no-ajax>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int)$group['id'] ?>">
    <?php endif; ?>

    <div class="col-md-6">
        <label class="form-label" for="name">Название группы</label>
        <input class="form-control" type="text" id="name" name="name" required maxlength="100"
               value="<?= e($data['name']) ?>" placeholder="Например: Группа Казань">
        <div class="form-text">Показывается в шапке и заголовке страниц группы.</div>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="senior_user_id">Старший группы</label>
        <select class="form-select" id="senior_user_id" name="senior_user_id"
                <?= $isEdit ? '' : 'disabled' ?>>
            <option value="0">— не назначен —</option>
            <?php foreach (($seniorCandidates ?? []) as $c): ?>
                <option value="<?= (int)$c['id'] ?>"
                    <?= (int)($data['senior_user_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>>
                    <?= e(full_name($c)) ?> (<?= e((string)$c['role']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">
            <?php if ($isEdit): ?>
                Выбранному участнику назначается роль «Старший», прежний Старший становится «Помощником».
            <?php else: ?>
                Сначала создайте группу, затем добавьте участников и назначьте Старшего.
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                   <?= !empty($data['is_active']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="is_active">Группа активна</label>
        </div>
        <div class="form-text">Неактивная группа: участники не могут войти, автосоздание встреч не работает, данные сохраняются.</div>
    </div>

    <div class="col-md-6">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="registration_open"
                   name="registration_open" value="1"
                   <?= !empty($data['registration_open']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="registration_open">Регистрация по ссылке открыта</label>
        </div>
        <div class="form-text">Новые участники попадают в группу только после подтверждения Старшего или Администратора.</div>
    </div>

    <?php if ($isEdit): ?>
        <div class="col-12">
            <label class="form-label" for="joinLink">Ссылка-приглашение</label>
            <input class="form-control font-monospace" type="text" id="joinLink" readonly
                   value="<?= e($joinUrl) ?>">
            <div class="form-text">
                Код: <code><?= e((string)$group['join_code']) ?></code>. Отправьте ссылку участникам —
                по ней они зарегистрируются в этой группе.
            </div>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="regenerate_join" name="regenerate_join" value="1">
                <label class="form-check-label" for="regenerate_join">Перегенерировать ссылку (старая перестанет работать)</label>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-12 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Сохранить</button>
        <a class="btn btn-outline-secondary" href="<?= url('admin', ['tab' => 'groups']) ?>">Отмена</a>
    </div>
</form>
