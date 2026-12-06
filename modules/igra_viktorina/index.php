<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=igra_viktorina');
    exit;
}

$currentUser = requireActivePlayer();
$pdo = getDbConnection();

$errors = [];
$feedbackBanner = null;

$selectedCategoryId = (int)($_GET['category_id'] ?? 0);
$rawDifficulty = strtolower(trim((string)($_GET['difficulty'] ?? '')));
$allowedDifficulties = ['easy', 'medium', 'hard'];
$selectedDifficulty = in_array($rawDifficulty, $allowedDifficulties, true) ? $rawDifficulty : '';

$difficultyLabels = [
    'easy'   => 'Лёгкая',
    'medium' => 'Средняя',
    'hard'   => 'Сложная',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки формы. Обновите страницу и попробуйте снова.';
    } else {
        $postAction = (string)($_POST['post_action'] ?? 'answer');

        if ($postAction === 'reset_attempts') {
            $resetCategoryId = (int)($_POST['category_id'] ?? $selectedCategoryId);
            $resetDifficulty = strtolower(trim((string)($_POST['difficulty'] ?? '')));
            $hasValidDiff = in_array($resetDifficulty, $allowedDifficulties, true);

            if ($resetCategoryId <= 0) {
                $errors[] = 'Не выбрана тема для сброса попыток.';
            } else {
                try {
                    $pdo->beginTransaction();

                    if ($hasValidDiff) {
                        $sumStmt = $pdo->prepare(
                            'SELECT COALESCE(SUM(qa.points_earned), 0)
                             FROM quiz_attempts qa
                             JOIN questions q ON q.id = qa.question_id
                             WHERE qa.user_id = :user_id
                               AND q.category_id = :category_id
                               AND q.difficulty = :difficulty'
                        );
                        $sumStmt->execute([
                            'user_id' => $currentUser['id'],
                            'category_id' => $resetCategoryId,
                            'difficulty' => $resetDifficulty,
                        ]);
                        $refundPoints = (int)$sumStmt->fetchColumn();

                        $delStmt = $pdo->prepare(
                            'DELETE qa FROM quiz_attempts qa
                             JOIN questions q ON q.id = qa.question_id
                             WHERE qa.user_id = :user_id
                               AND q.category_id = :category_id
                               AND q.difficulty = :difficulty'
                        );
                        $delStmt->execute([
                            'user_id' => $currentUser['id'],
                            'category_id' => $resetCategoryId,
                            'difficulty' => $resetDifficulty,
                        ]);
                    } else {
                        $sumStmt = $pdo->prepare(
                            'SELECT COALESCE(SUM(qa.points_earned), 0)
                             FROM quiz_attempts qa
                             JOIN questions q ON q.id = qa.question_id
                             WHERE qa.user_id = :user_id
                               AND q.category_id = :category_id'
                        );
                        $sumStmt->execute([
                            'user_id' => $currentUser['id'],
                            'category_id' => $resetCategoryId,
                        ]);
                        $refundPoints = (int)$sumStmt->fetchColumn();

                        $delStmt = $pdo->prepare(
                            'DELETE qa FROM quiz_attempts qa
                             JOIN questions q ON q.id = qa.question_id
                             WHERE qa.user_id = :user_id
                               AND q.category_id = :category_id'
                        );
                        $delStmt->execute([
                            'user_id' => $currentUser['id'],
                            'category_id' => $resetCategoryId,
                        ]);
                    }

                    if ($refundPoints > 0) {
                        $updScore = $pdo->prepare(
                            'UPDATE users
                             SET score = GREATEST(0, score - :refund)
                             WHERE id = :user_id'
                        );
                        $updScore->execute([
                            'refund' => $refundPoints,
                            'user_id' => $currentUser['id'],
                        ]);
                    }

                    $pdo->commit();
                    $feedbackBanner = [
                        'type' => 'success',
                        'text' => 'Попытки сброшены. Можно пройти вопросы заново.',
                    ];
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'Не удалось сбросить попытки: ' . $e->getMessage();
                }
            }
        } else {
            $questionId = (int)($_POST['question_id'] ?? 0);
            $selectedOption = strtoupper(trim((string)($_POST['selected_option'] ?? '')));

            if ($questionId <= 0 || !in_array($selectedOption, ['A', 'B', 'C', 'D'], true)) {
                $errors[] = 'Выберите один из вариантов ответа (A, B, C или D).';
            } else {
                try {
                    $pdo->beginTransaction();

                    $attemptCheck = $pdo->prepare(
                        'SELECT id FROM quiz_attempts WHERE user_id = :user_id AND question_id = :question_id LIMIT 1'
                    );
                    $attemptCheck->execute([
                        'user_id' => $currentUser['id'],
                        'question_id' => $questionId,
                    ]);

                    if ($attemptCheck->fetch()) {
                        $pdo->rollBack();
                        $errors[] = 'Вы уже отвечали на этот вопрос.';
                    } else {
                        $qStmt = $pdo->prepare(
                            'SELECT id, correct_option, points FROM questions WHERE id = :id LIMIT 1'
                        );
                        $qStmt->execute(['id' => $questionId]);
                        $questionRow = $qStmt->fetch();

                        if (!$questionRow) {
                            $pdo->rollBack();
                            $errors[] = 'Вопрос не найден.';
                        } else {
                            $isCorrect = ($selectedOption === $questionRow['correct_option']) ? 1 : 0;
                            $pointsEarned = $isCorrect === 1 ? (int)$questionRow['points'] : 0;

                            $insAttempt = $pdo->prepare(
                                'INSERT INTO quiz_attempts (user_id, question_id, selected_option, is_correct, points_earned)
                                 VALUES (:user_id, :question_id, :selected_option, :is_correct, :points_earned)'
                            );
                            $insAttempt->execute([
                                'user_id' => $currentUser['id'],
                                'question_id' => $questionId,
                                'selected_option' => $selectedOption,
                                'is_correct' => $isCorrect,
                                'points_earned' => $pointsEarned,
                            ]);

                            if ($isCorrect === 1 && $pointsEarned > 0) {
                                $updScore = $pdo->prepare(
                                    'UPDATE users SET score = score + :points WHERE id = :user_id'
                                );
                                $updScore->execute([
                                    'points' => $pointsEarned,
                                    'user_id' => $currentUser['id'],
                                ]);
                            }

                            $pdo->commit();

                            if ($isCorrect === 1) {
                                $feedbackBanner = [
                                    'type' => 'success',
                                    'text' => 'Верно! Начислено очков: +' . $pointsEarned . ' XP',
                                ];
                            } else {
                                $feedbackBanner = [
                                    'type' => 'error',
                                    'text' => 'Неверно. Правильный вариант: ' . $questionRow['correct_option'] . ' (0 XP).',
                                ];
                            }
                        }
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'Не удалось сохранить ответ: ' . $e->getMessage();
                }
            }
        }
    }
}

