<?php
$isDone = $step === 'done';
$stepNum = $isDone ? 5 : (int)$step;
$stepLabels = [
    1 => 'О группе',
    2 => 'Старший',
    3 => 'Регистрация',
    4 => 'Настройки',
    5 => 'Проверка',
];
$seniorChoiceCreate = ($data['senior_choice'] ?? 'create') === 'create';
$autoSchedule = is_array($data['meetings_auto_schedule'] ?? null) ? $data['meetings_auto_schedule'] : [];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0"><?= $isDone ? 'Группа создана' : 'Мастер: регистрация и настройка группы' ?></h1>
        <?php if (!$isDone): ?>
            <div class="small text-body-secondary">Пять коротких шагов — и группа готова к работе</div>
        <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-outline-info" href="<?= url('admin_guide') ?>">Руководство администратора</a>
        <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin', ['tab' => 'groups']) ?>">← К группам</a>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($isDone): ?>
    <?php
    $joinLink = (string)($result['join_url'] ?? '');
    $seniorInfo = $senior
        ? full_name($senior) . ' (' . ($senior['email'] !== '' ? $senior['email'] : $senior['login']) . ')'
        : '';
    ?>
    <div class="card shadow-sm">
        <div class="card-header fw-semibold text-success">
            Группа «<?= e((string)($group['name'] ?? '')) ?>» создана
        </div>
        <div class="card-body">
            <div class="row g-3 align-items-center">
                <div class="col-lg-7">
                    <div class="mb-2"><span class="text-body-secondary">Название:</span>
                        <strong><?= e((string)($group['name'] ?? '')) ?></strong>
                        <?php if (!empty($group['is_active'])): ?>
                            <span class="badge text-bg-success ms-1">Активна</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary ms-1">Не активна</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($senior): ?>
                        <div class="mb-2"><span class="text-body-secondary">Старший группы:</span>
                            <strong><?= e($seniorInfo) ?></strong>
                            <span class="badge text-bg-primary ms-1">Старший</span>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning py-2 small mb-2">
                            Старший группы пока не назначен. Попросите Старшего зарегистрироваться по ссылке,
                            подтвердите заявку и назначьте его в карточке группы.
                        </div>
                    <?php endif; ?>
                    <div class="small text-body-secondary mb-1">Ссылка-приглашение для новых участников:</div>
                    <div class="input-group">
                        <input class="form-control font-monospace" type="text" id="joinLink" readonly
                               value="<?= e($joinLink) ?>">
                        <button class="btn btn-outline-secondary" type="button" id="copyJoin">Скопировать</button>
                    </div>
                    <div class="form-text">
                        Код группы: <code><?= e((string)($group['join_code'] ?? '')) ?></code>.
                        Участник заполнит заявку, после чего её нужно подтвердить в «Администрирование → Заявки»
                        или в «Настройки → Пользователи» у Старшего группы.
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="small text-body-secondary mb-1">Осталось настроить:</div>
                    <ul class="small mb-0">
                        <li>отправьте ссылку будущим участникам;</li>
                        <li>подтвердите заявки и при необходимости назначьте Старшего;</li>
                        <li>проверьте расписание автосоздания встреч и ссылку на трансляцию в карточке группы.</li>
                    </ul>
                </div>
            </div>
            <hr>
            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="<?= url('admin_group_select') ?>" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="group_id" value="<?= (int)($group['id'] ?? 0) ?>">
                    <button class="btn btn-primary" type="submit">Открыть группу</button>
                </form>
                <?php if (!empty($group['id'])): ?>
                    <a class="btn btn-outline-secondary" href="<?= url('admin_group_edit', ['id' => (int)$group['id']]) ?>">
                        Карточка группы
                    </a>
                <?php endif; ?>
                <a class="btn btn-outline-primary" href="<?= url('admin_group_wizard') ?>">Создать ещё группу</a>
                <a class="btn btn-outline-secondary" href="<?= url('admin', ['tab' => 'groups']) ?>">К администрированию</a>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var btn = document.getElementById('copyJoin');
        var input = document.getElementById('joinLink');
        if (!btn || !input) { return; }
        btn.addEventListener('click', function () {
            input.select();
            var done = false;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(function () {}, function () {});
                done = true;
            }
            if (!done) {
                try { document.execCommand('copy'); } catch (e) {}
            }
            var old = btn.textContent;
            btn.textContent = 'Скопировано';
            setTimeout(function () { btn.textContent = old; }, 1800);
        });
    })();
    </script>
