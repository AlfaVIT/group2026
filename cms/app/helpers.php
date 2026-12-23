<?php

const ROLES = ['Администратор', 'Старший', 'Помощник', 'Казначей', 'СестраБрат', 'Гость'];
const MEETING_ROLES = ['СтаршийВстречи', 'СтаршийПоМолитве', 'ПомощникПоОрганизации', 'ПомощникПоПитанию'];
const ATTENDANCE_STATUSES = [
    'present'   => 'Буду присутствовать',
    'online'    => 'Буду онлайн',
    'absent'    => 'Буду отсутствовать',
    'undecided' => 'Пока под вопросом',
];
const ATTENDANCE_ROLES = ['Администратор', 'Старший', 'Помощник', 'Казначей', 'СестраБрат'];
// Файлы конспекта встречи. Те же лимиты шаблон отдаёт в браузер, чтобы форма
// не отправляла заведомо отвергнутый файл (data-max-image / data-max-audio).
const NOTE_MAX_IMAGE = 10 * 1024 * 1024;
const NOTE_MAX_AUDIO = 20 * 1024 * 1024; // не больше upload_max_filesize хостинга (20 МБ)
const NOTE_MAX_PDF = 20 * 1024 * 1024; // не больше upload_max_filesize хостинга (20 МБ)
const NOTE_MAX_FILES = 5;
const ADDRESS_TERMS = ['брат', 'сестра'];
const MEETING_TYPE_PRESETS = ['Встреча группы', 'Агапа'];
const EXPENSE_ARTICLES = ['Трапеза', 'Агапа', 'Прочее'];
const MEETING_CHECKLIST = [
    'Помещение' => [
        'chairs'        => 'нужное количество стульев',
        'tables'        => 'столы',
        'icon'          => 'икона',
        'scripture'     => 'писание',
    ],
    'Трапеза' => [
        'water'         => 'питьевая вода',
        'kettle'        => 'ёмкость, в которой кипятить воду (чайник или термопот)',
        'tea'           => 'чай',
        'main_food'     => 'основная еда',
        'fruit'         => 'фрукты',
        'sweets'        => 'сладкое к чаю',
        'bread'         => 'хлеб',
        'plates'        => 'одноразовые тарелки',
        'cutlery'       => 'вилки / ложки / ножи',
        'napkins'       => 'салфетки',
        'cutting_board' => 'разделочная доска',
        'dishes'        => 'блюда / подносы, чтобы всё разложить',
        'trash_bags'    => 'мусорные пакеты',
    ],
];

const PERMISSIONS = [
    'manage_users'     => ['Старший'],
    'manage_places'    => ['Старший', 'Помощник'],
    'manage_meetings'  => ['Старший', 'Помощник'],
    'manage_settings'  => ['Старший'],
    'manage_auto_meetings' => ['Старший', 'Помощник'],
    'mark_attendance'  => ['Старший', 'Помощник', 'Казначей', 'СестраБрат'],
    'view_attendance'  => ['Старший', 'Помощник'],
    'assign_roles'     => ['Старший', 'Помощник'],
    'assign_readers'   => ['Старший', 'Помощник'],
    'send_broadcast'   => ['Старший', 'Помощник'],
    'add_expense'      => ['Старший', 'Помощник', 'Казначей', 'СестраБрат'],
    'view_expenses'    => ['Старший', 'Казначей'],
    'view_treasury'    => ['Казначей'],
    'view_treasury_graph' => ['Старший'],
    'manage_materials' => ['Старший', 'Помощник'],
    // добавление своих материалов: все активные участники, кроме Гостя
    'materials'        => ['Старший', 'Помощник', 'Казначей', 'СестраБрат'],
    'manage_articles'  => ['Старший', 'Казначей'],
    'write_notes'      => ['Старший', 'Помощник', 'Казначей', 'СестраБрат'],
    'view_stats'       => ['Старший', 'Помощник'],
    // персональные данные участников (контакты, дни рождения) не показываются «Гостю»
    'view_pd'          => ['Старший', 'Помощник', 'Казначей', 'СестраБрат'],
    // платформенные права: только Администратор (кроме него их нет ни у кого)
    'manage_site'      => ['Администратор'],
    'manage_groups'    => ['Администратор'],
];

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Превращает ссылки в тексте в кликабельные, сохраняя экранирование.
 * Использовать вместе с nl2br(): nl2br(linkify($text)).
 */
function linkify(string $text): string
{
    $safe = e($text);
    return preg_replace_callback(
        '~https?://[^\s<"]+~iu',
        static fn(array $m): string => '<a href="' . $m[0] . '" target="_blank" rel="noopener nofollow">' . $m[0] . '</a>',
        $safe
    ) ?? $safe;
}

/** Человекочитаемый размер файла: 512 Б, 15 КБ, 2.4 МБ. */
function human_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' МБ';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024) . ' КБ';
    }
    return $bytes . ' Б';
}

/** Разрешённые теги в конспекте встречи. */
const NOTE_HTML_TAGS = ['p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'del',
    'ul', 'ol', 'li', 'blockquote', 'h3', 'h4', 'a', 'code'];

/**
 * Очищает HTML конспекта: оставляет только безопасные теги, у ссылок —
 * только http(s)/mailto. Всё остальное разворачивается в текст.
 */
function sanitize_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    if (!class_exists('DOMDocument')) {
        return nl2br(e(strip_tags($html)));
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?><html><body>' . $html . '</body></html>', LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }
    $out = '';
    foreach (iterator_to_array($body->childNodes) as $child) {
        $out .= cms_sanitize_node($child);
    }
    return trim($out);
}

/** Рекурсивная очистка одного узла (см. sanitize_html). */
function cms_sanitize_node(DOMNode $node, bool $inLink = false): string
{
    if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
        // обычный текст: экранируем и превращаем голые ссылки в кликабельные;
        // внутри <a> этого не делаем, чтобы не получить вложенные ссылки
        return $inLink ? e($node->nodeValue) : linkify((string)$node->nodeValue);
    }
    if ($node->nodeType !== XML_ELEMENT_NODE) {
        return '';
    }
    $tag = strtolower($node->nodeName);
    $inner = '';
    foreach (iterator_to_array($node->childNodes) as $child) {
        $inner .= cms_sanitize_node($child, $tag === 'a' || $inLink);
    }
    if (!in_array($tag, NOTE_HTML_TAGS, true)) {
        return $inner; // неизвестный тег выкидываем, содержимое оставляем
    }
    if ($tag === 'br') {
        return '<br>';
    }
    $attrs = '';
    if ($tag === 'a') {
        $href = trim($node->getAttribute('href'));
        if (!preg_match('~^(https?://|mailto:|/|#)~i', $href)) {
            return $inner; // опасную ссылку разворачиваем в текст
        }
        $attrs = ' href="' . e($href) . '" target="_blank" rel="noopener nofollow"';
    }
    return '<' . $tag . $attrs . '>' . $inner . '</' . $tag . '>';
}

/** HTML конспекта для вывода: новый формат — очищенный HTML, старый — текст. */
function note_html(array $note): string
{
    return format_content((string)($note['body'] ?? ''), (string)($note['format'] ?? 'text'));
}

/** HTML материала для вывода (то же правило: html или старый текст). */
function material_html(array $material): string
{
    return format_content((string)($material['content'] ?? ''), (string)($material['body_format'] ?? 'text'));
}

/** Текст, сохранённый редактором (html), или старый простой текст — в HTML для вывода. */
function format_content(string $body, string $format = 'text'): string
{
    if ($format === 'html') {
        return sanitize_html($body);
    }
    return nl2br(linkify($body));
}

/** Пустой ли конспект (без учёта разметки и пробелов). */
function note_is_empty(string $body, string $format = 'text'): bool
{
    if ($format !== 'html') {
        return trim($body) === '';
    }
    $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\xC2\xA0", "\u{00A0}"], ' ', $text);
    return trim($text) === '';
}

/**
 * Встроенная SVG-иконка (feather, stroke = currentColor).
 * Неизвестное имя возвращает пустую строку — шаблон не ломается.
 */
function ui_icon(string $name, int $size = 16): string
{
    $paths = [
        'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'trash'    => '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="17" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="12" y1="14" x2="12" y2="19"/><line x1="9.5" y1="16.5" x2="14.5" y2="16.5"/>',
        'video'    => '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/>',
        'book'     => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'eye'      => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'check'    => '<polyline points="20 6 9 17 4 12"/>',
        'mic'      => '<path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/>',
        'stop'     => '<rect x="6" y="6" width="12" height="12" rx="2"/>',
        'link'     => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'home'     => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
    ];
    if (!isset($paths[$name])) {
        return '';
    }
    return '<svg class="cms-icon" width="' . (int)$size . '" height="' . (int)$size . '" viewBox="0 0 24 24"'
        . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
        . ' aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
}

/**
 * Принимает «логин или email». Если введён email — логин берётся из части до «@»,
 * email заполняется. Если введён логин — email остаётся пустым.
 */
function resolve_login_email(string $value): array
{
    $value = mb_strtolower(trim($value));
    if ($value === '') {
        return ['email' => '', 'login' => '', 'error' => 'Укажите логин или email'];
    }
    if (strpos($value, '@') !== false) {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return ['email' => '', 'login' => '', 'error' => 'Укажите корректный email'];
        }
        $login = explode('@', $value, 2)[0];
        if (mb_strlen($login) < 3) {
            // логин из части до «@» должен подчиняться тем же правилам, что и обычный:
            // иначе учётную запись потом нельзя сохранить без смены логина
            return ['email' => '', 'login' => '', 'error' => 'Логин (часть email до «@») должен быть не короче 3 символов'];
        }
        return ['email' => $value, 'login' => $login, 'error' => null];
    }
    if (preg_match('/[\s@]/', $value)) {
        return ['email' => '', 'login' => '', 'error' => 'Логин не должен содержать пробелы и символ @'];
    }
    if (mb_strlen($value) < 3) {
        return ['email' => '', 'login' => '', 'error' => 'Логин должен быть не короче 3 символов'];
    }
    return ['email' => '', 'login' => $value, 'error' => null];
}