$scoreStmt = $pdo->prepare('SELECT score FROM users WHERE id = :id LIMIT 1');
$scoreStmt->execute(['id' => $currentUser['id']]);
$currentScore = (int)($scoreStmt->fetchColumn() ?? 0);

$selectedCategory = null;
if ($selectedCategoryId > 0) {
    $catStmt = $pdo->prepare('SELECT id, name, bg_image_path FROM categories WHERE id = :id LIMIT 1');
    $catStmt->execute(['id' => $selectedCategoryId]);
    $foundCat = $catStmt->fetch();
    if ($foundCat) {
        $selectedCategory = $foundCat;
    } else {
        $selectedCategoryId = 0;
    }
}

if ($selectedCategory === null):
    $topicsStmt = $pdo->prepare(
        'SELECT
            c.id,
            c.name,
            c.bg_image_path,
            COUNT(q.id) AS total_questions,
            SUM(CASE WHEN qa.id IS NOT NULL THEN 1 ELSE 0 END) AS answered_questions
         FROM categories c
         LEFT JOIN questions q ON q.category_id = c.id
         LEFT JOIN quiz_attempts qa ON qa.question_id = q.id AND qa.user_id = :user_id
         GROUP BY c.id, c.name, c.bg_image_path
         ORDER BY c.name ASC'
    );
    $topicsStmt->execute(['user_id' => $currentUser['id']]);
    $topics = $topicsStmt->fetchAll();
