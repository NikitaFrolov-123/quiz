<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=profil');
    exit;
}

$currentUser = requireLogin();
$pdo = getDbConnection();

$errors = [];
$successMessage = '';

if (!function_exists('saveProfileAvatar')) {
    function saveProfileAvatar(array $file, int $maxBytes): string
    {
        if (!isset($file['error']) || is_array($file['error'])) {
            throw new RuntimeException('Некорректные данные загруженного файла.');
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = match ((int)$file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл слишком большой.',
                UPLOAD_ERR_NO_FILE => 'Файл не выбран.',
                default => 'Ошибка при загрузке файла (код ' . (int)$file['error'] . ').',
            };
            throw new RuntimeException($errorMsg);
        }

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Файл не был загружен через HTTP POST.');
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024), 1);
            throw new RuntimeException("Размер файла должен быть больше 0 и не превышать {$maxMb} МБ.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($file['tmp_name']);

        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if (!is_string($detectedMime) || !isset($allowedMimes[$detectedMime])) {
            throw new RuntimeException('Разрешены только изображения форматов JPEG, PNG и WEBP.');
        }

        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false || ($imageInfo[0] ?? 0) <= 0 || ($imageInfo[1] ?? 0) <= 0) {
            throw new RuntimeException('Файл повреждён или не является корректным изображением.');
        }

        $targetDir = dirname(__DIR__, 2) . '/public/zagruzki/avatars';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Не удалось создать каталог для аватаров.');
        }

        $extension = $allowedMimes[$detectedMime];
        $randomName = bin2hex(random_bytes(16)) . '.' . $extension;
        $destinationPath = $targetDir . '/' . $randomName;

        if (!move_uploaded_file($file['tmp_name'], $destinationPath)) {
            throw new RuntimeException('Не удалось сохранить файл на сервере.');
        }

        return '/quiz_rating/public/zagruzki/avatars/' . $randomName;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу и попробуйте снова.';
    } else {
        $formAction = (string)($_POST['form_action'] ?? '');

        if ($formAction === 'update_avatar') {
            try {
                $newAvatarPath = saveProfileAvatar($_FILES['avatar_file'] ?? [], 2 * 1024 * 1024);

                $oldAvatar = (string)($currentUser['avatar_path'] ?? '');
                $stmt = $pdo->prepare('UPDATE users SET avatar_path = :avatar_path WHERE id = :id');
                $stmt->execute([
                    'avatar_path' => $newAvatarPath,
                    'id' => $currentUser['id'],
                ]);

                if ($oldAvatar !== '' && str_starts_with($oldAvatar, '/quiz_rating/public/zagruzki/avatars/')) {
                    $oldFullPath = dirname(__DIR__, 2) . '/public/zagruzki/avatars/' . basename($oldAvatar);
                    if (is_file($oldFullPath)) {
                        @unlink($oldFullPath);
                    }
                }

                $currentUser['avatar_path'] = $newAvatarPath;
                $successMessage = 'Иконка профиля успешно обновлена.';
            } catch (RuntimeException $ex) {
                $errors[] = $ex->getMessage();
            }
        } elseif ($formAction === 'update_profile') {
            $newUsername = trim((string)($_POST['username'] ?? ''));
            $newEmail = trim((string)($_POST['email'] ?? ''));
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');

            if (mb_strlen($newUsername) < 3 || mb_strlen($newUsername) > 50) {
                $errors[] = 'Логин должен быть от 3 до 50 символов.';
            }
            if (!preg_match('/^[a-zA-Z0-9_а-яА-ЯёЁ-]+$/u', $newUsername)) {
                $errors[] = 'В логине разрешены только буквы, цифры, дефис и нижнее подчёркивание.';
            }
            if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Введите корректный email.';
            }

            $changePassword = ($newPassword !== '' || $confirmPassword !== '');
            if ($changePassword) {
                if (mb_strlen($newPassword) < 6) {
                    $errors[] = 'Новый пароль должен быть не короче 6 символов.';
                }
                if ($newPassword !== $confirmPassword) {
                    $errors[] = 'Новый пароль и подтверждение не совпадают.';
                }
            }

            if (empty($errors)) {
                $dupStmt = $pdo->prepare(
                    'SELECT id FROM users WHERE (username = :username OR email = :email) AND id != :id LIMIT 1'
                );
                $dupStmt->execute([
                    'username' => $newUsername,
                    'email' => $newEmail,
                    'id' => $currentUser['id'],
                ]);

                if ($dupStmt->fetch()) {
                    $errors[] = 'Этот логин или email уже занят другим пользователем.';
                } else {
                    if ($changePassword) {
                        $updStmt = $pdo->prepare(
                            'UPDATE users
                             SET username = :username, email = :email, password_hash = :password_hash
                             WHERE id = :id'
                        );
                        $updStmt->execute([
                            'username' => $newUsername,
                            'email' => $newEmail,
                            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                            'id' => $currentUser['id'],
                        ]);
                    } else {
                        $updStmt = $pdo->prepare(
                            'UPDATE users
                             SET username = :username, email = :email
                             WHERE id = :id'
                        );
                        $updStmt->execute([
                            'username' => $newUsername,
                            'email' => $newEmail,
                            'id' => $currentUser['id'],
                        ]);
                    }

                    $currentUser['username'] = $newUsername;
                    $currentUser['email'] = $newEmail;
                    $successMessage = $changePassword
                        ? 'Данные профиля и пароль успешно обновлены.'
                        : 'Данные профиля успешно обновлены.';
                }
            }
        }
    }
}

