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
        if (!in_array($tab, ['groups', 'pending', 'move'], true)) {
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
             WHERE u.role != 'Администратор'
             ORDER BY g.name, u.name"
        );

        view('admin', [
            'title' => 'Администрирование',
            'tab' => $tab,
            'groups' => $groups,
            'pending' => $pending,
            'moveGroups' => $moveGroups,
            'moveUsers' => $moveUsers,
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
                'SELECT id, role FROM users WHERE id = ? AND group_id = ?',
                [$seniorId, $id]
            ) : null;
            if (!$senior) {
                $errors[] = 'Старший должен быть участником этой группы';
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
}