/**
 * Готов ли слепой индекс email (миграция v30). Пока нет — ищем по открытому
 * полю, чтобы выкладка кода сама по себе не ломала вход.
 */
function crypto_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            $ready = (string)Setting::get('crypto_ready', '0') === '1';
        } catch (Throwable $e) {
            $ready = false;
        }
    }
    return $ready;
}

/** Пользователь по логину или email (регистр не важен). */
function user_find_by_login(string $identifier): ?array
{
    $key = mb_strtolower(trim($identifier));
    if ($key === '') {
        return null;
    }
    if (crypto_ready()) {
        return Db::fetch(
            'SELECT * FROM users WHERE email_idx = ? OR (login != \'\' AND lower(login) = ?)',
            [Crypto::blindIndex('users.email', $key), $key]
        );
    }
    return Db::fetch(
        'SELECT * FROM users WHERE lower(email) = ? OR (login != \'\' AND lower(login) = ?)',
        [$key, $key]
    );
}

/** Активный пользователь по email (восстановление пароля). */
function user_find_by_email(string $email): ?array
{
    $key = mb_strtolower(trim($email));
    if ($key === '') {
        return null;
    }
    if (crypto_ready()) {
        return Db::fetch('SELECT * FROM users WHERE email_idx = ? AND is_active = 1', [Crypto::blindIndex('users.email', $key)]);
    }
    return Db::fetch('SELECT * FROM users WHERE lower(email) = lower(?) AND is_active = 1', [$key]);
}

/** Занят ли email другим пользователем. */
function user_email_taken(string $email, int $exceptId = 0): bool
{
    $key = mb_strtolower(trim($email));
    if ($key === '') {
        return false;
    }
    if (crypto_ready()) {
        return (bool)Db::value(
            'SELECT id FROM users WHERE email_idx = ? AND id != ?',
            [Crypto::blindIndex('users.email', $key), $exceptId]
        );
    }
    return (bool)Db::value('SELECT id FROM users WHERE lower(email) = lower(?) AND id != ?', [$key, $exceptId]);
}

/**
 * Сортировка по имени в PHP. Имена зашифрованы, поэтому ORDER BY name в SQL
 * больше не даёт алфавитный порядок; strcmp повторяет BINARY-сортировку SQLite.
 */
function sort_by_name(array $rows, string $key = 'name'): array
{
    usort($rows, static fn(array $a, array $b): int => strcmp((string)($a[$key] ?? ''), (string)($b[$key] ?? '')));
    return $rows;
}

/**
 * Группа, в контексте которой работает текущий пользователь.
 *  - участник — всегда своя группа;
 *  - Администратор — выбранная для просмотра группа, иначе его собственная (если он в группе);
 *  - без входа — 0.
 */
function current_group_id(): int
{
    $u = Auth::user();
    if (!$u) {
        return 0;
    }
    if (($u['role'] ?? '') === 'Администратор') {
        // явный выбор в переключателе групп (0 — «без группы») важнее собственной группы
        if (array_key_exists('admin_group', $_SESSION)) {
            $selected = (int)$_SESSION['admin_group'];
            if ($selected > 0 && Db::value('SELECT id FROM groups WHERE id = ?', [$selected])) {
                return $selected;
            }
            if ($selected <= 0) {
                return 0;
            }
        }
    }
    return (int)($u['group_id'] ?? 0);
}

function current_group(): ?array
{
    $gid = current_group_id();
    return $gid > 0 ? Db::fetch('SELECT * FROM groups WHERE id = ?', [$gid]) : null;
}

function current_group_name(): string
{
    $g = current_group();
    return $g ? (string)$g['name'] : '';
}

/** Случайный код-приглашение группы (уникальный). */
function group_new_join_code(): string
{
    for ($i = 0; $i < 10; $i++) {
        $code = bin2hex(random_bytes(8));
        if (!Db::value('SELECT id FROM groups WHERE join_code = ?', [$code])) {
            return $code;
        }
    }
    return bin2hex(random_bytes(12));
}

