<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=obratnaya_svyaz');
    exit;
}

startSecureSession();
$currentUser = currentUser();
$pdo = getDbConnection();
$isAdmin = ($currentUser !== null && ($currentUser['role'] ?? '') === 'admin');

$errors = [];
$successMessage = '';
$editFeedback = null;

if (!function_exists('prepareFeedbackCheck')) {
    function prepareFeedbackCheck(): void
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $_SESSION['feedback_captcha_answer'] = $a + $b;
        $_SESSION['feedback_captcha_question'] = "{$a} + {$b} = ?";
        $_SESSION['feedback_form_opened_at'] = time();
    }
}

if (empty($_SESSION['feedback_captcha_question']) || !isset($_SESSION['feedback_form_opened_at'])) {
    prepareFeedbackCheck();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу.';
    } else {
        $postAction = (string)($_POST['post_action'] ?? 'send');

        if ($isAdmin && $postAction === 'delete_feedback') {
            $msgId = (int)($_POST['feedback_id'] ?? 0);
            if ($msgId > 0) {
                $delStmt = $pdo->prepare('DELETE FROM feedback_messages WHERE id = :id');
                $delStmt->execute(['id' => $msgId]);
                $successMessage = 'Сообщение удалено.';
            }
        } elseif ($isAdmin && $postAction === 'update_feedback') {
            $msgId = (int)($_POST['feedback_id'] ?? 0);
            $editedText = trim((string)($_POST['edited_message'] ?? ''));

            if ($msgId <= 0) {
                $errors[] = 'Некорректный ID сообщения.';
            } elseif (mb_strlen($editedText) < 5 || mb_strlen($editedText) > 2000) {
                $errors[] = 'Текст сообщения должен содержать от 5 до 2000 символов.';
            } else {
                $updStmt = $pdo->prepare('UPDATE feedback_messages SET message = :message WHERE id = :id');
                $updStmt->execute(['message' => $editedText, 'id' => $msgId]);
                $successMessage = 'Сообщение обновлено.';
            }
        } else {
            $honeypot = trim((string)($_POST['website'] ?? ''));
            if ($honeypot !== '') {
                $errors[] = 'Не удалось отправить сообщение. Повторите попытку.';
            }

            $openedAt = (int)($_SESSION['feedback_form_opened_at'] ?? 0);
            if ($openedAt <= 0 || (time() - $openedAt) < 2) {
                $errors[] = 'Подождите пару секунд перед отправкой сообщения.';
            }

            $lastSentAt = (int)($_SESSION['feedback_last_sent_at'] ?? 0);
            if ($lastSentAt > 0 && (time() - $lastSentAt) < 20) {
                $errors[] = 'Вы отправляете сообщения слишком часто. Подождите немного.';
            }

            $captchaInput = trim((string)($_POST['captcha_answer'] ?? ''));
            $expectedAnswer = (string)($_SESSION['feedback_captcha_answer'] ?? '');
            if ($captchaInput === '' || $expectedAnswer === '' || !hash_equals($expectedAnswer, $captchaInput)) {
                $errors[] = 'Неверный ответ на проверочный пример.';
            }

            $senderName = trim((string)($_POST['sender_name'] ?? ($currentUser['username'] ?? '')));
            $senderEmail = trim((string)($_POST['sender_email'] ?? ($currentUser['email'] ?? '')));
            $messageText = trim((string)($_POST['message'] ?? ''));

            if (mb_strlen($senderName) < 2 || mb_strlen($senderName) > 100) {
                $errors[] = 'Укажите имя (от 2 до 100 символов).';
            }
            if (!filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Введите корректный email.';
            }
            if (mb_strlen($messageText) < 5 || mb_strlen($messageText) > 2000) {
                $errors[] = 'Сообщение должно содержать от 5 до 2000 символов.';
            }

            if (empty($errors)) {
                $stmt = $pdo->prepare(
                    'INSERT INTO feedback_messages (user_id, sender_name, sender_email, message)
                     VALUES (:user_id, :sender_name, :sender_email, :message)'
                );
                $stmt->execute([
                    'user_id' => $currentUser['id'] ?? null,
                    'sender_name' => $senderName,
                    'sender_email' => $senderEmail,
                    'message' => $messageText,
                ]);

                $_SESSION['feedback_last_sent_at'] = time();
                prepareFeedbackCheck();
                $successMessage = 'Спасибо! Ваше сообщение отправлено.';
                $_POST = [];
            } else {
                prepareFeedbackCheck();
            }
        }
    }
}

