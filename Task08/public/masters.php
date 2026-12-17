<?php
require_once __DIR__ . '/db.php';

$pdo = getDatabaseConnection();
$message = '';

$services = $pdo->query(
    "SELECT service_id, service_name
     FROM services
     WHERE is_available = 1
     ORDER BY service_name"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lastName = trim($_POST['last_name'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $selectedServices = $_POST['services'] ?? [];

    if ($lastName === '' || $firstName === '' || $phone === '') {
        $message = 'Заполните фамилию, имя и телефон.';
    } elseif (!is_array($selectedServices) || count($selectedServices) === 0) {
        $message = 'Выберите хотя бы одну услугу.';
    } else {
        try {
            $validIds = array_column($services, 'service_id');

            foreach ($selectedServices as $id) {
                if (!ctype_digit((string)$id) ||
                    !in_array((int)$id, array_map('intval', $validIds), true)) {
                    throw new RuntimeException('Выбрана неизвестная услуга.');
                }
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO employees
                (last_name, first_name, middle_name, phone, email, position)
                VALUES (?, ?, ?, ?, ?, 'Мастер')"
            );

            $stmt->execute([
                $lastName,
                $firstName,
                $middleName !== '' ? $middleName : null,
                $phone,
                $email !== '' ? $email : null
            ]);

            $masterId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO master_services (master_id, service_id)
                 VALUES (?, ?)"
            );

            foreach ($selectedServices as $serviceId) {
                $stmt->execute([$masterId, (int)$serviceId]);
            }

            $pdo->commit();
            $message = 'Мастер успешно добавлен!';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = 'Ошибка: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Добавление мастера</title>
</head>
<body>
<main>
    <h1>Добавление мастера</h1>

    <?php if ($message !== ''): ?>
        <p><?= escapeHtml($message) ?></p>
    <?php endif; ?>

    <form method="post">
        <p>
            <label>Фамилия:
                <input type="text" name="last_name" required>
            </label>
        </p>

        <p>
            <label>Имя:
                <input type="text" name="first_name" required>
            </label>
        </p>

        <p>
            <label>Отчество:
                <input type="text" name="middle_name">
            </label>
        </p>

        <p>
            <label>Телефон:
                <input type="tel" name="phone" required>
            </label>
        </p>

        <p>
            <label>Email:
                <input type="email" name="email">
            </label>
        </p>

        <h3>Услуги мастера:</h3>

        <?php foreach ($services as $service): ?>
            <p>
                <label>
                    <input type="checkbox"
                           name="services[]"
                           value="<?= (int)$service['service_id'] ?>">
                    <?= escapeHtml($service['service_name']) ?>
                </label>
            </p>
        <?php endforeach; ?>

        <button type="submit">Добавить мастера</button>
    </form>

    <p><a href="index.php">На главную</a></p>
</main>
</body>
</html>