/** Абсолютная ссылка регистрации в группу по коду (её можно скопировать и отправить). */
function group_join_url(array $group): string
{
    $path = url('register', ['code' => (string)($group['join_code'] ?? '')]);
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '') {
        return $path;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strpos(strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')), 'https') === 0;
    return ($https ? 'https' : 'http') . '://' . $host . $path;
}

/** Создать группу с настройками по умолчанию и списком статей расходов. */
function group_create(string $name, bool $active = true, bool $registrationOpen = true): int
{
    $groupId = Db::insert('groups', [
        'name' => $name,
        'is_active' => $active ? 1 : 0,
        'registration_open' => $registrationOpen ? 1 : 0,
        'join_code' => group_new_join_code(),
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    group_setting_set($groupId, 'stream_url', '');
    group_setting_set($groupId, 'finance_enabled', '1');
    group_setting_set($groupId, 'participants_count_mode', 'present');
    group_setting_set($groupId, 'week_starts_on', 'mon');
    group_setting_set($groupId, 'meetings_auto_enabled', '0');
    group_setting_set($groupId, 'meetings_auto_schedule', '{}');
    foreach (EXPENSE_ARTICLES as $preset) {
        Db::q(
            'INSERT OR IGNORE INTO treasury_articles (group_id, kind, key, name) VALUES (?, ?, ?, ?)',
            [$groupId, 'expense', article_key($preset), $preset]
        );
    }
    return $groupId;
}

/**
 * Создание группы по итогам мастера регистрации и настройки: группа, её
 * настройки, статьи расходов и (по желанию) новая учётная запись Старшего.
 *
 * @return array{errors: string[], group_id: int, senior_id: int, join_url: string}
 */
function group_setup_create(array $input): array
{
    $name = trim((string)($input['name'] ?? ''));
    $isActive = !empty($input['is_active']);
    $regOpen = !empty($input['registration_open']);
    $streamUrl = trim((string)($input['stream_url'] ?? ''));
    $finance = !empty($input['finance_enabled']);
    $countMode = (string)($input['participants_count_mode'] ?? 'present');
    if (!in_array($countMode, ['present', 'all'], true)) {
        $countMode = 'present';
    }
    $weekStartsOn = (string)($input['week_starts_on'] ?? 'mon') === 'sun' ? 'sun' : 'mon';
    $autoEnabled = !empty($input['meetings_auto_enabled']);
    $schedule = [];
    $rawSchedule = is_array($input['meetings_auto_schedule'] ?? null) ? $input['meetings_auto_schedule'] : [];
    foreach ($rawSchedule as $day => $time) {
        $d = (int)$day;
        if ($d < 1 || $d > 7) {
            continue;
        }
        $time = trim((string)$time);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $time = AUTO_MEETINGS_DEFAULT_TIME;
        }
        $schedule[$d] = $time;
    }
    ksort($schedule);

    $seniorChoice = (string)($input['senior_choice'] ?? 'none') === 'create' ? 'create' : 'none';
    $address = (string)($input['senior_address_term'] ?? 'брат');
    $seniorName = trim((string)($input['senior_name'] ?? ''));
    $seniorEmail = mb_strtolower(trim((string)($input['senior_email'] ?? '')));
    $seniorPassword = (string)($input['senior_password'] ?? '');
    $seniorPasswordConfirm = (string)($input['senior_password_confirm'] ?? '');
    $loe = null;

    $errors = [];
    if (mb_strlen($name) < 2) {
        $errors[] = 'Укажите название группы (не менее 2 символов)';
    }
    if (mb_strlen($name) > 100) {
        $errors[] = 'Название группы — не длиннее 100 символов';
    }
    if ($streamUrl !== '' && (!filter_var($streamUrl, FILTER_VALIDATE_URL)
            || !preg_match('#^https?://#i', $streamUrl))) {
        $errors[] = 'Ссылка на трансляцию должна начинаться с http:// или https://';
    }
    if ($seniorChoice === 'create') {
        if (!in_array($address, ADDRESS_TERMS, true)) {
            $errors[] = 'Выберите обращение Старшего (брат или сестра)';
        }
        if (mb_strlen($seniorName) < 2) {
            $errors[] = 'Укажите имя Старшего (не менее 2 символов)';
        }
        $loe = resolve_login_email($seniorEmail);
        if ($loe['error']) {
            $errors[] = $loe['error'];
        } elseif (user_email_taken($loe['email'])
            || Db::fetch('SELECT id FROM users WHERE lower(login) = lower(?)', [$loe['login']])) {
            $errors[] = 'Пользователь с таким email уже существует';
        }
        if (mb_strlen($seniorPassword) < 6) {
            $errors[] = 'Пароль Старшего должен быть не короче 6 символов';
        } elseif ($seniorPassword !== $seniorPasswordConfirm) {
            $errors[] = 'Пароли Старшего не совпадают';
        }
    }
    if ($errors) {
        return ['errors' => $errors, 'group_id' => 0, 'senior_id' => 0, 'join_url' => ''];
    }

    $groupId = group_create($name, $isActive, $regOpen);
    group_setting_set($groupId, 'stream_url', $streamUrl);
    group_setting_set($groupId, 'finance_enabled', $finance ? '1' : '0');
    group_setting_set($groupId, 'participants_count_mode', $countMode);
    group_setting_set($groupId, 'week_starts_on', $weekStartsOn);
    group_setting_set($groupId, 'meetings_auto_enabled', $autoEnabled ? '1' : '0');
    group_setting_set($groupId, 'meetings_auto_schedule', json_encode($schedule));

    $seniorId = 0;
    if ($seniorChoice === 'create') {
        $seniorId = Db::insert('users', [
            'address_term' => $address,
            'name' => $seniorName,
            'phone' => '',
            'login' => $loe['login'],
            'email' => $loe['email'],
            'password_hash' => password_hash($seniorPassword, PASSWORD_DEFAULT),
            'role' => 'Старший',
            'is_active' => 1,
            'is_approved' => 1,
            'group_id' => $groupId,
        ]);
        group_assign_senior($groupId, $seniorId);
    }

    $group = Db::fetch('SELECT * FROM groups WHERE id = ?', [$groupId]);
    return [
        'errors' => [],
        'group_id' => $groupId,
        'senior_id' => $seniorId,
        'join_url' => $group ? group_join_url($group) : '',
    ];
}

/** Назначить старшего группы: новый получает роль «Старший», прежний — «Помощник». */
function group_assign_senior(int $groupId, int $seniorId): void
{
    $group = Db::fetch('SELECT senior_user_id FROM groups WHERE id = ?', [$groupId]);
    if (!$group) {
        return;
    }
    $prevId = (int)($group['senior_user_id'] ?? 0);
    if ($prevId === $seniorId) {
        return;
    }
    if ($seniorId > 0) {
        $new = Db::fetch('SELECT id, role, group_id FROM users WHERE id = ? AND group_id = ?', [$seniorId, $groupId]);
        if (!$new) {
            return;
        }
    }
    if ($prevId > 0) {
        $prev = Db::fetch('SELECT id, role FROM users WHERE id = ?', [$prevId]);
        if ($prev && $prev['role'] === 'Старший') {
            Db::update('users', ['role' => 'Помощник'], ['id' => $prevId]);
        }
    }
    if ($seniorId > 0) {
        $new = Db::fetch('SELECT id, role FROM users WHERE id = ?', [$seniorId]);
        if ($new && $new['role'] !== 'Администратор') {
            Db::update('users', ['role' => 'Старший'], ['id' => $seniorId]);
        }
        Db::update('groups', ['senior_user_id' => $seniorId], ['id' => $groupId]);
    } else {
        Db::update('groups', ['senior_user_id' => null], ['id' => $groupId]);
    }
}

/**
 * Перевод участников в другую группу. Логин/пароль и история сохраняются;
 * Старшего группы и Администратора перевести нельзя.
 *
 * @return array{moved: int, skipped: int}
 */
function group_move_users(array $userIds, int $targetGroupId): array
{
    if (!Db::value('SELECT id FROM groups WHERE id = ?', [$targetGroupId])) {
        return ['moved' => 0, 'skipped' => count($userIds)];
    }
    $moved = 0;
    $skipped = 0;
    foreach (array_unique(array_map('intval', $userIds)) as $uid) {
        $u = Db::fetch('SELECT * FROM users WHERE id = ?', [$uid]);
        if (!$u || $u['role'] === 'Администратор' || (int)$u['group_id'] === $targetGroupId) {
            $skipped++;
            continue;
        }
        $isSenior = (bool)Db::value(
            'SELECT id FROM groups WHERE id = ? AND senior_user_id = ?',
            [(int)$u['group_id'], $uid]
        );
        if ($isSenior) {
            $skipped++;
            continue;
        }
        Db::update('users', ['group_id' => $targetGroupId], ['id' => $uid]);
        $moved++;
    }
    return ['moved' => $moved, 'skipped' => $skipped];
}

/** Заявка на регистрацию участника по ссылке группы (аккаунт ждёт подтверждения). */
function group_register_user(array $group, array $input): array
{
    $addressTerm = (string)($input['address_term'] ?? 'брат');
    $name = trim((string)($input['name'] ?? ''));
    $email = mb_strtolower(trim((string)($input['email'] ?? '')));
    $phone = trim((string)($input['phone'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $passwordConfirm = (string)($input['password_confirm'] ?? '');
    $consent = !empty($input['consent']);
    $errors = [];

    if (!in_array($addressTerm, ADDRESS_TERMS, true)) {
        $errors[] = 'Выберите обращение (брат или сестра)';
    }
    if (mb_strlen($name) < 2) {
        $errors[] = 'Укажите имя (не менее 2 символов)';
    }
    $loe = resolve_login_email($email);
    if ($loe['error']) {
        $errors[] = $loe['error'];
    } elseif (user_email_taken($loe['email'])
        || Db::fetch('SELECT id FROM users WHERE lower(login) = lower(?)', [$loe['login']])) {
        $errors[] = 'Пользователь с таким email уже зарегистрирован';
    }
    if (mb_strlen($password) < 6) {
        $errors[] = 'Пароль должен быть не короче 6 символов';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Пароли не совпадают';
    }
    if (!$consent) {
        $errors[] = 'Отметьте согласие на обработку персональных данных';
    }
    if ($errors) {
        return ['errors' => $errors, 'id' => 0];
    }
    $id = Db::insert('users', [
        'address_term' => $addressTerm,
        'name' => $name,
        'phone' => $phone,
        'login' => $loe['login'],
        'email' => $loe['email'],
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => 'СестраБрат',
        'is_active' => 1,
        'is_approved' => 0,
        'group_id' => (int)$group['id'],
        'personal_consent' => 1,
    ]);
    return ['errors' => [], 'id' => $id];
}

/**
 * Статистика активности группы за последние $months календарных месяцев
 * (включая текущий месяц):
 *  - количество встреч (включая события/выезды) всего и в текущем месяце;
 *  - среднее число встреч в месяц (с учётом даты создания группы);
 *  - распределение отметок явки: очно (present), заочно (online), отсутствие (absent).
 *
 * @return array{
 *   period_from: string, period_to: string, current_month: string, months_count: int,
 *   meetings_total: int, meetings_current_month: int, meetings_per_month: float,
 *   marks_total: int, present: int, online: int, absent: int,
 *   present_percent: float|null, online_percent: float|null, absent_percent: float|null
 * }
 */
function group_activity_stats(int $groupId, ?string $today = null, int $months = 6): array
{
    $months = max(1, $months);
    $today = $today ?: date('Y-m-d');
    $todayTs = strtotime($today) ?: time();
    $currentMonth = date('Y-m', $todayTs);
    $monthStartTs = strtotime(date('Y-m-01', $todayTs));
    $periodStart = date('Y-m-01', strtotime('-' . ($months - 1) . ' months', $monthStartTs));
    $periodEnd = date('Y-m-t', $todayTs);

    $result = [
        'period_from' => $periodStart,
        'period_to' => $periodEnd,
        'current_month' => $currentMonth,
        'months_count' => $months,
        'meetings_total' => 0,
        'meetings_current_month' => 0,
        'meetings_per_month' => 0.0,
        'marks_total' => 0,
        'present' => 0,
        'online' => 0,
        'absent' => 0,
        'present_percent' => null,
        'online_percent' => null,
        'absent_percent' => null,
    ];

    $group = Db::fetch('SELECT id, created_at FROM groups WHERE id = ?', [$groupId]);
    if (!$group) {
        return $result;
    }

    // Если группа создана внутри периода — среднее считаем по месяцам её существования.
    $createdTs = !empty($group['created_at']) ? strtotime((string)$group['created_at']) : false;
    if ($createdTs !== false) {
        $createdMonth = date('Y-m-01', $createdTs);
        if ($createdMonth > $periodStart) {
            $createdMonthTs = strtotime($createdMonth);
            $activeMonths = ((int)date('Y', $todayTs) - (int)date('Y', $createdMonthTs)) * 12
                + ((int)date('n', $todayTs) - (int)date('n', $createdMonthTs)) + 1;
            $result['months_count'] = max(1, min($months, $activeMonths));
        }
    }

    $result['meetings_total'] = (int)(Db::value(
        'SELECT COUNT(*) FROM meetings
         WHERE group_id = ? AND substr(date, 1, 10) >= ? AND substr(date, 1, 10) <= ?',
        [$groupId, $periodStart, $periodEnd]
    ) ?? 0);
    $result['meetings_current_month'] = (int)(Db::value(
        'SELECT COUNT(*) FROM meetings WHERE group_id = ? AND substr(date, 1, 7) = ?',
        [$groupId, $currentMonth]
    ) ?? 0);
    $result['meetings_per_month'] = $result['meetings_total'] / $result['months_count'];

    $counts = ['present' => 0, 'online' => 0, 'absent' => 0];
    foreach (Db::fetchAll(
        "SELECT a.status, COUNT(*) AS cnt
         FROM attendance a JOIN meetings m ON m.id = a.meeting_id
         WHERE m.group_id = ?
           AND substr(m.date, 1, 10) >= ? AND substr(m.date, 1, 10) <= ?
           AND a.status IN ('present', 'online', 'absent')
         GROUP BY a.status",
        [$groupId, $periodStart, $periodEnd]
    ) as $row) {
        $status = (string)$row['status'];
        if (isset($counts[$status])) {
            $counts[$status] = (int)$row['cnt'];
        }
    }
    $total = array_sum($counts);
    $result['marks_total'] = $total;
    foreach ($counts as $status => $cnt) {
        $result[$status] = $cnt;
    }
    if ($total > 0) {
        $result['present_percent'] = round($counts['present'] * 100 / $total, 1);
        $result['online_percent'] = round($counts['online'] * 100 / $total, 1);
        $result['absent_percent'] = round($counts['absent'] * 100 / $total, 1);
    }
    return $result;
}

/**
 * Регистрация нового администратора платформы со страницы «Администрирование».
 * Учётная запись сразу активна и подтверждена; группа необязательна — если она
 * указана, администратор участвует во встречах этой группы как её участник.
 *
 * @return array{errors: string[], id: int}
 */
function admin_register_user(array $input): array
{
    $addressTerm = (string)($input['address_term'] ?? 'брат');
    $name = trim((string)($input['name'] ?? ''));
    $login = mb_strtolower(trim((string)($input['login'] ?? '')));
    $email = mb_strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    $passwordConfirm = (string)($input['password_confirm'] ?? '');
    $groupId = (int)($input['group_id'] ?? 0);
    $errors = [];

    if (!in_array($addressTerm, ADDRESS_TERMS, true)) {
        $errors[] = 'Выберите обращение';
    }
    if (mb_strlen($name) < 2) {
        $errors[] = 'Укажите имя (не менее 2 символов)';
    }
    if ($login === '') {
        $errors[] = 'Укажите логин';
    } elseif (mb_strlen($login) < 3) {
        $errors[] = 'Логин должен быть не короче 3 символов';
    } elseif (preg_match('/[\s@]/', $login)) {
        $errors[] = 'Логин не должен содержать пробелы и символ @';
    } elseif (Db::fetch('SELECT id FROM users WHERE lower(login) = lower(?)', [$login])) {
        $errors[] = 'Пользователь с таким логином уже существует';
    }
    if ($email !== '') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Укажите корректный email';
        } elseif (user_email_taken($email)) {
            $errors[] = 'Пользователь с таким email уже существует';
        }
    }
    if (mb_strlen($password) < 6) {
        $errors[] = 'Пароль должен быть не короче 6 символов';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Пароли не совпадают';
    }
    if ($groupId > 0 && !Db::value('SELECT id FROM groups WHERE id = ?', [$groupId])) {
        $errors[] = 'Группа не найдена';
    }
    if ($errors) {
        return ['errors' => $errors, 'id' => 0];
    }

    $id = Db::insert('users', [
        'address_term' => $addressTerm,
        'name' => $name,
        'login' => $login,
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'role' => 'Администратор',
        'is_active' => 1,
        'is_approved' => 1,
        'group_id' => $groupId > 0 ? $groupId : null,
    ]);
    return ['errors' => [], 'id' => $id];
}

/**
 * Назначение администратором активного подтверждённого участника группы.
 * Группа и все данные участника сохраняются; если назначен Старший группы,
 * группа остаётся без Старшего до назначения нового.
 *
 * @return array{errors: string[], id: int}
 */
function admin_promote_user(int $userId): array
{
    if ($userId <= 0) {
        return ['errors' => ['Выберите участника'], 'id' => 0];
    }
    $user = Db::fetch('SELECT * FROM users WHERE id = ?', [$userId]);
    if (!$user) {
        return ['errors' => ['Участник не найден'], 'id' => 0];
    }
    $errors = [];
    if ((string)$user['role'] === 'Администратор') {
        $errors[] = 'Участник уже является Администратором';
    }
    if (empty($user['is_active'])) {
        $errors[] = 'Учётная запись участника неактивна';
    }
    if (empty($user['is_approved'])) {
        $errors[] = 'Регистрация участника ещё не подтверждена';
    }
    $gid = (int)($user['group_id'] ?? 0);
    $group = $gid > 0 ? Db::fetch('SELECT * FROM groups WHERE id = ?', [$gid]) : null;
    if (!$group) {
        $errors[] = 'Участник не привязан к группе';
    } elseif (empty($group['is_active'])) {
        $errors[] = 'Группа участника не активна';
    }
    $promotableRoles = array_values(array_diff(ATTENDANCE_ROLES, ['Администратор']));
    if (!in_array((string)$user['role'], $promotableRoles, true) && (string)$user['role'] !== 'Администратор') {
        $errors[] = 'Назначить Администратором можно только активного участника группы';
    }
    if ($errors) {
        return ['errors' => $errors, 'id' => 0];
    }

    Db::update('users', ['role' => 'Администратор'], ['id' => $userId]);
    // если назначен Старший группы — группа не должна ссылаться на него как на Старшего
    Db::q('UPDATE groups SET senior_user_id = NULL WHERE senior_user_id = ?', [$userId]);
    return ['errors' => [], 'id' => $userId];
}

/** Пользователи группы (по умолчанию — текущей группы). */
function group_users(int $groupId = 0): array
{
    $gid = $groupId ?: current_group_id();
    if ($gid <= 0) {
        return [];
    }
    return Db::fetchAll('SELECT * FROM users WHERE group_id = ?', [$gid]);
}

/**
 * Уникальные подписи без учёта регистра и лишних пробелов (для списков
 * «Название события» и «Метка»): «Встреча группы» и «Встреча Группы» — одно.
 */
function unique_labels(array $values): array
{
    $seen = [];
    $out = [];
    foreach ($values as $value) {
        $value = trim((string)$value);
        if ($value === '') {
            continue;
        }
        $key = mb_strtolower($value);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = $value;
    }
    sort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

function user_font_size(?array $user = null): int
{
    $user ??= Auth::user();
    $size = (int)($user['font_size'] ?? 100);
    $size = (int)round($size / FONT_SIZE_STEP) * FONT_SIZE_STEP;
    return max(FONT_SIZE_MIN, min(FONT_SIZE_MAX, $size));
}

function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
    }
    return $base;
}

function url(string $page, array $params = []): string
{
    $params['p'] = $page;
    return base_url() . '/index.php?' . http_build_query($params);
}

function is_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

/**
 * Сравнивает два URL по пути и строке запроса (для определения «та же страница»).
 */
function page_url_equal(string $a, string $b): bool
{
    $pa = parse_url($a);
    $pb = parse_url($b);
    if ($pa === false || $pb === false) {
        return false;
    }
    if (($pa['path'] ?? '') !== ($pb['path'] ?? '')) {
        return false;
    }
    $qa = $pa['query'] ?? '';
    $qb = $pb['query'] ?? '';
    if ($qa === $qb) {
        return true;
    }
    parse_str($qa, $aa);
    parse_str($qb, $ab);
    ksort($aa);
    ksort($ab);
    return $aa === $ab;
}

function redirect(string $url): void
{
    if (is_ajax()) {
        $flash = get_flash();
        $samePage = page_url_equal($url, $_SERVER['HTTP_REFERER'] ?? '');
        if (!$samePage && $flash) {
            $_SESSION['flash'] = $flash;
        }
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok' => true,
            'redirect' => $url,
            'navigate' => !$samePage,
            'toast' => $samePage ? $flash : null,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: ' . $url);
    exit;
}

function input(string $key, string $default = ''): string
{
    // в $_POST может оказаться массив (например, name[]=…), а trim() ждёт строку
    $value = $_POST[$key] ?? null;
    return is_string($value) ? trim($value) : $default;
}

function post(string $key, $default = null)
{
    return $_POST[$key] ?? $default;
}

/**
 * Строковый GET-параметр. Массив вместо строки (p[]=…) не должен ронять
 * preg_match/trim фатальной ошибкой — возвращаем значение по умолчанию.
 */
function get_str(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? null;
    return is_string($value) ? $value : $default;
}

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Ставит/снимает cookie-подсказку «браузер дал согласие на обработку персональных
 * данных» — используется для предзаполненного чекбокса на форме входа.
 */
function pd_consent_cookie(bool $on): void
{
    $p = session_get_cookie_params();
    setcookie('cms_pd_consent', $on ? '1' : '', [
        'expires' => $on ? time() + 365 * 86400 : time() - 3600,
        'path' => $p['path'],
        'domain' => $p['domain'],
        'secure' => $p['secure'],
        'httponly' => false,
        'samesite' => $p['samesite'] ?? 'Lax',
    ]);
}

function pd_consent_cookie_on(): bool
{
    return ($_COOKIE['cms_pd_consent'] ?? '') === '1';
}

/**
 * Хост текущего запроса без порта, в нижнем регистре.
 * HTTP_HOST может содержать порт (например, на локальном сервере),
 * а parse_url(HTTP_REFERER, PHP_URL_HOST) — нет; иначе сравнение не работает.
 */
function request_host(): string
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '') {
        return '';
    }
    $parsed = (string)(parse_url('http://' . $host, PHP_URL_HOST) ?: '');
    return strtolower($parsed !== '' ? $parsed : $host);
}

/** Хост из Referer без порта ('' если заголовка нет). */
function referer_host(): string
{
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref === '') {
        return '';
    }
    return strtolower((string)(parse_url($ref, PHP_URL_HOST) ?: ''));
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (is_string($sent) && hash_equals(csrf_token(), $sent)) {
        return;
    }
    // Метка не совпала: сессия могла быть пересоздана (например, после смены версии
    // PHP), поэтому старый php-файл сессии утрачен. Обновляем метку и возвращаем
    // пользователя на страницу, чтобы он повторил действие — вместо жёсткого 419.
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    if (is_ajax()) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok' => false,
            'error' => 'Защитная метка формы устарела. Страница будет обновлена.',
            'reload' => true,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    set_flash('Защитная метка формы устарела. Повторите действие.', 'warning');
    $back = url('home');
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $refHost = referer_host();
        $selfHost = request_host();
        if ($refHost !== '' && $selfHost !== '' && $refHost === $selfHost) {
            $back = $_SERVER['HTTP_REFERER'];
        }
    }
    redirect($back);
}

