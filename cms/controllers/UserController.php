<?php

class UserController
{
    private static function actorIsAdmin(): bool
    {
        $u = Auth::user();
        return $u && ($u['role'] ?? '') === 'Администратор';
    }

    /** Пользователь своей группы (для Администратора — группы в контексте). */
    private static function scopedUser(int $id, string $columns = '*'): ?array
    {
        $gid = current_group_id();
        if ($id <= 0 || $gid <= 0) {
            return null;
        }
        return Db::fetch("SELECT $columns FROM users WHERE id = ? AND group_id = ?", [$id, $gid]);
    }

    /**
     * Карточка участника: крупный аватар, имя, контакты и дата рождения.
     * AJAX-запрос получает фрагмент для модального окна, обычный — отдельную страницу.
     * Персональные данные показываются, только если участник их опубликовал
     * (дал согласие) и у смотрящего есть право view_pd.
     */
    public function card(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $gid = current_group_id();
        $user = $id > 0 ? Db::fetch(
            'SELECT id, name, address_term, avatar, role, phone, hide_phone, email, telegram,
                    birthday, personal_consent, is_active
             FROM users WHERE id = ? AND group_id = ? AND is_approved = 1',
            [$id, $gid]
        ) : null;

        if (!$user || (int)$user['is_active'] !== 1) {
            http_response_code(404);
            if (is_ajax()) {
                header('Content-Type: text/html; charset=UTF-8');
                echo '<div class="cms-user-card text-center text-body-secondary py-4">Участник не найден</div>';
                return;
            }
            view('errors/404', ['title' => 'Участник не найден']);
            return;
        }

        $pdOpen = Auth::can('view_pd') && (int)$user['personal_consent'] === 1;

        $phone = $pdOpen && (int)$user['hide_phone'] === 0 ? trim((string)$user['phone']) : '';
        $email = $pdOpen ? trim((string)$user['email']) : '';
        $tgNick = $pdOpen ? telegram_nick((string)$user['telegram']) : '';

        $birthdayText = '';
        $age = null;
        $birthday = $pdOpen ? trim((string)$user['birthday']) : '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birthday, $bm)) {
            $months = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
                'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
            $month = (int)$bm[2];
            if (isset($months[$month])) {
                $birthdayText = ltrim($bm[3], '0') . ' ' . $months[$month];
                if ($bm[1] !== '0000') {
                    $birthdayText .= ' ' . $bm[1] . ' г.';
                    $bd = DateTime::createFromFormat('!Y-m-d', $birthday);
                    if ($bd) {
                        $age = $bd->diff(new DateTime('today'))->y;
                    }
                }
            }
        }

        if ($pdOpen) {
            $pdNote = ($phone === '' && $email === '' && $tgNick === '' && $birthdayText === '')
                ? 'Участник не указал контакты и дату рождения.'
                : '';
        } elseif (!Auth::can('view_pd')) {
            $pdNote = 'Контакты и дата рождения доступны участникам группы.';
        } else {
            $pdNote = 'Участник не опубликовал контакты и дату рождения.';
        }

        $data = [
            'cardUser' => $user,
            'cardAvatar' => user_avatar_url($user),
            'cardPhone' => $phone,
            'cardEmail' => $email,
            'cardTelegram' => $tgNick,
            'cardTelegramLink' => $tgNick !== '' ? telegram_link((string)$user['telegram']) : '',
            'cardBirthday' => $birthdayText,
            'cardAge' => $age,
            // обычная роль участника в карточке не показывается
            'cardRole' => (string)$user['role'] === 'СестраБрат' ? '' : role_label((string)$user['role']),
            'cardPdNote' => $pdNote,
        ];

        if (is_ajax()) {
            header('Content-Type: text/html; charset=UTF-8');
            partial('user_card', $data);
            return;
        }