$messagesList = [];
if ($isAdmin) {
    $messagesList = $pdo->query(
        'SELECT id, user_id, sender_name, sender_email, message, created_at
         FROM feedback_messages
         ORDER BY id DESC'
    )->fetchAll();

    if (isset($_GET['edit_fb_id'])) {
        $editFbId = (int)$_GET['edit_fb_id'];
        foreach ($messagesList as $mItem) {
            if ((int)$mItem['id'] === $editFbId) {
                $editFeedback = $mItem;
                break;
            }
        }
    }
}

$captchaQuestion = (string)($_SESSION['feedback_captcha_question'] ?? '2 + 2 = ?');
?>

<div class="card">
    <h2>Обратная связь</h2>
    <p class="hint">Напишите вопрос, предложение или сообщение об ошибке.</p>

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

    <form method="post" action="?mod=obratnaya_svyaz" class="form-grid">
        <?= csrfInput() ?>
        <input type="hidden" name="post_action" value="send">

        <div class="hp-field" aria-hidden="true">
            <label>
                Сайт:
                <input type="text" name="website" tabindex="-1" autocomplete="off">
            </label>
        </div>

        <label>
            Ваше имя:
            <input type="text" name="sender_name" required maxlength="100"
                   value="<?= e($_POST['sender_name'] ?? ($currentUser['username'] ?? '')) ?>">
        </label>

        <label>
            Ваш Email:
            <input type="email" name="sender_email" required maxlength="120"
                   value="<?= e($_POST['sender_email'] ?? ($currentUser['email'] ?? '')) ?>">
        </label>

        <label class="full-width">
            Сообщение:
            <textarea name="message" rows="4" required maxlength="2000"
                      placeholder="Опишите ваш вопрос или предложение"><?= e($_POST['message'] ?? '') ?></textarea>
        </label>

        <div class="full-width" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px; padding: 14px 16px; border: 2px solid var(--duo-border); border-radius: 14px; background: var(--duo-surface);">
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                <span style="font-size: 14px; font-weight: 800;">Проверка:</span>
                <span class="score-badge"><?= e($captchaQuestion) ?></span>
                <input type="number" name="captcha_answer" required placeholder="Ответ"
                       style="width: 110px; padding: 9px 12px; background: #ffffff;">
            </div>

            <button type="submit" class="btn btn-primary" style="padding: 10px 20px; border-radius: 12px; font-size: 13px;">
                Отправить сообщение
            </button>
        </div>
    </form>
</div>

<?php if ($isAdmin): ?>
    <div class="card">
        <h3>Сообщения пользователей (администратор)</h3>

        <?php if ($editFeedback !== null): ?>
            <form method="post" action="?mod=obratnaya_svyaz" class="form-grid" style="margin-bottom: 20px;">
                <?= csrfInput() ?>
                <input type="hidden" name="post_action" value="update_feedback">
                <input type="hidden" name="feedback_id" value="<?= (int)$editFeedback['id'] ?>">

                <label class="full-width">
                    Редактировать сообщение #<?= (int)$editFeedback['id'] ?> (от <?= e($editFeedback['sender_name']) ?>):
                    <textarea name="edited_message" rows="3" required maxlength="2000"><?= e($editFeedback['message']) ?></textarea>
                </label>

                <div class="form-actions full-width">
                    <button type="submit" class="btn btn-primary btn-small">Сохранить текст</button>
                    <a href="?mod=obratnaya_svyaz" class="btn btn-small">Отмена</a>
                </div>
            </form>
        <?php endif; ?>

        <?php if (empty($messagesList)): ?>
            <p>Сообщений пока нет.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Отправитель</th>
                            <th>Email</th>
                            <th>Сообщение</th>
                            <th>Дата</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($messagesList as $msg): ?>
                            <tr>
                                <td><?= (int)$msg['id'] ?></td>
                                <td><?= e($msg['sender_name']) ?></td>
                                <td><?= e($msg['sender_email']) ?></td>
                                <td><?= nl2br(e($msg['message'])) ?></td>
                                <td><?= e($msg['created_at']) ?></td>
                                <td>
                                    <div class="actions-cell">
                                        <a href="?mod=obratnaya_svyaz&edit_fb_id=<?= (int)$msg['id'] ?>" class="btn btn-small">Изменить</a>
                                        <form method="post" action="?mod=obratnaya_svyaz" onsubmit="return confirm('Удалить это сообщение?');">
                                            <?= csrfInput() ?>
                                            <input type="hidden" name="post_action" value="delete_feedback">
                                            <input type="hidden" name="feedback_id" value="<?= (int)$msg['id'] ?>">
                                            <button type="submit" class="btn btn-small btn-danger">Удалить</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>