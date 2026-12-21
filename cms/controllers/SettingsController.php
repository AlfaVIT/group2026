<?php

class SettingsController
{
    public function index(): void
    {
        $gid = current_group_id();
        $canManage = Auth::can('manage_settings');
        $canSite = Auth::can('manage_site');
        $canAutoMeetings = Auth::can('manage_auto_meetings');
        $canViewStats = Auth::can('view_stats');
        $tabs = [];
        if ($canManage || $canSite) {
            $tabs['general'] = 'Общее';
        }
        if ($gid > 0 && $canManage) {
            $tabs['users'] = 'Пользователи';
        }
        if ($gid > 0) {
            $tabs['places'] = 'Места встреч';
        }
        if ($gid > 0 && $canManage) {
            $tabs['meetings'] = 'Встречи';
        }
        if ($canManage || $canAutoMeetings || $canSite) {
            $tabs['maintenance'] = 'Обслуживание';
        }
        if ($gid > 0 && $canViewStats) {
            $tabs['stats'] = 'Статистика';
        }
        $tab = get_str('tab', array_key_first($tabs) ?: 'general');
        if (!in_array($tab, array_keys($tabs), true)) {
            $tab = array_key_first($tabs) ?: 'general';
        }

        // --- Фильтры вкладок ---
        $filterRole = get_str('u_role', 'all');
        if (!in_array($filterRole, ROLES, true)) {
            $filterRole = 'all';
        }
        $filterTerm = get_str('u_term', 'all');
        if (!in_array($filterTerm, ADDRESS_TERMS, true)) {
            $filterTerm = 'all';
        }
        // по умолчанию показываем активных участников
        $filterActive = get_str('u_active', '1');
        if (!in_array($filterActive, ['1', '0', 'pending', 'all'], true)) {
            $filterActive = '1';
        }

        $filterOwner = get_str('pl_owner', 'all');
        if (!in_array($filterOwner, ['none', 'yes', 'all'], true) && (int)$filterOwner <= 0) {
            $filterOwner = 'all';
        }
        $filterPlaceStatus = get_str('pl_status', 'all');
        if (!in_array($filterPlaceStatus, ['1', '0', 'all'], true)) {
            $filterPlaceStatus = 'all';
        }

        $filterYear = get_str('mt_year', date('Y'));
        if (!preg_match('/^\d{4}$/', $filterYear)) {
            $filterYear = date('Y');
        }
        $filterMonth = get_str('mt_month', (string)(int)date('n'));
        if ($filterMonth !== 'all' && !preg_match('/^(1[0-2]|[1-9])$/', $filterMonth)) {
            $filterMonth = (string)(int)date('n');
        }
        $filterTag = get_str('mt_tag', '');

        $userWhere = ['group_id = ?'];
        $userParams = [$gid];
        if ($filterRole !== 'all') {
            $userWhere[] = 'role = ?';
            $userParams[] = $filterRole;
        }
        if ($filterTerm !== 'all') {
            $userWhere[] = 'address_term = ?';
            $userParams[] = $filterTerm;
        }
        if (!$canSite) {
            $userWhere[] = "role != 'Администратор'";
        }
        if ($filterActive === 'pending') {
            $userWhere[] = 'is_approved = 0';
        } elseif ($filterActive === '1') {
            $userWhere[] = 'is_active = 1 AND is_approved = 1';
        } elseif ($filterActive === '0') {
            $userWhere[] = 'is_active = 0';
        }

        // список пользователей содержит учётные данные — только с правом управления группой
        $users = ($canManage && $gid > 0)
            ? self::sortUsersByRole(Db::fetchAll(
                'SELECT id, address_term, name, role, is_active, is_approved, phone, hide_phone,
                        birthday, email, telegram, telegram_chat_id, avatar, login
                 FROM users WHERE ' . implode(' AND ', $userWhere),
                $userParams
            ))
            : [];

        $placeWhere = ['p.group_id = ?'];
        $placeParams = [$gid];
        if ($filterOwner === 'none') {
            $placeWhere[] = 'p.owner_id IS NULL';
        } elseif ($filterOwner === 'yes') {
            $placeWhere[] = 'p.owner_id IS NOT NULL';
        } elseif ($filterOwner !== 'all') {
            $placeWhere[] = 'p.owner_id = ?';
            $placeParams[] = (int)$filterOwner;
        }
        if ($filterPlaceStatus !== 'all') {
            $placeWhere[] = 'p.is_active = ?';
            $placeParams[] = (int)$filterPlaceStatus;
        }
        $places = Db::fetchAll(
            'SELECT p.*, u.name AS owner_name, u.address_term AS owner_term, u.avatar AS owner_avatar,
                    (SELECT COUNT(*) FROM place_photos ph WHERE ph.place_id = p.id) AS photos_count,
                    (SELECT ph.file_path FROM place_photos ph WHERE ph.place_id = p.id
                     ORDER BY ph.sort, ph.id LIMIT 1) AS first_photo
             FROM places p LEFT JOIN users u ON u.id = p.owner_id'
            . ($placeWhere ? ' WHERE ' . implode(' AND ', $placeWhere) : '')
            . ' ORDER BY p.title',
            $placeParams
        );
        $placeOwners = sort_by_name(Db::fetchAll(
            'SELECT id, address_term, name FROM users WHERE group_id = ?',
            [$gid]
        ));

        $meetingTags = array_column(
            Db::fetchAll("SELECT DISTINCT tag FROM meetings WHERE tag != '' AND group_id = ? ORDER BY tag", [$gid]),
            'tag'
        );
        $meetingYears = array_values(array_unique(array_merge(
            array_column(Db::fetchAll('SELECT DISTINCT substr(date, 1, 4) AS y FROM meetings WHERE group_id = ?', [$gid]), 'y'),
            [date('Y')]
        )));
        sort($meetingYears);

        $meetingWhere = ['m.group_id = ?'];
        $meetingParams = [$gid];
        if ($filterMonth !== 'all') {
            $month = str_pad($filterMonth, 2, '0', STR_PAD_LEFT);
            $monthFirst = $filterYear . '-' . $month . '-01';
            $monthLast = date('Y-m-t', strtotime($monthFirst));
            // событие могло начаться раньше месяца и идти в нём (многодневное)
            $meetingWhere[] = 'substr(m.date, 1, 10) <= ?';
            $meetingParams[] = $monthLast;
            $meetingWhere[] = 'substr(' . meeting_end_sql('m') . ', 1, 10) >= ?';
            $meetingParams[] = $monthFirst;
        } else {
            $meetingWhere[] = 'substr(m.date, 1, 4) = ?';
            $meetingParams[] = $filterYear;
        }
        if ($filterTag !== '') {
            $meetingWhere[] = 'm.tag = ?';
            $meetingParams[] = $filterTag;
        }
        $meetings = $canManage
            ? Db::fetchAll(
                'SELECT m.*, p.title AS place_title
                 FROM meetings m LEFT JOIN places p ON p.id = m.place_id
                 WHERE ' . implode(' AND ', $meetingWhere) . '
                 ORDER BY m.date DESC LIMIT 100',
                $meetingParams
            )
            : [];

        $meetingParticipants = $meetings ? meeting_participants_counts($meetings) : [];

        $stats = $tab === 'stats' ? $this->statsData() : [];

        // вкладка «Обслуживание»: состояние бекапов, токен запуска и уведомления
        $backup = $canSite ? backup_status() : [];
        $cronUrl = $canSite ? url('backup_cron', ['token' => Setting::cronToken()]) : '';
        $cronCommand = 'php ' . BASE_PATH . '/cron/backup.php';
        $autoMeetings = ($canAutoMeetings && $gid > 0) ? auto_meetings_settings($gid) : [];
        $meetingsCronUrl = ($canAutoMeetings && $gid > 0) ? url('meetings_cron', ['token' => Setting::cronToken()]) : '';
        $meetingsCronCommand = 'php ' . BASE_PATH . '/cron/meetings.php';
        $currentGroup = $gid > 0 ? current_group() : null;

        view('settings', array_merge([
            'title' => 'Настройки',
            'tab' => $tab,
            'canManage' => $canManage,
            'canSite' => $canSite,
            'canViewStats' => $canViewStats,
            'currentGroup' => $currentGroup,
            'groupSeniorId' => (int)($currentGroup['senior_user_id'] ?? 0),
            'joinUrl' => $currentGroup ? group_join_url($currentGroup) : '',
            'users' => $users,
            'places' => $places,
            'meetings' => $meetings,
            'meetingParticipants' => $meetingParticipants,
            'filterRole' => $filterRole,
            'filterTerm' => $filterTerm,
            'filterActive' => $filterActive,
            'filterOwner' => $filterOwner,
            'filterPlaceStatus' => $filterPlaceStatus,
            'filterYear' => $filterYear,
            'filterMonth' => $filterMonth,
            'filterTag' => $filterTag,
            'placeOwners' => $placeOwners,
            'meetingTags' => $meetingTags,
            'meetingYears' => $meetingYears,
            'themes' => theme_list(),
            'siteName' => Setting::siteName(),
            'theme' => Setting::theme(),
            'mailFrom' => mail_from(),
            'adminEmail' => Setting::adminEmail(),
            'streamUrl' => Setting::streamUrl($gid),
            'weekStartsOn' => Setting::weekStartsOn($gid),
            'financeEnabled' => Setting::financeEnabled($gid),
            'backup' => $backup,
            'cronUrl' => $cronUrl,
            'cronCommand' => $cronCommand,
            'canAutoMeetings' => $canAutoMeetings,
            'autoMeetings' => $autoMeetings,
            'meetingsCronUrl' => $meetingsCronUrl,
            'meetingsCronCommand' => $meetingsCronCommand,
            'crypto' => ($canSite && $tab === 'maintenance') ? crypto_status() : [],
            'notifyBruteforce' => (string)Setting::get('notify_bruteforce', '1') === '1',
            'notifyAdminLogin' => (string)Setting::get('notify_admin_login', '1') === '1',
            'smtp' => [
                'enabled' => (string)Setting::get('smtp_enabled', '0') === '1',
                'host'    => (string)Setting::get('smtp_host', 'smtp.mail.ru'),
                'port'    => (string)Setting::get('smtp_port', '465'),
                'secure'  => (string)Setting::get('smtp_secure', 'ssl'),
                'user'    => (string)Setting::get('smtp_user', ''),
                'has_pass' => (string)Setting::get('smtp_pass', '') !== '',
            ],
            'mailLastError' => (string)Setting::get('mail_last_error', ''),
        ], $stats));
    }