<?php else: ?>
    <ol class="list-unstyled d-flex flex-wrap gap-2 gap-md-3 mb-4 wizard-steps">
        <?php foreach ($stepLabels as $num => $label): ?>
            <li class="d-flex align-items-center gap-2 <?= $num < $stepNum ? 'text-body-secondary' : ($num === $stepNum ? 'fw-semibold' : 'text-body-tertiary') ?>">
                <span class="badge rounded-pill <?= $num < $stepNum ? 'text-bg-success' : ($num === $stepNum ? 'text-bg-primary' : 'text-bg-light border') ?>">
                    <?= $num < $stepNum ? '✓' : $num ?>
                </span>
                <span class="small"><?= e($label) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>

    <form method="post" action="<?= url('admin_group_wizard_save') ?>" class="row g-3" data-no-ajax>
        <?= csrf_field() ?>
        <input type="hidden" name="step" value="<?= $stepNum ?>">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    <?php if ($stepNum === 1): ?>
                        <h2 class="h5 mb-3">Шаг 1. Название группы</h2>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="wiz_name">Название группы</label>
                                <input class="form-control" type="text" id="wiz_name" name="name" required
                                       maxlength="100" autofocus value="<?= e((string)($data['name'] ?? '')) ?>"
                                       placeholder="Например: Группа Казань">
                                <div class="form-text">
                                    Показывается в шапке и заголовке страниц группы — участники всегда видят,
                                    в какой группе они находятся.
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-block">Статус группы</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="wiz_active"
                                           name="is_active" value="1" <?= !empty($data['is_active']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="wiz_active">Активна</label>
                                </div>
                                <div class="form-text">Неактивная группа не пускает участников на сайт.</div>
                            </div>
                        </div>
                    <?php elseif ($stepNum === 2): ?>
                        <h2 class="h5 mb-3">Шаг 2. Старший группы</h2>
                        <p class="small text-body-secondary">
                            У группы один Старший: он управляет участниками, местами, встречами и настройками
                            своей группы. Можно создать его сейчас или назначить позже.
                        </p>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="senior_choice" id="senior_create"
                                       value="create" <?= $seniorChoiceCreate ? 'checked' : '' ?>>
                                <label class="form-check-label" for="senior_create">Создать учётную запись Старшего сейчас</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="senior_choice" id="senior_none"
                                       value="none" <?= !$seniorChoiceCreate ? 'checked' : '' ?>>
                                <label class="form-check-label" for="senior_none">Пропустить — назначу позже</label>
                            </div>
                        </div>
                        <div id="seniorFields" class="row g-3 <?= $seniorChoiceCreate ? '' : 'd-none' ?>">
                            <div class="col-md-6">
                                <label class="form-label" for="wiz_senior_address">Обращение</label>
                                <select class="form-select" id="wiz_senior_address" name="senior_address_term">
                                    <?php foreach (ADDRESS_TERMS as $term): ?>
                                        <option value="<?= e($term) ?>"
                                            <?= ($data['senior_address_term'] ?? 'брат') === $term ? 'selected' : '' ?>>
                                            <?= e($term) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="wiz_senior_name">Имя Старшего</label>
                                <input class="form-control" type="text" id="wiz_senior_name" name="senior_name"
                                       value="<?= e((string)($data['senior_name'] ?? '')) ?>" placeholder="Например: Иван">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="wiz_senior_email">Email (он же логин)</label>
                                <input class="form-control" type="email" id="wiz_senior_email" name="senior_email"
                                       value="<?= e((string)($data['senior_email'] ?? '')) ?>" autocomplete="off">
                                <div class="form-text">На этот email Старший сможет восстановить пароль.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="wiz_senior_password">Пароль</label>
                                <input class="form-control" type="password" id="wiz_senior_password" name="senior_password"
                                       minlength="6" autocomplete="new-password">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="wiz_senior_password2">Повторите пароль</label>
                                <input class="form-control" type="password" id="wiz_senior_password2"
                                       name="senior_password_confirm" minlength="6" autocomplete="new-password">
                            </div>
                            <div class="col-12">
                                <div class="alert alert-light border small mb-0">
                                    Старший сразу сможет войти под указанным email и паролем, передайте ему пароль
                                    после создания группы.
                                </div>
                            </div>
                        </div>
                    <?php elseif ($stepNum === 3): ?>
                        <h2 class="h5 mb-3">Шаг 3. Регистрация участников</h2>
                        <div class="form-check form-switch mb-2">
                            <input type="hidden" name="registration_open" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="wiz_reg"
                                   name="registration_open" value="1"
                                   <?= !empty($data['registration_open']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="wiz_reg">Разрешить регистрацию по ссылке-приглашению</label>
                        </div>
                        <p class="small text-body-secondary mb-0">
                            После создания группы появится ссылка вида «…/index.php?p=register&amp;code=…».
                            Отправьте её участникам: они заполнят форму (имя, email, телефон, пароль, согласие на
                            обработку ПД), а вы или Старший подтвердите заявку. До подтверждения войти нельзя.
                            Ссылку можно будет отключить или перегенерировать в карточке группы.
                        </p>
                    <?php elseif ($stepNum === 4): ?>
                        <h2 class="h5 mb-3">Шаг 4. Настройки группы</h2>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="wiz_stream">Ссылка на трансляцию</label>
                                <input class="form-control" type="url" id="wiz_stream" name="stream_url"
                                       value="<?= e((string)($data['stream_url'] ?? '')) ?>" placeholder="https://">
                                <div class="form-text">Общая для встреч группы, где не указана своя ссылка. Можно оставить пустой.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-block">Финансы</label>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="finance_enabled" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="wiz_fin"
                                           name="finance_enabled" value="1"
                                           <?= !empty($data['finance_enabled']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="wiz_fin">Раздел «Казна» включён</label>
                                </div>
                                <div class="form-text">Можно изменить позже в настройках группы.</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="wiz_mode">Подсчёт участников встреч</label>
                                <select class="form-select" id="wiz_mode" name="participants_count_mode">
                                    <option value="present" <?= ($data['participants_count_mode'] ?? '') === 'present' ? 'selected' : '' ?>>
                                        Все отсутствуют: очно отметившиеся + гости
                                    </option>
                                    <option value="all" <?= ($data['participants_count_mode'] ?? '') === 'all' ? 'selected' : '' ?>>
                                        Все присутствуют: все участники + гости − отсутствующие, онлайн и «Пока под вопросом»
                                    </option>
                                </select>
                                <div class="form-text">Подробнее — в руководстве и справке.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="wiz_week_start">Первый день недели</label>
                                <select class="form-select" id="wiz_week_start" name="week_starts_on">
                                    <option value="mon" <?= ($data['week_starts_on'] ?? '') === 'mon' ? 'selected' : '' ?>>Понедельник</option>
                                    <option value="sun" <?= ($data['week_starts_on'] ?? '') === 'sun' ? 'selected' : '' ?>>Воскресенье</option>
                                </select>
                                <div class="form-text">Начало строк-недель в календаре на главной (мобильная вёрстка).</div>
                            </div>
                        </div>
                        <hr>
                        <div class="form-check form-switch mb-3">
                            <input type="hidden" name="meetings_auto_enabled" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="wiz_auto"
                                   name="meetings_auto_enabled" value="1"
                                   <?= !empty($data['meetings_auto_enabled']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="wiz_auto">Автоматически создавать встречи по расписанию</label>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 auto-meetings-table">
                                <thead>
                                <tr>
                                    <th scope="col" style="width: 8rem;">День</th>
                                    <th scope="col">Время встречи</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach (($weekdayLabels ?? []) as $weekdayNum => $weekdayLabel): ?>
                                    <?php $dayOn = isset($autoSchedule[$weekdayNum]); ?>
                                    <tr>
                                        <td>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox"
                                                       id="wiz_auto_day_<?= (int)$weekdayNum ?>" name="meetings_auto_days[]"
                                                       value="<?= (int)$weekdayNum ?>" <?= $dayOn ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="wiz_auto_day_<?= (int)$weekdayNum ?>">
                                                    <?= e($weekdayLabel) ?>
                                                </label>
                                            </div>
                                        </td>
                                        <td>
                                            <input class="form-control form-control-sm auto-meetings-time" type="time"
                                                   id="wiz_auto_time_<?= (int)$weekdayNum ?>"
                                                   name="meetings_auto_time[<?= (int)$weekdayNum ?>]"
                                                   value="<?= e((string)($autoSchedule[$weekdayNum] ?? '19:00')) ?>"
                                                   <?= $dayOn ? '' : 'disabled' ?>>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="form-text mt-2">
                            Внешний планировщик (команда или URL из «Настроек → Обслуживание») создаёт недостающие
                            встречи до конца месяца; прошедшие даты не создаются.
                        </div>
                    <?php else: ?>
                        <h2 class="h5 mb-3">Шаг 5. Проверка</h2>
                        <p class="small text-body-secondary">Проверьте данные — после создания группы изменить их можно в карточке группы.</p>
                        <?php
                        $scheduleText = [];
                        foreach ($autoSchedule as $d => $t) {
                            $scheduleText[] = ($weekdayLabels[(int)$d] ?? $d) . ' ' . $t;
                        }
                        $summaryRows = [
                            'Название группы' => e((string)($data['name'] ?? '')),
                            'Статус группы' => !empty($data['is_active']) ? 'Активна' : 'Не активна (вход участникам запрещён)',
                            'Старший группы' => $seniorChoiceCreate
                                ? e(($data['senior_address_term'] ?? '') . ' ' . ($data['senior_name'] ?? '')
                                    . ' (' . ($data['senior_email'] ?? '') . ') — будет создана учётная запись')
                                : 'Не назначен — можно назначить позже',
                            'Регистрация по ссылке' => !empty($data['registration_open'])
                                ? 'Открыта — после создания появится ссылка-приглашение'
                                : 'Закрыта',
                            'Ссылка на трансляцию' => ($data['stream_url'] ?? '') !== '' ? e((string)$data['stream_url']) : '—',
                            'Финансы (казна)' => !empty($data['finance_enabled']) ? 'Включены' : 'Выключены',
                            'Подсчёт участников' => ($data['participants_count_mode'] ?? '') === 'all'
                                ? 'Все присутствуют: все + гости − отсутствующие, онлайн и «Пока под вопросом»'
                                : 'Все отсутствуют: очно отметившиеся + гости',
                            'Первый день недели' => ($data['week_starts_on'] ?? '') === 'sun' ? 'Воскресенье' : 'Понедельник',
                            'Автосоздание встреч' => !empty($data['meetings_auto_enabled'])
                                ? 'Включено' . ($scheduleText ? ': ' . e(implode(', ', $scheduleText)) : ' (дни не выбраны)')
                                : 'Выключено',
                        ];
                        ?>
                        <table class="table table-sm mb-0">
                            <tbody>
                            <?php foreach ($summaryRows as $label => $value): ?>
                                <tr>
                                    <th class="text-body-secondary fw-normal" style="width: 40%;"><?= e($label) ?></th>
                                    <td><?= $value ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
                <div class="card-footer d-flex flex-wrap gap-2">
                    <?php if ($stepNum === 1): ?>
                        <button class="btn btn-outline-secondary" type="submit" name="action" value="cancel"
                                formnovalidate>Отмена</button>
                        <button class="btn btn-primary" type="submit" name="action" value="next">Далее →</button>
                    <?php elseif ($stepNum < 5): ?>
                        <button class="btn btn-outline-secondary" type="submit" name="action" value="back"
                                formnovalidate>← Назад</button>
                        <button class="btn btn-primary" type="submit" name="action" value="next">Далее →</button>
                        <button class="btn btn-outline-danger ms-auto" type="submit" name="action" value="cancel"
                                formnovalidate onclick="return confirm('Отменить мастер? Введённые данные не сохранятся.');">Отмена</button>
                    <?php else: ?>
                        <button class="btn btn-outline-secondary" type="submit" name="action" value="back"
                                formnovalidate>← Назад</button>
                        <button class="btn btn-success" type="submit" name="action" value="create">Создать группу</button>
                        <button class="btn btn-outline-danger ms-auto" type="submit" name="action" value="cancel"
                                formnovalidate onclick="return confirm('Отменить мастер? Введённые данные не сохранятся.');">Отмена</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($stepNum === 2): ?>
    <script>
    (function () {
        var box = document.getElementById('seniorFields');
        if (!box) { return; }
        var radios = document.querySelectorAll('input[name="senior_choice"]');
        function sync() {
            var create = document.getElementById('senior_create');
            box.classList.toggle('d-none', !(create && create.checked));
        }
        radios.forEach(function (r) { r.addEventListener('change', sync); });
        sync();
    })();
    </script>
    <?php endif; ?>
<?php endif; ?>
