<?php
$m = $meeting;
$address = address_parts($m, true);
$maps = safe_url($m['geo_link'] ?? '') ?: yandex_maps_link($m);
$materials = decode_materials($m['materials']);
$kind = meeting_kind($m);
$ancestors = $ancestors ?? [];
$children = $children ?? [];
$rolesByRole = [];
foreach ($roles as $r) {
    $rolesByRole[$r['role']][] = $r;
}
$assigned = [];
foreach ($roles as $r) {
    $assigned[$r['user_id']][$r['role']] = true;
}
$attendanceByUser = [];
foreach ($attendance as $a) {
    $attendanceByUser[$a['user_id']] = $a;
}
?>
<?php if ($ancestors): ?>
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb small mb-0">
            <?php foreach ($ancestors as $ancestor): ?>
                <li class="breadcrumb-item">
                    <a href="<?= url('meeting', ['id' => (int)$ancestor['id']]) ?>">
                        <?= e(meeting_kind_label(meeting_kind($ancestor))) ?>:
                        <?= e(meeting_title_text($ancestor)) ?>
                    </a>
                </li>
            <?php endforeach; ?>
            <li class="breadcrumb-item active" aria-current="page"><?= e(meeting_title_text($m)) ?></li>
        </ol>
    </nav>
<?php endif; ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0 d-flex align-items-center gap-2 flex-wrap">
        <?= meeting_period_label($m) ?>
        <?php if ($kind !== 'meeting'): ?>
            <span class="badge text-bg-info"><?= e(meeting_kind_label($kind)) ?></span>
        <?php endif; ?>
        <?php if ($m['tag'] !== ''): ?>
            <span class="tag-badge"><?= e($m['tag']) ?></span>
        <?php endif; ?>
    </h1>
    <?php if (Auth::can('manage_meetings')): ?>
        <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-secondary cms-btn-icon" href="<?= url('meeting_edit', ['id' => $m['id']]) ?>"
               title="Редактировать встречу" aria-label="Редактировать встречу">
                <?= ui_icon('edit') ?><span class="cms-btn-label">Изменить</span>
            </a>
            <form method="post" action="<?= url('meeting_delete') ?>" onsubmit="return confirm('Удалить встречу?');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <button class="btn btn-sm btn-outline-danger cms-btn-icon" type="submit"
                        title="Удалить встречу" aria-label="Удалить встречу">
                    <?= ui_icon('trash') ?><span class="cms-btn-label">Удалить</span>
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <?php $cardTitle = $m['meeting_type'] !== '' ? $m['meeting_type'] : $m['topic']; ?>
                <?php if ($cardTitle !== ''): ?>
                    <h2 class="h5"><?= e($cardTitle) ?></h2>
                <?php endif; ?>

                <?php if ($m['place_id']): ?>
                    <div class="mb-2">
                        <?php if ($address): ?>
                            <div class="fw-semibold">Место проведения</div>
                            <div><?= e(implode(', ', $address)) ?></div>
                        <?php endif; ?>
                        <?php if (trim((string)($m['place_note'] ?? '')) !== ''): ?>
                            <div class="small text-body-secondary mt-1 cms-place-note"><?= nl2br(e((string)$m['place_note'])) ?></div>
                        <?php endif; ?>
                        <?php $widget = yandex_map_widget($m); ?>
                        <?php $hasPhotos = !empty($placePhotos); ?>
                        <?php if ($widget !== '' || $hasPhotos): ?>
                            <div class="cms-place-media mt-2">
                                <?php if ($widget !== ''): ?>
                                    <div class="cms-place-map">
                                        <iframe src="<?= e($widget) ?>" class="cms-mini-map" loading="lazy"
                                                title="Карта" allowfullscreen></iframe>
                                        <div class="small mt-1">
                                            <a href="<?= e($maps) ?>" target="_blank" rel="noopener" class="text-decoration-none">Открыть карту</a>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasPhotos): ?>
                                    <div class="cms-place-photos">
                                        <?php foreach ($placePhotos as $ph): ?>
                                            <?php $photoUrl = base_url() . '/' . UPLOAD_URL . '/' . $ph['file_path']; ?>
                                            <a class="cms-place-photo" href="<?= e($photoUrl) ?>"
                                               data-lightbox="<?= e($photoUrl) ?>"
                                               title="Фотография места">
                                                <img src="<?= e($photoUrl) ?>" alt="Фотография места" loading="lazy">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($maps !== ''): ?>
                            <a href="<?= e($maps) ?>" target="_blank" rel="noopener" class="text-decoration-none">Показать на карте</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (meeting_is_multi_day($m)): ?>
                    <div class="mb-2">
                        <span class="text-body-secondary">Начало:</span>
                        <span class="fw-semibold"><?= e(date('d.m.Y H:i', strtotime((string)$m['date']))) ?></span>
                        <span class="text-body-secondary ms-2">Окончание:</span>
                        <span class="fw-semibold"><?= e(date('d.m.Y H:i', meeting_calendar_end_ts($m))) ?></span>
                        <span class="text-body-secondary ms-2">
                            (<?= (int)meeting_days_count($m) ?> <?= e(plural_ru(meeting_days_count($m), 'день', 'дня', 'дней')) ?>)
                        </span>
                    </div>
                <?php else: ?>
                    <div class="mb-2">
                        <span class="text-body-secondary">Время начала:</span>
                        <span class="fw-semibold"><?= e(date('H:i', strtotime((string)$m['date']))) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($m['meeting_type'] !== '' && $m['topic'] !== ''): ?>
                    <div class="mt-2 small"><span class="text-body-secondary">Тема:</span> <?= e($m['topic']) ?></div>
                <?php endif; ?>

                <?php partial('materials_list', ['meeting' => $m]); ?>

                <?php if ($guestNames): ?>
                    <div class="mt-2"><span class="text-body-secondary">Гости:</span> <?= e(implode(', ', $guestNames)) ?></div>
                <?php endif; ?>

                <div class="mt-2">
                    <span class="text-body-secondary">Участников:</span> <?= (int)$participantsCount ?>
                </div>

                <?php if (($m['senior_name'] ?? '') !== ''): ?>
                    <div class="mt-2">
                        <span class="text-body-secondary">Старший на встрече:</span>
                        <?= user_link([
                            'id' => (int)($m['senior_user_id'] ?? 0),
                            'address_term' => $m['senior_term'] ?: 'брат',
                            'name' => $m['senior_name'],
                        ]) ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <?php $serviceType = meeting_service_type($m); ?>
                    <?php if ($serviceType === 'liturgy'): ?>
                        <a class="btn btn-outline-primary cms-btn-icon" href="<?= url('liturgy', ['meeting_id' => $m['id']]) ?>"
                           title="Текст Литургии" aria-label="Текст Литургии">
                            <?= ui_icon('book') ?><span class="cms-btn-label">Литургия</span>
                        </a>
                    <?php else: ?>
                        <a class="btn btn-outline-primary cms-btn-icon" href="<?= url('vespers', ['meeting_id' => $m['id']]) ?>"
                           title="Вечерня братским чином" aria-label="Вечерня братским чином">
                            <?= ui_icon('book') ?><span class="cms-btn-label">Вечерня братским чином</span>
                        </a>
                    <?php endif; ?>
                    <?php $streamLink = meeting_stream_url($m); ?>
                    <?php if ($streamLink !== ''): ?>
                        <?php $streamCommon = meeting_stream_is_common($m); ?>
                        <a class="btn btn-outline-danger cms-btn-icon" href="<?= e($streamLink) ?>" target="_blank" rel="noopener"
                           title="<?= $streamCommon ? 'Подключиться к общей трансляции (ссылка из настроек)' : 'Смотреть трансляцию' ?>"
                           aria-label="<?= $streamCommon ? 'Подключиться к общей трансляции' : 'Смотреть трансляцию' ?>">
                            <?= ui_icon('video') ?><span class="cms-btn-label"><?= $streamCommon ? 'Подключиться к трансляции' : 'Смотреть трансляцию' ?></span>
                        </a>
                    <?php endif; ?>
                    <?php partial('calendar_menu', ['meeting' => $m]); ?>
                </div>
            </div>
        </div>

        <?php if (meeting_can_have_children($kind)): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-semibold">Вложенные события</span>
                    <?php if (Auth::can('manage_meetings')): ?>
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= url('meeting_edit', ['parent_id' => (int)$m['id']]) ?>">Добавить вложенное</a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!$children): ?>
                        <p class="text-body-secondary small mb-0">Вложенных событий пока нет.</p>
                    <?php else: ?>
                        <ul class="list-unstyled mb-0">
                            <?php $lastChild = count($children) - 1; ?>
                            <?php foreach ($children as $childIndex => $child): ?>
                                <li class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2<?= (int)$childIndex === $lastChild ? ' pb-0' : ' border-bottom' ?>">
                                    <span>
                                        <span class="badge text-bg-light text-uppercase small"><?= e(meeting_kind_label(meeting_kind($child))) ?></span>
                                        <a href="<?= url('meeting', ['id' => (int)$child['id']]) ?>" class="text-decoration-none">
                                            <?= e(date('d.m.Y H:i', strtotime((string)$child['date']))) ?>
                                            — <?= e(meeting_title_text($child)) ?>
                                        </a>
                                    </span>
                                    <?php if (($child['tag'] ?? '') !== ''): ?>
                                        <span class="tag-badge"><?= e($child['tag']) ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm mb-4" id="note">
            <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Конспект встречи</span>
                <?php if ($myNote): ?>
                    <span class="badge <?= $myNote['visibility'] === 'public' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= $myNote['visibility'] === 'public' ? 'доступен всем' : 'личный' ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($canWriteNotes): ?>
                    <form method="post" action="<?= url('note_save') ?>" enctype="multipart/form-data" data-ajax-navigate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
                        <?php $noteEditorHtml = note_html($myNote ?? ['body' => '', 'format' => 'text']); ?>
                        <div class="mb-2">
                            <?php partial('editor', [
                                'editorId' => 'noteEditor',
                                'inputId' => 'noteBody',
                                'fieldName' => 'body',
                                'html' => $noteEditorHtml,
                                'label' => 'Текст конспекта',
                                'placeholder' => 'Текст конспекта: мысли, цитаты, ссылки…',
                            ]); ?>
                        </div>

                        <div class="d-flex flex-wrap gap-3 mb-2">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="visibility" id="note_private" value="private"
                                       <?= ($myNote['visibility'] ?? 'private') !== 'public' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="note_private">Личный — вижу только я</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="visibility" id="note_public" value="public"
                                       <?= ($myNote['visibility'] ?? '') === 'public' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="note_public">Доступен всем участникам</label>
                            </div>
                        </div>

                        <?php if ($myNoteFiles): ?>
                            <div class="cms-note-files mb-2">
                                <?php foreach ($myNoteFiles as $f): ?>
                                    <div class="cms-note-file<?= $f['kind'] === 'audio' ? ' cms-note-file-audio' : '' ?>">
                                        <?php if ($f['kind'] === 'image'): ?>
                                            <a class="cms-note-thumb" href="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"
                                               data-lightbox="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>">
                                                <img src="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"
                                                     alt="Изображение конспекта" loading="lazy">
                                            </a>
                                        <?php elseif ($f['kind'] === 'pdf'): ?>
                                            <a class="cms-note-pdf" href="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"
                                               target="_blank" rel="noopener" title="Открыть PDF">
                                                <?= ui_icon('file') ?><span>PDF</span>
                                            </a>
                                        <?php else: ?>
                                            <audio class="cms-note-audio" controls preload="none"
                                                   src="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"></audio>
                                        <?php endif; ?>
                                        <span class="cms-note-file-del">
                                            <button class="btn btn-sm btn-danger" type="submit"
                                                    form="note-file-del-<?= (int)$f['id'] ?>"
                                                    title="Удалить файл" aria-label="Удалить файл">&times;</button>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="row g-3 align-items-end">
                            <div class="col-md-6">
                                <label class="form-label small" for="note_files">Изображения, PDF и звук</label>
                                <input class="form-control form-control-sm" type="file" id="note_files" name="files[]"
                                       accept="image/*,audio/*,application/pdf,.pdf" multiple
                                       data-max-image="<?= (int)NOTE_MAX_IMAGE ?>"
                                       data-max-audio="<?= (int)NOTE_MAX_AUDIO ?>"
                                       data-max-pdf="<?= (int)NOTE_MAX_PDF ?>">
                                <div class="form-text">До 5 файлов: изображения до 10 МБ, PDF и звук до 20 МБ</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small d-block">Записать звук</label>
                                <input class="d-none" type="file" id="note_audio" name="audio" accept="audio/*"
                                       data-max-image="<?= (int)NOTE_MAX_IMAGE ?>"
                                       data-max-audio="<?= (int)NOTE_MAX_AUDIO ?>">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <button class="btn btn-sm btn-outline-danger cms-btn-icon" type="button" id="noteRecStart"
                                            title="Начать запись" aria-label="Начать запись">
                                        <?= ui_icon('mic') ?><span class="cms-btn-label">Записать</span>
                                    </button>
                                    <button class="btn btn-sm btn-outline-secondary cms-btn-icon" type="button" id="noteRecStop"
                                            disabled title="Остановить запись" aria-label="Остановить запись">
                                        <?= ui_icon('stop') ?><span class="cms-btn-label">Стоп</span>
                                    </button>
                                    <span class="small text-body-secondary" id="noteRecStatus"></span>
                                </div>
                            </div>
                        </div>

                        <div class="cms-upload-progress d-none mb-2" data-upload-progress>
                            <div class="d-flex justify-content-between small text-body-secondary mb-1">
                                <span data-upload-label>Отправка…</span>
                                <span data-upload-percent>0%</span>
                            </div>
                            <div class="progress" role="progressbar" aria-label="Отправка файлов"
                                 aria-valuemin="0" aria-valuemax="100" style="height:.5rem;">
                                <div class="progress-bar progress-bar-striped progress-bar-animated"
                                     style="width:0%"></div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button class="btn btn-primary cms-btn-icon" type="submit" title="Сохранить конспект">
                                <?= ui_icon('check') ?><span class="cms-btn-label">Сохранить конспект</span>
                            </button>
                            <?php if ($myNote): ?>
                                <button class="btn btn-outline-danger cms-btn-icon" type="submit"
                                        formaction="<?= url('note_delete') ?>" formnovalidate
                                        onclick="return confirm('Удалить конспект целиком вместе с файлами?');"
                                        title="Удалить конспект">
                                    <?= ui_icon('trash') ?><span class="cms-btn-label">Удалить</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php
                    // Формы удаления файлов конспекта вынесены из формы сохранения:
                    // вложенные <form> недопустимы, иначе «×» сохраняла бы конспект.
                    ?>
                    <?php foreach ($myNoteFiles as $f): ?>
                        <form method="post" action="<?= url('note_file_delete') ?>"
                              id="note-file-del-<?= (int)$f['id'] ?>" class="d-none"
                              onsubmit="return confirm('Удалить файл?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                        </form>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-body-secondary small mb-0">Конспекты могут вести участники группы.</p>
                <?php endif; ?>

                <?php if ($publicNotes): ?>
                    <hr>
                    <div class="fw-semibold small mb-3">Конспекты участников</div>
                    <?php foreach ($publicNotes as $pn): ?>
                        <div class="cms-note-public mb-3">
                            <div class="d-flex flex-wrap justify-content-between gap-2 small text-body-secondary">
                                <span class="fw-semibold"><?= user_link([
                                    'id' => (int)($pn['user_id'] ?? 0),
                                    'address_term' => $pn['address_term'] ?? '',
                                    'name' => $pn['name'] ?? '',
                                ]) ?></span>
                                <span><?= e(date('d.m.Y H:i', strtotime($pn['updated_at']))) ?></span>
                            </div>
                            <?php if (!note_is_empty((string)$pn['body'], (string)($pn['format'] ?? 'text'))): ?>
                                <div class="mt-1 cms-note-text"><?= note_html($pn) ?></div>
                            <?php endif; ?>
                            <?php if ($pn['files']): ?>
                                <div class="cms-note-files mt-2">
                                    <?php foreach ($pn['files'] as $f): ?>
                                        <?php if ($f['kind'] === 'image'): ?>
                                            <a class="cms-note-thumb" href="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"
                                               data-lightbox="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>">
                                                <img src="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"
                                                     alt="Изображение конспекта" loading="lazy">
                                            </a>
                                        <?php elseif ($f['kind'] === 'pdf'): ?>
                                            <a class="cms-note-pdf" href="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"
                                               target="_blank" rel="noopener" title="Открыть PDF">
                                                <?= ui_icon('file') ?><span>PDF</span>
                                            </a>
                                        <?php else: ?>
                                            <audio class="cms-note-audio" controls preload="none"
                                                   src="<?= e(url('note_file', ['id' => (int)$f['id']])) ?>"></audio>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $clTotal = 0;
        $clDone = 0;
        foreach (MEETING_CHECKLIST as $clItems) {
            foreach (array_keys($clItems) as $clKey) {
                $clTotal++;
                if (!empty($checklist[$clKey]['checked'])) {
                    $clDone++;
                }
            }
        }
        ?>
        <div class="card shadow-sm mb-4" id="checklist">
            <div class="card-header p-0">
                <button class="btn btn-link d-flex flex-wrap justify-content-between align-items-center gap-2 w-100 text-start text-decoration-none py-2 px-3"
                        type="button" data-bs-toggle="collapse" data-bs-target="#checklistBody"
                        aria-expanded="false" aria-controls="checklistBody">
                    <span class="fw-semibold">Чеклист подготовки</span>
                    <span class="small text-body-secondary" id="checklistProgress">Готово: <?= $clDone ?> из <?= $clTotal ?></span>
                </button>
            </div>
            <div class="collapse" id="checklistBody">
                <div class="card-body">
                <?php if (Auth::can('mark_attendance')): ?>
                    <form method="post" action="<?= url('checklist_save') ?>" data-ajax-update="#checklistProgress">
                        <?= csrf_field() ?>
                        <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
                        <?php foreach (MEETING_CHECKLIST as $clGroup => $clItems): ?>
                            <h6 class="fw-semibold text-primary mt-2 mb-2"><?= e($clGroup) ?></h6>
                            <?php foreach ($clItems as $clKey => $clLabel): ?>
                                <?php $cl = $checklist[$clKey] ?? ['checked' => 0, 'comment' => '']; ?>
                                <div class="row g-1 align-items-center mb-1">
                                    <div class="col-12 col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="items[<?= e($clKey) ?>]"
                                                   value="1" id="cl-<?= e($clKey) ?>" <?= $cl['checked'] ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="cl-<?= e($clKey) ?>"><?= e($clLabel) ?></label>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <input class="form-control form-control-sm" type="text"
                                               name="comments[<?= e($clKey) ?>]" value="<?= e($cl['comment']) ?>"
                                               placeholder="Комментарий">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        <button class="btn btn-primary mt-3" type="submit">Сохранить чеклист</button>
                    </form>
                <?php else: ?>
                    <?php foreach (MEETING_CHECKLIST as $clGroup => $clItems): ?>
                        <h6 class="fw-semibold text-primary mt-2 mb-2"><?= e($clGroup) ?></h6>
                        <?php foreach ($clItems as $clKey => $clLabel): ?>
                            <?php $cl = $checklist[$clKey] ?? ['checked' => 0, 'comment' => '']; ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" disabled <?= $cl['checked'] ? 'checked' : '' ?>>
                                <label class="form-check-label">
                                    <?= e($clLabel) ?>
                                    <?php if ($cl['comment'] !== ''): ?>
                                        <span class="text-body-secondary small">— <?= e($cl['comment']) ?></span>
                                    <?php endif; ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($rolesByRole): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Роли на встречу</div>
                <div class="card-body">
                    <?php foreach (MEETING_ROLES as $roleName): ?>
                        <?php if (empty($rolesByRole[$roleName])): continue; endif; ?>
                        <div class="mb-2">
                            <div class="small fw-semibold text-primary"><?= e(role_label($roleName)) ?></div>
                            <div class="small">
                                <?php
                                $rolePeople = [];
                                foreach ($rolesByRole[$roleName] as $person) {
                                    $rolePeople[] = user_link([
                                        'id' => (int)$person['user_id'],
                                        'address_term' => $person['address_term'],
                                        'name' => $person['name'],
                                    ]);
                                }
                                echo implode(', ', $rolePeople);
                                ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php
        // Отметившихся видят все участники; причину, время отметки и список
        // неотметившихся — только Старший, Помощник и Администратор.
        $canViewAttendance = Auth::can('view_attendance');
        $marked = array_values(array_filter($attendance, fn($a) => $a['status'] !== ''));
        $unmarked = array_values(array_filter($attendance, fn($a) => $a['status'] === ''));
        $stLabels = ['present' => 'Очно', 'online' => 'Онлайн', 'absent' => 'Отсутствует', 'undecided' => 'Пока под вопросом'];
        ?>
        <div class="card shadow-sm mb-4" id="attendance">
            <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Явка участников</span>
                <?php if ($canViewAttendance): ?>
                    <span class="small text-body-secondary">Очно: <?= (int)$presentCount ?></span>
                <?php elseif ($marked): ?>
                    <span class="small text-body-secondary">Отметок: <?= count($marked) ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                        <tr>
                            <th>Участник</th>
                            <th>Статус</th>
                            <?php if ($canViewAttendance): ?>
                                <th>Причина</th>
                                <th class="text-end">Время</th>
                            <?php endif; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!$marked): ?>
                            <tr>
                                <td colspan="<?= $canViewAttendance ? 4 : 2 ?>" class="text-body-secondary small">
                                    Пока никто не отметился
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($marked as $a): ?>
                            <tr>
                                <td class="small"><?= user_link(['id' => (int)$a['user_id'], 'address_term' => $a['address_term'], 'name' => $a['name']]) ?></td>
                                <td><span class="badge <?= attendance_badge_class($a['status']) ?>"><?= $stLabels[$a['status']] ?? '' ?></span></td>
                                <?php if ($canViewAttendance): ?>
                                    <td class="small text-body-secondary"><?= e($a['reason']) ?></td>
                                    <?php $markedTime = utc_date_short_display($a['updated_at'] ?? ''); ?>
                                    <td class="small text-nowrap text-end"><?= $markedTime !== '' ? e($markedTime) : '—' ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($canViewAttendance && $unmarked): ?>
                    <div class="mt-2">
                        <button class="btn btn-sm btn-outline-secondary" type="button"
                                data-bs-toggle="collapse" data-bs-target="#attendanceUnmarked"
                                aria-expanded="false" aria-controls="attendanceUnmarked">
                            Не отметились (<?= count($unmarked) ?>)
                        </button>
                        <div class="collapse mt-2" id="attendanceUnmarked">
                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                    <tr>
                                        <th>Участник</th>
                                        <th>Статус</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($unmarked as $a): ?>
                                        <tr>
                                            <td class="small"><?= user_link(['id' => (int)$a['user_id'], 'address_term' => $a['address_term'], 'name' => $a['name']]) ?></td>
                                            <td><span class="badge text-bg-secondary">Не отметился</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (Auth::can('mark_attendance')): ?>
                        <hr>
                        <div class="fw-semibold small mb-2">Моя отметка</div>
                        <?php $me = $myAttendance; ?>
                        <form method="post" action="<?= url('attendance_save') ?>" data-ajax-update="#attendance">
                            <?= csrf_field() ?>
                            <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
                            <?php if (Auth::can('view_attendance')): ?>
                                <div class="mb-3">
                                    <label class="form-label small mb-1" for="att_user">Участник</label>
                                    <select class="form-select form-select-sm" id="att_user" name="user_id">
                                        <?php foreach ($attendance as $au): ?>
                                            <option value="<?= (int)$au['user_id'] ?>"
                                                    data-status="<?= e(($au['status'] ?? '') !== '' ? $au['status'] : 'present') ?>"
                                                    data-reason="<?= e($au['reason'] ?? '') ?>"
                                                    <?= (int)$au['user_id'] === (int)Auth::id() ? 'selected' : '' ?>>
                                                <?= e(full_name($au)) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <div class="row g-3 align-items-end">
                                <div class="col-md-6">
                                    <div class="d-flex flex-column gap-2">
                                        <?php foreach (ATTENDANCE_STATUSES as $value => $label): ?>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="status" id="st-<?= $value ?>"
                                                       value="<?= $value ?>"
                                                        <?= ($me['status'] ?: 'present') === $value ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="st-<?= $value ?>"><?= e($label) ?></label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="attendance_reason">
                                        Причина (обязательна при отсутствии)
                                    </label>
                                    <textarea class="form-control" id="attendance_reason" name="reason" rows="2"
                                              <?php $reasonNeeded = ($me['status'] ?: 'present') === 'absent'; ?>
                                              placeholder="<?= $reasonNeeded ? 'Обязательно укажите причину' : '' ?>"
                                              <?= $reasonNeeded ? 'required' : '' ?>><?= e($me['reason'] ?? '') ?></textarea>
                                </div>
                                <div class="col-12">
                                    <button class="btn btn-primary" type="submit">Сохранить отметку</button>
                                </div>
                            </div>
                        </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if (Auth::can('view_attendance')): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header p-0">
                    <button class="btn btn-link w-100 text-start text-decoration-none py-2 px-3 fw-semibold"
                            type="button" data-bs-toggle="collapse" data-bs-target="#rolesBody"
                            aria-expanded="false" aria-controls="rolesBody">Распределить роли</button>
                </div>
                <div class="collapse" id="rolesBody">
                    <div class="card-body">
                    <form method="post" action="<?= url('roles_save') ?>" data-no-ajax>
                        <?= csrf_field() ?>
                        <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-2 roles-matrix">
                                <thead>
                                <tr>
                                    <th>Участник</th>
                                    <?php foreach (MEETING_ROLES as $roleName): ?>
                                        <th class="text-center small" data-bs-toggle="tooltip" title="<?= e(role_label($roleName)) ?>">
                                            <span class="d-none d-xl-inline"><?= e(role_label($roleName)) ?></span>
                                            <span class="d-xl-none"><?= e(short_role($roleName)) ?></span>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($activeUsers as $u): ?>
                                    <tr>
                                        <td class="small"><?= e(user_short($u)) ?></td>
                                        <?php foreach (MEETING_ROLES as $roleName): ?>
                                            <td class="text-center">
                                                <input class="form-check-input" type="checkbox"
                                                       name="roles[<?= (int)$u['id'] ?>][]" value="<?= e($roleName) ?>"
                                                       <?= !empty($assigned[$u['id']][$roleName]) ? 'checked' : '' ?>>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Сохранить роли</button>
                    </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (Setting::financeEnabled() && Auth::can('add_expense')): ?>
            <div class="card shadow-sm mb-4" id="expenses">
                <div class="card-header p-0">
                    <button class="btn btn-link d-flex flex-wrap justify-content-between align-items-center gap-2 w-100 text-start text-decoration-none py-2 px-3"
                            type="button" data-bs-toggle="collapse" data-bs-target="#expensesBody"
                            aria-expanded="false" aria-controls="expensesBody">
                        <span class="fw-semibold"><?= Auth::can('view_expenses') ? 'Расходы по встрече' : 'Мои расходы по встрече' ?></span>
                        <span class="badge text-bg-light border">итого: <?= money($expensesTotal) ?></span>
                    </button>
                </div>
                <div class="collapse" id="expensesBody">
                    <div class="card-body">
                        <?php if ($expenses): ?>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm align-middle">
                                    <thead>
                                    <tr>
                                        <th>Кто</th>
                                        <th>Сумма</th>
                                        <th>Статья</th>
                                        <th>Описание</th>
                                        <th class="text-end">Дата</th>
                                        <th></th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($expenses as $exp): ?>
                                        <tr>
                                            <td><?= user_link(['id' => (int)$exp['user_id'], 'address_term' => $exp['address_term'], 'name' => $exp['name']]) ?></td>
                                            <td class="fw-semibold"><?= money($exp['amount']) ?></td>
                                            <td class="small"><?= e($exp['article'] ?? '') !== '' ? '<span class="badge text-bg-light border">' . e($exp['article']) . '</span>' : '—' ?></td>
                                            <td><?= e($exp['description']) ?></td>
                                            <td class="text-body-secondary small text-end"><?= e(date('d.m.Y', strtotime($exp['created_at']))) ?></td>
                                            <td class="text-end">
                                                <?php if ((int)$exp['user_id'] === Auth::id() || Auth::can('view_expenses')): ?>
                                                    <form method="post" action="<?= url('expense_delete') ?>"
                                                          onsubmit="return confirm('Удалить запись о расходе?');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= (int)$exp['id'] ?>">
                                                        <button class="btn btn-sm btn-outline-danger" type="submit">Удалить</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-body-secondary small">Записей о расходах пока нет.</p>
                        <?php endif; ?>

                        <form method="post" action="<?= url('expense_add') ?>" class="row g-2" data-ajax-update="#expenses">
                            <?= csrf_field() ?>
                            <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
                            <div class="col-md-3">
                                <input class="form-control" type="text" name="amount" placeholder="Сумма, ₽" required inputmode="decimal">
                            </div>
                            <div class="col-md-6">
                                <input class="form-control" type="text" name="description" placeholder="На что потрачено">
                            </div>
                            <div class="col-md-3 d-grid">
                                <button class="btn btn-outline-primary" type="submit">Записать</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>