        view('user_card', $data + ['title' => full_name($user)]);
    }

    public function edit(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $user = $id ? self::scopedUser($id) : null;
        if ($id && (!$user || (!self::actorIsAdmin() && ($user['role'] ?? '') === 'Администратор'))) {
            http_response_code(404);
            view('errors/404', ['title' => 'Пользователь не найден']);
            return;
        }

        $prev = $_SESSION['user_form'] ?? null;
        unset($_SESSION['user_form']);
        $data = $prev ?? $user ?? [
            'address_term' => 'брат', 'name' => '', 'phone' => '', 'hide_phone' => 0, 'birthday' => '',
            'login' => '', 'email' => '', 'telegram' => '', 'role' => 'СестраБрат', 'is_active' => 1,
            'group_id' => current_group_id(),
        ];
        if (!array_key_exists('group_id', $data)) {
            $data['group_id'] = current_group_id();
        }

        $group = current_group();
        view('user_edit', [
            'title' => $user ? 'Редактирование пользователя' : 'Новый пользователь',
            'user' => $user,
            'data' => $data,
            'errors' => [],
            'isAdminActor' => self::actorIsAdmin(),
            'groupSeniorId' => (int)($group['senior_user_id'] ?? 0),
            'groupName' => (string)($group['name'] ?? ''),
            'allGroups' => self::actorIsAdmin() ? Db::fetchAll('SELECT id, name FROM groups ORDER BY name') : [],
        ]);
    }

    public function save(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $gid = current_group_id();
        $isAdminActor = self::actorIsAdmin();
        $gidRequired = $gid; // для не-Администратора — его группа; Администратору может быть 0
        if (!$isAdminActor && $gid <= 0) {
            http_response_code(403);
            exit('Группа не выбрана');
        }
        $target = $id ? Db::fetch(
            'SELECT * FROM users WHERE id = ?' . ($isAdminActor ? '' : ' AND group_id = ?'),
            $isAdminActor ? [$id] : [$id, $gid]
        ) : null;
        if ($id && !$target) {
            http_response_code(404);
            exit('Пользователь не найден');
        }
        if ($target && !$isAdminActor && ($target['role'] ?? '') === 'Администратор') {
            http_response_code(403);
            exit('Доступ запрещён');
        }

        $addressTerm = input('address_term', 'брат');
        $name = input('name');
        $phone = input('phone');
        $birthdayDay = input('birthday_day');
        $birthdayMonth = input('birthday_month');
        $birthdayYear = input('birthday_year');
        $birthdayNoYear = input('birthday_no_year') !== '';
        $telegram = trim(input('telegram'));
        $role = input('role');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $hidePhone = isset($_POST['hide_phone']) ? 1 : 0;
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
        $login = mb_strtolower(trim(input('login')));
        $email = mb_strtolower(trim(input('email')));

        $errors = [];
        $dataGid = $gid;
        if ($isAdminActor) {
            $requested = (int)input('group_id', (string)$gid);
            if ($requested > 0 && !Db::value('SELECT id FROM groups WHERE id = ?', [$requested])) {
                $errors[] = 'Группа не найдена';
            } elseif ($requested <= 0 && $role !== 'Администратор') {
                $errors[] = 'Выберите группу для участника';
                $dataGid = 0;
            } else {
                $dataGid = $requested;
            }
        }
        $group = $dataGid > 0 ? Db::fetch('SELECT * FROM groups WHERE id = ?', [$dataGid]) : null;
        $groupSeniorId = (int)($group['senior_user_id'] ?? 0);
        // для не-Администратора проверки идут по его группе
        if (!$isAdminActor) {
            $group = Db::fetch('SELECT * FROM groups WHERE id = ?', [$gid]);
            $groupSeniorId = (int)($group['senior_user_id'] ?? 0);
        }

        // Старший группы не может назначать Старшего и Администратора;
        // роль действующего Старшего группы он менять не может
        if (!$isAdminActor) {
            if ($target && (int)$target['id'] === $groupSeniorId) {
                $role = 'Старший';
            } elseif ($role === 'Старший' || $role === 'Администратор') {
                $errors[] = 'Назначить Старшего или Администратора может только Администратор';
            }
        }
        if (!in_array($role, ROLES, true)) {
            $errors[] = 'Некорректная роль';
        }
        $willBeApproved = $id ? (int)($target['is_approved'] ?? 0) : 1;
        if ($isAdminActor && $role === 'Старший' && (!$isActive || !$willBeApproved)) {
            $errors[] = 'Старший группы должен быть активным и подтверждённым участником';
        }
        if ($id > 0 && $id === (int)Auth::id() && !$isActive) {
            $errors[] = 'Нельзя отключить собственную учётную запись';
        }
        if ($target && ($target['role'] ?? '') === 'Администратор' && !empty($target['is_active'])
            && ($role !== 'Администратор' || !$isActive)) {
            $otherAdmins = (int)(Db::value(
                "SELECT COUNT(*) FROM users WHERE role = 'Администратор' AND is_active = 1 AND is_approved = 1 AND id != ?",
                [$id]
            ) ?? 0);
            if ($otherAdmins === 0) {
                $errors[] = 'Должен остаться хотя бы один активный Администратор';
            }
        }
        if (!$isAdminActor && $target && (int)$target['id'] === $groupSeniorId && !$isActive) {
            $errors[] = 'Нельзя отключить Старшего группы';
        }

        if (!in_array($addressTerm, ADDRESS_TERMS, true)) {
            $errors[] = 'Выберите обращение';
        }
        if (mb_strlen($name) < 2) {
            $errors[] = 'Укажите имя (не менее 2 символов)';
        }
        if ($login !== '') {
            if (mb_strlen($login) < 3) {
                $errors[] = 'Логин должен быть не короче 3 символов';
            } elseif (preg_match('/[\s@]/', $login)) {
                $errors[] = 'Логин не должен содержать пробелы и символ @';
            } elseif (Db::fetch(
                'SELECT id FROM users WHERE lower(login) = lower(?) AND id != ?',
                [$login, $id]
            )) {
                $errors[] = 'Пользователь с таким логином уже существует';
            }
        } elseif ($isActive) {
            $errors[] = 'Укажите логин';
        }
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Укажите корректный email';
            } elseif (user_email_taken($email, $id)) {
                $errors[] = 'Пользователь с таким email уже существует';
            }
        }
        if (mb_strlen($telegram) > 64) {
            $errors[] = 'Ник в Telegram не длиннее 64 символов';
        }
        $birthday = build_birthday($birthdayDay, $birthdayMonth, $birthdayYear, $birthdayNoYear, $birthdayError);
        if ($birthdayError) {
            $errors[] = $birthdayError;
        }
        if ($password !== '' || $passwordConfirm !== '') {
            if ($password !== $passwordConfirm) {
                $errors[] = 'Пароли не совпадают';
            } elseif (mb_strlen($password) < 6) {
                $errors[] = 'Пароль должен быть не короче 6 символов';
            }
        } elseif ($isActive) {
            $hasPassword = $id
                ? (Db::fetch('SELECT password_hash FROM users WHERE id = ?', [$id])['password_hash'] ?? '') !== ''
                : false;
            if (!$hasPassword) {
                $errors[] = 'Укажите пароль для активной учётной записи без пароля';
            }
        }

        if ($errors) {
            // при AJAX-отправке форма остаётся на экране — сессионный черновик
            // сохраняем только для обычного POST (например, при отключённом JS)
            if (!is_ajax()) {
                $_SESSION['user_form'] = [
                    'address_term' => $addressTerm, 'name' => $name, 'phone' => $phone,
                    'hide_phone' => $hidePhone, 'birthday' => $birthday, 'login' => $login,
                    'email' => $email, 'telegram' => $telegram,
                    'role' => $role, 'is_active' => $isActive, 'group_id' => $dataGid,
                    'birthday_day' => $birthdayDay, 'birthday_month' => $birthdayMonth,
                    'birthday_year' => $birthdayYear, 'birthday_no_year' => $birthdayNoYear ? 1 : 0,
                ];
            }
            set_flash(implode('<br>', $errors), 'danger');
            redirect(url('user_edit', ['id' => $id ?: null]));
        }

        $data = [
            'address_term' => $addressTerm,
            'name' => $name,
            'phone' => $phone,
            'hide_phone' => $hidePhone,
            'birthday' => $birthday,
            'login' => $login,
            'email' => $email,
            'telegram' => $telegram,
            'role' => $role,
            'is_active' => $isActive,
        ];
        if ($isAdminActor) {
            $data['group_id'] = $dataGid > 0 ? $dataGid : null;
        }
        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            // старые «запомнить меня» на устройствах участника больше не действуют:
            // иначе после принудительной смены пароля сессия на них остаётся живой
            $data['remember_token'] = '';
            $data['remember_expires'] = null;
        } elseif (!$id) {
            $data['password_hash'] = '';
        }

        if ($id) {
            Db::update('users', $data, ['id' => $id]);
            $savedId = $id;
        } else {
            $data['group_id'] = $dataGid > 0 ? $dataGid : null;
            $data['is_approved'] = 1;
            $savedId = Db::insert('users', $data);
        }

        // назначение Старшего группы (только Администратор): прежний Старший
        // понижается до Помощника, в группе остаётся один Старший
        if ($isAdminActor) {
            $oldGid = $target ? (int)$target['group_id'] : 0;
            if ($oldGid > 0) {
                Db::q(
                    'UPDATE groups SET senior_user_id = NULL WHERE id = ? AND senior_user_id = ? AND id != ?',
                    [$oldGid, $savedId, $dataGid]
                );
            }
            if ($dataGid > 0) {
                if ($role === 'Старший') {
                    $prevSenior = $groupSeniorId;
                    if ($prevSenior > 0 && $prevSenior !== $savedId) {
                        $prev = Db::fetch('SELECT id, role FROM users WHERE id = ? AND group_id = ?', [$prevSenior, $dataGid]);
                        if ($prev && $prev['role'] === 'Старший') {
                            Db::update('users', ['role' => 'Помощник'], ['id' => $prevSenior]);
                        }
                    }
                    Db::update('groups', ['senior_user_id' => $savedId], ['id' => $dataGid]);
                } elseif ($groupSeniorId === $savedId && $role !== 'Старший') {
                    Db::update('groups', ['senior_user_id' => null], ['id' => $dataGid]);
                }
            }
        }

        set_flash('Пользователь сохранён');
        redirect(url('settings', ['tab' => 'users']));
    }

    /** Подтверждение регистрации по ссылке (Старший своей группы или Администратор). */
    public function approve(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $isAdminActor = self::actorIsAdmin();
        $gid = current_group_id();
        $user = $id ? Db::fetch('SELECT * FROM users WHERE id = ?', [$id]) : null;
        if (!$user) {
            http_response_code(404);
            exit('Пользователь не найден');
        }
        if (!$isAdminActor && (int)$user['group_id'] !== $gid) {
            http_response_code(403);
            exit('Доступ запрещён');
        }
        if ((int)$user['is_approved'] === 1) {
            set_flash('Регистрация уже подтверждена', 'info');
        } else {
            Db::update('users', ['is_approved' => 1], ['id' => $id]);
            set_flash('Регистрация подтверждена: ' . e(full_name($user)) . ' может войти', 'success');
        }
        if (input('back') === 'admin') {
            redirect(url('admin', ['tab' => 'pending']));
        }
        redirect(url('settings', ['tab' => 'users']));
    }

    public function delete(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === Auth::id()) {
            set_flash('Нельзя удалить собственную учётную запись', 'danger');
            redirect(url('settings', ['tab' => 'users']));
        }
        $user = self::scopedUser($id, 'id, avatar, role');
        if (!$user) {
            http_response_code(404);
            exit('Пользователь не найден');
        }
        $isAdminActor = self::actorIsAdmin();
        if (!$isAdminActor && $user['role'] === 'Администратор') {
            http_response_code(403);
            exit('Доступ запрещён');
        }
        $group = current_group();
        if (!$isAdminActor && (int)($group['senior_user_id'] ?? 0) === $id) {
            http_response_code(403);
            exit('Нельзя удалить Старшего группы');
        }
        $materialImages = array_column(
            Db::fetchAll("SELECT image_path FROM materials WHERE user_id = ? AND image_path != ''", [$id]),
            'image_path'
        );
        Db::delete('users', ['id' => $id]);
        if ((int)($group['senior_user_id'] ?? 0) === $id) {
            Db::update('groups', ['senior_user_id' => null], ['id' => (int)$group['id']]);
        }
        // материалы удаляются каскадом — подчищаем их файлы и аватар
        foreach ($materialImages as $file) {
            $path = UPLOAD_DIR . '/' . $file;
            if (is_file($path)) {
                @unlink($path);
            }
        }
        if (!empty($user['avatar'])) {
            $avatar = UPLOAD_DIR . '/avatars/' . $user['avatar'];
            if (is_file($avatar)) {
                @unlink($avatar);
            }
        }
        set_flash('Пользователь удалён', 'info');
        redirect(url('settings', ['tab' => 'users']));
    }
}