function money($amount): string
{
    return number_format((float)$amount, 0, ',', ' ') . ' ₽';
}

/**
 * Денежная сумма в копейках (целое). Суммы складываем в копейках, а не в float:
 * иначе итог зависит от порядка сложения и может разойтись на рубль
 * (например, 232 871,50 при разном порядке даёт 232 871 или 232 872).
 */
function amount_cents($amount): int
{
    return (int)round((float)$amount * 100);
}

/** Копейки обратно в рубли — для вывода и сравнений. */
function cents_amount(int $cents): float
{
    return $cents / 100;
}

/** Сумма набора сумм через копейки: результат не зависит от порядка. */
function amount_sum(array $values): float
{
    $cents = 0;
    foreach ($values as $value) {
        $cents += amount_cents($value);
    }
    return cents_amount($cents);
}

/** Разность двух сумм через копейки. */
function amount_diff($a, $b): float
{
    return cents_amount(amount_cents($a) - amount_cents($b));
}

/** Статья расхода по типу встречи: Встреча группы → Трапеза, Агапа → Агапа, иначе Прочее. */
function expense_article_for_meeting_type(string $meetingType): string
{
    $t = trim($meetingType);
    if ($t === 'Встреча группы') {
        return 'Трапеза';
    }
    if ($t === 'Агапа') {
        return 'Агапа';
    }
    return 'Прочее';
}