    /** Старая отдельная страница статистики — теперь вкладка настроек. */
    public function stats(): void
    {
        redirect(url('settings', ['tab' => 'stats']));
    }

    /** Сортировка списка сотрудников: сначала по роли, внутри — по имени. */
    private static function sortUsersByRole(array $users): array
    {
        $order = ['Администратор' => -1, 'Старший' => 0, 'Помощник' => 1, 'Казначей' => 2];
        usort($users, static function (array $a, array $b) use ($order): int {
            $ra = $order[(string)($a['role'] ?? '')] ?? 3;
            $rb = $order[(string)($b['role'] ?? '')] ?? 3;
            return $ra <=> $rb ?: strcmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        });
        return $users;
    }

    /**
     * Данные вкладки «Статистика»: входы по месяцам за последние 6 месяцев
     * и последний вход каждого участника (участники без входов не показываются)
     * + журнал последних записей. Более старые входы удаляются.
     */
    private function statsData(): array
    {
        // статистику входов храним только за последние 6 календарных месяцев
        Db::q('DELETE FROM visits WHERE created_at < ?', [visits_cutoff()]);

        $sort = get_str('sort', 'name');
        if (!in_array($sort, ['name', 'last'], true)) {
            $sort = 'name';
        }
        $dir = get_str('dir', 'asc') === 'desc' ? 'desc' : 'asc';

        $gid = current_group_id();
        $visits = Db::fetchAll(
            'SELECT v.*, u.address_term, u.name
             FROM visits v
             JOIN users u ON u.id = v.user_id
             WHERE u.group_id = ?
             ORDER BY v.id DESC
             LIMIT 50',
            [$gid]
        );

        $byUser = [];
        foreach (Db::fetchAll(
            "SELECT v.user_id, substr(v.created_at, 1, 7) AS ym, COUNT(*) AS cnt, MAX(v.created_at) AS last_at
             FROM visits v JOIN users u ON u.id = v.user_id
             WHERE u.group_id = ?
             GROUP BY v.user_id, substr(v.created_at, 1, 7)",
            [$gid]
        ) as $row) {
            $uid = (int)$row['user_id'];
            $ym = (string)$row['ym'];
            $byUser[$uid]['months'][$ym] = (int)$row['cnt'];
            $byUser[$uid]['total'] = ($byUser[$uid]['total'] ?? 0) + (int)$row['cnt'];
            $last = (string)$row['last_at'];
            if (!isset($byUser[$uid]['last']) || $last > $byUser[$uid]['last']) {
                $byUser[$uid]['last'] = $last;
            }
        }

        $months = $this->recentMonths();
        $monthLabels = $this->monthLabels($months);

        // только те, у кого есть входы
        $users = array_values(array_filter(
            Db::fetchAll('SELECT id, address_term, name, role, is_active FROM users WHERE group_id = ?', [$gid]),
            static fn(array $u): bool => isset($byUser[(int)$u['id']])
        ));
        usort($users, function (array $a, array $b) use ($sort, $dir, $byUser): int {
            if ($sort === 'last') {
                $cmp = strcmp(
                    (string)($byUser[(int)$a['id']]['last'] ?? ''),
                    (string)($byUser[(int)$b['id']]['last'] ?? '')
                );
                if ($cmp === 0) {
                    $cmp = mb_strtolower($a['name']) <=> mb_strtolower($b['name']);
                }
            } else {
                $cmp = mb_strtolower($a['name']) <=> mb_strtolower($b['name']);
            }
            return $dir === 'desc' ? -$cmp : $cmp;
        });

        // ряд для линейного графика: у каждого участника — своя линия по месяцам
        $chartUsers = [];
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $values = [];
            foreach ($months as $m) {
                $values[$m] = (int)($byUser[$uid]['months'][$m] ?? 0);
            }
            $chartUsers[] = ['id' => $uid, 'name' => full_name($u), 'values' => $values];
        }
        // легенда и цвета не должны зависеть от сортировки таблицы
        usort($chartUsers, static fn(array $a, array $b): int => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return [
            'statsVisits' => $visits,
            'statsUsers' => $users,
            'statsByUser' => $byUser,
            'months' => $months,
            'monthLabels' => $monthLabels,
            'statsChart' => [
                'months' => $months,
                'labels' => $monthLabels,
                'users' => $chartUsers,
            ],
            'sort' => $sort,
            'dir' => $dir,
        ];
    }

