<?php

/**
 * Администрирование платформы (только роль «Администратор»): группы, заявки
 * на регистрацию по ссылке, перевод участников между группами.
 */
class AdminController
{
    public function index(): void
    {
        $tab = get_str('tab', 'groups');
        if (!in_array($tab, ['groups', 'pending', 'move', 'admins', 'stats'], true)) {
            $tab = 'groups';
        }

        $groups = Db::fetchAll(
            'SELECT g.*, u.name AS senior_name, u.address_term AS senior_term,
                    (SELECT COUNT(*) FROM users x WHERE x.group_id = g.id) AS users_count,
                    (SELECT COUNT(*) FROM users x WHERE x.group_id = g.id AND x.is_approved = 0) AS pending_count
             FROM groups g LEFT JOIN users u ON u.id = g.senior_user_id
             ORDER BY g.id'
        );
        $pending = Db::fetchAll(
            'SELECT u.*, g.name AS group_name
             FROM users u LEFT JOIN groups g ON g.id = u.group_id
             WHERE u.is_approved = 0
             ORDER BY u.created_at DESC, u.id DESC'
        );
        $moveGroups = Db::fetchAll('SELECT id, name, is_active FROM groups ORDER BY name');
        $moveUsers = Db::fetchAll(
            "SELECT u.id, u.address_term, u.name, u.role, u.group_id, u.is_approved,
                    g.name AS group_name
             FROM users u LEFT JOIN groups g ON g.id = u.group_id
             WHERE u.role != 'Администратор'"
        );
        // имя зашифровано — сортируем в PHP: сначала по группе, затем по имени
        usort($moveUsers, static function (array $a, array $b): int {
            $ga = mb_strtolower((string)($a['group_name'] ?? ''));
            $gb = mb_strtolower((string)($b['group_name'] ?? ''));
            $cmp = $ga <=> $gb;
            return $cmp !== 0 ? $cmp : mb_strtolower((string)$a['name']) <=> mb_strtolower((string)$b['name']);
        });

        $admins = sort_by_name(Db::fetchAll(
            "SELECT u.id, u.address_term, u.name, u.login, u.email, u.group_id,
                    g.name AS group_name, g.is_active AS group_is_active
             FROM users u LEFT JOIN groups g ON g.id = u.group_id
             WHERE u.role = 'Администратор'"
        ));
        $promoteGroup = get_str('promote_group', 'all');
        if ($promoteGroup !== 'all'
            && (!preg_match('/^\d+$/', $promoteGroup)
                || !Db::value('SELECT id FROM groups WHERE id = ? AND is_active = 1', [(int)$promoteGroup]))) {
            $promoteGroup = 'all';
        }
        $promoteRoles = array_values(array_diff(ATTENDANCE_ROLES, ['Администратор']));
        $rolePh = implode(',', array_fill(0, count($promoteRoles), '?'));
        $candWhere = [
            'u.is_active = 1',
            'u.is_approved = 1',
            'g.is_active = 1',
            "u.role IN ($rolePh)",
        ];
        $candParams = $promoteRoles;
        if ($promoteGroup !== 'all') {
            $candWhere[] = 'u.group_id = ?';
            $candParams[] = (int)$promoteGroup;
        }
        $promoteCandidates = sort_by_name(Db::fetchAll(
            "SELECT u.id, u.address_term, u.name, u.role, u.login, u.email,
                    u.group_id, g.name AS group_name
             FROM users u JOIN groups g ON g.id = u.group_id
             WHERE " . implode(' AND ', $candWhere),
            $candParams
        ));
        $formGroups = Db::fetchAll('SELECT id, name, is_active FROM groups ORDER BY name');
        $groupStats = [];
        if ($tab === 'stats') {
            foreach ($groups as $g) {
                $groupStats[] = [
                    'group' => $g,
                    'stats' => group_activity_stats((int)$g['id']),
                ];
            }
        }

        view('admin', [
            'title' => 'Администрирование',
            'tab' => $tab,
            'groups' => $groups,
            'pending' => $pending,
            'moveGroups' => $moveGroups,
            'moveUsers' => $moveUsers,
            'admins' => $admins,
            'promoteCandidates' => $promoteCandidates,
            'promoteGroup' => $promoteGroup,
            'formGroups' => $formGroups,
            'groupStats' => $groupStats,
            'currentGroupId' => current_group_id(),
        ]);
    }