/** Человекочитаемое устройство по User-Agent: «Браузер · ОС». */
function visitor_device(string $ua): string
{
    $ua = trim($ua);
    if ($ua === '') {
        return 'Неизвестно';
    }
    $os = 'другое';
    foreach ([
        'Windows' => '/Windows/i',
        'Android' => '/Android/i',
        'iOS' => '/iPhone|iPad|iPod/i',
        'macOS' => '/Macintosh|Mac OS X/i',
        'Linux' => '/Linux/i',
    ] as $name => $re) {
        if (preg_match($re, $ua)) {
            $os = $name;
            break;
        }
    }
    $browser = 'другое';
    foreach ([
        'Yandex' => '/YaBrowser/i',
        'Edge' => '/Edg\//i',
        'Opera' => '/OPR\/|Opera/i',
        'Chrome' => '/Chrome\//i',
        'Firefox' => '/Firefox\//i',
        'Safari' => '/Safari\//i',
    ] as $name => $re) {
        if (preg_match($re, $ua)) {
            $browser = $name;
            break;
        }
    }
    return $browser . ' · ' . $os;
}

/**
 * Дата из SQLite datetime('now') (UTC) → местное (Europe/Moscow) в коротком
 * виде «ДД ммм» (например, «20 дек»). Пустая строка — пустой результат.
 */
function utc_date_short_display(?string $value): string
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    $ts = strtotime($value . ' UTC');
    if ($ts === false) {
        return $value;
    }
    $months = [1 => 'янв', 2 => 'фев', 3 => 'мар', 4 => 'апр', 5 => 'май', 6 => 'июн',
        7 => 'июл', 8 => 'авг', 9 => 'сен', 10 => 'окт', 11 => 'ноя', 12 => 'дек'];
    return date('d', $ts) . ' ' . $months[(int)date('n', $ts)];
}

/** Начало периода хранения статистики входов: 6 календарных месяцев, включая текущий. */
function visits_cutoff(): string
{
    return date('Y-m-01', strtotime('-5 months'));
}

/**
 * Записывает вход пользователя. Статистика входов хранится только за последние
 * 6 месяцев (включая текущий): более старые записи удаляются.
 */
function log_visit(int $userId): void
{
    $ip = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
    $ip = trim(explode(',', $ip)[0]);
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    Db::insert('visits', [
        'user_id' => $userId,
        'ip' => $ip,
        'user_agent' => $ua,
        // SQLite datetime('now') — это UTC, а сайт живёт в Europe/Moscow;
        // «последний вход» в статистике должен показывать местное время
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    Db::q('DELETE FROM visits WHERE created_at < ?', [visits_cutoff()]);
}

function rdate(string $date): string
{
    static $months = [1 => 'января', 'февраля', 'марта', 'апреля', 'мая', 'июня',
        'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    static $weekdays = [1 => 'понедельник', 'вторник', 'среда', 'четверг',
        'пятница', 'суббота', 'воскресенье'];
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    $d = (int)date('j', $ts);
    $m = $months[(int)date('n', $ts)];
    $y = (int)date('Y', $ts);
    $w = $weekdays[(int)date('N', $ts)];
    $year = $y === (int)date('Y') ? '' : ' ' . $y . ' года';
    return $w . ', ' . $d . ' ' . $m . $year;
}

function today(): string
{
    return date('Y-m-d');
}

function plural_ru(int $n, string $one, string $few, string $many): string
{
    $d = $n % 10;
    $h = $n % 100;
    if ($h >= 11 && $h <= 14) {
        return $many;
    }
    if ($d === 1) {
        return $one;
    }
    if ($d >= 2 && $d <= 4) {
        return $few;
    }
    return $many;
}

function age_word(int $n): string
{
    $d = $n % 10;
    $h = $n % 100;
    if ($h >= 11 && $h <= 14) {
        return 'лет';
    }
    if ($d === 1) {
        return 'год';
    }
    if ($d >= 2 && $d <= 4) {
        return 'года';
    }
    return 'лет';
}

function full_name(array $user): string
{
    return $user['address_term'] . ' ' . $user['name'];
}

/**
 * Найти участника группы по полному обращению («брат Иван»). Сравнение в PHP:
 * поле name зашифровано, поэтому искать по нему в SQL нельзя.
 */
function find_user_id_by_full_name(string $fullName, int $groupId = 0): ?int
{
    $fullName = trim($fullName);
    $gid = $groupId > 0 ? $groupId : current_group_id();
    if ($fullName === '' || $gid <= 0) {
        return null;
    }
    foreach (Db::fetchAll('SELECT id, address_term, name FROM users WHERE group_id = ?', [$gid]) as $u) {
        if (trim(full_name($u)) === $fullName) {
            return (int)$u['id'];
        }
    }
    return null;
}

/**
 * Имя участника как «живая» ссылка: по клику открывается карточка участника
 * поверх страницы (модальное окно). Без id возвращает обычный текст.
 *
 * $tag = 'span' — для мест, где ссылку вкладывать нельзя (внутри кнопки):
 * такой элемент получает role="link" и открывает карточку по клику/Enter.
 */
function user_link(array $user, string $tag = 'a', string $class = '', ?string $text = null): string
{
    $name = e($text ?? full_name($user));
    $id = (int)($user['id'] ?? 0);
    if ($id <= 0) {
        return $name;
    }
    $cls = 'cms-user-link' . ($class !== '' ? ' ' . $class : '');
    if ($tag === 'span') {
        return '<span class="' . $cls . '" role="link" tabindex="0" data-user-card="' . $id . '">'
            . $name . '</span>';
    }
    return '<a class="' . $cls . '" href="' . e(url('user_card', ['id' => $id])) . '"'
        . ' data-user-card="' . $id . '">' . $name . '</a>';
}

/** Есть ли у пользователя загруженный аватар (и файл на диске существует). */
function has_custom_avatar(array $user): bool
{
    $file = trim((string)($user['avatar'] ?? ''));
    return $file !== '' && is_file(UPLOAD_DIR . '/avatars/' . $file);
}

/**
 * URL аватара пользователя (файл в uploads/avatars). Пусто, если аватар не задан
 * или файл отсутствует. Для вывода на странице используйте user_avatar_url().
 */
function avatar_url(array $user): string
{
    if (!has_custom_avatar($user)) {
        return '';
    }
    return base_url() . '/' . UPLOAD_URL . '/avatars/' . rawurlencode(trim((string)$user['avatar']));
}

/**
 * Аватар по умолчанию: мужской силуэт для «брат», женский — для «сестра».
 */
function default_avatar_url(string $addressTerm): string
{
    $file = $addressTerm === 'сестра' ? 'img/avatar-female.svg' : 'img/avatar-male.svg';
    return asset_url($file);
}

/** Аватар для вывода: загруженный пользователем, иначе — по умолчанию по обращению. */
function user_avatar_url(array $user): string
{
    $url = avatar_url($user);
    if ($url !== '') {
        return $url;
    }
    return default_avatar_url((string)($user['address_term'] ?? 'брат'));
}

/**
 * Аватар места встречи: фотография хозяина (его аватар), если он задан,
 * иначе первая фотография самого места. Пусто, если нет ни того, ни другого.
 */
function place_avatar_url(array $place): string
{
    $ownerAvatar = trim((string)($place['owner_avatar'] ?? ''));
    if ($ownerAvatar !== '' && is_file(UPLOAD_DIR . '/avatars/' . $ownerAvatar)) {
        return base_url() . '/' . UPLOAD_URL . '/avatars/' . rawurlencode($ownerAvatar);
    }
    $photo = trim((string)($place['first_photo'] ?? ''));
    if ($photo !== '' && is_file(UPLOAD_DIR . '/' . $photo)) {
        return base_url() . '/' . UPLOAD_URL . '/' . rawurlencode($photo);
    }
    return '';
}

/**
 * Отображает дату рождения в форме для ввода: ДД.ММ.ГГГГ или ДД.ММ без года.
 */
function birthday_display(string $stored): string
{
    $stored = trim($stored);
    if ($stored === '') {
        return '';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $stored, $m)) {
        if ($m[1] === '0000') {
            return sprintf('%02d.%02d', $m[3], $m[2]);
        }
        return sprintf('%02d.%02d.%04d', $m[3], $m[2], $m[1]);
    }
    return $stored;
}

/**
 * Есть ли в дате рождения год (иначе возраст не выводится).
 */
function birthday_has_year(string $stored): bool
{
    return $stored !== '' && strncmp($stored, '0000-', 5) !== 0;
}

/** Разбирает сохранённую дату (YYYY-MM-DD или 0000-MM-DD) на части для трёх полей ввода. */
function birthday_parts(string $stored): array
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($stored), $m)) {
        return ['day' => '', 'month' => '', 'year' => ''];
    }
    return [
        'day' => ltrim($m[3], '0'),
        'month' => ltrim($m[2], '0'),
        'year' => $m[1] === '0000' ? '' : $m[1],
    ];
}

/** Ранее введённые годы рождения участников (для datalist поля ГГГГ). */
function birthday_year_options(): array
{
    // birthday зашифрован, поэтому substr() в SQL не работает — разбираем в PHP
    $years = [];
    foreach (Db::fetchAll("SELECT birthday FROM users WHERE birthday != ''") as $u) {
        $year = substr((string)$u['birthday'], 0, 4);
        if ($year !== '' && $year !== '0000' && ctype_digit($year)) {
            $years[$year] = true;
        }
    }
    $years = array_keys($years);
    rsort($years, SORT_STRING);
    return array_map('strval', $years);
}

/**
 * Собирает дату рождения из трёх полей ввода (день, месяц, год).
 * Возвращает '' если поле не заполнено; YYYY-MM-DD или 0000-MM-DD (без года).
 * При ошибке заполняет $error и возвращает ''.
 */