    /** Последние 6 календарных месяцев, включая текущий: старые → новые. */
    private function recentMonths(): array
    {
        $list = [];
        $ts = strtotime(visits_cutoff());
        for ($i = 0; $i < 6; $i++) {
            $list[] = date('Y-m', $ts);
            $ts = strtotime('+1 month', $ts);
        }
        return $list;
    }

    /** Подписи месяцев вида «ноя 26». */
    private function monthLabels(array $months): array
    {
        $names = [1 => 'янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];
        $out = [];
        foreach ($months as $m) {
            $ts = strtotime($m . '-01');
            if ($ts === false) {
                $out[$m] = $m;
                continue;
            }
            $out[$m] = $names[(int)date('n', $ts)] . ' ' . date('y', $ts);
        }
        return $out;
    }

    public function save(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            exit('Метод не поддерживается');
        }
        $section = input('section', 'general');
        $gid = current_group_id();

        // Право manage_auto_meetings открывает только блок автосоздания встреч;
        // платформенные разделы — только Администратор (manage_site).
        if (!Auth::can('manage_settings') && !Auth::can('manage_site') && $section !== 'maintenance') {
            http_response_code(403);
            exit('Недостаточно прав');
        }

        if ($section === 'maintenance') {
            $action = input('action', 'save');
            if ($action === 'save_auto_meetings' || $action === 'run_auto_meetings') {
                if (!Auth::can('manage_auto_meetings') || $gid <= 0) {
                    http_response_code(Auth::can('manage_auto_meetings') ? 400 : 403);
                    exit(Auth::can('manage_auto_meetings') ? 'Группа не выбрана' : 'Недостаточно прав');
                }
                if ($action === 'save_auto_meetings') {
                    $this->saveAutoMeetings($gid);
                } else {
                    $this->runAutoMeetings($gid);
                }
            } elseif (Auth::can('manage_site')) {
                $this->saveMaintenance();
            } else {
                http_response_code(403);
                exit('Недостаточно прав');
            }
            redirect(url('settings', ['tab' => 'maintenance']));
        }

        if ($section === 'general') {
            $streamUrl = trim(input('stream_url'));
            // алгоритм подсчёта участников: 1 — все отсутствуют (по умолчанию), 2 — все присутствуют
            $countMode = input('participants_count_mode', 'present');
            if (!in_array($countMode, ['present', 'all'], true)) {
                $countMode = 'present';
            }
            $weekStartsOn = input('week_starts_on', 'mon') === 'sun' ? 'sun' : 'mon';
            // невыбранный чекбокс браузер не отправляет — это и есть «выключено»
            $financeEnabled = input('finance_enabled') === '1';
            if ($streamUrl !== '' && (!filter_var($streamUrl, FILTER_VALIDATE_URL)
                    || !preg_match('#^https?://#i', $streamUrl))) {
                set_flash('Ссылка на трансляцию должна начинаться с http:// или https://', 'danger');
                redirect(url('settings'));
            }
            $siteName = '';
            $theme = DEFAULT_THEME;
            $mailFrom = '';
            $adminEmail = '';
            if (Auth::can('manage_site')) {
                $siteName = input('site_name');
                $theme = input('theme');
                $mailFrom = mb_strtolower(trim(input('mail_from')));
                $adminEmail = mb_strtolower(trim(input('admin_email')));
                if (mb_strlen($siteName) < 2) {
                    set_flash('Укажите название сайта', 'danger');
                    redirect(url('settings'));
                }
                if (!in_array($theme, theme_list(), true)) {
                    $theme = DEFAULT_THEME;
                }
                if (!filter_var($mailFrom, FILTER_VALIDATE_EMAIL)) {
                    set_flash('Укажите корректный email отправителя', 'danger');
                    redirect(url('settings'));
                }
                // пустое значение допустимо: уведомления просто не будут отправляться
                if ($adminEmail !== '' && !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                    set_flash('Укажите корректный email администратора', 'danger');
                    redirect(url('settings'));
                }
            }
            if ($gid > 0) {
                group_setting_set($gid, 'stream_url', $streamUrl);
                group_setting_set($gid, 'participants_count_mode', $countMode);
                group_setting_set($gid, 'week_starts_on', $weekStartsOn);
                group_setting_set($gid, 'finance_enabled', $financeEnabled ? '1' : '0');
                // регистрация по ссылке: открыта/закрыта и перегенерация кода
                if (Auth::can('manage_settings')) {
                    $regOpen = isset($_POST['registration_open']) && input('registration_open') === '1' ? 1 : 0;
                    $groupData = ['registration_open' => $regOpen];
                    if (input('regenerate_join') === '1') {
                        $groupData['join_code'] = group_new_join_code();
                    }
                    Db::update('groups', $groupData, ['id' => $gid]);
                }
            }

            if (Auth::can('manage_site')) {
                Setting::set('site_name', $siteName);
                Setting::set('theme', $theme);
                Setting::set('mail_from', $mailFrom);
                Setting::set('admin_email', $adminEmail);
            }
            set_flash('Настройки сохранены');
        }

        redirect(url('settings', ['tab' => $section]));
    }

