<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=profil');
    exit;
}

const AVATAR_URL_PREFIX = '/quiz_rating/public/zagruzki/avatars/';
const AVATAR_MAX_BYTES = 2 * 1024 * 1024;
const AVATAR_MAX_SIDE = 4000;

if (!function_exists('postString')) {
    function postString(string $key, string $default = ''): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
    }
}

if (!function_exists('postRaw')) {
    /** Значение без trim (для паролей) */
    function postRaw(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
    }
}

if (!function_exists('avatarDir')) {
    function avatarDir(): string
    {
        return dirname(__DIR__, 2) . '/public/zagruzki/avatars';
    }
}

if (!function_exists('saveProfileAvatar')) {
    /** Возвращает имя сохранённого файла */
    function saveProfileAvatar(array $file): string
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Некорректные данные загруженного файла.');
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(match ((int)$file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл слишком большой.',
                UPLOAD_ERR_NO_FILE => 'Файл не выбран.',
                default => 'Ошибка при загрузке файла (код ' . (int)$file['error'] . ').',
            });
        }

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Файл не был загружен через HTTP POST.');
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > AVATAR_MAX_BYTES) {
            throw new RuntimeException('Размер файла должен быть больше 0 и не превышать 2 МБ.');
        }

        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!is_string($detectedMime) || !isset($allowedMimes[$detectedMime])) {
            throw new RuntimeException('Разрешены только изображения форматов JPEG, PNG и WEBP.');
        }

        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false || $imageInfo[0] <= 0 || $imageInfo[1] <= 0) {
            throw new RuntimeException('Файл повреждён или не является корректным изображением.');
        }
        if ($imageInfo[0] > AVATAR_MAX_SIDE || $imageInfo[1] > AVATAR_MAX_SIDE) {
            throw new RuntimeException('Изображение слишком большое (максимум ' . AVATAR_MAX_SIDE . '×' . AVATAR_MAX_SIDE . ' px).');
        }

        $dir = avatarDir();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать каталог для аватаров.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$detectedMime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $fileName)) {
            throw new RuntimeException('Не удалось сохранить файл на сервере.');
        }

        return $fileName;
    }
}

