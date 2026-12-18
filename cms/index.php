<?php

require_once __DIR__ . '/app/init.php';

$needsInstall = !CMS_INSTALLED
    || (int)(Db::value('SELECT COUNT(*) FROM users') ?? 0) === 0;

if ($needsInstall) {
    if (($_GET['p'] ?? '') === 'install') {
        (new AuthController())->page_install();
    } else {
        redirect(url('install'));
    }
    exit;
}

$routes = [
    'home'            => ['HomeController', 'index', ['any']],
    'meeting'         => ['MeetingController', 'view', ['any']],
    'meeting_ics'     => ['MeetingController', 'ics', ['any']],
    'vespers'         => ['VespersController', 'view', ['any']],
    'liturgy'         => ['LiturgyController', 'view', ['any']],
    'note_save'       => ['NoteController', 'save', ['write_notes']],
    'note_delete'     => ['NoteController', 'delete', ['write_notes']],
    'note_file_delete' => ['NoteController', 'fileDelete', ['write_notes']],
    'note_file'       => ['NoteController', 'file', ['any']],
    'vespers_readers_save' => ['VespersController', 'saveReaders', ['assign_readers']],
    'checklist_save'  => ['ChecklistController', 'save', ['mark_attendance']],
    'materials'       => ['MaterialController', 'index', ['any']],
    'material_save'   => ['MaterialController', 'save', ['materials']],
    'material_delete' => ['MaterialController', 'delete', ['materials']],
    'help'            => ['HelpController', 'index', ['any']],
    'stats'           => ['SettingsController', 'stats', ['view_stats']],
    'meeting_edit'    => ['MeetingController', 'edit', ['manage_meetings']],
    'meeting_parents' => ['MeetingController', 'parents', ['manage_meetings']],
    'meeting_save'    => ['MeetingController', 'save', ['manage_meetings']],
    'follow_sync'     => ['FollowController', 'sync', ['any']],
    'meetings_cron'   => ['AutoMeetingsController', 'cron', ['everyone']],
    'meeting_delete'  => ['MeetingController', 'delete', ['manage_meetings']],
    'place_edit'      => ['PlaceController', 'edit', ['manage_places']],
    'place_save'      => ['PlaceController', 'save', ['manage_places']],
    'place_delete'    => ['PlaceController', 'delete', ['manage_places']],
    'photo_delete'    => ['PlaceController', 'deletePhoto', ['manage_places']],
    'user_edit'       => ['UserController', 'edit', ['manage_users']],
    'user_card'       => ['UserController', 'card', ['any']],
    'user_save'       => ['UserController', 'save', ['manage_users']],
    'user_delete'     => ['UserController', 'delete', ['manage_users']],
    'attendance_save' => ['AttendanceController', 'save', ['mark_attendance']],
    'roles_save'      => ['RoleController', 'save', ['assign_roles']],
    'expense_add'     => ['ExpenseController', 'add', ['add_expense']],
    'expense_delete'  => ['ExpenseController', 'delete', ['any']],
    'treasury'        => ['TreasuryController', 'index', ['view_treasury', 'view_treasury_graph']],
    'treasury_report' => ['TreasuryController', 'report', ['view_treasury']],
    'treasury_report_export' => ['TreasuryController', 'reportExport', ['view_treasury']],
    'treasury_save'   => ['TreasuryController', 'save', ['view_treasury']],
    'treasury_delete' => ['TreasuryController', 'delete', ['view_treasury']],
    'expense_t_edit'  => ['TreasuryController', 'addExpense', ['view_treasury']],
    'expense_t_del'   => ['TreasuryController', 'deleteExpense', ['view_treasury']],
    'articles'        => ['ArticleController', 'index', ['manage_articles']],
    'article_save'    => ['ArticleController', 'save', ['manage_articles']],
    'article_update'  => ['ArticleController', 'update', ['manage_articles']],
    'article_merge'   => ['ArticleController', 'merge', ['manage_articles']],
    'article_dismiss' => ['ArticleController', 'dismiss', ['manage_articles']],
    'article_suggest' => ['ArticleController', 'suggest', ['view_treasury', 'manage_articles']],
    'settings'        => ['SettingsController', 'index', ['manage_settings', 'manage_places', 'manage_auto_meetings']],
    'settings_save'   => ['SettingsController', 'save', ['manage_settings', 'manage_auto_meetings', 'manage_site']],
    'admin'           => ['AdminController', 'index', ['manage_groups']],
    'admin_guide'     => ['AdminController', 'guide', ['manage_groups']],
    'admin_group_wizard' => ['AdminController', 'wizard', ['manage_groups']],
    'admin_group_wizard_save' => ['AdminController', 'wizardSave', ['manage_groups']],
    'admin_group_edit' => ['AdminController', 'groupEdit', ['manage_groups']],
    'admin_group_save' => ['AdminController', 'groupSave', ['manage_groups']],
    'admin_group_select' => ['AdminController', 'groupSelect', ['manage_groups']],
    'admin_user_move' => ['AdminController', 'userMove', ['manage_groups']],
    'admin_create'    => ['AdminController', 'createAdmin', ['manage_groups']],
    'admin_promote'   => ['AdminController', 'promoteAdmin', ['manage_groups']],
    'user_approve'    => ['UserController', 'approve', ['manage_users']],
    'register'        => ['AuthController', 'register', ['public']],
    'telegram'        => ['TelegramController', 'index', ['manage_settings', 'send_broadcast', 'manage_site']],
    'telegram_save'   => ['TelegramController', 'save', ['manage_site']],
    'telegram_webhook' => ['TelegramController', 'webhook', ['manage_site']],
    'telegram_send'   => ['TelegramController', 'send', ['send_broadcast']],
    'backup_cron'     => ['BackupController', 'cron', ['everyone']],
    'profile'         => ['ProfileController', 'index', ['any']],
    'profile_save'    => ['ProfileController', 'save', ['any']],
    'consent'         => ['ConsentController', 'index', ['everyone']],
    'font_size_save'  => ['ProfileController', 'save', ['any']],
    'login'           => ['AuthController', 'login', ['public']],
    'forgot'          => ['AuthController', 'forgot', ['public']],
    'reset'           => ['AuthController', 'reset', ['public']],
    'logout'          => ['AuthController', 'logout', ['any']],
];

