<?php
$themeCss = theme_asset('theme.css');
$schemeCss = theme_scheme_css();
?>
<!DOCTYPE html>
<html lang="ru" data-theme="<?= e(theme_scheme()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — <?= e(Setting::siteName()) ?></title>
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
<body class="auth-body">
<main class="container" style="max-width: 480px; padding-top: 6vh;">
    <div class="card auth-card">
        <div class="card-body p-4">
            <div class="auth-brand">
                <?php partial('fish', ['width' => 34]); ?>
                <h1 class="title"><?= e($group['name'] ?? Setting::siteName()) ?></h1>
                <div class="rule"></div>
                <p class="subtitle">Регистрация участника</p>
            </div>

            <?php if (!$available): ?>
                <div class="alert alert-warning small">
                    Регистрация по этой ссылке недоступна: группа не активна, регистрация закрыта
                    или ссылка устарела. Обратитесь к Старшему группы или Администратору.
                </div>
                <a class="btn btn-primary w-100" href="<?= url('login') ?>">К входу</a>
            <?php else: ?>
                <?php if ($errors): ?>
                    <div class="alert alert-danger py-2 small">
                        <?php foreach ($errors as $err): ?>
                            <div><?= e($err) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p class="small text-body-secondary">
                    После отправки заявки Старший группы должен её подтвердить — только тогда можно будет войти.
                </p>
                <form method="post" action="<?= url('register') ?>" data-no-ajax>
                    <?= csrf_field() ?>
                    <input type="hidden" name="code" value="<?= e($code) ?>">
                    <div class="row g-3">
                        <div class="col-5">
                            <label class="form-label" for="address_term">Обращение</label>
                            <select class="form-select" id="address_term" name="address_term">
                                <?php foreach (ADDRESS_TERMS as $term): ?>
                                    <option value="<?= e($term) ?>" <?= ($data['address_term'] ?? 'брат') === $term ? 'selected' : '' ?>>
                                        <?= e($term) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-7">
                            <label class="form-label" for="name">Имя</label>
                            <input class="form-control" type="text" id="name" name="name" required
                                   value="<?= e($data['name'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="email">Email</label>
                            <input class="form-control" type="email" id="email" name="email" required
                                   value="<?= e($data['email'] ?? '') ?>">
                            <div class="form-text">Он же логин для входа</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="phone">Телефон (необязательно)</label>
                            <input class="form-control" type="tel" id="phone" name="phone"
                                   value="<?= e($data['phone'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="password">Пароль</label>
                            <input class="form-control" type="password" id="password" name="password"
                                   minlength="6" required autocomplete="new-password">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="password_confirm">Повторите пароль</label>
                            <input class="form-control" type="password" id="password_confirm" name="password_confirm"
                                   minlength="6" required autocomplete="new-password">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1"
                                       required <?= !empty($_POST['consent']) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="consent">
                                    Согласен(на) на обработку персональных данных
                                </label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-primary w-100" type="submit">Отправить заявку</button>
                        </div>
                    </div>
                </form>
                <div class="text-center mt-3">
                    <a class="small" href="<?= url('login') ?>">Уже зарегистрирован — войти</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<script src="<?= e(asset_url('vendor/jquery/jquery.min.js')) ?>"></script>
<script src="<?= e(asset_url('js/app.js')) ?>"></script>
<?php partial('cookie_banner'); ?>
</body>
</html>
