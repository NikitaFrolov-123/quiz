<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=vhod_registraciya');
    exit;
}

const AFTER_LOGIN_URL = '/quiz_rating/public/index.php?mod=igra_viktorina';
const LOGIN_MAX_FAILS = 5;
const LOGIN_LOCK_SECONDS = 300;

if (!function_exists('postString')) {
    function postString(string $key, string $default = ''): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
    }
}

if (!function_exists('postRaw')) {
    function postRaw(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
    }
}

startSecureSession();
$pdo = getDbConnection();

$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : 'login';
if (!in_array($action, ['login', 'register', 'logout'], true)) {
    $action = 'login';
}

if ($action === 'logout') {
    logoutUser();
    header('Location: ' . LOGIN_URL);
    exit;
}

if (currentUser() !== null) {
    header('Location: ' . AFTER_LOGIN_URL);
    exit;
}

$errors = [];
$formUsername = '';
$formEmail = '';
$formLogin = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу.';
    } elseif (postString('form_type', 'login') === 'register') {
        $action = 'register';
        $formUsername = postString('username');
        $formEmail = mb_strtolower(postString('email'));
        $password = postRaw('password');
        $passwordConfirm = postRaw('password_confirm');

        if (!preg_match('/^[a-zA-Z0-9_а-яА-ЯёЁ-]{3,50}$/u', $formUsername)) {
            $errors[] = 'Логин: 3–50 символов (буквы, цифры, дефис и нижнее подчёркивание).';
        }
        if (!filter_var($formEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($formEmail) > 120) {
            $errors[] = 'Введите корректный email.';
        }
        if (mb_strlen($password) < 6 || strlen($password) > 72) {
            $errors[] = 'Пароль должен быть от 6 до 72 символов.';
        }
        if ($password !== $passwordConfirm) {
            $errors[] = 'Пароли не совпадают.';
        }

        if (empty($errors)) {
            try {
                $checkStmt = $pdo->prepare(
                    'SELECT username, email FROM users WHERE username = :username OR email = :email'
                );
                $checkStmt->execute(['username' => $formUsername, 'email' => $formEmail]);
                foreach ($checkStmt->fetchAll() as $row) {
                    if (strcasecmp($row['username'], $formUsername) === 0) {
                        $errors[] = 'Этот логин уже занят.';
                    }
                    if (strcasecmp($row['email'], $formEmail) === 0) {
                        $errors[] = 'Этот email уже зарегистрирован.';
                    }
                }

                if (empty($errors)) {
                    $insStmt = $pdo->prepare(
                        "INSERT INTO users (username, email, password_hash, role, score, is_banned)
                         VALUES (:username, :email, :password_hash, 'player', 0, 0)"
                    );
                    $insStmt->execute([
                        'username'      => $formUsername,
                        'email'         => $formEmail,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);

                    loginUser((int)$pdo->lastInsertId());
                    header('Location: ' . AFTER_LOGIN_URL);
                    exit;
                }
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors[] = 'Пользователь с таким логином или email уже существует.';
                } else {
                    error_log('Register DB error: ' . $ex->getMessage());
                    $errors[] = 'Ошибка базы данных. Попробуйте позже.';
                }
            }
        }
    } else {
        $action = 'login';
        $formLogin = postString('login');
        $password = postRaw('password');

        $lockedFor = max(0, (int)($_SESSION['login_locked_until'] ?? 0) - time());

        if ($lockedFor > 0) {
            $errors[] = 'Слишком много неудачных попыток. Повторите через ' . (int)ceil($lockedFor / 60) . ' мин.';
        } elseif ($formLogin === '' || $password === '') {
            $errors[] = 'Введите логин или email и пароль.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'SELECT id, password_hash FROM users WHERE username = :u OR email = :e LIMIT 1'
                );
                $stmt->execute(['u' => $formLogin, 'e' => $formLogin]);
                $userRow = $stmt->fetch();

                if ($userRow) {
                    $passwordOk = password_verify($password, (string)$userRow['password_hash']);
                } else {
                    // Фиктивная проверка, чтобы время ответа не выдавало отсутствие пользователя
                    password_verify($password, password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT));
                    $passwordOk = false;
                }

                if (!$passwordOk) {
                    $fails = (int)($_SESSION['login_fails'] ?? 0) + 1;
                    if ($fails >= LOGIN_MAX_FAILS) {
                        $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_SECONDS;
                        $fails = 0;
                    }
                    $_SESSION['login_fails'] = $fails;
                    $errors[] = 'Неверный логин/email или пароль.';
                } else {
                    if (password_needs_rehash((string)$userRow['password_hash'], PASSWORD_DEFAULT)) {
                        $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
                            ->execute(['h' => password_hash($password, PASSWORD_DEFAULT), 'id' => $userRow['id']]);
                    }

                    unset($_SESSION['login_fails'], $_SESSION['login_locked_until']);
                    loginUser((int)$userRow['id']);
                    header('Location: ' . AFTER_LOGIN_URL);
                    exit;
                }
            } catch (PDOException $ex) {
                error_log('Login DB error: ' . $ex->getMessage());
                $errors[] = 'Ошибка базы данных. Попробуйте позже.';
            }
        }
    }
}
?>

<div class="card">
    <div class="tabs">
        <a href="?mod=vhod_registraciya&amp;action=login" class="tab <?= $action === 'login' ? 'active' : '' ?>">Вход</a>
        <a href="?mod=vhod_registraciya&amp;action=register" class="tab <?= $action === 'register' ? 'active' : '' ?>">Регистрация</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($action === 'register'): ?>
        <h2>Регистрация</h2>

        <form method="post" action="?mod=vhod_registraciya&amp;action=register" class="form-grid">
            <?= csrfInput() ?>
            <input type="hidden" name="form_type" value="register">

            <label>
                Логин:
                <input type="text" name="username" required minlength="3" maxlength="50" autocomplete="username"
                       value="<?= e($formUsername) ?>" placeholder="Например, player_01">
            </label>

            <label>
                Email:
                <input type="email" name="email" required maxlength="120" autocomplete="email"
                       value="<?= e($formEmail) ?>" placeholder="name@example.com">
            </label>

            <label>
                Пароль:
                <input type="password" name="password" required minlength="6" maxlength="72" autocomplete="new-password"
                       placeholder="Минимум 6 символов">
            </label>

            <label>
                Повторите пароль:
                <input type="password" name="password_confirm" required minlength="6" maxlength="72" autocomplete="new-password"
                       placeholder="Повторите пароль">
            </label>

            <div class="form-actions full-width">
                <button type="submit" class="btn btn-primary">Зарегистрироваться</button>
            </div>
        </form>
    <?php else: ?>
        <h2>Вход в аккаунт</h2>
        <p class="hint">Войдите, чтобы продолжить викторину и открыть свой профиль.</p>

        <form method="post" action="?mod=vhod_registraciya&amp;action=login" class="form-grid">
            <?= csrfInput() ?>
            <input type="hidden" name="form_type" value="login">

            <label>
                Логин или Email:
                <input type="text" name="login" required autocomplete="username" value="<?= e($formLogin) ?>">
            </label>

            <label>
                Пароль:
                <input type="password" name="password" required autocomplete="current-password">
            </label>

            <div class="form-actions full-width">
                <button type="submit" class="btn btn-primary">Войти</button>
            </div>
        </form>
    <?php endif; ?>
</div>