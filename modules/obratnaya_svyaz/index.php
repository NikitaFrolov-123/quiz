<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=obratnaya_svyaz');
    exit;
}

if (!function_exists('postString')) {
    function postString(string $key, string $default = ''): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
    }
}

if (!function_exists('prepareFeedbackCheck')) {
    function prepareFeedbackCheck(): void
    {
        $a = random_int(1, 9);
        $b = random_int(1, 9);
        $_SESSION['feedback_captcha_answer'] = (string)($a + $b);
        $_SESSION['feedback_captcha_question'] = "{$a} + {$b} = ?";
        $_SESSION['feedback_form_opened_at'] = time();
    }
}

startSecureSession();
$currentUser = currentUser();
$pdo = getDbConnection();
$isAdmin = ($currentUser !== null && $currentUser['role'] === 'admin');

$errors = [];
$successMessage = '';
$editFeedback = null;

$form = [
    'sender_name'  => $currentUser['username'] ?? '',
    'sender_email' => $currentUser['email'] ?? '',
    'message'      => '',
];

if (empty($_SESSION['feedback_captcha_question']) || !isset($_SESSION['feedback_form_opened_at'])) {
    prepareFeedbackCheck();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу.';
    } else {
        $postAction = postString('post_action', 'send');

        try {
            if ($postAction === 'send') {
                $form = [
                    'sender_name'  => postString('sender_name', $form['sender_name']),
                    'sender_email' => postString('sender_email', $form['sender_email']),
                    'message'      => postString('message'),
                ];

                if (postString('website') !== '') {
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

                $expected = (string)($_SESSION['feedback_captcha_answer'] ?? '');
                $captchaInput = postString('captcha_answer');
                if ($captchaInput === '' || $expected === '' || !hash_equals($expected, $captchaInput)) {
                    $errors[] = 'Неверный ответ на проверочный пример.';
                }

                $nameLen = mb_strlen($form['sender_name']);
                if ($nameLen < 2 || $nameLen > 100) {
                    $errors[] = 'Укажите имя (от 2 до 100 символов).';
                }
                if (mb_strlen($form['sender_email']) > 120 || !filter_var($form['sender_email'], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Введите корректный email (до 120 символов).';
                }
                $msgLen = mb_strlen($form['message']);
                if ($msgLen < 5 || $msgLen > 2000) {
                    $errors[] = 'Сообщение должно содержать от 5 до 2000 символов.';
                }

                if (empty($errors)) {
                    $pdo->prepare(
                        'INSERT INTO feedback_messages (user_id, sender_name, sender_email, message)
                         VALUES (:user_id, :sender_name, :sender_email, :message)'
                    )->execute([
                        'user_id'      => $currentUser['id'] ?? null,
                        'sender_name'  => $form['sender_name'],
                        'sender_email' => $form['sender_email'],
                        'message'      => $form['message'],
                    ]);

                    $_SESSION['feedback_last_sent_at'] = time();
                    $successMessage = 'Спасибо! Ваше сообщение отправлено.';
                    $form['message'] = '';
                }

                prepareFeedbackCheck();
            } elseif (!$isAdmin) {
                $errors[] = 'Недостаточно прав.';
            } elseif ($postAction === 'delete_feedback') {
                $msgId = (int)postString('feedback_id');

                if ($msgId <= 0) {
                    $errors[] = 'Некорректный ID сообщения.';
                } else {
                    $delStmt = $pdo->prepare('DELETE FROM feedback_messages WHERE id = :id');
                    $delStmt->execute(['id' => $msgId]);

                    if ($delStmt->rowCount() > 0) {
                        $successMessage = 'Сообщение удалено.';
                    } else {
                        $errors[] = 'Сообщение не найдено.';
                    }
                }
            } elseif ($postAction === 'update_feedback') {
                $msgId = (int)postString('feedback_id');
                $editedText = postString('edited_message');
                $editedLen = mb_strlen($editedText);

                if ($msgId <= 0) {
                    $errors[] = 'Некорректный ID сообщения.';
                } elseif ($editedLen < 5 || $editedLen > 2000) {
                    $errors[] = 'Текст сообщения должен содержать от 5 до 2000 символов.';
                } else {
                    $existsStmt = $pdo->prepare('SELECT 1 FROM feedback_messages WHERE id = :id LIMIT 1');
                    $existsStmt->execute(['id' => $msgId]);

                    if (!$existsStmt->fetchColumn()) {
                        $errors[] = 'Сообщение не найдено.';
                    } else {
                        $pdo->prepare('UPDATE feedback_messages SET message = :message WHERE id = :id')
                            ->execute(['message' => $editedText, 'id' => $msgId]);
                        $successMessage = 'Сообщение обновлено.';
                    }
                }
            } else {
                $errors[] = 'Неизвестное действие.';
            }
        } catch (PDOException $ex) {
            error_log('Feedback DB error: ' . $ex->getMessage());
            $errors[] = 'Ошибка базы данных. Попробуйте позже.';
        }
    }
}

$messagesList = [];
if ($isAdmin) {
    $messagesList = $pdo->query(
        'SELECT id, sender_name, sender_email, message, created_at
         FROM feedback_messages
         ORDER BY id DESC
         LIMIT 200'
    )->fetchAll();

    $editFbId = (int)($_GET['edit_fb_id'] ?? 0);
    if ($editFbId > 0) {
        $editStmt = $pdo->prepare('SELECT id, sender_name, message FROM feedback_messages WHERE id = :id LIMIT 1');
        $editStmt->execute(['id' => $editFbId]);
        $editFeedback = $editStmt->fetch() ?: null;
    }
}

$captchaQuestion = (string)($_SESSION['feedback_captcha_question'] ?? '');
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
            <input type="text" name="sender_name" required maxlength="100" value="<?= e($form['sender_name']) ?>">
        </label>

        <label>
            Ваш Email:
            <input type="email" name="sender_email" required maxlength="120" value="<?= e($form['sender_email']) ?>">
        </label>

        <label class="full-width">
            Сообщение:
            <textarea name="message" rows="4" required maxlength="2000"
                      placeholder="Опишите ваш вопрос или предложение"><?= e($form['message']) ?></textarea>
        </label>

        <div class="feedback-footer-row full-width">
            <div class="feedback-captcha-box">
                <span class="hint">Проверка:</span>
                <span class="score-badge"><?= e($captchaQuestion) ?></span>
                <input type="number" name="captcha_answer" class="input-small" required placeholder="Ответ">
            </div>

            <button type="submit" class="btn btn-primary feedback-submit-btn">Отправить сообщение</button>
        </div>
    </form>
</div>

<?php if ($isAdmin): ?>
    <div class="card">
        <h3>Сообщения пользователей (администратор)</h3>

        <?php if ($editFeedback !== null): ?>
            <form method="post" action="?mod=obratnaya_svyaz" class="form-grid">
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
                                        <a href="?mod=obratnaya_svyaz&amp;edit_fb_id=<?= (int)$msg['id'] ?>" class="btn btn-small">Изменить</a>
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