$page = get_str('p', 'home');

// Страница «Календарь встреч» убрана: календарь и встречи показывает главная.
// Старые ссылки и закладки ведут туда же, выбранный месяц/дата сохраняются.
if ($page === 'calendar') {
    $keep = [];
    foreach (['m', 'sel'] as $key) {
        $value = get_str($key);
        if (preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $value)) {
            $keep[$key] = $value;
        }
    }
    redirect(url('home', $keep));
}

if (!isset($routes[$page])) {
    http_response_code(404);
    view('errors/404', ['title' => 'Страница не найдена']);
    exit;
}

// Финансовый раздел выключается в настройках сайта («Настройки» → «Общее» →
// «Финансы»): страницы казны, статей и расходов по встречам тогда недоступны
// никому, независимо от роли. Прямые ссылки возвращают на главную.
$financePages = [
    'treasury', 'treasury_report', 'treasury_report_export', 'treasury_save', 'treasury_delete',
    'expense_t_edit', 'expense_t_del', 'expense_add', 'expense_delete',
    'articles', 'article_save', 'article_update', 'article_merge', 'article_dismiss', 'article_suggest',
];
if (in_array($page, $financePages, true) && !Setting::financeEnabled()) {
    set_flash('Финансовый раздел отключён в настройках сайта', 'warning');
    redirect(url('home'));
}

[$class, $method, $roles] = $routes[$page];

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

// Действия, меняющие состояние, принимаем только POST: иначе GET-ссылка
// (?p=logout, ?p=telegram_save, ?p=telegram_webhook) выполнит их без CSRF-метки.
$postOnly = [
    'logout', 'telegram_save', 'telegram_webhook', 'telegram_send', 'follow_sync',
    'admin_group_save', 'admin_group_select', 'admin_user_move', 'admin_create', 'admin_promote', 'admin_group_wizard_save', 'user_approve',
    'meeting_save', 'meeting_delete', 'place_save', 'place_delete', 'photo_delete',
    'user_save', 'user_delete', 'attendance_save', 'roles_save',
    'expense_add', 'expense_delete', 'treasury_save', 'treasury_delete', 'expense_t_edit', 'expense_t_del',
    'article_save', 'article_update', 'article_merge', 'article_dismiss',
    'material_save', 'material_delete', 'checklist_save', 'vespers_readers_save',
    'note_save', 'note_delete', 'note_file_delete',
    'settings_save', 'profile_save', 'font_size_save',
];
if (!$isPost && in_array($page, $postOnly, true)) {
    http_response_code(405);
    exit('Метод не поддерживается');
}

