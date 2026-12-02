<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$masters = [];
$performedServices = [];
$selectedMasterId = null;

try {
    $pdo = getDatabaseConnection();
    $masters = getMasters($pdo);
    $requestedMasterId = $_GET['master_id'] ?? '';

    if ($requestedMasterId !== '') {
        $validIds = array_map(
            static fn(array $master): int => (int) $master['employee_id'],
            $masters
        );

        if (!is_string($requestedMasterId) ||
            !ctype_digit($requestedMasterId) ||
            !in_array((int) $requestedMasterId, $validIds, true)) {
            http_response_code(400);
            $errorMessage = 'Выбран некорректный номер мастера.';
        } else {
            $selectedMasterId = (int) $requestedMasterId;
        }
    }

    if ($errorMessage === null) {
        $performedServices = getPerformedServices($pdo, $selectedMasterId);
    }
} catch (Throwable $exception) {
    http_response_code(500);
    $errorMessage = $exception->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги — автосервис</title>
    <style>
        body { margin: 0; padding: 32px 16px; color: #20252b; background: #f3f5f7; font-family: Arial, sans-serif; }
        main { max-width: 1100px; margin: 0 auto; padding: 24px; background: #fff; border-radius: 10px; }
        h1 { margin-top: 0; }
        form { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; margin-bottom: 24px; }
        label { display: grid; gap: 7px; }
        select, button { min-height: 38px; padding: 7px 10px; font-size: 15px; }
        button { cursor: pointer; border: 0; border-radius: 5px; color: #fff; background: #1769aa; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 11px 12px; border: 1px solid #d9dee3; text-align: left; }
        th { background: #eaf1f7; }
        tbody tr:nth-child(even) { background: #f8fafc; }
        .message { padding: 12px; border-radius: 5px; background: #fff2f0; color: #9c2c20; }
        .empty { color: #59636e; }
        @media (max-width: 700px) { main { padding: 16px; overflow-x: auto; } table { min-width: 650px; } }
    </style>
</head>
<body>
<main>
    <h1>Оказанные услуги автосервиса</h1>

    <?php if ($errorMessage !== null): ?>
        <p class="message"><?= escapeHtml($errorMessage) ?></p>
    <?php else: ?>
        <form method="get" action="index.php">
            <label for="master_id">
                Фильтр по мастеру
                <select name="master_id" id="master_id">
                    <option value="">Все мастера</option>
                    <?php foreach ($masters as $master): ?>
                        <option
                            value="<?= (int) $master['employee_id'] ?>"
                            <?= $selectedMasterId === (int) $master['employee_id'] ? 'selected' : '' ?>
                        >
                            <?= (int) $master['employee_id'] ?> —
                            <?= escapeHtml(getEmployeeFullName($master)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Показать</button>
        </form>

        <?php if ($performedServices === []): ?>
            <p class="empty">Оказанных услуг не найдено.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>№ мастера</th>
                        <th>ФИО</th>
                        <th>Дата работы</th>
                        <th>Услуга</th>
                        <th>Стоимость</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($performedServices as $service): ?>
                        <tr>
                            <td><?= (int) $service['master_id'] ?></td>
                            <td><?= escapeHtml(getEmployeeFullName($service)) ?></td>
                            <td><?= escapeHtml((string) $service['completed_at']) ?></td>
                            <td><?= escapeHtml((string) $service['service_name']) ?></td>
                            <td><?= number_format((float) $service['actual_price'], 2, ',', ' ') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