if (!function_exists('deleteOldAvatar')) {
    function deleteOldAvatar(string $avatarPath): void
    {
        if ($avatarPath !== '' && str_starts_with($avatarPath, AVATAR_URL_PREFIX)) {
            $fullPath = avatarDir() . '/' . basename($avatarPath);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }
}

$currentUser = requireLogin();
$pdo = getDbConnection();

$errors = [];
$successMessage = '';
$formUsername = $currentUser['username'];
$formEmail = $currentUser['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу и попробуйте снова.';
    } else {
        $formAction = postString('form_action');

        if ($formAction === 'update_avatar') {
            $newFileName = null;
            try {
                $newFileName = saveProfileAvatar($_FILES['avatar_file'] ?? []);
                $oldAvatar = (string)($currentUser['avatar_path'] ?? '');

                $pdo->prepare('UPDATE users SET avatar_path = :avatar_path WHERE id = :id')->execute([
                    'avatar_path' => AVATAR_URL_PREFIX . $newFileName,
                    'id'          => $currentUser['id'],
                ]);

                deleteOldAvatar($oldAvatar);
                $currentUser = currentUser(true) ?? $currentUser;
                $successMessage = 'Иконка профиля успешно обновлена.';
            } catch (Throwable $ex) {
                if ($newFileName !== null) {
                    @unlink(avatarDir() . '/' . $newFileName);
                }
                if ($ex instanceof RuntimeException) {
                    $errors[] = $ex->getMessage();
                } else {
                    error_log('Profile avatar error: ' . $ex->getMessage());
                    $errors[] = 'Ошибка базы данных. Попробуйте позже.';
                }
            }
        } elseif ($formAction === 'update_profile') {
            $formUsername = postString('username');
            $formEmail = postString('email');
            $currentPassword = postRaw('current_password');
            $newPassword = postRaw('new_password');
            $confirmPassword = postRaw('confirm_password');

            if (mb_strlen($formUsername) < 3 || mb_strlen($formUsername) > 50) {
                $errors[] = 'Логин должен быть от 3 до 50 символов.';
            } elseif (!preg_match('/^[a-zA-Z0-9_а-яА-ЯёЁ-]+$/u', $formUsername)) {
                $errors[] = 'В логине разрешены только буквы, цифры, дефис и нижнее подчёркивание.';
            }
            if (mb_strlen($formEmail) > 120 || !filter_var($formEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Введите корректный email (до 120 символов).';
            }

            $changePassword = ($newPassword !== '' || $confirmPassword !== '');
            if ($changePassword) {
                if (mb_strlen($newPassword) < 6 || strlen($newPassword) > 72) {
                    $errors[] = 'Новый пароль должен быть от 6 до 72 символов.';
                }
                if ($newPassword !== $confirmPassword) {
                    $errors[] = 'Новый пароль и подтверждение не совпадают.';
                }
                if ($currentPassword !== '' && $newPassword === $currentPassword) {
                    $errors[] = 'Новый пароль должен отличаться от текущего.';
                }

                $hashStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
                $hashStmt->execute(['id' => $currentUser['id']]);
                $storedHash = (string)$hashStmt->fetchColumn();
                if ($currentPassword === '' || !password_verify($currentPassword, $storedHash)) {
                    $errors[] = 'Текущий пароль указан неверно.';
                }
            }

            if (empty($errors)) {
                try {
                    $dupStmt = $pdo->prepare(
                        'SELECT username, email FROM users
                         WHERE (username = :username OR email = :email) AND id <> :id'
                    );
                    $dupStmt->execute([
                        'username' => $formUsername,
                        'email'    => $formEmail,
                        'id'       => $currentUser['id'],
                    ]);
                    foreach ($dupStmt->fetchAll() as $dup) {
                        if (strcasecmp($dup['username'], $formUsername) === 0) {
                            $errors[] = 'Этот логин уже занят.';
                        }
                        if (strcasecmp($dup['email'], $formEmail) === 0) {
                            $errors[] = 'Этот email уже занят.';
                        }
                    }
                    $errors = array_values(array_unique($errors));

                    if (empty($errors)) {
                        $sql = 'UPDATE users SET username = :username, email = :email';
                        $params = [
                            'username' => $formUsername,
                            'email'    => $formEmail,
                            'id'       => $currentUser['id'],
                        ];
                        if ($changePassword) {
                            $sql .= ', password_hash = :password_hash';
                            $params['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
                        }
                        $pdo->prepare($sql . ' WHERE id = :id')->execute($params);

                        if ($changePassword) {
                            session_regenerate_id(true);
                        }
                        $currentUser = currentUser(true) ?? $currentUser;
                        $formUsername = $currentUser['username'];
                        $formEmail = $currentUser['email'];
                        $successMessage = $changePassword
                            ? 'Данные профиля и пароль успешно обновлены.'
                            : 'Данные профиля успешно обновлены.';
                    }
                } catch (PDOException $ex) {
                    if ($ex->getCode() === '23000') {
                        $errors[] = 'Этот логин или email уже занят.';
                    } else {
                        error_log('Profile DB error: ' . $ex->getMessage());
                        $errors[] = 'Ошибка базы данных. Попробуйте позже.';
                    }
                }
            }
        }
    }
}

$statsStmt = $pdo->prepare(
    'SELECT COUNT(*) AS total_attempts, COALESCE(SUM(is_correct = 1), 0) AS correct_attempts
     FROM quiz_attempts
     WHERE user_id = :user_id'
);
$statsStmt->execute(['user_id' => $currentUser['id']]);
$statsRow = $statsStmt->fetch();
$totalAttempts = (int)$statsRow['total_attempts'];
$correctAttempts = (int)$statsRow['correct_attempts'];
?>

<div class="card">
    <div class="card-header-row">
        <div class="user-cell">
            <?php if (!empty($currentUser['avatar_path'])): ?>
                <img src="<?= e($currentUser['avatar_path']) ?>" alt="Иконка профиля" class="avatar-preview">
            <?php else: ?>
                <div class="avatar-preview">
                    <?= e(mb_strtoupper(mb_substr($currentUser['username'], 0, 1))) ?>
                </div>
            <?php endif; ?>

            <div>
                <h2><?= e($currentUser['username']) ?></h2>
                <div class="hint">
                    Роль: <strong><?= e($currentUser['role']) ?></strong> ·
                    Статус: <strong><?= $currentUser['is_banned'] === 1 ? 'Заблокирован' : 'Активен' ?></strong>
                </div>
            </div>
        </div>

        <div class="score-badge">
            Очки: <strong><?= $currentUser['score'] ?> XP</strong> ·
            Верных ответов: <strong><?= $correctAttempts ?> / <?= $totalAttempts ?></strong>
        </div>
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
</div>

<div class="card">
    <h3>Изменить иконку профиля</h3>
    <p class="hint">Поддерживаются форматы JPG, PNG и WEBP, максимальный размер файла — 2 МБ.</p>

    <form method="post" action="?mod=profil" enctype="multipart/form-data" class="form-grid">
        <?= csrfInput() ?>
        <input type="hidden" name="form_action" value="update_avatar">

        <label class="full-width">
            Выберите новую иконку:
            <input type="file" name="avatar_file" accept="image/jpeg,image/png,image/webp" required>
        </label>

        <div class="form-actions full-width">
            <button type="submit" class="btn btn-primary">Сохранить иконку</button>
        </div>
    </form>
</div>

<div class="card">
    <h3>Редактировать профиль</h3>

    <form method="post" action="?mod=profil" class="form-grid">
        <?= csrfInput() ?>
        <input type="hidden" name="form_action" value="update_profile">

        <label>
            Логин:
            <input type="text" name="username" required minlength="3" maxlength="50" value="<?= e($formUsername) ?>">
        </label>

        <label>
            Email:
            <input type="email" name="email" required maxlength="120" value="<?= e($formEmail) ?>">
        </label>

        <label class="full-width">
            Текущий пароль (нужен только для смены пароля):
            <input type="password" name="current_password" autocomplete="current-password">
        </label>

        <label>
            Новый пароль (оставьте пустым, если не меняете):
            <input type="password" name="new_password" minlength="6" maxlength="72"
                   autocomplete="new-password" placeholder="Минимум 6 символов">
        </label>

        <label>
            Повторите новый пароль:
            <input type="password" name="confirm_password" minlength="6" maxlength="72"
                   autocomplete="new-password" placeholder="Повторите пароль">
        </label>

        <div class="form-actions full-width">
            <button type="submit" class="btn btn-secondary">Сохранить профиль</button>
        </div>
    </form>
</div>