    /** Настройки автосоздания встреч группы (Старшие и Помощники). */
    private function saveAutoMeetings(int $gid): void
    {
        $checked = array_map('intval', (array)post('meetings_auto_days', []));
        $times = (array)post('meetings_auto_time', []);
        $schedule = [];
        foreach ($checked as $day) {
            if ($day < 1 || $day > 7) {
                continue;
            }
            $time = trim((string)($times[$day] ?? ''));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $time = AUTO_MEETINGS_DEFAULT_TIME;
            }
            $schedule[$day] = $time;
        }
        ksort($schedule);

        group_setting_set($gid, 'meetings_auto_enabled', input('meetings_auto_enabled') === '1' ? '1' : '0');
        group_setting_set($gid, 'meetings_auto_schedule', json_encode($schedule));
        set_flash('Настройки автосоздания встреч сохранены');
    }

    /** Ручной запуск автосоздания встреч по текущим настройкам группы. */
    private function runAutoMeetings(int $gid): void
    {
        $res = auto_meetings_run(false, null, null, $gid);
        $dates = array_map(
            static fn(string $ymd): string => date('d.m', strtotime($ymd)),
            (array)($res['created'] ?? [])
        );
        $message = (string)($res['message'] ?? 'Готово');
        if ($dates) {
            $message .= ': ' . implode(', ', $dates);
        }
        $status = (string)($res['status'] ?? '');
        $type = !$res['ok'] ? 'danger' : (in_array($status, ['disabled', 'no_days', 'nothing'], true) ? 'warning' : 'success');
        set_flash($message, $type);
    }

    /** Вкладка «Обслуживание»: бекапы по внешнему расписанию, уведомления, ручные действия. */
    private function saveMaintenance(): void
    {
        $action = input('action', 'save');

        if ($action === 'backup_now') {
            $res = backup_send();
            $type = $res['ok'] ? (($res['status'] ?? '') === 'disabled' ? 'warning' : 'success') : 'danger';
            set_flash($res['message'], $type);
            return;
        }

        if ($action === 'rotate_token') {
            Setting::set('cron_token', bin2hex(random_bytes(24)));
            set_flash('Токен обновлён: старый URL больше не работает', 'info');
            return;
        }

        if ($action === 'crypto_sweep') {
            $res = crypto_sweep();
            if (!$res['ok']) {
                set_flash((string)$res['error'], 'danger');
                return;
            }
            $n = (int)$res['encrypted'];
            set_flash(
                $res['done']
                    ? 'Готово: зашифровано записей — ' . $n . '. Открытых значений больше нет.'
                    : 'Зашифровано записей — ' . $n . '. Осталось ещё: нажмите кнопку ещё раз.',
                'success'
            );
            return;
        }

        if ($action === 'mail_test') {
            $to = Setting::adminEmail();
            if ($to === '') {
                set_flash('Сначала укажите «Почту администратора» на вкладке «Общее»', 'danger');
                return;
            }
            $ok = send_email($to, 'Тестовое письмо — ' . Setting::siteName(), '<p>Это тестовое письмо с сайта «'
                . e(Setting::siteName()) . '».</p><p>Если вы его получили, отправка почты настроена правильно.</p>');
            $err = (string)Setting::get('mail_last_error', '');
            set_flash(
                $ok
                    ? 'Тестовое письмо отправлено на ' . $to
                    : 'Не удалось отправить: ' . ($err !== '' ? $err : 'неизвестная ошибка'),
                $ok ? 'success' : 'danger'
            );
            return;
        }

        $part = input('part', 'all');

        if ($part === 'backup') {
            Setting::set('backup_enabled', input('backup_enabled') === '1' ? '1' : '0');
            set_flash('Настройки резервных копий сохранены');
            return;
        }

        if ($part === 'notify') {
            Setting::set('notify_bruteforce', input('notify_bruteforce') === '1' ? '1' : '0');
            Setting::set('notify_admin_login', input('notify_admin_login') === '1' ? '1' : '0');
            set_flash('Системные уведомления сохранены');
            return;
        }

        if ($part === 'all') {
            // старый вариант «всё одной формой» — на случай сохранённой страницы
            Setting::set('notify_bruteforce', input('notify_bruteforce') === '1' ? '1' : '0');
            Setting::set('notify_admin_login', input('notify_admin_login') === '1' ? '1' : '0');
            Setting::set('backup_enabled', input('backup_enabled') === '1' ? '1' : '0');
        }

        // SMTP: From при включении = логин ящика, иначе провайдер отклонит письмо
        $smtpEnabled = input('smtp_enabled') === '1';
        $smtpHost = trim(input('smtp_host'));
        $smtpPort = (int)input('smtp_port', '465');
        if ($smtpPort < 1 || $smtpPort > 65535) {
            $smtpPort = 465;
        }
        $smtpSecure = input('smtp_secure', 'ssl');
        if (!in_array($smtpSecure, ['ssl', 'tls', ''], true)) {
            $smtpSecure = 'ssl';
        }
        $smtpUser = trim(input('smtp_user'));
        if ($smtpUser !== '' && !filter_var($smtpUser, FILTER_VALIDATE_EMAIL)) {
            set_flash('Укажите корректный логин SMTP (адрес почты)', 'danger');
            return;
        }
        // пароль из поля не тримим: пробелы могут быть значимыми
        $smtpPass = (string)($_POST['smtp_pass'] ?? '');
        if ($smtpPass !== '') {
            Setting::set('smtp_pass', $smtpPass);
        }
        Setting::set('smtp_enabled', $smtpEnabled ? '1' : '0');
        Setting::set('smtp_host', $smtpHost);
        Setting::set('smtp_port', (string)$smtpPort);
        Setting::set('smtp_secure', $smtpSecure);
        Setting::set('smtp_user', $smtpUser);

        if ($smtpEnabled && ($smtpHost === '' || $smtpUser === '' || (string)Setting::get('smtp_pass', '') === '')) {
            set_flash('SMTP включён, но не заполнены сервер, логин или пароль — письма не отправятся', 'warning');
            return;
        }

        set_flash($part === 'smtp' ? 'Настройки почты сохранены' : 'Настройки обслуживания сохранены');
    }
}