function build_birthday(string $day, string $month, string $year, bool $noYear, ?string &$error = null): string
{
    $day = trim($day);
    $month = trim($month);
    $year = trim($year);
    if ($day === '' && $month === '' && $year === '') {
        return '';
    }
    if (!ctype_digit($day) || !ctype_digit($month) || $day === '' || $month === '') {
        $error = 'Укажите день и месяц рождения числами';
        return '';
    }
    $d = (int)$day;
    $m = (int)$month;
    if ($d < 1 || $d > 31 || $m < 1 || $m > 12) {
        $error = 'Некорректный день или месяц рождения';
        return '';
    }
    if ($noYear) {
        if (!checkdate($m, $d, 2000)) {
            $error = 'Некорректная дата рождения (например, 30 февраля)';
            return '';
        }
        return sprintf('0000-%02d-%02d', $m, $d);
    }
    if (!ctype_digit($year) || mb_strlen($year) !== 4) {
        $error = 'Укажите год рождения (ГГГГ)';
        return '';
    }
    $y = (int)$year;
    if (!checkdate($m, $d, $y)) {
        $error = 'Некорректная дата рождения';
        return '';
    }
    return sprintf('%04d-%02d-%02d', $y, $m, $d);
}

function user_short(array $user): string
{
    $parts = preg_split('/\s+/u', trim($user['name']));
    $name = $parts[0] . (isset($parts[1]) ? ' ' . mb_substr($parts[1], 0, 1) . '.' : '');
    return $user['address_term'] . ' ' . $name;
}

function role_badge_class(string $role): string
{
    return [
        'Администратор' => 'text-bg-danger',
        'Старший'    => 'text-bg-primary',
        'Помощник'   => 'text-bg-success',
        'Казначей'   => 'text-bg-warning',
        'СестраБрат' => 'text-bg-secondary',
        'Гость'      => 'text-bg-light border',
    ][$role] ?? 'text-bg-secondary';
}

function attendance_eligible(): array
{
    $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
    $gid = current_group_id();
    $params = ATTENDANCE_ROLES;
    $groupSql = '';
    if ($gid > 0) {
        $groupSql = ' AND group_id = ?';
        $params[] = $gid;
    }
    return sort_by_name(Db::fetchAll(
        "SELECT id, address_term, name, role FROM users
         WHERE is_active = 1 AND is_approved = 1 AND role IN ($ph)$groupSql",
        $params
    ));
}

function attendance_badge_class(string $status): string
{
    return [
        'present'   => 'text-bg-success',
        'online'    => 'text-bg-info',
        'absent'    => 'text-bg-danger',
        'undecided' => 'text-bg-warning',
    ][$status] ?? 'text-bg-secondary';
}

/**
 * Сохраняет отметку участника о явке. Причина сохраняется в базу при любом
 * ответе, но обязательна только для отсутствия. Возвращает текст ошибки или ''.
 */
function attendance_save_mark(int $meetingId, int $userId, string $status, string $reason): string
{
    if (!array_key_exists($status, ATTENDANCE_STATUSES)) {
        return 'Некорректный статус';
    }
    $reason = trim($reason);
    if ($status === 'absent' && $reason === '') {
        return 'Для отметки об отсутствии укажите причину';
    }
    Db::q(
        'INSERT INTO attendance (meeting_id, user_id, status, reason, updated_at)
         VALUES (?, ?, ?, ?, datetime(\'now\'))
         ON CONFLICT(meeting_id, user_id) DO UPDATE SET
            status = excluded.status,
            reason = excluded.reason,
            updated_at = excluded.updated_at',
        [$meetingId, $userId, $status, $reason]
    );
    return '';
}

function count_meeting_guests(string $guests): int
{
    $parts = array_map('trim', explode(',', $guests));
    return count(array_filter($parts, fn($g) => $g !== ''));
}

/**
 * Возвращает имена гостей встречи. Гости хранятся как список id учётных записей
 * с ролью «Гость»; для совместимости со старыми данными текстовые части
 * (не числа) сохраняются как есть.
 */
function meeting_guest_names(string $guests): array
{
    $parts = array_values(array_filter(array_map('trim', explode(',', $guests)), fn($g) => $g !== ''));
    $ids = [];
    $names = [];
    foreach ($parts as $g) {
        if (ctype_digit($g)) {
            $ids[] = (int)$g;
        } else {
            $names[] = $g;
        }
    }
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $found = [];
        foreach (Db::fetchAll("SELECT id, address_term, name FROM users WHERE id IN ($ph)", $ids) as $u) {
            $found[(int)$u['id']] = full_name($u);
        }
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $names[] = $found[$id];
            }
        }
    }
    return $names;
}

/**
 * Число очных участников встречи: те, кто отметил очное участие (status = 'present').
 * Считаем по отметкам, а не по текущему is_active: явка — исторический факт,
 * и она не должна меняться при отключении учётной записи. Гости прибавляются отдельно.
 */
function present_count(int $meetingId): int
{
    $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
    $gid = current_group_id();
    $params = ATTENDANCE_ROLES;
    $groupSql = '';
    if ($gid > 0) {
        $groupSql = ' AND users.group_id = ?';
        $params[] = $gid;
    }
    $params[] = $meetingId;
    return (int)(Db::value(
        "SELECT COUNT(*) FROM users
         WHERE role IN ($ph)$groupSql
           AND EXISTS (SELECT 1 FROM attendance a
                       WHERE a.meeting_id = ? AND a.user_id = users.id
                         AND a.status = 'present')",
        $params
    ) ?? 0);
}

/** Всего активных участников, которые могут отмечаться на встречах (без гостей). */
function attendance_total(): int
{
    $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
    $gid = current_group_id();
    $params = ATTENDANCE_ROLES;
    $groupSql = '';
    if ($gid > 0) {
        $groupSql = ' AND group_id = ?';
        $params[] = $gid;
    }
    return (int)(Db::value(
        "SELECT COUNT(*) FROM users WHERE is_active = 1 AND is_approved = 1 AND role IN ($ph)$groupSql",
        $params
    ) ?? 0);
}

/**
 * Число участников встречи по алгоритму из настроек (Setting::participantsCountMode):
 *  - 'present' (по умолчанию) — все отсутствуют: очно отметившиеся + гости;
 *  - 'all' — все присутствуют: все активные участники + гости − отметившиеся
 *    отсутствующими, онлайн и «Пока под вопросом».
 *
 * @param array<int, array{id: int|string, guests?: string}> $meetings
 * @return array<int, int> id встречи => число участников
 */
function meeting_participants_counts(array $meetings): array
{
    if (!$meetings) {
        return [];
    }
    $ids = [];
    $guests = [];
    foreach ($meetings as $m) {
        $id = (int)$m['id'];
        $ids[$id] = $id;
        $guests[$id] = count_meeting_guests((string)($m['guests'] ?? ''));
    }
    $idsSql = implode(',', $ids);
    $ph = implode(',', array_fill(0, count(ATTENDANCE_ROLES), '?'));
    $gid = current_group_id();
    $groupSql = $gid > 0 ? ' AND u.group_id = ?' : '';
    $roleParams = ATTENDANCE_ROLES;
    if ($gid > 0) {
        $roleParams[] = $gid;
    }
    $out = [];

    if (Setting::participantsCountMode() === 'all') {
        $total = attendance_total();
        $excluded = [];
        foreach (Db::fetchAll(
            "SELECT a.meeting_id, COUNT(*) AS cnt
             FROM attendance a JOIN users u ON u.id = a.user_id
             WHERE a.meeting_id IN ($idsSql) AND a.status IN ('absent', 'online', 'undecided')
               AND u.is_active = 1 AND u.is_approved = 1 AND u.role IN ($ph)$groupSql
             GROUP BY a.meeting_id",
            $roleParams
        ) as $row) {
            $excluded[(int)$row['meeting_id']] = (int)$row['cnt'];
        }
        foreach ($guests as $id => $g) {
            $out[$id] = max(0, $total - ($excluded[$id] ?? 0)) + $g;
        }
        return $out;
    }

    $present = [];
    foreach (Db::fetchAll(
        "SELECT a.meeting_id, COUNT(*) AS cnt
         FROM attendance a JOIN users u ON u.id = a.user_id
         WHERE a.meeting_id IN ($idsSql) AND a.status = 'present' AND u.role IN ($ph)$groupSql
         GROUP BY a.meeting_id",
        $roleParams
    ) as $row) {
        $present[(int)$row['meeting_id']] = (int)$row['cnt'];
    }
    foreach ($guests as $id => $g) {
        $out[$id] = ($present[$id] ?? 0) + $g;
    }
    return $out;
}

/** Число участников одной встречи по алгоритму из настроек. */
function meeting_participants_count(int $meetingId, ?array $meeting = null): int
{
    if ($meeting === null) {
        $meeting = Db::fetch('SELECT id, guests FROM meetings WHERE id = ?', [$meetingId]);
    }
    $counts = meeting_participants_counts([[
        'id' => $meetingId,
        'guests' => (string)($meeting['guests'] ?? ''),
    ]]);
    return (int)($counts[$meetingId] ?? 0);
}

function short_role(string $role): string
{
    return role_label($role);
}

function role_label(string $role): string
{
    return [
        'СтаршийВстречи'          => 'Старший',
        'СтаршийПоМолитве'        => 'Молитва',
        'ПомощникПоОрганизации'   => 'Организация',
        'ПомощникПоПитанию'       => 'Питание',
    ][$role] ?? $role;
}

function sum_col(array $statuses): int
{
    return (int)array_sum($statuses);
}

