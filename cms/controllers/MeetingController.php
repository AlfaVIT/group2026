<?php

class MeetingController
{
    public function view(): void
    {
        $id = (int)($_GET['id'] ?? 0);

        $meeting = Db::fetch(
            'SELECT m.*, p.title AS place_title, p.region, p.district, p.locality, p.street,
                    p.house, p.house_letter, p.entrance, p.floor, p.apartment, p.intercom,
                    p.geo_link, p.note AS place_note,
                    u.name AS owner_name, u.address_term AS owner_term,
                    su.name AS senior_name, su.address_term AS senior_term
             FROM meetings m
             LEFT JOIN places p ON p.id = m.place_id
             LEFT JOIN users u ON u.id = p.owner_id
             LEFT JOIN users su ON su.id = m.senior_user_id
             WHERE m.id = ? AND m.group_id = ?',
            [$id, current_group_id()]
        );

        if (!$meeting) {
            http_response_code(404);
            view('errors/404', ['title' => 'Встреча не найдена']);
            return;
        }

        $roles = sort_by_name(Db::fetchAll(
            'SELECT mr.meeting_id, mr.role, mr.user_id, u.name, u.address_term
             FROM meeting_roles mr JOIN users u ON u.id = mr.user_id
             WHERE mr.meeting_id = ?',
            [$id]
        ));

        // Отметившихся участников видят все, причину отсутствия — только те,
        // у кого есть право смотреть явку (Старший/Помощник).
        $canViewAttendance = Auth::can('view_attendance');
        $attendance = [];
        $rows = Db::fetchAll(
            'SELECT a.*, u.name, u.address_term
             FROM attendance a JOIN users u ON u.id = a.user_id
             WHERE a.meeting_id = ?',
            [$id]
        );
        $byUser = [];
        foreach ($rows as $r) {
            $byUser[$r['user_id']] = $r;
        }
        $order = ['present' => 0, 'online' => 1, 'absent' => 2, 'undecided' => 3, '' => 4];
        foreach (attendance_eligible() as $u) {
            $row = $byUser[$u['id']] ?? null;
            $status = $row ? $row['status'] : '';
            $attendance[] = [
                'user_id'     => (int)$u['id'],
                'name'        => $u['name'],
                'address_term' => $u['address_term'],
                'role'        => $u['role'],
                'status'      => $status,
                'reason'      => ($row && $canViewAttendance) ? trim((string)$row['reason']) : '',
                'updated_at'  => $row ? $row['updated_at'] : '',
                '_order'      => $order[$status] ?? 4,
            ];
        }
        usort($attendance, function ($a, $b) {
            return [$a['_order'], mb_strtolower($a['name'])] <=> [$b['_order'], mb_strtolower($b['name'])];
        });

        $expenses = [];
        $expensesTotal = 0.0;
        $myExpensesTotal = 0.0;
        if (Setting::financeEnabled() && (Auth::can('view_expenses') || Auth::can('add_expense'))) {
            $expenses = Db::fetchAll(
                'SELECT e.*, u.name, u.address_term
                 FROM expenses e JOIN users u ON u.id = e.user_id
                 WHERE e.meeting_id = ? ORDER BY e.created_at DESC',
                [$id]
            );
            // amount зашифрован — SUM() в SQL не работает; копейки дают точный итог
            $totalCents = 0;
            $myCents = 0;
            foreach ($expenses as $e) {
                $cents = amount_cents($e['amount']);
                $totalCents += $cents;
                if ((int)$e['user_id'] === Auth::id()) {
                    $myCents += $cents;
                }
            }
            $expensesTotal = cents_amount($totalCents);
            $myExpensesTotal = cents_amount($myCents);
            if (!Auth::can('view_expenses')) {
                $expenses = array_values(array_filter($expenses, fn($e) => (int)$e['user_id'] === Auth::id()));
                $expensesTotal = $myExpensesTotal;
            }
        }

        $activeUsers = [];
        if (Auth::can('view_attendance') || Auth::can('assign_roles')) {
            $activeUsers = sort_by_name(Db::fetchAll(
                'SELECT id, address_term, name FROM users WHERE is_active = 1 AND is_approved = 1 AND group_id = ?',
                [current_group_id()]
            ));
        }

        $my = Db::fetch('SELECT * FROM attendance WHERE meeting_id = ? AND user_id = ?', [$id, Auth::id()]);
        if (!$my) {
            $my = ['status' => '', 'reason' => ''];
        }

        $checklist = [];
        foreach (Db::fetchAll('SELECT item, checked, comment FROM meeting_checklist WHERE meeting_id = ?', [$id]) as $cl) {
            $checklist[$cl['item']] = ['checked' => (int)$cl['checked'], 'comment' => (string)$cl['comment']];
        }

        $placePhotos = $meeting['place_id']
            ? Db::fetchAll('SELECT * FROM place_photos WHERE place_id = ? ORDER BY sort, id', [(int)$meeting['place_id']])
            : [];

        // Конспекты: свой (для редактирования) и публичные записи других участников
        $myNote = null;
        $myNoteFiles = [];
        $publicNotes = [];
        if (Auth::id()) {
            $myNote = Db::fetch('SELECT * FROM meeting_notes WHERE meeting_id = ? AND user_id = ?', [$id, Auth::id()]);
            if ($myNote) {
                $myNoteFiles = Db::fetchAll(
                    'SELECT * FROM meeting_note_files WHERE note_id = ? ORDER BY id',
                    [(int)$myNote['id']]
                );
            }
            $publicNotes = Db::fetchAll(
                'SELECT n.*, u.address_term, u.name
                 FROM meeting_notes n JOIN users u ON u.id = n.user_id
                 WHERE n.meeting_id = ? AND n.visibility = \'public\' AND n.user_id != ?
                   AND (TRIM(COALESCE(n.body, \'\')) != \'\'
                        OR EXISTS (SELECT 1 FROM meeting_note_files f WHERE f.note_id = n.id))
                 ORDER BY n.updated_at DESC',
                [$id, Auth::id()]
            );
            foreach ($publicNotes as &$pn) {
                $pn['files'] = Db::fetchAll(
                    'SELECT * FROM meeting_note_files WHERE note_id = ? ORDER BY id',
                    [(int)$pn['id']]
                );
            }
            unset($pn);
        }

        $presentCount = present_count($id);
        $guestNames = meeting_guest_names((string)$meeting['guests']);
        $participantsCount = meeting_participants_count($id, $meeting);
        $ancestors = meeting_ancestors($id);
        $children = meeting_children($id);

        view('meeting', [
            'title' => (meeting_kind($meeting) !== 'meeting' ? meeting_kind_label(meeting_kind($meeting)) . ' ' : 'Встреча ')
                . meeting_period_label($meeting),
            'meeting' => $meeting,
            'ancestors' => $ancestors,
            'children' => $children,
            'roles' => $roles,
            'attendance' => $attendance,
            'expenses' => $expenses,
            'expensesTotal' => $expensesTotal,
            'activeUsers' => $activeUsers,
            'myAttendance' => $my,
            'presentCount' => $presentCount,
            'participantsCount' => $participantsCount,
            'guestNames' => $guestNames,
            'checklist' => $checklist,
            'placePhotos' => $placePhotos,
            'myNote' => $myNote,
            'myNoteFiles' => $myNoteFiles,
            'publicNotes' => $publicNotes,
            'canWriteNotes' => Auth::can('write_notes'),
        ]);
    }

    public function edit(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $gid = current_group_id();
        $meeting = $id
            ? Db::fetch('SELECT * FROM meetings WHERE id = ? AND group_id = ?', [$id, $gid])
            : null;

        if ($id && !$meeting) {
            http_response_code(404);
            view('errors/404', ['title' => 'Встреча не найдена']);
            return;
        }

        $tags = unique_labels(array_column(
            Db::fetchAll("SELECT tag FROM meetings WHERE tag != '' AND group_id = ?", [$gid]),
            'tag'
        ));
        $usedTypes = array_column(
            Db::fetchAll("SELECT meeting_type FROM meetings WHERE meeting_type != '' AND group_id = ?", [$gid]),
            'meeting_type'
        );
        $meetingTypes = unique_labels(array_merge(MEETING_TYPE_PRESETS, $usedTypes));
        $guestUsers = sort_by_name(Db::fetchAll(
            "SELECT id, address_term, name FROM users WHERE role = 'Гость' AND is_active = 1 AND is_approved = 1 AND group_id = ?",
            [$gid]
        ));
        $prev = $_SESSION['meeting_form'] ?? null;
        unset($_SESSION['meeting_form']);

        $data = $prev ?? $meeting ?? [
            'date' => date('Y-m-d\TH:i', strtotime('+1 week')),
            'date_end' => '',
            'place_id' => '',
            'topic' => '',
            'tag' => '',
            'meeting_type' => '',
            'materials' => '[]',
            'guests' => '',
            'stream_url' => '',
            'kind' => 'meeting',
            'parent_id' => '',
        ];

        // Вид события и родитель: родителем может быть только выезд или событие.
        $data['kind'] = (string)($data['kind'] ?? 'meeting');
        if (!isset(MEETING_KINDS[$data['kind']])) {
            $data['kind'] = 'meeting';
        }
        $prefillParent = (int)get_str('parent_id');
        if ($prefillParent > 0 && (int)($data['parent_id'] ?? 0) === 0) {
            $data['parent_id'] = $prefillParent;
        }
        $data['parent_id'] = (int)($data['parent_id'] ?? 0);
        // список родителей сразу ограничен датой события; выбранный родитель
        // остаётся в списке даже если дата вне его периода (с пометкой)
        $parents = meeting_container_options(
            $id ?: null,
            $data,
            (int)$data['parent_id']
        );
        if ($data['parent_id'] > 0 && !isset($parents[$data['parent_id']])) {
            // родитель мог быть удалён — просто не показываем выбор
            $data['parent_id'] = 0;
        }
        $hasChildren = $id ? meeting_has_children($id) : false;

        // в форме — только активные места; уже выбранное (в т.ч. у старой встречи)
        // показываем всегда, чтобы редактирование не теряло место
        $currentPlaceId = (int)($data['place_id'] ?? 0);
        $places = Db::fetchAll(
            'SELECT * FROM places WHERE group_id = ? AND (is_active = 1 OR id = ?) ORDER BY title',
            [$gid, $currentPlaceId]
        );

        $guestIds = array_values(array_filter(
            array_map('trim', explode(',', (string)($data['guests'] ?? ''))),
            'ctype_digit'
        ));

        $seniorCandidates = [];
        $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
        if ($id) {
            $presentMembers = sort_by_name(Db::fetchAll(
                "SELECT id, address_term, name FROM users
                 WHERE is_active = 1 AND is_approved = 1 AND group_id = ? AND role IN ($ph)
                   AND EXISTS (SELECT 1 FROM attendance a
                               WHERE a.meeting_id = ? AND a.user_id = users.id
                                 AND a.status = 'present')",
                array_merge([$gid], ATTENDANCE_ROLES, [$id])
            ));
        } else {
            $presentMembers = sort_by_name(Db::fetchAll(
                "SELECT id, address_term, name FROM users
                 WHERE is_active = 1 AND is_approved = 1 AND group_id = ? AND role IN ($ph)",
                array_merge([$gid], ATTENDANCE_ROLES)
            ));
        }
        foreach (array_merge($presentMembers, $guestUsers) as $cu) {
            $seniorCandidates[(int)$cu['id']] = $cu;
        }
        $curSenior = (int)($data['senior_user_id'] ?? 0);
        if ($curSenior && !isset($seniorCandidates[$curSenior])) {
            $su = Db::fetch('SELECT id, address_term, name FROM users WHERE id = ? AND group_id = ?', [$curSenior, $gid]);
            if ($su) {
                $seniorCandidates[(int)$su['id']] = $su;
            }
        }
        $seniorCandidates = array_values($seniorCandidates);
        usort($seniorCandidates, function ($a, $b) {
            return mb_strtolower($a['name']) <=> mb_strtolower($b['name']);
        });

        view('meeting_edit', [
            'title' => $meeting ? 'Редактирование встречи' : 'Новое событие',
            'meeting' => $meeting,
            'data' => $data,
            'serviceType' => meeting_service_type($data),
            'places' => $places,
            'tags' => $tags,
            'meetingTypes' => $meetingTypes,
            'guestUsers' => $guestUsers,
            'guestIds' => $guestIds,
            'materials' => decode_materials($data['materials']),
            'seniorCandidates' => $seniorCandidates,
            'parents' => $parents,
            'kinds' => MEETING_KINDS,
            'hasChildren' => $hasChildren,
        ]);
    }

    /** Список родителей для выбранной даты (AJAX при смене даты в форме). */
    public function parents(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        $id = (int)get_str('id', '0');
        $date = get_str('date', '');
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $date)) {
            $date = '';
        }
        $dateEnd = get_str('date_end', '');
        if ($dateEnd !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $dateEnd)) {
            $dateEnd = '';
        }
        $keep = (int)get_str('keep', '0');

