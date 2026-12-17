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
