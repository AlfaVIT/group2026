<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Руководство администратора</h1>
        <div class="small text-body-secondary">Как устроен сайт и что делать по шагам</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm btn-primary" href="<?= url('admin_group_wizard') ?>">Мастер: зарегистрировать группу</a>
        <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin', ['tab' => 'groups']) ?>">Администрирование</a>
        <a class="btn btn-sm btn-outline-secondary" href="<?= url('help') ?>">Справка для участников</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-3">
        <div class="card shadow-sm position-sticky" style="top: 5rem;">
            <div class="card-header fw-semibold">Содержание</div>
            <div class="list-group list-group-flush small">
                <a class="list-group-item list-group-item-action" href="#guide-overview">1. Как устроен сайт</a>
                <a class="list-group-item list-group-item-action" href="#guide-quickstart">2. Быстрый старт</a>
                <a class="list-group-item list-group-item-action" href="#guide-groups">3. Группы</a>
                <a class="list-group-item list-group-item-action" href="#guide-wizard">4. Мастер группы</a>
                <a class="list-group-item list-group-item-action" href="#guide-registration">5. Регистрация участников</a>
                <a class="list-group-item list-group-item-action" href="#guide-admins">6. Администраторы</a>
                <a class="list-group-item list-group-item-action" href="#guide-switch">7. Просмотр группы</a>
                <a class="list-group-item list-group-item-action" href="#guide-move">8. Перевод участников</a>
                <a class="list-group-item list-group-item-action" href="#guide-group-work">9. Что делает Старший</a>
                <a class="list-group-item list-group-item-action" href="#guide-stats">10. Статистика групп</a>
                <a class="list-group-item list-group-item-action" href="#guide-faq">11. Важные правила и вопросы</a>
            </div>
        </div>
    </div>

    <div class="col-lg-9">
        <section id="guide-overview" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">1. Как устроен сайт</div>
            <div class="card-body">
                <p>
                    На одном сайте живёт несколько независимых <strong>групп</strong>. У каждой группы свои
                    участники, места встреч, встречи и события, материалы, казна, настройки и статистика.
                    Участники одной группы не видят данные другой и не могут открыть их по прямой ссылке.
                </p>
                <figure class="figure mb-3">
                    <?php partial('guide/admin_guide_flow'); ?>
                    <figcaption class="figure-caption">
                        Администратор управляет группами, а внутри каждой группы всем руководит её Старший.
                    </figcaption>
                </figure>
                <h2 class="h6">Роли на сайте</h2>
                <ul class="mb-0">
                    <li><span class="badge text-bg-danger">Администратор</span> — полный доступ ко всему сайту:
                        раздел «Администрирование», все группы, общие настройки платформы. Может входить в группу
                        как участник или работать без группы.</li>
                    <li><span class="badge text-bg-primary">Старший</span> — руководит одной группой (он один у группы):
                        участники, места, встречи, материалы, настройки и статистика своей группы.</li>
                    <li><span class="badge text-bg-success">Помощник</span>, <span class="badge text-bg-warning">Казначей</span>,
                        <span class="badge text-bg-secondary">СестраБрат</span> — работают с материалами, встречами, явкой,
                        казной в пределах своей группы.</li>
                    <li><span class="badge text-bg-light border">Гость</span> — приглашённый участник встреч, видит только
                        доступное гостю и не считается участником группы для отчётов.</li>
                </ul>
            </div>
        </section>

        <section id="guide-quickstart" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">2. Быстрый старт: новая группа за 5 шагов</div>
            <div class="card-body">
                <ol>
                    <li>Откройте <a href="<?= url('admin', ['tab' => 'groups']) ?>">Администрирование → Группы</a> и нажмите
                        <strong>«Мастер: зарегистрировать группу»</strong>.</li>
                    <li>Укажите название группы и при желании сразу создайте учётную запись её Старшего
                        (или назначьте позже).</li>
                    <li>Выберите, открыта ли регистрация по ссылке, и при необходимости настройте трансляцию,
                        финансы, подсчёт участников и автосоздание встреч.</li>
                    <li>На последнем шаге проверьте данные и нажмите <strong>«Создать группу»</strong>. На экране
                        появится готовая ссылка-приглашение — скопируйте её и отправьте участникам.</li>
                    <li>Заявки, которые придут по ссылке, подтвердите в разделе
                        <a href="<?= url('admin', ['tab' => 'pending']) ?>">«Администрирование → Заявки»</a>
                        (или это сделает Старший группы). Всё — можно работать.</li>
                </ol>
                <div class="alert alert-light border small mb-0">
                    Нужно только поменять настройки или название — откройте группу кнопкой «Открыть» или
                    отредактируйте её кнопкой с карандашом. Мастер нужен для регистрации новой группы.
                </div>
            </div>
        </section>

        <section id="guide-groups" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">3. Группы: список и карточка</div>
            <div class="card-body">
                <figure class="figure mb-3">
                    <?php partial('guide/admin_guide_groups'); ?>
                    <figcaption class="figure-caption">Вкладка «Группы»: название, старший, участники, статус и ссылка регистрации.</figcaption>
                </figure>
                <h2 class="h6">Вкладки раздела «Администрирование»</h2>
                <ul>
                    <li><strong>Группы</strong> — список всех групп и создание новых (мастер или обычная форма).</li>
                    <li><strong>Заявки</strong> — участники, зарегистрировавшиеся по ссылке и ожидающие подтверждения.</li>
                    <li><strong>Перевод участников</strong> — перенос участника в другую группу.</li>
                    <li><strong>Администраторы</strong> — создание нового администратора или назначение администратором
                        действующего участника.</li>
                    <li><strong>Статистика</strong> — активность групп за последние 6 месяцев.</li>
                </ul>
                <h2 class="h6">Что можно сделать в карточке группы</h2>
                <ul>
                    <li><strong>Название</strong> — показывается в шапке и заголовке страниц группы. Участники всегда
                        видят, в какой группе находятся.</li>
                    <li><strong>Старший группы</strong> — один человек. При назначении нового Старшего прежний
                        автоматически становится Помощником. Если назначить Старшего ещё нет, его можно назначить
                        позже из участников группы.</li>
                    <li><strong>Группа активна</strong> — если выключить, участники группы не смогут войти на сайт
                        (активные сессии тоже перестанут работать), автосоздание встреч остановится, а данные
                        сохранятся. Включите обратно — доступ вернётся.</li>
                    <li><strong>Регистрация по ссылке</strong> — включение/выключение и перегенерация кода.
                        Старая ссылка после перегенерации перестаёт работать.</li>
                    <li><strong>Ссылка-приглашение</strong> — скопируйте и отправьте новым участникам. Ссылку также
                        можно посмотреть и перегенерировать в «Настройки → Общее» под Старшим.</li>
                </ul>
            </div>
        </section>

        <section id="guide-wizard" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">4. Мастер регистрации и настройки группы</div>
            <div class="card-body">
                <p>
                    Мастер проводится в пять шагов. Кнопки «Назад» и «Далее» позволяют вернуться и поправить
                    данные до создания группы; «Отмена» закрывает мастер без сохранения.
                </p>
                <figure class="figure mb-3">
                    <?php partial('guide/admin_guide_wizard'); ?>
                    <figcaption class="figure-caption">Пять шагов мастера: группа, старший, регистрация, настройки, проверка.</figcaption>
                </figure>
                <ol>
                    <li><strong>О группе.</strong> Название (2–100 символов) и переключатель «Активна».
                        Новую группу обычно создают активной.</li>
                    <li><strong>Старший.</strong> Либо создайте учётную запись Старшего сразу (обращение, имя,
                        email и пароль — email одновременно является логином), либо выберите «Пропустить — назначу
                        позже». Созданный Старший сразу активен, подтверждён и привязан к новой группе.</li>
                    <li><strong>Регистрация.</strong> Открыта ли регистрация по ссылке-приглашению. Ссылка появится
                        на финальном экране после создания группы.</li>
                    <li><strong>Настройки.</strong> Ссылка на трансляцию, включены ли «Финансы» (казна), алгоритм
                        подсчёта участников встреч, первый день недели (понедельник или воскресенье) и
                        автосоздание встреч по дням недели. Всё это можно изменить позже в настройках группы.</li>
                    <li><strong>Проверка.</strong> Сводка всех параметров. Нажмите «Создать группу» — группа и её
                        настройки будут созданы, а на экране появятся ссылка-приглашение, код группы и кнопки
                        «Открыть группу», «Карточка группы», «Создать ещё группу».</li>
                </ol>
                <div class="alert alert-light border small mb-0">
                    Мастер создаёт и справочник статей расходов для новой группы, чтобы казна сразу работала.
                    Если мастер не нужен, в списке групп есть обычная форма «Новая группа».
                </div>
            </div>
        </section>

        <section id="guide-registration" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">5. Регистрация участников по ссылке и подтверждение</div>
            <div class="card-body">
                <figure class="figure mb-3">
                    <?php partial('guide/admin_guide_registration'); ?>
                    <figcaption class="figure-caption">Участник регистрируется сам, но войти сможет только после подтверждения.</figcaption>
                </figure>
                <p>
                    Отправьте участнику ссылку вида <code>…/index.php?p=register&amp;code=…</code>. Он откроет форму
                    группы «…», укажет обращение, имя, email (он же логин), телефон, пароль и отметит согласие на
                    обработку персональных данных. После отправки создаётся учётная запись с ролью «СестраБрат»,
                    которая <strong>не активна до подтверждения</strong>: при попытке входа сайт сообщает, что
                    регистрация ещё не подтверждена.
                </p>
                <h2 class="h6">Как подтвердить заявку</h2>
                <ul>
                    <li><strong>Администратор:</strong> «Администрирование → Заявки» — кнопка «Подтвердить».</li>
                    <li><strong>Старший группы:</strong> «Настройки → Пользователи», фильтр «Ожидают подтверждения» —
                        кнопка «Подтвердить».</li>
                </ul>
                <p class="mb-0">
                    Если ссылка попала не тем людям или участников пока не ждут — выключите регистрацию в карточке
                    группы или перегенерируйте ссылку. Если группа не активна, ссылка также не работает.
                </p>
            </div>
        </section>

        <section id="guide-admins" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">6. Администраторы</div>
            <div class="card-body">
                <p>
                    На вкладке «Администраторы» можно <strong>создать нового администратора</strong> (обращение,
                    имя, логин, email, пароль и, необязательно, группу) или <strong>назначить администратором</strong>
                    активного подтверждённого участника любой активной группы. У существующего участника роль
                    меняется на «Администратор», его группа, логин и пароль сохраняются. Ниже показан список
                    действующих администраторов и их групп.
                </p>
                <p class="mb-0">
                    Администратор может быть привязан к группе — тогда он участвует в её встречах как обычный
                    участник и видит её по умолчанию. Администратор без группы в участники встреч не попадает
                    и работает только с администрированием и общими настройками.
                </p>
            </div>
        </section>

        <section id="guide-switch" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">7. Просмотр выбранной группы</div>
            <div class="card-body">
                <figure class="figure mb-3">
                    <?php partial('guide/admin_guide_switch'); ?>
                    <figcaption class="figure-caption">Переключатель группы находится в меню пользователя (виден только Администратору).</figcaption>
                </figure>
                <p class="mb-0">
                    В меню пользователя (под своим именем в шапке) выберите группу и нажмите OK. После этого сайт
                    показывает выбранную группу: главную с её встречами, материалы, казну, статистику, настройки.
                    Ещё быстрее — кнопка «Открыть» в строке группы на вкладке «Группы». Пункт «— без группы —»
                    оставляет только раздел «Администрирование» и общие настройки платформы (название сайта, тема,
                    почта, SMTP, бекапы, Telegram-бот, шифрование).
                </p>
            </div>
        </section>

        <section id="guide-move" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">8. Перевод участников между группами</div>
            <div class="card-body">
                <p>
                    Вкладка «Перевод участников»: отметьте одного или нескольких участников, выберите целевую
                    группу и нажмите «Перевести отмеченных».
                </p>
                <ul>
                    <li>Логин, пароль и личные данные сохраняются — участник входит как раньше.</li>
                    <li>Отметки явки, конспекты, расходы и материалы остаются в старой группе как история.</li>
                    <li>В новой группе участник появляется с момента перевода.</li>
                    <li>Старшего группы и Администратора перевести нельзя: сначала назначьте в старой группе
                        другого Старшего (или измените роль участника в карточке).</li>
                </ul>
            </div>
        </section>

        <section id="guide-group-work" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">9. Что делает Старший группы</div>
            <div class="card-body">
                <p>Старший заходит на сайт как обычный участник (в шапке — название его группы) и видит «Настройки»
                    только своей группы:</p>
                <ul>
                    <li><strong>Общее</strong> — ссылка на трансляцию, «Финансы», «Подсчёт участников встреч»,
                        «Первый день недели» (понедельник или воскресенье — начало строк-недель в мобильном
                        календаре на главной), ссылка и код регистрации (открыть/закрыть, перегенерировать).</li>
                    <li><strong>Пользователи</strong> — добавление и редактирование участников группы, подтверждение
                        заявок, отключение. Роль «Старший» и «Администратор» Старший назначать не может.</li>
                    <li><strong>Места встреч</strong> — адреса, фото, хозяин (включая гостя), примечание, активность места.</li>
                    <li><strong>Встречи</strong> — создание и редактирование событий: вид, название, метка, тема, место,
                        родительское событие, гости, старший на встрече, материалы, трансляция, чек-лист, роли и т.д.</li>
                    <li><strong>Обслуживание</strong> — автосоздание встреч своей группы (расписание по дням недели и
                        ручной запуск).</li>
                    <li><strong>Статистика</strong> — входы участников группы за 6 месяцев (линейный график и свёрнутая таблица).</li>
                </ul>
                <p class="mb-0">
                    Материалы, казна и статьи — отдельными пунктами меню в пределах группы. Участник может отмечаться
                    на встречах («Буду присутствовать / онлайн / отсутствовать»), вести личный или общий конспект встречи.
                </p>
            </div>
        </section>

        <section id="guide-stats" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">10. Статистика групп</div>
            <div class="card-body">
                <p class="mb-0">
                    Вкладка «Статистика» в «Администрировании» показывает по каждой группе за последние 6 месяцев:
                    среднее число встреч в месяц (а также в текущем месяце и всего за период), доли отметок явки
                    «Очно», «Заочно» (онлайн) и «Отсутствуют» с цветной полосой распределения и общее число отметок.
                    Так удобно сравнить активность групп и заметить те, где явка или число встреч снизились.
                </p>
            </div>
        </section>

        <section id="guide-faq" class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">11. Важные правила и частые вопросы</div>
            <div class="card-body">
                <div class="accordion accordion-flush" id="guideFaq">
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#gfaq1">Почему я не вижу себя в участниках встречи?</button>
                        </h2>
                        <div id="gfaq1" class="accordion-collapse collapse" data-bs-parent="#guideFaq">
                            <div class="accordion-body small">
                                Участниками встречи считаются активные участники группы с ролями Администратор,
                                Старший, Помощник, Казначей, СестраБрат. Администратор без группы в участники не
                                попадает. Если вы привязаны к группе, но не видите себя — проверьте, что включена
                                нужная группа в переключателе и что ваша учётная запись активна и подтверждена.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#gfaq2">Почему участник не может войти после регистрации?</button>
                        </h2>
                        <div id="gfaq2" class="accordion-collapse collapse" data-bs-parent="#guideFaq">
                            <div class="accordion-body small">
                                Скорее всего, его заявка ещё не подтверждена (статус «Ожидает подтверждения»).
                                Подтвердите её в «Администрирование → Заявки» или в «Настройки → Пользователи» у
                                Старшего. Другая причина — группа или сама учётная запись отключены.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#gfaq3">Что будет, если отключить группу?</button>
                        </h2>
                        <div id="gfaq3" class="accordion-collapse collapse" data-bs-parent="#guideFaq">
                            <div class="accordion-body small">
                                Участники этой группы не смогут войти на сайт (активные сессии перестанут действовать),
                                автосоздание встреч для неё остановится. Данные, история и настройки сохранятся —
                                после включения группы всё вернётся. Администратор может просматривать группу и
                                управлять ею независимо от статуса.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#gfaq4">Как перенести участника в другую группу?</button>
                        </h2>
                        <div id="gfaq4" class="accordion-collapse collapse" data-bs-parent="#guideFaq">
                            <div class="accordion-body small">
                                «Администрирование → Перевод участников»: отметьте участника, выберите новую группу.
                                Старшего группы предварительно нужно заменить в карточке группы. История остаётся
                                в старой группе, логин и пароль не меняются.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#gfaq5">Где изменить расписание автосоздания встреч?</button>
                        </h2>
                        <div id="gfaq5" class="accordion-collapse collapse" data-bs-parent="#guideFaq">
                            <div class="accordion-body small">
                                В настройках нужной группы: выберите группу в меню пользователя, затем
                                «Настройки → Обслуживание → Автоматическое создание встреч». Внешний планировщик
                                (команда или URL из блока «Внешний планировщик») обслуживает сразу все активные группы
                                с их индивидуальными расписаниями.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#gfaq6">Есть ли видеоинструкции?</button>
                        </h2>
                        <div id="gfaq6" class="accordion-collapse collapse" data-bs-parent="#guideFaq">
                            <div class="accordion-body small">
                                Да, короткие видео для участников собраны в разделе
                                <a href="<?= url('help') ?>#help-videos">«Справка → Видеоинструкции»</a>.
                                Это руководство — для администраторов и Старших групп.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