    public function groupEdit(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $group = $id ? Db::fetch('SELECT * FROM groups WHERE id = ?', [$id]) : null;
        if ($id && !$group) {
            http_response_code(404);
            view('errors/404', ['title' => 'Группа не найдена']);
            return;
        }
        $data = $group ?? [
            'id' => 0, 'name' => '', 'is_active' => 1, 'registration_open' => 1,
            'senior_user_id' => 0, 'join_code' => '',
        ];
        $seniorCandidates = $id
            ? sort_by_name(Db::fetchAll(
                "SELECT id, address_term, name, role FROM users
                 WHERE group_id = ? AND (role != 'Администратор' OR id = ?)
                   AND (is_active = 1 AND is_approved = 1 OR id = ?)",
                [$id, (int)$data['senior_user_id'], (int)$data['senior_user_id']]
            ))
            : [];

        view('admin_group_edit', [
            'title' => $group ? 'Редактирование группы' : 'Новая группа',
            'group' => $group,
            'data' => $data,
            'seniorCandidates' => $seniorCandidates,
            'joinUrl' => $group ? group_join_url($group) : '',
            'errors' => [],
        ]);
    }

    public function groupSave(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim(input('name'));
        $isActive = isset($_POST['is_active']) && input('is_active') === '1' ? 1 : 0;
        $regOpen = isset($_POST['registration_open']) && input('registration_open') === '1' ? 1 : 0;
        $seniorId = (int)input('senior_user_id', '0');
        $regenerate = input('regenerate_join') === '1';

        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors[] = 'Укажите название группы (не менее 2 символов)';
        }
        if (mb_strlen($name) > 100) {
            $errors[] = 'Название группы — не длиннее 100 символов';
        }
        $existing = $id ? Db::fetch('SELECT * FROM groups WHERE id = ?', [$id]) : null;
        if ($id && !$existing) {
            http_response_code(404);
            exit('Группа не найдена');
        }
        if ($seniorId > 0) {
            $senior = $id ? Db::fetch(
                'SELECT id, role, is_active, is_approved FROM users WHERE id = ? AND group_id = ?',
                [$seniorId, $id]
            ) : null;
            $currentSeniorId = (int)($existing['senior_user_id'] ?? 0);
            if (!$senior) {
                $errors[] = 'Старший должен быть участником этой группы';
            } elseif ($seniorId !== $currentSeniorId
                && ((string)$senior['role'] === 'Администратор'
                    || empty($senior['is_active']) || empty($senior['is_approved']))) {
                $errors[] = 'Старший должен быть активным подтверждённым участником группы (не Администратором)';
            }
        }
        if ($errors) {
            set_flash(implode('<br>', $errors), 'danger');
            redirect(url('admin_group_edit', $id ? ['id' => $id] : []));
        }

        if ($id) {
            $data = [
                'name' => $name,
                'is_active' => $isActive,
                'registration_open' => $regOpen,
            ];
            if ($regenerate) {
                $data['join_code'] = group_new_join_code();
            }
            Db::update('groups', $data, ['id' => $id]);
            $groupId = $id;
        } else {
            $groupId = group_create($name, (bool)$isActive, (bool)$regOpen);
        }

