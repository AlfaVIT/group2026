<?php

class AuthController
{
    public function login(): void
    {
        $this->ensure_valid_session();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // логины и email у нас хранятся в нижнем регистре — сравниваем так же,
            // чтобы вход не зависел от регистра даже в кириллице
            $email = mb_strtolower(input('email'));
            $wait = security_login_blocked($email);
            if ($wait > 0) {
                $mins = max(1, (int)ceil($wait / 60));
                view('login', [
                    'title' => 'Вход',
                    'error' => 'Слишком много неудачных попыток входа. Попробуйте снова через ' . $mins . ' мин.',
                ], false);
                return;
            }
            $user = user_find_by_login($email);
            $error = 'Неверный логин или пароль';
            if ($user && Auth::attempt($email, (string)($_POST['password'] ?? ''))) {
                log_visit((int)$user['id']);
                if (isset($_POST['remember'])) {
                    Auth::issueRemember((int)$user['id']);
                }
                security_on_login_success($email);
                security_login_clear($email);
                set_flash('Добро пожаловать!');
                redirect(url('home'));
            }
            // неудачная попытка: журнал и системные уведомления (если включены)
            security_on_login_failure($email);
            $error = Auth::lastError() !== '' ? Auth::lastError() : 'Неверный логин или пароль';
            view('login', ['title' => 'Вход', 'error' => $error], false);
            return;
        }
        view('login', ['title' => 'Вход', 'error' => null], false);
    }

    /** Регистрация участника по ссылке-приглашению группы (?p=register&code=...). */
    public function register(): void
    {
        $this->ensure_valid_session();
        $code = trim((string)($_POST['code'] ?? get_str('code')));
        $group = $code !== '' ? Db::fetch('SELECT * FROM groups WHERE join_code = ?', [$code]) : null;
        $available = $group && (int)$group['is_active'] === 1 && (int)$group['registration_open'] === 1;
        $data = ['address_term' => 'брат', 'name' => '', 'email' => '', 'phone' => ''];
        $errors = [];
        if (!$available) {
            view('register', [
                'title' => 'Регистрация',
                'group' => $group,
                'available' => false,
                'code' => $code,
                'data' => $data,
                'errors' => [],
            ], false);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $result = group_register_user($group, [
                'address_term' => $_POST['address_term'] ?? 'брат',
                'name' => $_POST['name'] ?? '',
                'email' => $_POST['email'] ?? '',
                'phone' => $_POST['phone'] ?? '',
                'password' => $_POST['password'] ?? '',
                'password_confirm' => $_POST['password_confirm'] ?? '',
                'consent' => isset($_POST['consent']) && $_POST['consent'] === '1',
            ]);
            $data = [
                'address_term' => input('address_term', 'брат'),
                'name' => trim(input('name')),
                'email' => mb_strtolower(trim(input('email'))),
                'phone' => trim(input('phone')),
            ];
            $errors = $result['errors'];
            if (!$errors) {
                set_flash(
                    'Заявка на регистрацию отправлена. Старший группы должен подтвердить её — после этого вы сможете войти.',
                    'info'
                );
                redirect(url('login'));
            }
        }
        view('register', [
            'title' => 'Регистрация — ' . $group['name'],
            'group' => $group,
            'available' => true,
            'code' => $code,
            'data' => $data,
            'errors' => $errors,
        ], false);
    }

    public function logout(): void
    {
        Auth::logout();
        set_flash('Вы вышли из системы', 'info');
        redirect(url('login'));
    }

    /**
     * Гарантирует валидную сессию после смены версии PHP. Каталог сессий привязан
     * к версии PHP, поэтому у пользователя мог остаться устаревший cookie (его id
     * не соответствует текущему шестнадцатеричному формату) — в этом случае сессия
     * и защитная метка пересоздаются, чтобы форма ей всегда соответствовала.
     */
    private function ensure_valid_session(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        if (!preg_match('/^[a-f0-9]+$/', session_id())) {
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        }
    }

    public function page_install(): void
    {
        require BASE_PATH . '/install.php';
    }

    public function forgot(): void
    {
        $this->ensure_valid_session();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = mb_strtolower(trim(input('email')));
            $user = user_find_by_email($email);
            if ($user) {
                $token = bin2hex(random_bytes(32));
                Db::q('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);
                Db::insert('password_resets', [
                    'user_id'    => $user['id'],
                    'token'      => $token,
                    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
                ]);
                $link = url('reset', ['token' => $token]);
                $html = '<p>Здравствуйте, ' . e(full_name($user)) . '!</p>'
                    . '<p>Для восстановления пароля на сайте «' . e(Setting::siteName()) . '» перейдите по ссылке:</p>'
                    . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>'
                    . '<p>Ссылка действительна в течение 1 часа.</p>'
                    . '<p>Если вы не запрашивали восстановление пароля, просто проигнорируйте это письмо.</p>';
                if (!send_email($user['email'], 'Восстановление пароля — ' . Setting::siteName(), $html)) {
                    // ссылку ни в коем случае не показываем: иначе любой посетитель
                    // мог бы сбросить пароль чужой учётной записи, не имея доступа к почте
                    error_log('Password reset email could not be sent for user #' . (int)$user['id']);
                }
            }
            // одинаковый ответ и для существующего, и для несуществующего email
            set_flash('Если пользователь с таким email существует, на него отправлена ссылка для восстановления пароля', 'info');
            redirect(url('login'));
        }
        view('forgot', ['title' => 'Восстановление пароля', 'error' => null], false);
    }

    public function reset(): void
    {
        $this->ensure_valid_session();
        $token = trim(input('token', get_str('token')));
        $row = Db::fetch(
            'SELECT pr.*, u.email FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.token = ? AND pr.used = 0 AND pr.expires_at > ?',
            // expires_at хранится в местном времени (date()), а SQLite datetime('now') — UTC
            [$token, date('Y-m-d H:i:s')]
        );
        if (!$row) {
            view('reset', ['title' => 'Восстановление пароля', 'token' => '', 'valid' => false, 'error' => 'Ссылка недействительна или истекла. Запросите восстановление пароля заново.'], false);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = (string)($_POST['password'] ?? '');
            $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
            $error = null;
            if (mb_strlen($password) < 6) {
                $error = 'Пароль должен быть не короче 6 символов';
            } elseif ($password !== $passwordConfirm) {
                $error = 'Пароли не совпадают';
            }
            if ($error) {
                view('reset', ['title' => 'Восстановление пароля', 'token' => $token, 'valid' => true, 'error' => $error], false);
                return;
            }
            Db::q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $row['user_id']]);
            Db::q('UPDATE password_resets SET used = 1 WHERE id = ?', [$row['id']]);
            // после смены пароля старые «запомнить меня» больше не действуют
            Auth::clearRemember((int)$row['user_id']);
            set_flash('Пароль изменён. Войдите с новым паролем.');
            redirect(url('login'));
        }

        view('reset', ['title' => 'Восстановление пароля', 'token' => $token, 'valid' => true, 'error' => null], false);
    }
}