$statsStmt = $pdo->prepare(
    'SELECT
        COUNT(*) AS total_attempts,
        SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) AS correct_attempts
     FROM quiz_attempts
     WHERE user_id = :user_id'
);
$statsStmt->execute(['user_id' => $currentUser['id']]);
$statsRow = $statsStmt->fetch() ?: ['total_attempts' => 0, 'correct_attempts' => 0];
$totalAttempts = (int)($statsRow['total_attempts'] ?? 0);
$correctAttempts = (int)($statsRow['correct_attempts'] ?? 0);

$displayUsername = (string)($_POST['username'] ?? $currentUser['username']);
$displayEmail = (string)($_POST['email'] ?? $currentUser['email']);
?>

<div class="card">
    <div class="card-header-row">
        <div class="user-cell">
            <?php if (!empty($currentUser['avatar_path'])): ?>
                <img src="<?= e($currentUser['avatar_path']) ?>" alt="Иконка профиля" class="avatar-preview">
            <?php else: ?>
                <div class="avatar-preview" style="display:flex;align-items:center;justify-content:center;background:#ddf4ff;color:#1899d6;font-size:28px;font-weight:900;">
                    <?= e(mb_strtoupper(mb_substr($currentUser['username'], 0, 1))) ?>
                </div>
            <?php endif; ?>

            <div>
                <h2 style="margin:0 0 4px;"><?= e($currentUser['username']) ?></h2>
                <div class="hint">
                    Роль: <strong><?= e($currentUser['role']) ?></strong> ·
                    Статус: <strong><?= (int)$currentUser['is_banned'] === 1 ? 'Заблокирован' : 'Активен' ?></strong>
                </div>
            </div>
        </div>

        <div class="score-badge">
            Очки: <strong><?= (int)$currentUser['score'] ?> XP</strong> ·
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
            <input type="text" name="username" required minlength="3" maxlength="50"
                   value="<?= e($displayUsername) ?>">
        </label>

        <label>
            Email:
            <input type="email" name="email" required maxlength="120"
                   value="<?= e($displayEmail) ?>">
        </label>

        <label>
            Новый пароль (оставьте пустым, если не меняете):
            <input type="password" name="new_password" minlength="6" placeholder="Минимум 6 символов">
        </label>

        <label>
            Повторите новый пароль:
            <input type="password" name="confirm_password" minlength="6" placeholder="Повторите пароль">
        </label>

        <div class="form-actions full-width">
            <button type="submit" class="btn btn-secondary">Сохранить профиль</button>
        </div>
    </form>
</div>