<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=reyting_i_bany');
    exit;
}

$currentUser = currentUser();
$pdo = getDbConnection();
$isAdmin = ($currentUser !== null && ($currentUser['role'] ?? '') === 'admin');

$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        $errors[] = 'Недостаточно прав для выполнения этого действия.';
    } elseif (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу.';
    } else {
        $postAction = (string)($_POST['post_action'] ?? '');
        $targetUserId = (int)($_POST['user_id'] ?? 0);

        if ($targetUserId <= 0) {
            $errors[] = 'Некорректный идентификатор пользователя.';
        } elseif ($targetUserId === (int)$currentUser['id']) {
            $errors[] = 'Нельзя изменять свой собственный статус или сбрасывать свой прогресс через этот список.';
        } else {
            if ($postAction === 'set_score') {
                $newScore = (int)($_POST['score'] ?? 0);
                if ($newScore < 0 || $newScore > 1000000) {
                    $errors[] = 'Очки должны быть в диапазоне от 0 до 1 000 000.';
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET score = :score WHERE id = :id');
                    $stmt->execute(['score' => $newScore, 'id' => $targetUserId]);
                    $successMessage = 'Количество очков обновлено.';
                }
            } elseif ($postAction === 'reset_progress') {
                try {
                    $pdo->beginTransaction();

                    $delAttempts = $pdo->prepare('DELETE FROM quiz_attempts WHERE user_id = :user_id');
                    $delAttempts->execute(['user_id' => $targetUserId]);

                    $warnMsg = 'Администратор сбросил ваш прогресс. При следующем нарушении аккаунт будет заблокирован.';
                    $updUser = $pdo->prepare(
                        'UPDATE users
                         SET score = 0,
                             warning_count = warning_count + 1,
                             warning_message = :warning_message
                         WHERE id = :id'
                    );
                    $updUser->execute([
                        'warning_message' => $warnMsg,
                        'id' => $targetUserId,
                    ]);

                    $pdo->commit();
                    $successMessage = 'Прогресс сброшен, пользователю отправлено предупреждение о следующем бане.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'Не удалось сбросить прогресс: ' . $e->getMessage();
                }
            } elseif ($postAction === 'ban') {
                $reason = trim((string)($_POST['ban_reason'] ?? 'Нарушение правил'));
                if ($reason === '') {
                    $reason = 'Нарушение правил';
                }
                $stmt = $pdo->prepare(
                    'UPDATE users SET is_banned = 1, ban_reason = :reason WHERE id = :id'
                );
                $stmt->execute(['reason' => $reason, 'id' => $targetUserId]);
                $successMessage = 'Пользователь забанен.';
            } elseif ($postAction === 'unban') {
                $stmt = $pdo->prepare(
                    'UPDATE users SET is_banned = 0, ban_reason = NULL WHERE id = :id'
                );
                $stmt->execute(['id' => $targetUserId]);
                $successMessage = 'Бан с пользователя снят.';
            }
        }
    }
}

$users = $pdo->query(
    'SELECT id, username, role, score, is_banned, ban_reason, avatar_path, warning_count
     FROM users
     ORDER BY score DESC, id ASC'
)->fetchAll();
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
                    <th>Роль</th>
                    <th>Очки (XP)</th>
                    <th>Статус</th>
                    <?php if ($isAdmin): ?>
                        <th>Управление (админ)</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $index => $u): ?>
                    <tr>
                        <td><strong>#<?= $index + 1 ?></strong></td>
                        <td>
                            <div class="user-cell">
                                <?php if (!empty($u['avatar_path'])): ?>
                                    <img src="<?= e($u['avatar_path']) ?>" alt="" class="avatar-mini">
                                <?php endif; ?>
                                <span><?= e($u['username']) ?></span>
                            </div>
                        </td>
                        <td><?= e($u['role']) ?></td>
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

                            <?php if ((int)($u['warning_count'] ?? 0) > 0): ?>
                                <div class="hint">Предупреждений: <?= (int)$u['warning_count'] ?></div>
                            <?php endif; ?>
                        </td>

                        <?php if ($isAdmin): ?>
                            <td style="min-width: 250px;">
                                <?php if ((int)$u['id'] === (int)$currentUser['id']): ?>
                                    <span class="hint">Текущий аккаунт</span>
                                <?php else: ?>
                                    <div style="display: flex; flex-direction: column; gap: 8px; padding: 10px; border: 2px solid var(--duo-border); border-radius: 12px; background: var(--duo-surface);">
                                        <form method="post" action="?mod=reyting_i_bany" style="display: flex; align-items: center; gap: 8px;">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="post_action" value="set_score">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                            <input type="number" name="score" min="0" max="1000000"
                                                   value="<?= (int)$u['score'] ?>"
                                                   style="width: 84px; padding: 6px 10px; font-size: 13px; background: #ffffff;">
                                            <button type="submit" class="btn btn-small btn-secondary" style="flex: 1;">Сохранить XP</button>
                                        </form>

                                        <form method="post" action="?mod=reyting_i_bany" onsubmit="return confirm('Сбросить прогресс и очки пользователя и выдать предупреждение о бане?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="post_action" value="reset_progress">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="btn btn-small" style="width: 100%; background: #fff4cc; color: #7a5200; box-shadow: 0 3px 0 #e0c36a;">
                                                Сбросить прогресс
                                            </button>
                                        </form>

                                        <?php if ((int)$u['is_banned'] === 0): ?>
                                            <form method="post" action="?mod=reyting_i_bany" style="display: flex; align-items: center; gap: 8px;">
                                                <?= csrfInput() ?>
                                                <input type="hidden" name="post_action" value="ban">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <input type="text" name="ban_reason"
                                                       placeholder="Причина бана" value="Нарушение правил"
                                                       style="flex: 1; min-width: 110px; padding: 6px 10px; font-size: 13px; background: #ffffff;">
                                                <button type="submit" class="btn btn-small btn-danger">Забанить</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" action="?mod=reyting_i_bany">
                                                <?= csrfInput() ?>
                                                <input type="hidden" name="post_action" value="unban">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="btn btn-small btn-primary" style="width: 100%;">Разбанить</button>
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