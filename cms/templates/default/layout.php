<?php
$user = Auth::user();
$themeCss = theme_asset('theme.css');
$schemeCss = theme_scheme_css($user);
$groupName = current_group_name();
$brandName = $groupName !== '' ? $groupName : Setting::siteName();
$isAdmin = $user && ($user['role'] ?? '') === 'Администратор';
?>
<!DOCTYPE html>
<html lang="ru" data-theme="<?= e(user_theme($user)) ?>" data-font-size="<?= (int)user_font_size($user) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? $brandName) ?> — <?= e($brandName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= base_url() ?>/fish.php">
    <link rel="stylesheet" href="<?= e(asset_url('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/style.css')) ?>">
    <?php if ($themeCss): ?>
        <link rel="stylesheet" href="<?= e($themeCss) ?>">
    <?php endif; ?>
    <?php if ($schemeCss): ?>
        <link rel="stylesheet" href="<?= e($schemeCss) ?>">
    <?php endif; ?>
</head>
<body class="d-flex flex-column min-vh-100">
<div class="cms-topbar"></div>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm sticky-top">
    <div class="container">
        <a class="navbar-brand" href="<?= url('home') ?>">
            <?php partial('fish', ['width' => 22]); ?>
            <span><?= e($brandName) ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Меню">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="<?= url('home') ?>">Главная</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= url('materials') ?>">Материалы</a>
                </li>
                <?php if (Auth::can('send_broadcast') || Auth::can('manage_settings')): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('telegram') ?>">Рассылка</a>
                    </li>
                <?php endif; ?>
                <?php if (Setting::financeEnabled() && (Auth::can('view_treasury') || Auth::can('view_treasury_graph'))): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('treasury') ?>">Казна</a>
                    </li>
                <?php endif; ?>
                <?php if (Auth::can('manage_settings') || Auth::can('manage_places') || Auth::can('manage_auto_meetings') || Auth::can('manage_site')): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('settings') ?>">Настройки</a>
                    </li>
                <?php endif; ?>
                <?php if (Auth::can('manage_groups')): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('admin') ?>">Администрирование</a>
                    </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav align-items-lg-center gap-lg-2">
                <?php if ($user): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown"
                       aria-expanded="false">
                        <span id="currentUserName"><?= e(full_name($user)) ?></span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <span class="dropdown-item-text small">
                                <span class="badge <?= role_badge_class((string)$user['role']) ?>"><?= e($user['role']) ?></span>
                            </span>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <?php if ($isAdmin): ?>
                            <li class="px-3 py-1">
                                <form method="post" action="<?= url('admin_group_select') ?>" class="d-flex gap-1">
                                    <?= csrf_field() ?>
                                    <select class="form-select form-select-sm" name="group_id" aria-label="Группа для просмотра">
                                        <option value="0">— без группы —</option>
                                        <?php foreach (Db::fetchAll('SELECT id, name FROM groups ORDER BY name') as $gOpt): ?>
                                            <option value="<?= (int)$gOpt['id'] ?>"
                                                <?= current_group_id() === (int)$gOpt['id'] ? 'selected' : '' ?>>
                                                <?= e($gOpt['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-sm btn-outline-secondary" type="submit" title="Открыть группу">OK</button>
                                </form>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item" href="<?= url('profile') ?>">Мой профиль</a></li>
                        <li>
                            <form method="post" action="<?= url('logout') ?>" class="d-inline">
                                <?= csrf_field() ?>
                                <button class="dropdown-item text-danger" type="submit">Выйти</button>
                            </form>
                        </li>
                    </ul>
                </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= url('login') ?>">Войти</a>
                    </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link d-flex align-items-center" href="<?= url('help') ?>" title="Справка" aria-label="Справка">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
                            <line x1="12" y1="17" x2="12.01" y2="17"/>
                        </svg>
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<?php if ($flash = get_flash()): ?>
    <div class="container mt-3">
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show mb-0" role="alert">
            <?= $flash['message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрыть"></button>
        </div>
    </div>
<?php endif; ?>

<main class="container my-4 flex-fill">
    <?= $content ?>
</main>

<footer class="bg-dark text-light py-4 mt-auto">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2 small text-light-emphasis">
        <span class="cms-foot-title">
            <?php partial('fish', ['width' => 16]); ?>
            <?= e($groupName !== '' ? $groupName . ' · ' . Setting::siteName() : Setting::siteName()) ?>
        </span>
        <span class="d-flex align-items-center gap-3">
            <a class="text-light-emphasis text-decoration-none" href="<?= url('help') ?>">Справка</a>
            <span>Координация деятельности группы катехизации</span>
        </span>
    </div>
</footer>

<?php partial('user_card_modal'); ?>
<script src="<?= e(asset_url('vendor/jquery/jquery.min.js')) ?>"></script>
<script src="<?= e(asset_url('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset_url('js/app.js')) ?>"></script>
<script src="<?= e(asset_url('js/follow.js')) ?>"></script>
<?php partial('cookie_banner'); ?>
</body>
</html>