if ($roles === ['public']) {
    if (Auth::check()) {
        redirect(url('home'));
    }
} elseif ($roles === ['everyone']) {
    // страница доступна и гостям, и авторизованным (например, текст соглашения)
} else {
    $user = Auth::user();
    if (!$user) {
        set_flash('Войдите, чтобы продолжить', 'warning');
        redirect(url('login'));
    }
    if ($roles !== ['any']) {
        $allowed = false;
        foreach ($roles as $perm) {
            if (Auth::can($perm)) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            http_response_code(403);
            view('errors/403', ['title' => 'Доступ запрещён']);
            exit;
        }
    }
}

// Страницы, для которых не нужен выбор группы (платформа, вход, профиль, справка).
$noGroupPages = [
    'admin', 'admin_guide', 'admin_group_wizard', 'admin_group_wizard_save',
    'admin_group_edit', 'admin_group_save', 'admin_group_select', 'admin_user_move',
    'admin_create', 'admin_promote',
    'user_approve', 'register', 'login', 'logout', 'forgot', 'reset', 'consent',
    'profile', 'profile_save', 'font_size_save', 'help', 'settings', 'settings_save',
    'telegram', 'telegram_save', 'telegram_webhook', 'telegram_send', 'backup_cron', 'meetings_cron',
];
$groupUser = Auth::user();
if ($groupUser && !in_array($page, $noGroupPages, true) && current_group_id() <= 0) {
    if (($groupUser['role'] ?? '') === 'Администратор') {
        set_flash('Выберите группу для просмотра', 'info');
        redirect(url('admin'));
    }
    set_flash('Учётная запись не привязана к группе. Обратитесь к Старшему.', 'danger');
    redirect(url('login'));
}

if ($isPost) {
    csrf_check();

    $saveMethod = [
        'meeting_save' => 'save',
        'follow_sync' => 'sync',
        'place_save' => 'save',
        'user_save' => 'save',
        'attendance_save' => 'save',
        'roles_save' => 'save',
        'expense_add' => 'add',
        'expense_delete' => 'delete',
        'treasury_save' => 'save',
        'treasury_delete' => 'delete',
        'expense_t_edit' => 'addExpense',
        'expense_t_del' => 'deleteExpense',
        'settings_save' => 'save',
        'telegram_save' => 'save',
        'telegram_webhook' => 'webhook',
        'telegram_send' => 'send',
        'profile_save' => 'save',
        'font_size_save' => 'save',
        'material_save' => 'save',
        'material_delete' => 'delete',
        'checklist_save' => 'save',
        'vespers_readers_save' => 'saveReaders',
        'login' => 'login',
        'forgot' => 'forgot',
        'reset' => 'reset',
        'logout' => 'logout',
        'register' => 'register',
        'admin_group_save' => 'groupSave',
        'admin_group_wizard_save' => 'wizardSave',
        'admin_group_select' => 'groupSelect',
        'admin_user_move' => 'userMove',
        'admin_create' => 'createAdmin',
        'admin_promote' => 'promoteAdmin',
        'user_approve' => 'approve',
        'meeting_delete' => 'delete',
        'place_delete' => 'delete',
        'photo_delete' => 'deletePhoto',
        'user_delete' => 'delete',
        'article_save' => 'save',
        'article_update' => 'update',
        'article_merge' => 'merge',
        'article_dismiss' => 'dismiss',
        'note_save' => 'save',
        'note_delete' => 'delete',
        'note_file_delete' => 'fileDelete',
    ];
    if (isset($saveMethod[$page])) {
        $method = $saveMethod[$page];
    } elseif ($method !== 'login') {
        http_response_code(405);
        exit('Метод не поддерживается');
    }
}

$controller = new $class();
$controller->$method();