?>
<div class="card">
    <div class="card-header-row">
        <h2>Выберите тему викторины</h2>
        <div class="score-badge">Ваши очки: <strong><?= $currentScore ?> XP</strong></div>
    </div>
    <p class="hint">Выберите тему, чтобы перейти к выбору уровня сложности.</p>

    <?php if ($feedbackBanner !== null): ?>
        <div class="alert alert-<?= e($feedbackBanner['type']) ?>"><?= e($feedbackBanner['text']) ?></div>
    <?php endif; ?>

    <?php if (empty($topics)): ?>
        <p>Темы пока не добавлены.</p>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; margin-top: 16px;">
            <?php foreach ($topics as $topic): ?>
                <?php
                $totalQ = (int)$topic['total_questions'];
                $answeredQ = (int)$topic['answered_questions'];
                $bgPart = '';
                if (!empty($topic['bg_image_path'])) {
                    $bgPart = 'background-image: linear-gradient(rgba(255,255,255,0.92), rgba(255,255,255,0.96)), url(\'' . e($topic['bg_image_path']) . '\'); background-size: cover; background-position: center;';
                }
                ?>
                <div style="display: flex; flex-direction: column; justify-content: space-between; gap: 14px; padding: 20px; border-radius: 16px; border: 2px solid #e5e5e5; border-bottom: 4px solid #e5e5e5; background-color: #ffffff; <?= $bgPart ?>">
                    <div>
                        <h3 style="margin: 0 0 8px; font-size: 18px; color: #3c3c3c;"><?= e($topic['name']) ?></h3>
                        <div style="font-size: 13px; font-weight: 800; color: #777777;">
                            Пройдено: <?= $answeredQ ?> из <?= $totalQ ?> вопросов
                        </div>
                    </div>
                    <div class="form-actions">
                        <a href="?mod=igra_viktorina&category_id=<?= (int)$topic['id'] ?>" class="btn btn-primary btn-small">
                            Выбрать тему
                        </a>
                        <?php if ($answeredQ > 0): ?>
                            <form method="post" action="?mod=igra_viktorina" onsubmit="return confirm('Сбросить все попытки по этой теме?');">
                                <?= csrfInput() ?>
                                <input type="hidden" name="post_action" value="reset_attempts">
                                <input type="hidden" name="category_id" value="<?= (int)$topic['id'] ?>">
                                <button type="submit" class="btn btn-small">Пройти заново</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php elseif ($selectedDifficulty === ''):
    $diffStatsStmt = $pdo->prepare(
        'SELECT
            q.difficulty,
            COUNT(q.id) AS total_q,
            SUM(CASE WHEN qa.id IS NOT NULL THEN 1 ELSE 0 END) AS answered_q
         FROM questions q
         LEFT JOIN quiz_attempts qa ON qa.question_id = q.id AND qa.user_id = :user_id
         WHERE q.category_id = :category_id
         GROUP BY q.difficulty'
    );
    $diffStatsStmt->execute([
        'user_id' => $currentUser['id'],
        'category_id' => $selectedCategoryId,
    ]);

    $statsByDiff = [
        'easy'   => ['total' => 0, 'answered' => 0],
        'medium' => ['total' => 0, 'answered' => 0],
        'hard'   => ['total' => 0, 'answered' => 0],
    ];
    foreach ($diffStatsStmt->fetchAll() as $row) {
        $d = (string)$row['difficulty'];
        if (isset($statsByDiff[$d])) {
            $statsByDiff[$d] = [
                'total' => (int)$row['total_q'],
                'answered' => (int)$row['answered_q'],
            ];
        }
    }

    $diffDescriptions = [
        'easy'   => 'Базовые вопросы для старта и разминки.',
        'medium' => 'Вопросы средней сложности с проверкой деталей.',
        'hard'   => 'Сложный уровень для тех, кто хочет больше XP.',
    ];

    $diffCardColors = [
        'easy'   => 'border-color: #9be85c; border-bottom-color: #46a302; background: #f6ffed;',
        'medium' => 'border-color: #84d8ff; border-bottom-color: #1899d6; background: #f0faff;',
        'hard'   => 'border-color: #ff9c9c; border-bottom-color: #ea2b2b; background: #fff5f5;',
    ];

    $diffTagColors = [
        'easy'   => 'background: #d7ffb8; color: #2b6e00;',
        'medium' => 'background: #ddf4ff; color: #1899d6;',
        'hard'   => 'background: #ffdfe0; color: #b51919;',
    ];
