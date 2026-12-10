<?php
$isEdit = (bool)$meeting;
?>
<div class="mb-3">
    <h1 class="h3 mb-0"><?= e($title) ?></h1>
</div>

<form method="post" action="<?= url('meeting_save') ?>" class="row g-3">
    <?= csrf_field() ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int)$meeting['id'] ?>">
    <?php endif; ?>

        <div class="col-md-3">
            <label class="form-label" for="date">Дата и время начала</label>
            <input class="form-control" type="datetime-local" id="date" name="date" required
                   value="<?= e($data['date']) ?>">
        </div>

        <div class="col-md-3">
            <label class="form-label" for="date_end">По (окончание)</label>
            <input class="form-control" type="datetime-local" id="date_end" name="date_end"
                   value="<?= e($data['date_end'] ?? '') ?>">
            <div class="form-text">Пусто — событие на один день.</div>
        </div>

    <div class="col-md-6">
        <label class="form-label d-block">Текст служения</label>
        <div class="d-flex flex-wrap gap-3">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="service_type" id="service_liturgy"
                       value="liturgy" <?= ($serviceType ?? 'liturgy') === 'liturgy' ? 'checked' : '' ?>>
                <label class="form-check-label" for="service_liturgy">Литургия</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="service_type" id="service_vespers"
                       value="vespers" <?= ($serviceType ?? '') === 'vespers' ? 'checked' : '' ?>>
                <label class="form-check-label" for="service_vespers">Вечерня</label>
            </div>
        </div>
        <div class="form-text">По умолчанию: начало до 12:00 — Литургия, позже — Вечерня.</div>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="place_id">Место проведения</label>
        <select class="form-select" id="place_id" name="place_id">
            <option value="">— не выбрано —</option>
            <?php foreach ($places as $p): ?>
                <option value="<?= (int)$p['id'] ?>"
                    <?= (int)($data['place_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
                    <?= e($p['title']) ?><?= empty($p['is_active']) ? ' (неактивно)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="parent_id">Родительское событие</label>
        <select class="form-select" id="parent_id" name="parent_id"
                data-parents-url="<?= e(url('meeting_parents')) ?>"
                data-meeting-id="<?= $isEdit ? (int)$meeting['id'] : 0 ?>">
            <option value="">— нет, самостоятельное —</option>
            <?php foreach (($parents ?? []) as $parentKey => $parentLabel): ?>
                <option value="<?= (int)$parentKey ?>"
                    <?= (int)($data['parent_id'] ?? 0) === (int)$parentKey ? 'selected' : '' ?>>
                    <?= e($parentLabel) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">Родителем может быть выезд или событие. Встречу можно вложить в выезд.</div>
    </div>

    <div class="col-12">
        <div class="border rounded-3 p-3 bg-body-tertiary">
            <div class="small fw-semibold text-body-secondary text-uppercase mb-3">Событие</div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="kind">Вид события</label>
                    <select class="form-select" id="kind" name="kind">
                        <?php foreach (($kinds ?? MEETING_KINDS) as $kindKey => $kindLabel): ?>
                            <option value="<?= e($kindKey) ?>"
                                <?= ($data['kind'] ?? 'meeting') === $kindKey ? 'selected' : '' ?>>
                                <?= e($kindLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($hasChildren)): ?>
                        <div class="form-text">Есть вложенные события — вид «Встреча» недоступен, пока они не отсоединены.</div>
                    <?php endif; ?>
                </div>

                <div class="col-md-5">
                    <label class="form-label" for="meeting_type">Название события</label>
                    <input class="form-control" type="text" id="meeting_type" name="meeting_type" list="meetingTypeList"
                           maxlength="60"
                           value="<?= e($data['meeting_type'] ?? '') ?>" placeholder="Например: Встреча группы, Агапа">
                    <datalist id="meetingTypeList">
                        <?php foreach ($meetingTypes as $mt): ?>
                            <option value="<?= e($mt) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="form-text">Заголовок карточки на главной, страницы события и календаря. Если пусто — берётся тема.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="tag">Метка (для отбора)</label>
                    <input class="form-control" type="text" id="tag" name="tag" maxlength="50" list="tagList"
                           value="<?= e($data['tag'] ?? '') ?>" placeholder="Например: Пост, Паломничество, Часы. Литургия">
                    <datalist id="tagList">
                        <?php foreach ($tags as $tagOption): ?>
                            <option value="<?= e($tagOption) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="form-text">Короткая пометка-бейдж: по ней работает отбор в «Настройки → Встречи».</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="topic">Тема</label>
        <input class="form-control" type="text" id="topic" name="topic" value="<?= e($data['topic'] ?? '') ?>">
    </div>

    <div class="col-md-6">
        <label class="form-label" for="senior_user_id">Старший на встрече</label>
        <select class="form-select" id="senior_user_id" name="senior_user_id">
            <option value="">— не назначен —</option>
            <?php foreach ($seniorCandidates as $sc): ?>
                <option value="<?= (int)$sc['id'] ?>"
                    <?= (int)($data['senior_user_id'] ?? 0) === (int)$sc['id'] ? 'selected' : '' ?>>
                    <?= e(full_name($sc)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">Выбирается из очных участников встречи (включая гостей); можно не указывать.</div>
    </div>

    <div class="col-12">
        <label class="form-label">Материалы для подготовки (ссылки и тексты)</label>
        <div id="materialsRows">
            <?php foreach ($materials as $i => $item): ?>
                <div class="materials-row border rounded-3 p-2 mb-2 bg-body-tertiary">
                    <div class="row g-2 align-items-center">
                        <div class="col-6 col-md-3">
                            <select class="form-select form-select-sm mat-type" name="mat_type[]">
                                <option value="link" <?= ($item['type'] ?? '') === 'link' ? 'selected' : '' ?>>Ссылка</option>
                                <option value="text" <?= ($item['type'] ?? '') === 'text' ? 'selected' : '' ?>>Текст</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <input class="form-control form-control-sm mat-title" type="text" name="mat_title[]"
                                   placeholder="Название (необязательно)" value="<?= e($item['title'] ?? '') ?>">
                        </div>
                        <div class="col-10 col-md-4">
                            <input class="form-control form-control-sm mat-link d-block" type="url" name="mat_url[]"
                                   placeholder="https://…" value="<?= e(($item['type'] ?? '') === 'link' ? ($item['url'] ?? '') : '') ?>">
                            <textarea class="form-control form-control-sm mat-text d-none" name="mat_text[]"
                                      rows="2" placeholder="Текст материала"><?= e(($item['type'] ?? '') === 'text' ? ($item['text'] ?? '') : '') ?></textarea>
                        </div>
                        <div class="col-2 col-md-1 text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger mat-remove" title="Удалить">&times;</button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary mt-1" id="matAdd">Добавить материал</button>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="guests">Гости</label>
        <select class="form-select" id="guests" name="guests[]" multiple size="5">
            <?php if (!$guestUsers): ?>
                <option value="" disabled>Нет учётных записей с ролью «Гость»</option>
            <?php endif; ?>
            <?php foreach ($guestUsers as $gu): ?>
                <option value="<?= (int)$gu['id'] ?>"
                    <?= in_array((string)$gu['id'], $guestIds, true) ? 'selected' : '' ?>>
                    <?= e(full_name($gu)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">
            Гости выбираются из учётных записей с ролью «Гость»; можно выбрать несколько
            (с зажатой Ctrl или Shift).
        </div>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="stream_url">Ссылка на трансляцию</label>
        <input class="form-control" type="url" id="stream_url" name="stream_url"
               value="<?= e($data['stream_url'] ?? '') ?>" placeholder="https://…">
    </div>

    <div class="col-12 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Сохранить</button>
        <a class="btn btn-outline-secondary" href="<?= $isEdit ? url('meeting', ['id' => $meeting['id']]) : url('home') ?>">Отмена</a>
    </div>
</form>