function decode_materials(?string $json): array
{
    $decoded = json_decode((string)$json, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Ключ статьи для сравнения: без учёта регистра и лишних пробелов.
 * SQLite lower() не понимает кириллицу, поэтому нормализация — в PHP.
 */
function article_key(string $name): string
{
    $name = (string)preg_replace('/\s+/u', ' ', trim($name));
    return mb_strtolower($name);
}

/** Каноническое написание статьи: без лишних пробелов, первая буква заглавная. */
function article_canonical(string $name): string
{
    $name = (string)preg_replace('/\s+/u', ' ', trim($name));
    if ($name === '') {
        return '';
    }
    // «ТРАПЕЗА» → «Трапеза», иначе первая буква заглавная, остальное как ввели
    if (mb_strtoupper($name) === $name) {
        $name = mb_strtolower($name);
    }
    return mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
}

/**
 * Статьи из таблицы с объединением вариантов, различающихся регистром и пробелами.
 * Возвращает ['ключ' => 'отображаемое название'].
 */
function collect_articles(string $table, string $column): array
{
    static $cache = [];
    $gid = current_group_id();
    $cacheKey = $table . '.' . $column . ':' . $gid;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }
    $groupSql = $gid > 0 ? ' AND group_id = ?' : '';
    $rows = Db::fetchAll(
        "SELECT $column AS name, COUNT(*) AS cnt FROM $table
         WHERE TRIM($column) != ''$groupSql GROUP BY $column ORDER BY cnt DESC, name",
        $gid > 0 ? [$gid] : []
    );
    $groups = [];
    foreach ($rows as $r) {
        $key = article_key((string)$r['name']);
        if ($key === '') {
            continue;
        }
        $groups[$key][(string)$r['name']] = (int)$r['cnt'];
    }
    $best = [];
    foreach ($groups as $key => $variants) {
        $picked = null;
        // предпочитаем вариант, который уже выглядит канонически
        foreach (array_keys($variants) as $spelling) {
            if (article_canonical($spelling) === $spelling) {
                $picked = $spelling;
                break;
            }
        }
        if ($picked === null) {
            arsort($variants);
            $picked = article_canonical((string)array_key_first($variants));
        }
        $best[$key] = $picked;
    }
    $cache[$cacheKey] = $best;
    return $best;
}

/**
 * Хозяева места для формы: все активные учётные записи, включая гостей —
 * место встречи бывает и у приглашённых. Сортировка по имени в PHP, потому
 * что имена зашифрованы.
 */
function place_owner_options(): array
{
    $gid = current_group_id();
    $groupSql = $gid > 0 ? ' AND group_id = ?' : '';
    return sort_by_name(Db::fetchAll(
        "SELECT id, address_term, name, role FROM users WHERE is_active = 1 AND is_approved = 1$groupSql",
        $gid > 0 ? [$gid] : []
    ));
}

/** Хозяин места из значения формы: id существующего пользователя своей группы (гость тоже) или null. */
function place_owner_id($value): ?int
{
    $id = (int)$value;
    $gid = current_group_id();
    if ($id <= 0) {
        return null;
    }
    $row = Db::fetch('SELECT id, group_id FROM users WHERE id = ?', [$id]);
    if (!$row || ($gid > 0 && (int)$row['group_id'] !== $gid)) {
        return null;
    }
    return $id;
}

function address_parts(array $place, bool $withExtras = false): array
{
    $parts = [];
    if (!empty($place['region'])) {
        $parts[] = $place['region'];
    }
    if (!empty($place['district'])) {
        $parts[] = $place['district'];
    }
    if (!empty($place['locality'])) {
        $parts[] = $place['locality'];
    }
    $street = trim($place['street'] . ' ' . $place['house'] . ($place['house_letter'] ? '/' . $place['house_letter'] : ''));
    if (!empty($street)) {
        $parts[] = $street;
    }
    $extra = [];
    if (!empty($place['entrance'])) {
        $extra[] = 'подъезд ' . $place['entrance'];
    }
    if (!empty($place['floor'])) {
        $extra[] = 'этаж ' . $place['floor'];
    }
    if (!empty($place['apartment'])) {
        $extra[] = 'кв. ' . $place['apartment'];
    }
    if (!empty($place['intercom'])) {
        $extra[] = 'домофон ' . $place['intercom'];
    }
    if ($withExtras) {
        // квартира, этаж, подъезд, домофон — в общую строку адреса
        $parts = array_merge($parts, $extra);
    }
    return $parts;
}

function yandex_maps_link(array $place): string
{
    $q = implode(', ', address_parts($place));
    if ($q === '') {
        return '';
    }
    return 'https://yandex.ru/maps/?text=' . urlencode($q);
}

/** Свёртка длинной строки ICS по 75 октетов (без разрыва UTF-8). */
function ics_fold(string $line): string
{
    $out = '';
    $first = true;
    while ($line !== '') {
        $max = $first ? 75 : 74;
        if (strlen($line) <= $max) {
            $out .= ($first ? '' : ' ') . $line;
            break;
        }
        $cut = $max;
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
            $cut--;
        }
        if ($cut === 0) {
            $cut = $max;
        }
        $out .= ($first ? '' : ' ') . substr($line, 0, $cut) . "\r\n";
        $line = substr($line, $cut);
        $first = false;
    }
    return $out;
}

/**
 * URL для вывода в href/src: разрешены только http(s) (и относительные пути,
 * если явно разрешено). Всё остальное (javascript:, data:, vbscript: …) → ''.
 * Нужен как защита от сохранённых ранее «плохих» ссылок.
 */
function safe_url(?string $url, bool $allowRelative = false): string
{
    $url = trim((string)$url);
    if ($url === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $url)) {
        return $url;
    }
    if ($allowRelative && preg_match('~^/(?!/)~', $url)) {
        return $url;
    }
    return '';
}

/**
 * Ссылка на трансляцию встречи: своя у встречи, иначе общая из настроек.
 */
function meeting_stream_url(array $meeting): string
{
    $own = safe_url((string)($meeting['stream_url'] ?? ''));
    if ($own !== '') {
        return $own;
    }
    return safe_url(Setting::streamUrl());
}

/** Ссылка на трансляцию взята из общих настроек (у встречи своей нет). */
function meeting_stream_is_common(array $meeting): bool
{
    return safe_url((string)($meeting['stream_url'] ?? '')) === ''
        && safe_url(Setting::streamUrl()) !== '';
}

/**
 * Какой текст служения показывать для встречи: 'liturgy' или 'vespers'.
 * Если у встречи ещё не выбрано, решает время начала: до 12:00 — Литургия.
 */
function meeting_service_type(array $meeting): string
{
    $type = (string)($meeting['service_type'] ?? '');
    if (in_array($type, ['liturgy', 'vespers'], true)) {
        return $type;
    }
    return meeting_default_service_type((string)($meeting['date'] ?? ''));
}

/** Значение по умолчанию для даты-времени встречи (см. meeting_service_type). */
function meeting_default_service_type(string $date): string
{
    $ts = $date !== '' ? strtotime($date) : false;
    $hour = $ts !== false ? (int)date('G', $ts) : 9;
    return $hour < 12 ? 'liturgy' : 'vespers';
}

/** Формирует событие iCalendar для встречи (добавление в календарь устройства). */
function build_meeting_ics(array $meeting): string
{
    $esc = static fn(string $s): string => str_replace(
        ['\\', "\r\n", "\n", ';', ','],
        ['\\\\', '\\n', '\\n', '\\;', '\\,'],
        $s
    );

    $ts = strtotime((string)($meeting['date'] ?? ''));
    if ($ts === false) {
        $ts = time();
    }
    $endTs = meeting_calendar_end_ts($meeting);
    $start = date('Ymd\THis', $ts);
    $end = date('Ymd\THis', $endTs);
    $stamp = gmdate('Ymd\THis\Z');
    $uid = 'meeting-' . (int)($meeting['id'] ?? 0) . '@group2026';

    $type = trim((string)($meeting['meeting_type'] ?? ''));
    $topic = trim((string)($meeting['topic'] ?? ''));
    $summary = $type !== '' ? $type : ($topic !== '' ? $topic : 'Встреча');
    if (meeting_kind($meeting) !== 'meeting') {
        $summary = meeting_kind_label(meeting_kind($meeting)) . ': ' . $summary;
    }

    $address = implode(', ', address_parts($meeting, true));

    $desc = [];
    if ($type !== '' && $topic !== '') {
        $desc[] = 'Тема: ' . $topic;
    }
    if (!empty($meeting['senior_name'])) {
        $desc[] = 'Старший на встрече: ' . $meeting['senior_name'];
    }
    if (!empty($meeting['stream_url'])) {
        $desc[] = 'Трансляция: ' . $meeting['stream_url'];
    }

    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Group2026//Meeting//RU',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VTIMEZONE',
        'TZID:Europe/Moscow',
        'BEGIN:STANDARD',
        'DTSTART:19700101T000000',
        'TZOFFSETFROM:+0300',
        'TZOFFSETTO:+0300',
        'TZNAME:MSK',
        'END:STANDARD',
        'END:VTIMEZONE',
        'BEGIN:VEVENT',
        'UID:' . $uid,
        'DTSTAMP:' . $stamp,
        'DTSTART;TZID=Europe/Moscow:' . $start,
        'DTEND;TZID=Europe/Moscow:' . $end,
        'SUMMARY:' . $esc($summary),
    ];
    if ($address !== '') {
        $lines[] = 'LOCATION:' . $esc($address);
    }
    if ($desc) {
        $lines[] = 'DESCRIPTION:' . $esc(implode("\n", $desc));
    }
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    $out = '';
    foreach ($lines as $l) {
        $out .= ics_fold($l) . "\r\n";
    }
    return $out;
}

/** Ссылка «добавить в Google Календарь» (без файла) для встречи. */
function google_calendar_link(array $meeting): string
{
    $ts = strtotime((string)($meeting['date'] ?? ''));
    if ($ts === false) {
        return '';
    }
    $start = date('Ymd\THis', $ts);
    $end = date('Ymd\THis', meeting_calendar_end_ts($meeting));
    $type = trim((string)($meeting['meeting_type'] ?? ''));
    $topic = trim((string)($meeting['topic'] ?? ''));
    $title = $type !== '' ? $type : ($topic !== '' ? $topic : 'Встреча');
    $address = implode(', ', address_parts($meeting, true));

    $details = [];
    if ($type !== '' && $topic !== '') {
        $details[] = 'Тема: ' . $topic;
    }
    if (!empty($meeting['senior_name'])) {
        $details[] = 'Старший на встрече: ' . $meeting['senior_name'];
    }
    if (!empty($meeting['stream_url'])) {
        $details[] = 'Трансляция: ' . $meeting['stream_url'];
    }

    $query = http_build_query([
        'action' => 'TEMPLATE',
        'text' => $title,
        'dates' => $start . '/' . $end,
        'ctz' => 'Europe/Moscow',
        'location' => $address,
        'details' => implode("\n", $details),
    ], '', '&', PHP_QUERY_RFC3986);

    return 'https://calendar.google.com/calendar/render?' . $query;
}