?>
<div class="card">
    <div class="card-header-row">
        <div>
            <div class="hint">Тема: <strong><?= e($selectedCategory['name']) ?></strong></div>
            <h2>Выберите сложность</h2>
        </div>
        <div class="score-badge">Ваши очки: <strong><?= $currentScore ?> XP</strong></div>
    </div>

    <?php if ($feedbackBanner !== null): ?>
        <div class="alert alert-<?= e($feedbackBanner['type']) ?>"><?= e($feedbackBanner['text']) ?></div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 16px;">
        <?php foreach ($allowedDifficulties as $diffKey): ?>
            <?php
            $tCount = $statsByDiff[$diffKey]['total'];
            $aCount = $statsByDiff[$diffKey]['answered'];
            $leftCount = max(0, $tCount - $aCount);
            $btnClass = $diffKey === 'easy' ? 'btn-primary' : ($diffKey === 'medium' ? 'btn-secondary' : 'btn-danger');
            ?>
            <div style="display: flex; flex-direction: column; justify-content: space-between; gap: 14px; padding: 20px; border-radius: 16px; border: 2px solid #e5e5e5; border-bottom-width: 4px; <?= $diffCardColors[$diffKey] ?>">
                <div>
                    <span style="display: inline-block; padding: 4px 10px; border-radius: 10px; font-size: 12px; font-weight: 900; text-transform: uppercase; <?= $diffTagColors[$diffKey] ?>">
                        <?= e($difficultyLabels[$diffKey]) ?>
                    </span>
                    <h3 style="margin: 10px 0 6px; font-size: 18px; color: #3c3c3c;"><?= e($difficultyLabels[$diffKey]) ?> сложность</h3>
                    <p style="margin: 0 0 12px; font-size: 13px; color: #555555;"><?= e($diffDescriptions[$diffKey]) ?></p>
                    <div style="font-size: 13px; font-weight: 800; color: #3c3c3c;">
                        Осталось: <?= $leftCount ?> из <?= $tCount ?>
                    </div>
                </div>
                <div class="form-actions">
                    <a href="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>&difficulty=<?= $diffKey ?>" class="btn <?= $btnClass ?> btn-small">
                        Начать
                    </a>
                    <?php if ($aCount > 0): ?>
                        <form method="post" action="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>" onsubmit="return confirm('Сбросить попытки на этой сложности?');">
                            <?= csrfInput() ?>
                            <input type="hidden" name="post_action" value="reset_attempts">
                            <input type="hidden" name="category_id" value="<?= $selectedCategoryId ?>">
                            <input type="hidden" name="difficulty" value="<?= $diffKey ?>">
                            <button type="submit" class="btn btn-small">Пройти заново</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div style="margin-top: 20px;">
        <a href="?mod=igra_viktorina" class="btn btn-small">← К выбору темы</a>
    </div>
</div>

<?php else:
    $totalDiffStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM questions WHERE category_id = :category_id AND difficulty = :difficulty'
    );
    $totalDiffStmt->execute([
        'category_id' => $selectedCategoryId,
        'difficulty' => $selectedDifficulty,
    ]);
    $totalInLevel = (int)$totalDiffStmt->fetchColumn();

    $answeredDiffStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM quiz_attempts qa
         JOIN questions q ON q.id = qa.question_id
         WHERE qa.user_id = :user_id AND q.category_id = :category_id AND q.difficulty = :difficulty'
    );
    $answeredDiffStmt->execute([
        'user_id' => $currentUser['id'],
        'category_id' => $selectedCategoryId,
        'difficulty' => $selectedDifficulty,
    ]);
    $answeredInLevel = (int)$answeredDiffStmt->fetchColumn();

    $progressPercent = $totalInLevel > 0 ? min(100, (int)round(($answeredInLevel / $totalInLevel) * 100)) : 0;

    $nextStmt = $pdo->prepare(
        'SELECT q.id, q.question_text, q.difficulty, q.option_a, q.option_b, q.option_c, q.option_d, q.points
         FROM questions q
         WHERE q.category_id = :category_id
           AND q.difficulty = :difficulty
           AND q.id NOT IN (
               SELECT question_id FROM quiz_attempts WHERE user_id = :user_id
           )
         ORDER BY q.id ASC
         LIMIT 1'
    );
    $nextStmt->execute([
        'category_id' => $selectedCategoryId,
        'difficulty' => $selectedDifficulty,
        'user_id' => $currentUser['id'],
    ]);
    $nextQuestion = $nextStmt->fetch();

    $bgStyle = '';
    if (!empty($selectedCategory['bg_image_path'])) {
        $bgStyle = ' style="background-image: linear-gradient(rgba(255,255,255,0.94), rgba(255,255,255,0.94)), url(\'' . e($selectedCategory['bg_image_path']) . '\'); background-size: cover; background-position: center;"';
    }
