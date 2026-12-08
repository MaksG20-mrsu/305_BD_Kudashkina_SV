<?php
require_once __DIR__ . '/db.php';

$pdo = getDatabaseConnection();
$message = '';

$masters = $pdo->query(
    "SELECT employee_id, last_name, first_name, middle_name
     FROM employees
     WHERE position = 'Мастер' AND dismissed_at IS NULL
     ORDER BY last_name, first_name"
)->fetchAll();

$weekdays = [
    0 => 'Воскресенье',
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $masterId = (int)($_POST['master_id'] ?? 0);
    $weekday = (int)($_POST['weekday'] ?? -1);
    $startTime = $_POST['start_time'] ?? '';
    $endTime = $_POST['end_time'] ?? '';
    $validFrom = $_POST['valid_from'] ?? '';
    $validTo = $_POST['valid_to'] ?? '';

    $masterIds = array_map(
        'intval',
        array_column($masters, 'employee_id')
    );

    if (!in_array($masterId, $masterIds, true)) {
        $message = 'Выберите действующего мастера.';
    } elseif (!isset($weekdays[$weekday])) {
        $message = 'Выберите день недели.';
    } elseif (!preg_match('/^\d{2}:\d{2}$/', $startTime) ||
              !preg_match('/^\d{2}:\d{2}$/', $endTime) ||
              $startTime >= $endTime) {
        $message = 'Проверьте время начала и окончания.';
    } elseif ($validFrom === '' ||
              ($validTo !== '' && $validTo < $validFrom)) {
        $message = 'Проверьте период действия расписания.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO employee_schedule
                (employee_id, weekday, start_time, end_time, valid_from, valid_to)
                VALUES (?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $masterId,
                $weekday,
                $startTime,
                $endTime,
                $validFrom,
                $validTo !== '' ? $validTo : null
            ]);

            $message = 'Расписание успешно добавлено!';
        } catch (Throwable $e) {
            $message = 'Ошибка: ' . $e->getMessage();
        }
    }
}

$schedules = $pdo->query(
    "SELECT es.*, e.last_name, e.first_name, e.middle_name
     FROM employee_schedule es
     JOIN employees e ON e.employee_id = es.employee_id
     ORDER BY e.last_name, es.weekday, es.start_time"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Графики работы</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 25px; }
        label { display: block; margin: 12px 0; }
        input, select, button { padding: 7px; }
        table { border-collapse: collapse; margin-top: 25px; }
        td, th { border: 1px solid #ccc; padding: 9px; }
    </style>
</head>
<body>
<h1>Графики работы мастеров</h1>

<?php if ($message !== ''): ?>
    <p><?= escapeHtml($message) ?></p>
<?php endif; ?>

<form method="post">
    <label>Мастер:
        <select name="master_id" required>
            <option value="">Выберите мастера</option>
            <?php foreach ($masters as $master): ?>
                <option value="<?= (int)$master['employee_id'] ?>">
                    <?= escapeHtml(
                        $master['last_name'] . ' ' .
                        $master['first_name'] . ' ' .
                        ($master['middle_name'] ?? '')
                    ) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>День недели:
        <select name="weekday" required>
            <?php foreach ($weekdays as $number => $day): ?>
                <option value="<?= $number ?>"><?= escapeHtml($day) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>Начало работы:
        <input type="time" name="start_time" required>
    </label>

    <label>Окончание работы:
        <input type="time" name="end_time" required>
    </label>

    <label>Действует с:
        <input type="date" name="valid_from" required>
    </label>

    <label>Действует до (необязательно):
        <input type="date" name="valid_to">
    </label>

    <button type="submit">Добавить расписание</button>
</form>

<h2>Существующие расписания</h2>

<table>
    <thead>
    <tr>
        <th>Мастер</th>
        <th>День</th>
        <th>Начало</th>
        <th>Окончание</th>
        <th>Действует с</th>
        <th>Действует до</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($schedules as $schedule): ?>
        <tr>
            <td>
                <?= escapeHtml(
                    $schedule['last_name'] . ' ' .
                    $schedule['first_name'] . ' ' .
                    ($schedule['middle_name'] ?? '')
                ) ?>
            </td>
            <td><?= escapeHtml($weekdays[(int)$schedule['weekday']]) ?></td>
            <td><?= escapeHtml($schedule['start_time']) ?></td>
            <td><?= escapeHtml($schedule['end_time']) ?></td>
            <td><?= escapeHtml($schedule['valid_from']) ?></td>
            <td><?= escapeHtml($schedule['valid_to'] ?? 'Бессрочно') ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<p><a href="index.php">На главную</a></p>
</body>
</html>