        group_assign_senior($groupId, $seniorId);
        set_flash($id ? 'Группа сохранена' : 'Группа создана');
        redirect(url('admin', ['tab' => 'groups']));
    }

    /** Администратор выбирает группу для просмотра содержимого сайта. */
    public function groupSelect(): void
    {
        $id = (int)($_POST['group_id'] ?? 0);
        if ($id > 0 && Db::value('SELECT id FROM groups WHERE id = ?', [$id])) {
            $_SESSION['admin_group'] = $id;
            redirect(url('home'));
        }
        $_SESSION['admin_group'] = 0;
        redirect(url('admin'));
    }

    private const WIZARD_STEPS = 5;

    /** Руководство администратора по работе с сайтом (с картинками). */
    public function guide(): void
    {
        view('admin_guide', ['title' => 'Руководство администратора']);
    }

    /** Черновик мастера регистрации и настройки группы. */
    private static function wizardDraft(): array
    {
        $defaults = [
            'step' => 1,
            'name' => '',
            'is_active' => 1,
            'registration_open' => 1,
            'stream_url' => '',
            'finance_enabled' => 1,
            'participants_count_mode' => 'present',
            'week_starts_on' => 'mon',
            'meetings_auto_enabled' => 0,
            'meetings_auto_schedule' => [],
            'senior_choice' => 'create',
            'senior_address_term' => 'брат',
            'senior_name' => '',
            'senior_email' => '',
            'senior_password' => '',
            'senior_password_confirm' => '',
        ];
        $saved = $_SESSION['admin_wizard'] ?? [];
        return array_merge($defaults, is_array($saved) ? $saved : []);
    }

    private static function saveWizardDraft(array $draft): void
    {
        $_SESSION['admin_wizard'] = $draft;
    }

    /** Мастер: пошаговая регистрация и настройка новой группы. */
    public function wizard(): void
    {
        $stepParam = get_str('step', '');
        if ($stepParam === 'done') {
            $result = $_SESSION['admin_wizard_result'] ?? null;
            if (!$result) {
                redirect(url('admin', ['tab' => 'groups']));
            }
            unset($_SESSION['admin_wizard_result']);
            $group = Db::fetch('SELECT * FROM groups WHERE id = ?', [(int)$result['group_id']]);
            $senior = !empty($result['senior_id'])
                ? Db::fetch('SELECT id, address_term, name, email, login, role FROM users WHERE id = ?', [(int)$result['senior_id']])
                : null;
            view('admin_wizard', [
                'title' => 'Группа создана',
                'step' => 'done',
                'data' => [],
                'errors' => [],
                'result' => $result,
                'group' => $group,
                'senior' => $senior,
                'weekdayLabels' => [],
            ]);
            return;
        }

        $draft = self::wizardDraft();
        $step = (int)$draft['step'];
        if ($stepParam !== '' && ctype_digit($stepParam)) {
            $step = (int)$stepParam;
        }
        $step = max(1, min(self::WIZARD_STEPS, $step));
        $errors = $_SESSION['admin_wizard_errors'] ?? [];
        unset($_SESSION['admin_wizard_errors']);

        view('admin_wizard', [
            'title' => 'Мастер: регистрация и настройка группы',
            'step' => $step,
            'data' => $draft,
            'errors' => $errors,
            'result' => null,
            'group' => null,
            'senior' => null,
            'weekdayLabels' => [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'],
        ]);
    }

    /** Обработка шагов мастера: далее / назад / отмена / создание. */
    public function wizardSave(): void
    {
        $action = input('action', 'next');
        if ($action === 'cancel') {
            unset($_SESSION['admin_wizard'], $_SESSION['admin_wizard_errors'], $_SESSION['admin_wizard_result']);
            redirect(url('admin', ['tab' => 'groups']));
        }
        $draft = self::wizardDraft();
        if ($action === 'back') {
            $draft['step'] = max(1, (int)$draft['step'] - 1);
            self::saveWizardDraft($draft);
            redirect(url('admin_group_wizard', ['step' => $draft['step']]));
        }

        $step = max(1, min(self::WIZARD_STEPS, (int)input('step', (string)$draft['step'])));
        $errors = [];

        if ($step === 1) {
            $draft['name'] = trim(input('name'));
            $draft['is_active'] = input('is_active', '0') === '1' ? 1 : 0;
            if (mb_strlen($draft['name']) < 2) {
                $errors[] = 'Укажите название группы (не менее 2 символов)';
            }
            if (mb_strlen($draft['name']) > 100) {
                $errors[] = 'Название группы — не длиннее 100 символов';
            }
        } elseif ($step === 2) {
            $choice = input('senior_choice', 'create');
            $draft['senior_choice'] = in_array($choice, ['create', 'none'], true) ? $choice : 'create';
            $draft['senior_address_term'] = input('senior_address_term', 'брат');
            $draft['senior_name'] = trim(input('senior_name'));
            $draft['senior_email'] = mb_strtolower(trim(input('senior_email')));
            $draft['senior_password'] = (string)($_POST['senior_password'] ?? '');
            $draft['senior_password_confirm'] = (string)($_POST['senior_password_confirm'] ?? '');
            if ($draft['senior_choice'] === 'create') {
                if (!in_array($draft['senior_address_term'], ADDRESS_TERMS, true)) {
                    $errors[] = 'Выберите обращение Старшего (брат или сестра)';
                }
                if (mb_strlen($draft['senior_name']) < 2) {
                    $errors[] = 'Укажите имя Старшего (не менее 2 символов)';
                }
                $loe = resolve_login_email($draft['senior_email']);
                if ($loe['error']) {
                    $errors[] = $loe['error'];
                } elseif (user_email_taken($loe['email'])
                    || Db::fetch('SELECT id FROM users WHERE lower(login) = lower(?)', [$loe['login']])) {
                    $errors[] = 'Пользователь с таким email уже существует';
                }
                if (mb_strlen($draft['senior_password']) < 6) {
                    $errors[] = 'Пароль Старшего должен быть не короче 6 символов';
                } elseif ($draft['senior_password'] !== $draft['senior_password_confirm']) {
                    $errors[] = 'Пароли Старшего не совпадают';
                }
            }
        } elseif ($step === 3) {
            $draft['registration_open'] = input('registration_open', '0') === '1' ? 1 : 0;
        } elseif ($step === 4) {
            $draft['stream_url'] = trim(input('stream_url'));
            $draft['finance_enabled'] = input('finance_enabled', '0') === '1' ? 1 : 0;
            $mode = input('participants_count_mode', 'present');
            $draft['participants_count_mode'] = in_array($mode, ['present', 'all'], true) ? $mode : 'present';
            $draft['week_starts_on'] = input('week_starts_on', 'mon') === 'sun' ? 'sun' : 'mon';
            $draft['meetings_auto_enabled'] = input('meetings_auto_enabled', '0') === '1' ? 1 : 0;
            $schedule = [];
            $days = is_array($_POST['meetings_auto_days'] ?? null) ? $_POST['meetings_auto_days'] : [];
            $times = is_array($_POST['meetings_auto_time'] ?? null) ? $_POST['meetings_auto_time'] : [];
            foreach ($days as $day) {
                $dnum = (int)$day;
                if ($dnum < 1 || $dnum > 7) {
                    continue;
                }
                $time = trim((string)($times[$dnum] ?? ''));
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                    $time = AUTO_MEETINGS_DEFAULT_TIME;
                }
                $schedule[$dnum] = $time;
            }
            ksort($schedule);
            $draft['meetings_auto_schedule'] = $schedule;
            if ($draft['stream_url'] !== '' && (!filter_var($draft['stream_url'], FILTER_VALIDATE_URL)
                    || !preg_match('#^https?://#i', $draft['stream_url']))) {
                $errors[] = 'Ссылка на трансляцию должна начинаться с http:// или https://';
            }
        }

        if ($errors) {
            $draft['step'] = $step;
            self::saveWizardDraft($draft);
            $_SESSION['admin_wizard_errors'] = $errors;
            redirect(url('admin_group_wizard', ['step' => $step]));
        }

        if ($step < self::WIZARD_STEPS) {
            $draft['step'] = $step + 1;
            self::saveWizardDraft($draft);
            redirect(url('admin_group_wizard', ['step' => $draft['step']]));
        }

        $res = group_setup_create([
            'name' => $draft['name'],
            'is_active' => (bool)$draft['is_active'],
            'registration_open' => (bool)$draft['registration_open'],
            'stream_url' => $draft['stream_url'],
            'finance_enabled' => (bool)$draft['finance_enabled'],
            'participants_count_mode' => $draft['participants_count_mode'],
            'week_starts_on' => $draft['week_starts_on'],
            'meetings_auto_enabled' => (bool)$draft['meetings_auto_enabled'],
            'meetings_auto_schedule' => $draft['meetings_auto_schedule'],
            'senior_choice' => $draft['senior_choice'],
            'senior_address_term' => $draft['senior_address_term'],
            'senior_name' => $draft['senior_name'],
            'senior_email' => $draft['senior_email'],
            'senior_password' => $draft['senior_password'],
            'senior_password_confirm' => $draft['senior_password_confirm'],
        ]);
        if ($res['errors']) {
            $draft['step'] = self::WIZARD_STEPS;
            self::saveWizardDraft($draft);
            $_SESSION['admin_wizard_errors'] = $res['errors'];
            redirect(url('admin_group_wizard', ['step' => self::WIZARD_STEPS]));
        }
        unset($_SESSION['admin_wizard'], $_SESSION['admin_wizard_errors']);
        $_SESSION['admin_wizard_result'] = $res;
        set_flash('Группа создана');
        redirect(url('admin_group_wizard', ['step' => 'done']));
    }

    /** Перевод участников в другую группу (история остаётся в старой группе). */
    public function userMove(): void
    {
        $targetId = (int)($_POST['target_group_id'] ?? 0);
        $userIds = array_values(array_unique(array_map('intval', (array)post('user_ids', []))));
        $target = $targetId > 0 ? Db::fetch('SELECT * FROM groups WHERE id = ?', [$targetId]) : null;
        if (!$target) {
            set_flash('Выберите группу, в которую перевести', 'danger');
            redirect(url('admin', ['tab' => 'move']));
        }
        if (!$userIds) {
            set_flash('Отметьте участников для перевода', 'danger');
            redirect(url('admin', ['tab' => 'move']));
        }
        $res = group_move_users($userIds, $targetId);
        $moved = $res['moved'];
        $skipped = $res['skipped'];
        $msg = 'Переведено участников: ' . $moved;
        if ($skipped > 0) {
            $msg .= '. Пропущено: ' . $skipped . ' (Старший группы, Администратор или уже в этой группе)';
        }
        set_flash($msg, $moved > 0 ? 'success' : 'warning');
        redirect(url('admin', ['tab' => 'move']));
    }

    /** Регистрация нового администратора (отдельная учётная запись). */
    public function createAdmin(): void
    {
        $res = admin_register_user([
            'address_term' => input('address_term', 'брат'),
            'name' => input('name'),
            'login' => input('login'),
            'email' => input('email'),
            'password' => (string)($_POST['password'] ?? ''),
            'password_confirm' => (string)($_POST['password_confirm'] ?? ''),
            'group_id' => (int)input('group_id', '0'),
        ]);
        if ($res['errors']) {
            set_flash(implode('<br>', array_map('e', $res['errors'])), 'danger');
            redirect(url('admin', ['tab' => 'admins']));
        }
        set_flash('Администратор зарегистрирован', 'success');
        redirect(url('admin', ['tab' => 'admins']));
    }

    /** Назначение администратором активного участника одной из групп. */
    public function promoteAdmin(): void
    {
        $id = (int)($_POST['user_id'] ?? 0);
        $back = ['tab' => 'admins'];
        $returnGroup = input('promote_group', 'all');
        if (preg_match('/^\d+$/', $returnGroup) && (int)$returnGroup > 0) {
            $back['promote_group'] = (int)$returnGroup;
        }
        $res = admin_promote_user($id);
        if ($res['errors']) {
            set_flash(implode('<br>', array_map('e', $res['errors'])), 'danger');
            redirect(url('admin', $back));
        }
        $user = Db::fetch('SELECT id, address_term, name FROM users WHERE id = ?', [$res['id']]);
        set_flash(
            'Участник назначен Администратором: ' . e($user ? full_name($user) : '#' . $res['id']),
            'success'
        );
        redirect(url('admin', $back));
    }
}
