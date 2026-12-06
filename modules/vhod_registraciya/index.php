<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=vhod_registraciya');
    exit;
}

startSecureSession();
$pdo = getDbConnection();

if (!function_exists('completeUserLogin')) {
    function completeUserLogin(int $userId): void
    {
        if (function_exists('loginUserById')) {
            loginUserById($userId);
            return;
        }
        if (function_exists('loginUser')) {
            loginUser($userId);
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
    }
}

if (!function_exists('completeUserLogout')) {
    function completeUserLogout(): void
    {
        if (function_exists('logoutUser')) {
            logoutUser();
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

$action = (string)($_GET['action'] ?? 'login');
if (!in_array($action, ['login', 'register', 'logout'], true)) {
    $action = 'login';
}

if ($action === 'logout') {
    completeUserLogout();
    header('Location: /quiz_rating/public/index.php?mod=vhod_registraciya&action=login');
    exit;
}

if (currentUser() !== null) {
    header('Location: /quiz_rating/public/index.php?mod=igra_viktorina');
    exit;
}

$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу.';
    } else {
        $formType = (string)($_POST['form_type'] ?? 'login');

        if ($formType === 'register') {
            $action = 'register';
            $username = trim((string)($_POST['username'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

            if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
                $errors[] = 'Логин должен содержать от 3 до 30 символов (латинские буквы, цифры и подчёркивание).';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Введите корректный email.';
            }
            if (mb_strlen($password) < 6) {
                $errors[] = 'Пароль должен быть не короче 6 символов.';
            }
            if ($password !== $passwordConfirm) {
                $errors[] = 'Пароли не совпадают.';
            }

            if (empty($errors)) {
                $checkStmt = $pdo->prepare(
                    'SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1'
                );
                $checkStmt->execute([
                    'username' => $username,
                    'email' => $email,
                ]);

                if ($checkStmt->fetch()) {
                    $errors[] = 'Пользователь с таким логином или email уже существует.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $insStmt = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash, role, score, is_banned)
                         VALUES (:username, :email, :password_hash, \'player\', 0, 0)'
                    );
                    $insStmt->execute([
                        'username' => $username,
                        'email' => $email,
                        'password_hash' => $hash,
                    ]);

                    $newUserId = (int)$pdo->lastInsertId();
                    completeUserLogin($newUserId);
                    header('Location: /quiz_rating/public/index.php?mod=igra_viktorina');
                    exit;
                }
            }
        } else {
            $action = 'login';
            $loginValue = trim((string)($_POST['login'] ?? ''));
            $password = (string)($_POST['password'] ?? '');

            if ($loginValue === '' || $password === '') {
                $errors[] = 'Введите логин или email и пароль.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, password_hash FROM users WHERE username = :u OR email = :e LIMIT 1'
                );
                $stmt->execute([
                    'u' => $loginValue,
                    'e' => $loginValue,
                ]);
                $userRow = $stmt->fetch();

                if (!$userRow || !password_verify($password, (string)$userRow['password_hash'])) {
                    $errors[] = 'Неверный логин/email или пароль.';
                } else {
                    completeUserLogin((int)$userRow['id']);
                    header('Location: /quiz_rating/public/index.php?mod=igra_viktorina');
                    exit;
                }
            }
        }
    }
}
?>

<div class="card">
    <div class="tabs">
        <a href="?mod=vhod_registraciya&action=login" class="tab <?= $action === 'login' ? 'active' : '' ?>">Вход</a>
        <a href="?mod=vhod_registraciya&action=register" class="tab <?= $action === 'register' ? 'active' : '' ?>">Регистрация</a>
    </div>

    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success"><?= e($successMessage) ?></div>
    <?php endif; ?>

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
        <p class="hint">Создайте аккаунт, чтобы сохранять прогресс, зарабатывать XP и участвовать в рейтинге.</p>

        <form method="post" action="?mod=vhod_registraciya&action=register" class="form-grid">
            <?= csrfInput() ?>
            <input type="hidden" name="form_type" value="register">

            <label>
                Логин:
                <input type="text" name="username" required maxlength="30" autocomplete="username"
                       value="<?= e($_POST['username'] ?? '') ?>" placeholder="Например, player_01">
            </label>

            <label>
                Email:
                <input type="email" name="email" required maxlength="120" autocomplete="email"
                       value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@example.com">
            </label>

            <label>
                Пароль:
                <input type="password" name="password" required minlength="6" autocomplete="new-password"
                       placeholder="Минимум 6 символов">
            </label>

            <label>
                Повторите пароль:
                <input type="password" name="password_confirm" required minlength="6" autocomplete="new-password"
                       placeholder="Повторите пароль">
            </label>

            <div class="form-actions full-width">
                <button type="submit" class="btn btn-primary">Зарегистрироваться</button>
            </div>
        </form>
    <?php else: ?>
        <h2>Вход в аккаунт</h2>
        <p class="hint">Войдите, чтобы продолжить викторину и открыть свой профиль.</p>

        <form method="post" action="?mod=vhod_registraciya&action=login" class="form-grid">
            <?= csrfInput() ?>
            <input type="hidden" name="form_type" value="login">

            <label>
                Логин или Email:
                <input type="text" name="login" required autocomplete="username"
                       value="<?= e($_POST['login'] ?? '') ?>">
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