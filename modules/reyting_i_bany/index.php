<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=reyting_i_bany');
    exit;
}

$currentUser = currentUser();
$pdo = getDbConnection();
$currentRole = $currentUser['role'] ?? '';
$isAdmin = ($currentRole === 'admin');
$canSeeWarnings = in_array($currentRole, ['admin', 'moderator'], true);

$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        $errors[] = 'Недостаточно прав для выполнения этого действия.';
    } elseif (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу.';
    } else {
        $postAction = is_string($_POST['post_action'] ?? null) ? $_POST['post_action'] : '';
        $targetUserId = (int)($_POST['user_id'] ?? 0);

        try {
            $target = null;
            if ($targetUserId > 0) {
                $targetStmt = $pdo->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
                $targetStmt->execute(['id' => $targetUserId]);
                $target = $targetStmt->fetch() ?: null;
            }

            if ($target === null) {
                $errors[] = 'Пользователь не найден.';
            } elseif ($targetUserId === $currentUser['id']) {
                $errors[] = 'Нельзя изменять свой собственный статус или сбрасывать свой прогресс через этот список.';
            } elseif ($target['role'] === 'admin') {
                $errors[] = 'Нельзя применять это действие к администратору.';
            } elseif ($postAction === 'set_score') {
                $newScore = (int)($_POST['score'] ?? 0);
                if ($newScore < 0 || $newScore > 1000000) {
                    $errors[] = 'Очки должны быть в диапазоне от 0 до 1 000 000.';
                } else {
                    $pdo->prepare('UPDATE users SET score = :score WHERE id = :id')
                        ->execute(['score' => $newScore, 'id' => $targetUserId]);
                    $successMessage = 'Количество очков обновлено.';
                }
            } elseif ($postAction === 'reset_progress') {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM quiz_attempts WHERE user_id = :user_id')
                        ->execute(['user_id' => $targetUserId]);

                    $pdo->prepare(
                        'UPDATE users
                         SET score = 0,
                             warning_count = warning_count + 1,
                             warning_message = :warning_message
                         WHERE id = :id'
                    )->execute([
                        'warning_message' => 'Администратор сбросил ваш прогресс. При следующем нарушении аккаунт будет заблокирован.',
                        'id'              => $targetUserId,
                    ]);

                    $pdo->commit();
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $ex;
                }
                $successMessage = 'Прогресс сброшен, пользователю отправлено предупреждение о следующем бане.';
            } elseif ($postAction === 'ban') {
                $reason = is_string($_POST['ban_reason'] ?? null) ? trim($_POST['ban_reason']) : '';
                $reason = mb_substr($reason !== '' ? $reason : 'Нарушение правил', 0, 255);

                $pdo->prepare('UPDATE users SET is_banned = 1, ban_reason = :reason WHERE id = :id')
                    ->execute(['reason' => $reason, 'id' => $targetUserId]);
                $successMessage = 'Пользователь забанен.';
            } elseif ($postAction === 'unban') {
                $pdo->prepare('UPDATE users SET is_banned = 0, ban_reason = NULL WHERE id = :id')
                    ->execute(['id' => $targetUserId]);
                $successMessage = 'Бан с пользователя снят.';
            } else {
                $errors[] = 'Неизвестное действие.';
            }
        } catch (PDOException $ex) {
            error_log('Rating admin DB error: ' . $ex->getMessage());
            $errors[] = 'Ошибка базы данных. Попробуйте позже.';
        }
    }
}

$users = $pdo->query(
    'SELECT id, username, role, score, is_banned, ban_reason, avatar_path, warning_count
     FROM users
     ORDER BY score DESC, id ASC
     LIMIT 500'
)->fetchAll();

// Места: при равных очках место одинаковое (1, 2, 2, 4)
$places = [];
$prevScore = null;
$prevPlace = 0;
foreach ($users as $i => $row) {
    $place = ($prevScore !== null && $row['score'] === $prevScore) ? $prevPlace : $i + 1;
    $places[$i] = $place;
    $prevScore = $row['score'];
    $prevPlace = $place;
}
?>

<div class="card">
    <h2>Рейтинг игроков</h2>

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

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Место</th>
                    <th>Игрок</th>
                    <th>Очки (XP)</th>
                    <th>Статус</th>
                    <?php if ($isAdmin): ?>
                        <th>Управление (админ)</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $index => $u):
                    $isOwnRow = ($currentUser !== null && (int)$u['id'] === $currentUser['id']);
                    $isTargetAdmin = ($u['role'] === 'admin');
                    $showWarningCount = ($currentUser !== null
                        && ($canSeeWarnings || $isOwnRow)
                        && (int)$u['warning_count'] > 0);
                ?>
                    <tr>
                        <td><strong>#<?= $places[$index] ?></strong></td>
                        <td>
                            <div class="user-cell">
                                <?php if (!empty($u['avatar_path'])): ?>
                                    <img src="<?= e($u['avatar_path']) ?>" alt="" class="avatar-mini">
                                <?php endif; ?>
                                <span><?= e($u['username']) ?></span>
                            </div>
                        </td>
                        <td><strong><?= (int)$u['score'] ?> XP</strong></td>
                        <td>
                            <?php if ((int)$u['is_banned'] === 1): ?>
                                <span class="badge badge-danger">Забанен</span>
                                <?php if (!empty($u['ban_reason'])): ?>
                                    <div class="hint">Причина: <?= e($u['ban_reason']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-ok">Активен</span>
                            <?php endif; ?>

                            <?php if ($showWarningCount): ?>
                                <div class="hint">Предупреждений: <?= (int)$u['warning_count'] ?></div>
                            <?php endif; ?>
                        </td>

                        <?php if ($isAdmin): ?>
                            <td class="admin-actions-col">
                                <?php if ($isOwnRow): ?>
                                    <span class="hint">Текущий аккаунт</span>
                                <?php elseif ($isTargetAdmin): ?>
                                    <span class="hint">Администратор</span>
                                <?php else: ?>
                                    <div class="admin-panel">
                                        <form method="post" action="?mod=reyting_i_bany" class="admin-row">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="post_action" value="set_score">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                            <input type="number" name="score" class="admin-xp-input" min="0" max="1000000"
                                                   value="<?= (int)$u['score'] ?>" aria-label="Очки XP">
                                            <button type="submit" class="btn btn-small btn-secondary">Сохранить XP</button>
                                        </form>

                                        <form method="post" action="?mod=reyting_i_bany" class="admin-row"
                                              onsubmit="return confirm('Сбросить прогресс и очки пользователя и выдать предупреждение о бане?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="post_action" value="reset_progress">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="btn btn-small admin-btn-full">Сбросить прогресс</button>
                                        </form>

                                        <?php if ((int)$u['is_banned'] === 0): ?>
                                            <form method="post" action="?mod=reyting_i_bany" class="admin-row">
                                                <?= csrfInput() ?>
                                                <input type="hidden" name="post_action" value="ban">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <input type="text" name="ban_reason" class="admin-reason-input" maxlength="255"
                                                       placeholder="Причина бана" value="Нарушение правил" aria-label="Причина бана">
                                                <button type="submit" class="btn btn-small btn-danger">Забанить</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" action="?mod=reyting_i_bany" class="admin-row">
                                                <?= csrfInput() ?>
                                                <input type="hidden" name="post_action" value="unban">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-small btn-primary admin-btn-full">Разбанить</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>