        $options = meeting_container_options(
            $id > 0 ? $id : null,
            ['date' => $date, 'date_end' => $dateEnd],
            $keep > 0 ? $keep : null
        );
        $list = [];
        foreach ($options as $parentId => $label) {
            $list[] = ['id' => (int)$parentId, 'label' => $label];
        }
        echo json_encode(['ok' => true, 'options' => $list], JSON_UNESCAPED_UNICODE);
    }

    public function save(): void
    {        $id = (int)($_POST['id'] ?? 0);
        $placeId = (int)input('place_id');
        // дату храним в одном формате (datetime-local): сравнения m.date с today()
        // в остальном коде строковые, поэтому «1.2.2026 18:00» недопустимо
        $dateRaw = input('date');
        $dateTs = $dateRaw !== '' ? strtotime($dateRaw) : false;
        $date = $dateTs !== false ? date('Y-m-d\TH:i', $dateTs) : '';
        $dateEndRaw = input('date_end');
        $dateEnd = '';
        if ($dateEndRaw !== '') {
            $dateEndTs = strtotime($dateEndRaw);
            if ($dateEndTs !== false) {
                $dateEnd = meeting_normalize_date_end($date, date('Y-m-d\TH:i', $dateEndTs));
            }
        }
        $topic = input('topic');
        $tag = trim(input('tag'));
        $meetingType = trim(input('meeting_type'));
        $serviceType = input('service_type');
        if (!in_array($serviceType, ['liturgy', 'vespers'], true)) {
            // форма без поля (старая) — решаем по времени начала
            $serviceType = meeting_default_service_type($date);
        }
        $streamUrl = input('stream_url');
        $seniorUserId = (int)post('senior_user_id', 0);

        $kind = input('kind', 'meeting');
        if (!isset(MEETING_KINDS[$kind])) {
            $kind = 'meeting';
        }
        $parentId = (int)post('parent_id', 0);

        $errors = [];
        $gid = current_group_id();
        $guestIds = array_values(array_unique(array_map('intval', (array)post('guests', []))));
        if ($guestIds) {
            $ph = implode(',', array_fill(0, count($guestIds), '?'));
            $validIds = array_flip(array_map(
                'intval',
                array_column(Db::fetchAll(
                    "SELECT id FROM users WHERE role = 'Гость' AND is_active = 1 AND is_approved = 1
                       AND group_id = ? AND id IN ($ph)",
                    array_merge([$gid], $guestIds)
                ), 'id')
            ));
            foreach ($guestIds as $guestId) {
                if (!isset($validIds[$guestId])) {
                    $errors[] = 'Указан некорректный гость';
                    break;
                }
            }
        }
        $guests = implode(',', $guestIds);

        if ($date === '') {
            $errors[] = 'Укажите корректную дату проведения';
        }
        if ($dateEndRaw !== '' && $dateEnd === '') {
            $errors[] = 'Укажите корректную дату окончания';
        }
        $datesError = meeting_dates_error($date, $dateEnd);
        if ($datesError !== null) {
            $errors[] = $datesError;
        }
        $kindError = meeting_kind_error($id, $kind);
        if ($kindError !== null) {
            $errors[] = $kindError;
        }
        $parentError = meeting_parent_error($id ?: null, $parentId);
        if ($parentError !== null) {
            $errors[] = $parentError;
        }
        if (mb_strlen($tag) > 50) {
            $errors[] = 'Метка встречи не длиннее 50 символов';
        }
        if (mb_strlen($meetingType) > 60) {
            $errors[] = 'Название события — не длиннее 60 символов';
        }
        if ($streamUrl !== '' && (!filter_var($streamUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $streamUrl))) {
            $errors[] = 'Ссылка на трансляцию должна начинаться с http:// или https://';
        }
        if ($placeId) {
            $placeRow = Db::fetch('SELECT id, is_active FROM places WHERE id = ? AND group_id = ?', [$placeId, $gid]);
            if (!$placeRow) {
                $errors[] = 'Указанное место не найдено';
            } elseif (!(int)$placeRow['is_active']) {
                // место могло быть деактивировано уже после создания встречи —
                // такую встречу разрешаем сохранить с прежним местом
                $currentPlaceId = $id
                    ? (int)(Db::value('SELECT place_id FROM meetings WHERE id = ? AND group_id = ?', [$id, $gid]) ?? 0)
                    : 0;
                if ($currentPlaceId !== $placeId) {
                    $errors[] = 'Выбранное место встречи неактивно';
                }
            }
        }
        if ($seniorUserId && !Db::fetch(
            'SELECT id FROM users WHERE id = ? AND is_active = 1 AND is_approved = 1 AND group_id = ?',
            [$seniorUserId, $gid]
        )) {
            $errors[] = 'Указан некорректный старший на встрече';
        }

        $materials = [];
        $titles = post('mat_title') ?: [];
        $types = post('mat_type') ?: [];
        $texts = post('mat_text') ?: [];
        $urls = post('mat_url') ?: [];
        foreach ($titles as $i => $mt) {
            $type = $types[$i] ?? 'text';
            $title = trim((string)$mt);
            if ($type === 'link') {
                $url = trim((string)($urls[$i] ?? ''));
                if ($url === '') {
                    continue;
                }
                if (!preg_match('~^https?://~i', $url)) {
                    $url = 'https://' . $url;
                }
                $materials[] = ['type' => 'link', 'title' => $title, 'url' => $url];
            } else {
                $text = trim((string)($texts[$i] ?? ''));
                if ($text === '') {
                    continue;
                }
                $materials[] = ['type' => 'text', 'title' => $title, 'text' => $text];
            }
        }

        if ($errors) {
            // при AJAX-отправке страница не перезагружается, введённые значения
            // остаются в форме — черновик в сессии не нужен и потом «всплыл» бы
            // при следующем открытии формы
            if (!is_ajax()) {
                $_SESSION['meeting_form'] = [
                    'date' => $date,
                    'date_end' => $dateEnd,
                    'place_id' => $placeId,
                    'topic' => $topic,
                    'tag' => $tag,
                    'meeting_type' => $meetingType,
                    'service_type' => $serviceType,
                    'materials' => json_encode($materials, JSON_UNESCAPED_UNICODE),
                    'guests' => $guests,
                    'stream_url' => $streamUrl,
                    'senior_user_id' => $seniorUserId ?: null,
                    'kind' => $kind,
                    'parent_id' => $parentId,
                ];
            }
            set_flash(implode('<br>', $errors), 'danger');
            redirect(url('meeting_edit', ['id' => $id ?: null]));
        }

        $data = [
            'date' => $date,
            'date_end' => $dateEnd !== '' ? $dateEnd : null,
            'place_id' => $placeId ?: null,
            'parent_id' => $parentId ?: null,
            'kind' => $kind,
            'topic' => $topic,
            'tag' => $tag,
            'meeting_type' => $meetingType,
            'service_type' => $serviceType,
            'materials' => json_encode($materials, JSON_UNESCAPED_UNICODE),
            'guests' => $guests,
            'senior_user_id' => $seniorUserId ?: null,
            'stream_url' => $streamUrl,
        ];

        if ($id) {
            if (!Db::fetch('SELECT id FROM meetings WHERE id = ? AND group_id = ?', [$id, $gid])) {
                http_response_code(404);
                exit('Встреча не найдена');
            }
            Db::update('meetings', $data, ['id' => $id]);
            $meetingId = $id;
        } else {
            $data['group_id'] = $gid;
            $meetingId = Db::insert('meetings', $data);
        }

        set_flash('Встреча сохранена');
        redirect(url('meeting', ['id' => $meetingId]));
    }

    public function delete(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        if (!Db::fetch('SELECT id FROM meetings WHERE id = ? AND group_id = ?', [$id, current_group_id()])) {
            http_response_code(404);
            exit('Встреча не найдена');
        }
        // удаляем файлы конспектов с диска (записи уйдут каскадом)
        $noteFiles = Db::fetchAll(
            'SELECT f.file_path FROM meeting_note_files f
             JOIN meeting_notes n ON n.id = f.note_id WHERE n.meeting_id = ?',
            [$id]
        );
        Db::delete('meetings', ['id' => $id]);
        foreach ($noteFiles as $nf) {
            $path = BASE_PATH . '/data/notes/' . $nf['file_path'];
            if (is_file($path)) {
                @unlink($path);
            }
        }
        set_flash('Встреча удалена', 'info');
        redirect(url('home'));
    }

    /** Отдаёт встречу файлом .ics — добавление в календарь (на мобильных — в календарь устройства). */
    public function ics(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $meeting = Db::fetch(
            'SELECT m.*, p.title AS place_title, p.region, p.district, p.locality, p.street,
                    p.house, p.house_letter, p.entrance, p.floor, p.apartment, p.intercom, p.geo_link,
                    su.name AS senior_name, su.address_term AS senior_term
             FROM meetings m
             LEFT JOIN places p ON p.id = m.place_id
             LEFT JOIN users su ON su.id = m.senior_user_id
             WHERE m.id = ? AND m.group_id = ?',
            [$id, current_group_id()]
        );
        if (!$meeting) {
            http_response_code(404);
            exit('Встреча не найдена');
        }

        $ics = build_meeting_ics($meeting);
        $ts = strtotime((string)$meeting['date']);
        // iOS открывает .ics в календаре напрямую (inline), остальные — скачивают файл
        $disposition = is_ios_client() ? 'inline' : 'attachment';
        header('Content-Type: text/calendar; charset=UTF-8');
        header('Content-Disposition: ' . $disposition . '; filename="meeting-' . date('Ymd', $ts ?: time()) . '.ics"');
        header('Cache-Control: no-store');
        echo $ics;
        exit;
    }
}