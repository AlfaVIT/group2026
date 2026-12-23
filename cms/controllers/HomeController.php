<?php

class HomeController
{
    public function index(): void
    {
        $data = $this->meetingsData();
        $gid = current_group_id();

        $sel = null;
        $selParam = get_str('sel');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $selParam)) {
            $sel = $selParam;
        }
        $mParam = null;
        $monthParam = get_str('m');
        if (preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $mParam = $monthParam;
        }

        $selected = null;
        if ($sel) {
            foreach (array_merge($data['upcoming'], $data['past']) as $meeting) {
                if (meeting_occurs_on($meeting, $sel)) {
                    $selected = $meeting;
                    break;
                }
            }
        } elseif (!$mParam) {
            $selected = $data['upcoming'][0] ?? null;
        } else {
            // в прошедшие месяцы встреч в upcoming нет — ищем и среди прошедших,
            // иначе при листании календаря назад карточка не показывается
            foreach (array_merge($data['upcoming'], $data['past']) as $meeting) {
                if (meeting_occurs_in_month($meeting, $mParam)) {
                    $selected = $meeting;
                    break;
                }
            }
        }

        // В день может быть несколько встреч: показываем все в хронологическом
        // порядке. Список дня берём напрямую из базы — он не ограничен
        // «последними 30 встречами главной».
        $selectedDate = null;
        if ($sel) {
            $selectedDate = $sel;
        } elseif ($selected) {
            $selectedDate = meeting_day_start($selected);
            // многодневное событие, идущее сегодня, показываем на сегодняшнем дне
            if (meeting_occurs_on($selected, today())) {
                $selectedDate = today();
            }
            if ($mParam) {
                $monthFirst = $mParam . '-01';
                $monthLast = date('Y-m-t', strtotime($monthFirst));
                if ($selectedDate < $monthFirst) {
                    $selectedDate = $monthFirst;
                } elseif ($selectedDate > $monthLast) {
                    $selectedDate = $monthLast;
                }
            }
        }
        $selectedMeetings = $selectedDate ? $this->meetingsByDate($selectedDate) : [];
        if ($selectedMeetings) {
            $selected = $selectedMeetings[0];
            $extra = $this->withSummary($selectedMeetings);
            $data['attendanceSummary'] += $extra['attendanceSummary'];
            $data['roleAssignment'] += $extra['roleAssignment'];
            $data['myAttendance'] += $extra['myAttendance'];
        } else {
            $selected = null;
        }

        $stripMonth = $mParam ?? ($selectedDate ? substr($selectedDate, 0, 7) : null);

        $monthNames = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
            'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
        $todayN = (int)date('n');
        $todayJ = (int)date('j');
        $curY = (int)date('Y');
        $bdYears = [];
        for ($i = 0; $i < 12; $i++) {
            $n = ($todayN + $i - 1) % 12 + 1;
            $bdYears[$n] = $n >= $todayN ? $curY : $curY + 1;
        }
        $birthdays = [];
        $canViewPd = Auth::can('view_pd');
        if ($canViewPd) {
            foreach (Db::fetchAll(
                "SELECT id, address_term, name, avatar, birthday FROM users
                 WHERE is_active = 1 AND is_approved = 1 AND personal_consent = 1 AND group_id = ?",
                [$gid]
            ) as $u) {
                $b = (string)$u['birthday'];
                if ($b === '') {
                    continue;
                }
                $noYear = !birthday_has_year($b);
                $ts = strtotime($noYear ? '2000-' . substr($b, 5) : $b);
                if ($ts === false) {
                    continue;
                }
                $m = (int)date('n', $ts);
                $day = (int)date('j', $ts);
                $occY = $bdYears[$m];
                $turns = $noYear ? null : ($occY - (int)date('Y', $ts));
                if ($turns !== null && $turns < 0) {
                    continue;
                }
                $status = 'upcoming';
                if ($m === $todayN && $day === $todayJ) {
                    $status = 'today';
                } elseif ($m === $todayN && $day < $todayJ) {
                    $status = 'passed';
                }
                $birthdays[$m][] = [
                    'id'        => (int)$u['id'],
                    'name'      => $u['name'],
                    'avatarUrl' => user_avatar_url($u),
                    'day'       => $day,
                    'month'     => $monthNames[$m],
                    'turns'     => $turns,
                    'status'    => $status,
                    'year'      => $occY,
                ];
            }
        }
        foreach ($birthdays as &$list) {
            usort($list, fn($a, $b) => $a['day'] <=> $b['day']);
        }
        unset($list);

        // Телефон показываем только тем, кто его не скрыл, но участник с email
        // или Telegram должен оставаться в списке контактов, даже скрыв телефон.
        $contacts = $canViewPd ? sort_by_name(array_values(array_filter(
            Db::fetchAll(
                "SELECT name, address_term, avatar, phone, hide_phone, email, telegram, id
                 FROM users
                 WHERE is_active = 1 AND is_approved = 1 AND personal_consent = 1 AND group_id = ?",
                [$gid]
            ),
            // контакты показываем тем, у кого есть телефон (не скрыт), email или Telegram;
            // проверяем в PHP: телефон и email зашифрованы, в SQL их не отфильтровать
            static function (array $u): bool {
                return ((int)$u['hide_phone'] === 0 && (string)$u['phone'] !== '')
                    || (string)$u['email'] !== ''
                    || (string)$u['telegram'] !== '';
            }
        ))) : [];

        view('home', [
            'title' => Setting::siteName(),
            'strip' => $this->stripData($stripMonth, $selectedDate),
            'selected' => $selected,
            'selectedMeetings' => $selectedMeetings,
            'upcoming' => $data['upcoming'],
            'past' => $data['past'],
            'attendanceSummary' => $data['attendanceSummary'],
            'roleAssignment' => $data['roleAssignment'],
            'myAttendance' => $data['myAttendance'],
            'birthdays' => $birthdays,
            'bdYears' => $bdYears,
            'contacts' => $contacts,
            'canViewPd' => $canViewPd,
        ]);
    }

    /** Все встречи конкретного дня (YYYY-MM-DD) в хронологическом порядке. */
    private function meetingsByDate(string $date): array
    {
        $gid = current_group_id();
        $groupSql = $gid > 0 ? ' AND m.group_id = :gid' : '';
        $params = [':day' => $date];
        if ($gid > 0) {
            $params[':gid'] = $gid;
        }
        return Db::fetchAll(
            'SELECT m.*, p.title AS place_title, p.region, p.district, p.locality, p.street,
                    p.house, p.house_letter, p.entrance, p.floor, p.apartment, p.intercom,
                    p.geo_link, p.note AS place_note,
                    u.name AS owner_name, u.address_term AS owner_term,
                    u.avatar AS place_owner_avatar,
                    (SELECT ph.file_path FROM place_photos ph WHERE ph.place_id = p.id
                     ORDER BY ph.sort, ph.id LIMIT 1) AS place_first_photo
             FROM meetings m
             LEFT JOIN places p ON p.id = m.place_id
             LEFT JOIN users u ON u.id = p.owner_id
             WHERE substr(m.date, 1, 10) <= :day
               AND substr(' . meeting_end_sql('m') . ', 1, 10) >= :day' . $groupSql . '
             ORDER BY m.date ASC, m.id ASC',
            $params
        );
    }

    private function meetingsData(): array
    {
        $today = today();
        $gid = current_group_id();
        $groupSql = $gid > 0 ? ' AND m.group_id = :gid' : '';
        $baseParams = [':today' => $today];
        if ($gid > 0) {
            $baseParams[':gid'] = $gid;
        }

        $upcoming = Db::fetchAll(
            'SELECT m.*, p.title AS place_title, p.region, p.district, p.locality, p.street,
                    p.house, p.house_letter, p.entrance, p.floor, p.apartment, p.intercom,
                    p.geo_link, p.note AS place_note,
                    u.name AS owner_name, u.address_term AS owner_term,
                    u.avatar AS place_owner_avatar,
                    (SELECT ph.file_path FROM place_photos ph WHERE ph.place_id = p.id
                     ORDER BY ph.sort, ph.id LIMIT 1) AS place_first_photo
             FROM meetings m
             LEFT JOIN places p ON p.id = m.place_id
             LEFT JOIN users u ON u.id = p.owner_id
             WHERE ' . meeting_end_sql('m') . ' >= :today' . $groupSql . '
             ORDER BY m.date ASC, m.id DESC
             LIMIT 30',
            $baseParams
        );

        $past = Db::fetchAll(
            'SELECT m.*, p.title AS place_title, p.region, p.district, p.locality, p.street,
                    p.house, p.house_letter, p.entrance, p.floor, p.apartment, p.intercom,
                    p.geo_link, p.note AS place_note,
                    u.name AS owner_name, u.address_term AS owner_term,
                    u.avatar AS place_owner_avatar,
                    (SELECT ph.file_path FROM place_photos ph WHERE ph.place_id = p.id
                     ORDER BY ph.sort, ph.id LIMIT 1) AS place_first_photo
             FROM meetings m
             LEFT JOIN places p ON p.id = m.place_id
             LEFT JOIN users u ON u.id = p.owner_id
             WHERE ' . meeting_end_sql('m') . ' < :today' . $groupSql . '
             ORDER BY m.date DESC
             LIMIT 30',
            $baseParams
        );

        $summary = $this->withSummary(array_merge($upcoming, $past));

        return [
            'upcoming' => $upcoming,
            'past' => $past,
            'attendanceSummary' => $summary['attendanceSummary'],
            'roleAssignment' => $summary['roleAssignment'],
            'myAttendance' => $summary['myAttendance'],
        ];
    }

    private function withSummary(array $allMeetings): array
    {
        $meetingIds = array_column($allMeetings, 'id');

        $attendanceSummary = [];
        $roleAssignment = [];
        if ($meetingIds) {
            $ids = implode(',', array_map('intval', $meetingIds));
            $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
            $gid = current_group_id();
            $marked = [];
            $markParams = ATTENDANCE_ROLES;
            $groupSql = '';
            if ($gid > 0) {
                $groupSql = ' AND u.group_id = ?';
                $markParams[] = $gid;
            }
            foreach (Db::fetchAll(
                "SELECT a.meeting_id, a.status, COUNT(*) AS cnt
                 FROM attendance a JOIN users u ON u.id = a.user_id
                 WHERE a.meeting_id IN ($ids) AND u.role IN ($ph)$groupSql
                 GROUP BY a.meeting_id, a.status",
                $markParams
            ) as $row) {
                $marked[$row['meeting_id']][$row['status']] = (int)$row['cnt'];
            }
            foreach (Db::fetchAll("SELECT mr.meeting_id, mr.role, u.id AS user_id, u.name, u.address_term FROM meeting_roles mr JOIN users u ON u.id = mr.user_id WHERE mr.meeting_id IN ($ids)") as $r) {
                $roleAssignment[$r['meeting_id']][] = $r;
            }
            $participantCounts = meeting_participants_counts($allMeetings);
            foreach ($allMeetings as $m) {
                $attendanceSummary[$m['id']] = [
                    'present' => (int)($marked[$m['id']]['present'] ?? 0),
                    'online'  => (int)($marked[$m['id']]['online'] ?? 0),
                    'absent'  => (int)($marked[$m['id']]['absent'] ?? 0),
                    'undecided' => (int)($marked[$m['id']]['undecided'] ?? 0),
                    'guests'  => count_meeting_guests((string)$m['guests']),
                    'participants' => (int)($participantCounts[(int)$m['id']] ?? 0),
                ];
            }
        }

        $myAttendance = [];
        if (Auth::id()) {
            foreach (Db::fetchAll('SELECT meeting_id, status FROM attendance WHERE user_id = ?', [Auth::id()]) as $row) {
                $myAttendance[$row['meeting_id']] = $row['status'];
            }
        }

        return [
            'attendanceSummary' => $attendanceSummary,
            'roleAssignment' => $roleAssignment,
            'myAttendance' => $myAttendance,
        ];
    }

    private function stripData(?string $m, ?string $sel = null): array
    {
        $monthNames = [1 => 'январь', 'февраль', 'март', 'апрель', 'май', 'июнь',
            'июль', 'август', 'сентябрь', 'октябрь', 'ноябрь', 'декабрь'];
        $weekdays = [1 => 'пн', 2 => 'вт', 3 => 'ср', 4 => 'чт', 5 => 'пт', 6 => 'сб', 7 => 'вс'];

        $year = (int)date('Y');
        $month = (int)date('n');
        if ($m !== null && preg_match('/^(\d{4})-(\d{2})$/', $m, $mm)) {
            $y = (int)$mm[1];
            $mo = (int)$mm[2];
            if ($mo >= 1 && $mo <= 12) {
                $year = $y;
                $month = $mo;
            }
        }

        $days = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
        $firstDow = (int)date('N', mktime(0, 0, 0, $month, 1, $year));

        $from = $year . '-' . str_pad((string)$month, 2, '0', STR_PAD_LEFT) . '-01';
        $to = $year . '-' . str_pad((string)$month, 2, '0', STR_PAD_LEFT) . '-' . $days;
        $meetingDays = [];
        // Многодневные события отмечаем во всех днях, которые они занимают.
        $gid = current_group_id();
        $rows = Db::fetchAll(
            'SELECT m.date, m.date_end FROM meetings m
             WHERE substr(m.date, 1, 10) <= :to
               AND substr(' . meeting_end_sql('m') . ', 1, 10) >= :from'
            . ($gid > 0 ? ' AND m.group_id = :gid' : ''),
            [':from' => $from, ':to' => $to] + ($gid > 0 ? [':gid' => $gid] : [])
        );
        foreach ($rows as $row) {
            $dayStart = substr((string)$row['date'], 0, 10);
            $dayEnd = substr(meeting_end_date($row), 0, 10);
            if ($dayStart < $from) {
                $dayStart = $from;
            }
            if ($dayEnd > $to) {
                $dayEnd = $to;
            }
            $ts = strtotime($dayStart);
            $last = strtotime($dayEnd);
            $guard = 0;
            while ($ts !== false && $last !== false && $ts <= $last && $guard++ < 370) {
                $meetingDays[date('Y-m-d', $ts)] = true;
                $ts = strtotime('+1 day', $ts);
            }
        }

        $prevTs = mktime(0, 0, 0, $month - 1, 1, $year);
        $nextTs = mktime(0, 0, 0, $month + 1, 1, $year);

        return [
            'year' => $year,
            'month' => $month,
            'days' => $days,
            'firstDow' => $firstDow,
            'label' => $monthNames[$month] . ' ' . $year,
            'weekdays' => $weekdays,
            'meetingDays' => $meetingDays,
            'weekStartsOn' => Setting::weekStartsOn(),
            'prev' => date('Y-m', $prevTs),
            'next' => date('Y-m', $nextTs),
            'today' => today(),
            'selected' => $sel,
        ];
    }
}