/** Клиент — Android? (определение по User-Agent). */
function is_android_client(): bool
{
    return (bool)preg_match('/Android/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

/** Клиент — iOS (iPhone/iPad/iPod)? */
function is_ios_client(): bool
{
    return (bool)preg_match('/iPhone|iPad|iPod/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

/**
 * URL для встраиваемой мини-карты Яндекс.Карт (без ключа API).
 * Строится только из geo_link места: по координатам (ll) или по параметру text.
 * Если geo_link не заполнен или из него нельзя собрать карту — пустая строка.
 */
function yandex_map_widget(array $place): string
{
    $geo = trim((string)($place['geo_link'] ?? ''));
    if ($geo === '') {
        return '';
    }
    $geo = str_ireplace('%2C', ',', $geo);
    if (preg_match('/[?&]ll=([0-9.]+),([0-9.]+)/i', $geo, $m)) {
        $lon = $m[1];
        $lat = $m[2];
        $z = '';
        if (preg_match('/[?&]z=([0-9]{1,2})/i', $geo, $zm)) {
            $z = '&z=' . $zm[1];
        }
        return 'https://yandex.ru/map-widget/v1/?ll=' . urlencode($lon . ',' . $lat) . $z
            . '&pt=' . urlencode($lon . ',' . $lat) . ',pm2rdl';
    }
    if (preg_match('/[?&]text=([^&]+)/i', $geo, $m)) {
        return 'https://yandex.ru/map-widget/v1/?text=' . urlencode(urldecode($m[1]));
    }
    return '';
}

/**
 * Если geo_link — короткая ссылка Яндекс.Карт (https://yandex.ru/maps/-/КОД),
 * пытается получить конечный URL после редиректов и подменить ссылку полным видом
 * (с координатами ll). Если расширить не удалось — возвращает исходную строку.
 */
function expand_yandex_maps_link(string $geo): string
{
    $geo = trim($geo);
    if ($geo === '') {
        return '';
    }
    // уже есть координаты/адрес — из неё карта строится, не трогаем
    if (preg_match('/[?&](?:ll|text|pt)=/i', $geo)) {
        return $geo;
    }
    // расширяем только короткие ссылки вида /maps/-/КОД
    if (!preg_match('~^https?://yandex\.(?:ru|com|ua|by|kz|uz|kg|am|ge|az)/maps/-/~i', $geo)) {
        return $geo;
    }
    $final = http_effective_url($geo);
    if ($final === '' || !preg_match('~^https?://~i', $final)) {
        return $geo;
    }
    // Яндекс кодирует запятую координат как %2C — приводим для разбора
    $parsable = str_ireplace('%2C', ',', $final);
    $lon = '';
    $lat = '';
    $z = '';
    if (preg_match('~[?&]ll=([0-9]+(?:\.[0-9]+)?),([0-9]+(?:\.[0-9]+)?)~i', $parsable, $m)) {
        $lon = $m[1];
        $lat = $m[2];
        if (preg_match('~[?&]z=([0-9]{1,2})~i', $parsable, $zm)) {
            $z = $zm[1];
        }
    } elseif (preg_match('~[?&]pt=([0-9]+(?:\.[0-9]+)?),([0-9]+(?:\.[0-9]+)?)~i', $parsable, $m)) {
        $lon = $m[1];
        $lat = $m[2];
    } elseif (preg_match('~whatshere(?:%5B|\[)point(?:%5D|\])=([0-9]+(?:\.[0-9]+)?),([0-9]+(?:\.[0-9]+)?)~i', $parsable, $m)) {
        $lon = $m[1];
        $lat = $m[2];
    }
    if ($lon !== '' && $lat !== '') {
        return 'https://yandex.ru/maps/?ll=' . urlencode($lon . ',' . $lat)
            . ($z !== '' ? '&z=' . $z : '')
            . '&pt=' . urlencode($lon . ',' . $lat) . ',pm2rdl';
    }
    // координат нет, но ссылка стала полной — вернём как есть
    return $final;
}

/** Конечный URL после цепочки HTTP-редиректов (или исходный при ошибке). */
function http_effective_url(string $url): string
{
    // cURL надёжно отрабатывает редиректы и отдаёт финальный URL
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; cms-geolink/1.0)',
        ]);
        $body = @curl_exec($ch);
        if (curl_errno($ch) === 0 && curl_getinfo($ch, CURLINFO_HTTP_CODE) > 0) {
            $effective = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_close($ch);
            if (preg_match('~^https?://~i', $effective)) {
                return $effective;
            }
        } else {
            curl_close($ch);
        }
    }

    // фолбэк: ручной обход редиректов через file_get_contents
    $cur = $url;
    for ($i = 0; $i < 8; $i++) {
        $ctx = stream_context_create(['http' => [
            'timeout' => 3,
            'follow_location' => 0,
            'header' => "User-Agent: Mozilla/5.0 (compatible; cms-geolink/1.0)\r\n",
        ]]);
        @file_get_contents($cur, false, $ctx);
        $loc = '';
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('~^Location:\s*(.+)$~i', $h, $m)) {
                $loc = trim($m[1]);
            }
        }
        if ($loc === '') {
            return $cur;
        }
        // приводим относительный Location к абсолютному
        if (!preg_match('~^https?://~i', $loc)) {
            $pu = parse_url($cur);
            $scheme = $pu['scheme'] ?? 'https';
            $host = $pu['host'] ?? '';
            if ($host === '') {
                return $cur;
            }
            $loc = $scheme . '://' . $host . ($loc[0] === '/' ? '' : '/') . $loc;
        }
        $cur = $loc;
    }
    return $cur;
}

function telegram_nick(string $value): string
{
    $v = trim($value);
    if ($v === '') {
        return '';
    }
    $v = ltrim($v, '@');
    if (preg_match('~t\.me/([A-Za-z0-9_]+)~', $v, $m)) {
        $v = $m[1];
    }
    return $v;
}

function telegram_link(string $value): string
{
    $nick = telegram_nick($value);
    return $nick === '' ? '' : 'https://t.me/' . urlencode($nick);
}

function mail_from(): string
{
    return (string)Setting::get('mail_from', 'noreply@example.com');
}

function send_email(string $to, string $subject, string $html): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $logo = email_logo_path();
    $body = email_html($subject, $html, $logo !== '' ? 'cid:cms-fish' : '');

    if ($logo !== '') {
        $boundary = 'cms-' . bin2hex(random_bytes(10));
        $headers = 'From: ' . mailer_from() . "\r\n"
            . 'MIME-Version: 1.0' . "\r\n"
            . 'Content-Type: multipart/related; boundary="' . $boundary . '"' . "\r\n";
        return mail_transport_send($to, $subject, $headers, email_related_body($body, $logo, $boundary));
    }

    $headers = 'From: ' . mailer_from() . "\r\n"
        . 'Content-Type: text/html; charset=UTF-8' . "\r\n"
        . 'MIME-Version: 1.0' . "\r\n";
    return mail_transport_send($to, $subject, $headers, $body);
}

/**
 * Письмо с вложением: multipart/mixed, внутри multipart/alternative
 * (текст + HTML в оформлении сайта), затем файл base64.
 */
function send_email_attachment(string $to, string $subject, string $text, string $filePath, string $filename, string $mime = 'application/octet-stream'): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !is_file($filePath)) {
        return false;
    }
    $data = @file_get_contents($filePath);
    if ($data === false) {
        return false;
    }
    $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename);
    if ($safeName === '' || $safeName === null) {
        $safeName = 'attachment.bin';
    }
    $boundary = 'cms-' . bin2hex(random_bytes(12));
    $altBoundary = 'cms-alt-' . bin2hex(random_bytes(8));
    $logo = email_logo_path();
    $html = email_html($subject, '<p style="margin:0 0 12px;">' . nl2br(e($text)) . '</p>',
        $logo !== '' ? 'cid:cms-fish' : '');

    $headers = 'From: ' . mailer_from() . "\r\n"
        . 'MIME-Version: 1.0' . "\r\n"
        . 'Content-Type: multipart/mixed; boundary="' . $boundary . '"' . "\r\n";

    $attachmentPart = '--' . $boundary . "\r\n"
        . 'Content-Type: ' . $mime . '; name="' . $safeName . '"' . "\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . 'Content-Disposition: attachment; filename="' . $safeName . '"' . "\r\n\r\n"
        . chunk_split(base64_encode($data), 76, "\r\n")
        . '--' . $boundary . "--";

    if ($logo !== '') {
        $relBoundary = 'cms-rel-' . bin2hex(random_bytes(8));
        $body = '--' . $boundary . "\r\n"
            . 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"' . "\r\n\r\n"
            . '--' . $altBoundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $text . "\r\n"
            . '--' . $altBoundary . "\r\n"
            . 'Content-Type: multipart/related; boundary="' . $relBoundary . '"' . "\r\n\r\n"
            . email_related_body($html, $logo, $relBoundary) . "\r\n"
            . '--' . $altBoundary . "--\r\n"
            . $attachmentPart;
        return mail_transport_send($to, $subject, $headers, $body);
    }

    $body = '--' . $boundary . "\r\n"
        . 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"' . "\r\n\r\n"
        . '--' . $altBoundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $text . "\r\n"
        . '--' . $altBoundary . "\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n"
        . $html . "\r\n"
        . '--' . $altBoundary . "--\r\n"
        . $attachmentPart;
    return mail_transport_send($to, $subject, $headers, $body);
}