<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    header('Location: /quiz_rating/public/index.php?mod=voprosy_moderatora');
    exit;
}

if (!function_exists('postString')) {
    function postString(string $key, string $default = ''): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
    }
}

$currentUser = requireRole(['moderator', 'admin']);
$pdo = getDbConnection();

$errors = [];
$successMessage = '';

$difficultyLabels = [
    'easy'   => 'Лёгкая',
    'medium' => 'Средняя',
    'hard'   => 'Сложная',
];

$filterCategoryId = (int)($_GET['category_id'] ?? 0);
$baseUrl = '?mod=voprosy_moderatora' . ($filterCategoryId > 0 ? '&amp;category_id=' . $filterCategoryId : '');

$formQuestion = null;
$formCategory = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ошибка проверки CSRF-токена. Обновите страницу и повторите действие.';
    } else {
        $postAction = postString('post_action');

        try {
            if ($postAction === 'save_category') {
                $catId = (int)postString('category_id');
                $catName = postString('category_name');

                if (mb_strlen($catName) < 2 || mb_strlen($catName) > 100) {
                    $errors[] = 'Название категории должно быть от 2 до 100 символов.';
                    $formCategory = ['id' => $catId, 'name' => $catName];
                } elseif ($catId > 0) {
                    $pdo->prepare('UPDATE categories SET name = :name WHERE id = :id')
                        ->execute(['name' => $catName, 'id' => $catId]);
                    $successMessage = 'Категория обновлена.';
                } else {
                    $pdo->prepare('INSERT INTO categories (name) VALUES (:name)')
                        ->execute(['name' => $catName]);
                    $successMessage = 'Новая категория добавлена.';
                }
            } elseif ($postAction === 'delete_category') {
                $catId = (int)postString('category_id');
                $countCats = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();

                if ($countCats <= 1) {
                    $errors[] = 'Нельзя удалить последнюю категорию.';
                } else {
                    $del = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                    $del->execute(['id' => $catId]);
                    if ($del->rowCount() > 0) {
                        $successMessage = 'Категория удалена.';
                    } else {
                        $errors[] = 'Категория не найдена.';
                    }
                }
            } elseif ($postAction === 'delete') {
                $del = $pdo->prepare('DELETE FROM questions WHERE id = :id');
                $del->execute(['id' => (int)postString('question_id')]);
                if ($del->rowCount() > 0) {
                    $successMessage = 'Вопрос удалён.';
                } else {
                    $errors[] = 'Вопрос не найден.';
                }
            } elseif ($postAction === 'save') {
                $posted = [
                    'id'             => (int)postString('question_id'),
                    'category_id'    => (int)postString('category_id'),
                    'difficulty'     => strtolower(postString('difficulty', 'easy')),
                    'question_text'  => postString('question_text'),
                    'option_a'       => postString('option_a'),
                    'option_b'       => postString('option_b'),
                    'option_c'       => postString('option_c'),
                    'option_d'       => postString('option_d'),
                    'correct_option' => strtoupper(postString('correct_option', 'A')),
                    'points'         => (int)postString('points', '10'),
                ];
                $options = [$posted['option_a'], $posted['option_b'], $posted['option_c'], $posted['option_d']];

                if ($posted['category_id'] <= 0) {
                    $errors[] = 'Выберите категорию.';
                }
                if (!isset($difficultyLabels[$posted['difficulty']])) {
                    $errors[] = 'Выберите корректную сложность вопроса.';
                }
                if (mb_strlen($posted['question_text']) < 3 || mb_strlen($posted['question_text']) > 1000) {
                    $errors[] = 'Текст вопроса должен быть от 3 до 1000 символов.';
                }
                if (in_array('', $options, true)) {
                    $errors[] = 'Заполните все 4 варианта ответа (A, B, C, D).';
                } else {
                    foreach ($options as $opt) {
                        if (mb_strlen($opt) > 255) {
                            $errors[] = 'Вариант ответа не должен превышать 255 символов.';
                            break;
                        }
                    }
                    if (count(array_unique(array_map('mb_strtolower', $options))) < 4) {
                        $errors[] = 'Варианты ответа не должны повторяться.';
                    }
                }
                if (!in_array($posted['correct_option'], ['A', 'B', 'C', 'D'], true)) {
                    $errors[] = 'Выберите правильный вариант ответа (A, B, C или D).';
                }
                if ($posted['points'] < 1 || $posted['points'] > 1000) {
                    $errors[] = 'Количество баллов должно быть от 1 до 1000.';
                }

                if (!empty($errors)) {
                    $formQuestion = $posted;
                } else {
                    $params = [
                        'category_id'    => $posted['category_id'],
                        'difficulty'     => $posted['difficulty'],
                        'question_text'  => $posted['question_text'],
                        'option_a'       => $posted['option_a'],
                        'option_b'       => $posted['option_b'],
                        'option_c'       => $posted['option_c'],
                        'option_d'       => $posted['option_d'],
                        'correct_option' => $posted['correct_option'],
                        'points'         => $posted['points'],
                    ];

                    if ($posted['id'] > 0) {
                        $params['id'] = $posted['id'];
                        $pdo->prepare(
                            'UPDATE questions
                             SET category_id = :category_id, difficulty = :difficulty, question_text = :question_text,
                                 option_a = :option_a, option_b = :option_b, option_c = :option_c, option_d = :option_d,
                                 correct_option = :correct_option, points = :points
                             WHERE id = :id'
                        )->execute($params);
                        $successMessage = 'Вопрос успешно обновлён.';
                    } else {
                        $params['created_by'] = $currentUser['id'];
                        $pdo->prepare(
                            'INSERT INTO questions
                                 (category_id, difficulty, question_text, option_a, option_b, option_c, option_d, correct_option, points, created_by)
                             VALUES
                                 (:category_id, :difficulty, :question_text, :option_a, :option_b, :option_c, :option_d, :correct_option, :points, :created_by)'
                        )->execute($params);
                        $successMessage = 'Новый вопрос добавлен.';

                        // Для серии вопросов оставляем категорию, сложность и баллы
                        $formQuestion = [
                            'id' => 0, 'category_id' => $posted['category_id'], 'difficulty' => $posted['difficulty'],
                            'question_text' => '', 'option_a' => '', 'option_b' => '', 'option_c' => '', 'option_d' => '',
                            'correct_option' => 'A', 'points' => $posted['points'],
                        ];
                    }
                }
            }
        } catch (PDOException $ex) {
            error_log('Moderator DB error: ' . $ex->getMessage());
            $errors[] = $ex->getCode() === '23000'
                ? 'Операция нарушает ограничения БД (дубликат названия или связанные данные).'
                : 'Ошибка базы данных. Попробуйте позже.';
        }
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

if ($formCategory === null) {
    $editCatId = (int)($_GET['edit_cat_id'] ?? 0);
    foreach ($categories as $cItem) {
        if ($editCatId > 0 && (int)$cItem['id'] === $editCatId) {
            $formCategory = ['id' => (int)$cItem['id'], 'name' => (string)$cItem['name']];
            break;
        }
    }
}
$formCategory ??= ['id' => 0, 'name' => ''];

if ($formQuestion === null && (int)($_GET['edit_id'] ?? 0) > 0) {
    $editStmt = $pdo->prepare('SELECT * FROM questions WHERE id = :id LIMIT 1');
    $editStmt->execute(['id' => (int)$_GET['edit_id']]);
    $formQuestion = $editStmt->fetch() ?: null;
}
$formQuestion ??= [
    'id' => 0, 'category_id' => $categories[0]['id'] ?? 0, 'difficulty' => 'easy',
    'question_text' => '', 'option_a' => '', 'option_b' => '', 'option_c' => '', 'option_d' => '',
    'correct_option' => 'A', 'points' => 10,
];

$formId = (int)$formQuestion['id'];
$formCategoryId = (int)$formQuestion['category_id'];
$formDifficulty = isset($difficultyLabels[$formQuestion['difficulty']]) ? $formQuestion['difficulty'] : 'easy';
$formCorrect = (string)$formQuestion['correct_option'];

$sql = 'SELECT q.*, c.name AS category_name
        FROM questions q
        JOIN categories c ON c.id = q.category_id';
$params = [];
if ($filterCategoryId > 0) {
    $sql .= ' WHERE q.category_id = :category_id';
    $params['category_id'] = $filterCategoryId;
}
$listStmt = $pdo->prepare($sql . ' ORDER BY q.id DESC LIMIT 300');
$listStmt->execute($params);
$questions = $listStmt->fetchAll();
?>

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

<div class="card">
    <h2>Управление категориями</h2>

    <form method="post" action="<?= $baseUrl ?>" class="inline-form">
        <?= csrfInput() ?>
        <input type="hidden" name="post_action" value="save_category">
        <input type="hidden" name="category_id" value="<?= (int)$formCategory['id'] ?>">
        <input type="text" name="category_name" class="input-medium" required minlength="2" maxlength="100"
               placeholder="Название категории" value="<?= e($formCategory['name']) ?>">
        <button type="submit" class="btn btn-primary btn-small">
            <?= $formCategory['id'] > 0 ? 'Сохранить тему' : 'Добавить тему' ?>
        </button>
        <?php if ($formCategory['id'] > 0): ?>
            <a href="<?= $baseUrl ?>" class="btn btn-small">Отмена</a>
        <?php endif; ?>
    </form>

    <?php if (!empty($categories)): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Название</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><?= (int)$cat['id'] ?></td>
                            <td><strong><?= e($cat['name']) ?></strong></td>
                            <td>
                                <div class="inline-form">
                                    <a href="<?= $baseUrl ?>&amp;edit_cat_id=<?= (int)$cat['id'] ?>" class="btn btn-small">Изменить</a>
                                    <form method="post" action="<?= $baseUrl ?>" onsubmit="return confirm('Удалить категорию и все вопросы в ней?');">
                                        <?= csrfInput() ?>
                                        <input type="hidden" name="post_action" value="delete_category">
                                        <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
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

<?php if (empty($categories)): ?>
    <div class="card">
        <p>Сначала добавьте хотя бы одну категорию, затем можно будет создавать вопросы.</p>
    </div>
<?php else: ?>
<div class="card">
    <h2>Управление вопросами (модератор)</h2>

    <h3><?= $formId > 0 ? 'Редактировать вопрос #' . $formId : 'Добавить новый вопрос' ?></h3>

    <form method="post" action="<?= $baseUrl ?>" class="form-grid">
        <?= csrfInput() ?>
        <input type="hidden" name="post_action" value="save">
        <input type="hidden" name="question_id" value="<?= $formId ?>">

        <label>
            Категория:
            <select name="category_id" required>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id'] === $formCategoryId ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Сложность:
            <select name="difficulty" required>
                <?php foreach ($difficultyLabels as $dKey => $dLabel): ?>
                    <option value="<?= $dKey ?>" <?= $formDifficulty === $dKey ? 'selected' : '' ?>><?= e($dLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Баллы за правильный ответ:
            <input type="number" name="points" min="1" max="1000" value="<?= (int)$formQuestion['points'] ?>" required>
        </label>

        <label>
            Правильный ответ:
            <select name="correct_option" required>
                <?php foreach (['A', 'B', 'C', 'D'] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $formCorrect === $opt ? 'selected' : '' ?>>Вариант <?= $opt ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="full-width">
            Текст вопроса:
            <textarea name="question_text" rows="3" required maxlength="1000" placeholder="Введите текст вопроса"><?= e((string)$formQuestion['question_text']) ?></textarea>
        </label>

        <?php foreach (['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'] as $key => $letter): ?>
            <label>
                Вариант <?= $letter ?>:
                <input type="text" name="option_<?= $key ?>" maxlength="255" required
                       value="<?= e((string)$formQuestion['option_' . $key]) ?>">
            </label>
        <?php endforeach; ?>

        <div class="form-actions full-width">
            <button type="submit" class="btn btn-primary">
                <?= $formId > 0 ? 'Сохранить изменения' : 'Добавить вопрос' ?>
            </button>
            <?php if ($formId > 0): ?>
                <a href="<?= $baseUrl ?>" class="btn btn-secondary">Отменить редактирование</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header-row">
        <h3>Список вопросов (<?= count($questions) ?>)</h3>
        <form method="get" action="" class="inline-form">
            <input type="hidden" name="mod" value="voprosy_moderatora">
            <label>
                Фильтр по категории:
                <select name="category_id" onchange="this.form.submit()">
                    <option value="0">Все категории</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= (int)$cat['id'] === $filterCategoryId ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    </div>

    <?php if (empty($questions)): ?>
        <p>Вопросов пока нет. Добавьте первый вопрос выше.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Категория</th>
                        <th>Сложность</th>
                        <th>Вопрос</th>
                        <th>Варианты</th>
                        <th>Ответ</th>
                        <th>Баллы</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($questions as $q):
                        $qDiff = strtolower((string)$q['difficulty']);
                    ?>
                        <tr>
                            <td><?= (int)$q['id'] ?></td>
                            <td><?= e($q['category_name']) ?></td>
                            <td><strong><?= e($difficultyLabels[$qDiff] ?? $qDiff) ?></strong></td>
                            <td><?= e($q['question_text']) ?></td>
                            <td>
                                <strong>A:</strong> <?= e($q['option_a']) ?><br>
                                <strong>B:</strong> <?= e($q['option_b']) ?><br>
                                <strong>C:</strong> <?= e($q['option_c']) ?><br>
                                <strong>D:</strong> <?= e($q['option_d']) ?>
                            </td>
                            <td><strong><?= e($q['correct_option']) ?></strong></td>
                            <td><?= (int)$q['points'] ?></td>
                            <td class="actions-cell">
                                <a href="<?= $baseUrl ?>&amp;edit_id=<?= (int)$q['id'] ?>" class="btn btn-small">Изменить</a>
                                <form method="post" action="<?= $baseUrl ?>" onsubmit="return confirm('Удалить этот вопрос?');">
                                    <?= csrfInput() ?>
                                    <input type="hidden" name="post_action" value="delete">
                                    <input type="hidden" name="question_id" value="<?= (int)$q['id'] ?>">
                                    <button type="submit" class="btn btn-small btn-danger">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>