?>
<div class="card">
    <div class="card-header-row">
        <div>
            <div class="hint">
                Тема: <strong><?= e($selectedCategory['name']) ?></strong> ·
                Сложность: <strong><?= e($difficultyLabels[$selectedDifficulty]) ?></strong>
            </div>
            <h2>Вопросы</h2>
        </div>
        <div class="score-badge">Ваши очки: <strong><?= $currentScore ?> XP</strong></div>
    </div>

    <div class="progress-track" title="Прогресс: <?= $answeredInLevel ?> из <?= $totalInLevel ?>">
        <div class="progress-fill" style="width: <?= $progressPercent ?>%;"></div>
    </div>

    <div class="form-actions">
        <a href="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>" class="btn btn-small">← Сменить сложность</a>
        <a href="?mod=igra_viktorina" class="btn btn-small">К темам</a>
        <?php if ($answeredInLevel > 0): ?>
            <form method="post" action="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>&difficulty=<?= e($selectedDifficulty) ?>" onsubmit="return confirm('Сбросить попытки на этом уровне и пройти заново?');">
                <?= csrfInput() ?>
                <input type="hidden" name="post_action" value="reset_attempts">
                <input type="hidden" name="category_id" value="<?= $selectedCategoryId ?>">
                <input type="hidden" name="difficulty" value="<?= e($selectedDifficulty) ?>">
                <button type="submit" class="btn btn-small">Пройти заново / сбросить попытки</button>
            </form>
        <?php endif; ?>
    </div>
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

<?php if ($feedbackBanner !== null): ?>
    <div class="alert alert-<?= e($feedbackBanner['type']) ?>">
        <?= e($feedbackBanner['text']) ?>
    </div>
<?php endif; ?>

<?php if ($nextQuestion): ?>
    <div class="card"<?= $bgStyle ?>>
        <div class="meta-line">
            <span>Сложность: <strong><?= e($difficultyLabels[$selectedDifficulty]) ?></strong></span>
            <span>Награда: <strong>+<?= (int)$nextQuestion['points'] ?> XP</strong></span>
        </div>

        <h3><?= e($nextQuestion['question_text']) ?></h3>

        <form method="post"
              action="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>&difficulty=<?= e($selectedDifficulty) ?>"
              class="options-list">
            <?= csrfInput() ?>
            <input type="hidden" name="question_id" value="<?= (int)$nextQuestion['id'] ?>">

            <?php
            $optionsMap = [
                'A' => $nextQuestion['option_a'],
                'B' => $nextQuestion['option_b'],
                'C' => $nextQuestion['option_c'],
                'D' => $nextQuestion['option_d'],
            ];
            ?>

            <?php foreach ($optionsMap as $letter => $optText): ?>
                <label class="option-card">
                    <input type="radio" name="selected_option" value="<?= $letter ?>" required>
                    <span><strong><?= $letter ?>:</strong> <?= e($optText) ?></span>
                </label>
            <?php endforeach; ?>

            <button type="submit" class="btn btn-primary">Ответить</button>
        </form>
    </div>
<?php else: ?>
    <div class="card">
        <h3>Уровень пройден!</h3>
        <p>
            По теме «<?= e($selectedCategory['name']) ?>» на сложности «<?= e($difficultyLabels[$selectedDifficulty]) ?>»
            больше нет неотвеченных вопросов.
        </p>
        <div class="form-actions">
            <form method="post" action="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>&difficulty=<?= e($selectedDifficulty) ?>">
                <?= csrfInput() ?>
                <input type="hidden" name="post_action" value="reset_attempts">
                <input type="hidden" name="category_id" value="<?= $selectedCategoryId ?>">
                <input type="hidden" name="difficulty" value="<?= e($selectedDifficulty) ?>">
                <button type="submit" class="btn btn-primary btn-small">Пройти заново</button>
            </form>
            <a href="?mod=igra_viktorina&category_id=<?= $selectedCategoryId ?>" class="btn btn-secondary btn-small">Выбрать другую сложность</a>
            <a href="?mod=reyting_i_bany" class="btn btn-small">Открыть рейтинг</a>
        </div>
    </div>
<?php endif; ?>
<?php endif; ?>