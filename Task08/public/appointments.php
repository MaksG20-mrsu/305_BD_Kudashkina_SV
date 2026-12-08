<?php
require_once __DIR__ . '/db.php';

$pdo = getDatabaseConnection();

function getAvailableSlots(
    PDO $pdo,
    int $masterId,
    int $serviceId,
    string $date
): array {
    $checkMaster = $pdo->prepare(
        "SELECT COUNT(*)
         FROM employees e
         JOIN master_services ms ON ms.master_id = e.employee_id
         JOIN services s ON s.service_id = ms.service_id
         WHERE e.employee_id = ?
           AND e.position = 'Мастер'
           AND e.dismissed_at IS NULL
           AND ms.service_id = ?
           AND s.is_available = 1"
    );
    $checkMaster->execute([$masterId, $serviceId]);

    if (!(int)$checkMaster->fetchColumn()) {
        return [];
    }

    $serviceStmt = $pdo->prepare(
        "SELECT duration_minutes
         FROM services
         WHERE service_id = ? AND is_available = 1"
    );
    $serviceStmt->execute([$serviceId]);
    $service = $serviceStmt->fetch();

    if (!$service) {
        return [];
    }

    $duration = (int)$service['duration_minutes'];
    $weekday = (int)(new DateTimeImmutable($date))->format('w');

    $scheduleStmt = $pdo->prepare(
        "SELECT start_time, end_time
         FROM employee_schedule
         WHERE employee_id = ?
           AND weekday = ?
           AND valid_from <= ?
           AND (valid_to IS NULL OR valid_to >= ?)
         ORDER BY start_time"
    );
    $scheduleStmt->execute([$masterId, $weekday, $date, $date]);
    $schedules = $scheduleStmt->fetchAll();

    $exceptionStmt = $pdo->prepare(
        "SELECT start_time, end_time
         FROM schedule_exceptions
         WHERE employee_id = ? AND exception_date = ?"
    );
    $exceptionStmt->execute([$masterId, $date]);
    $exception = $exceptionStmt->fetch();

    if ($exception) {
        if ($exception['start_time'] === null) {
            return [];
        }

        $schedules = [[
            'start_time' => $exception['start_time'],
            'end_time' => $exception['end_time']
        ]];
    }

    $bookingsStmt = $pdo->prepare(
        "SELECT starts_at, ends_at
         FROM appointments
         WHERE employee_id = ?
           AND date(starts_at) = ?
           AND status <> 'Отменена'"
    );
    $bookingsStmt->execute([$masterId, $date]);
    $bookings = $bookingsStmt->fetchAll();

    $slots = [];

    foreach ($schedules as $schedule) {
        $start = new DateTimeImmutable($date . ' ' . $schedule['start_time']);
        $end = new DateTimeImmutable($date . ' ' . $schedule['end_time']);

        for (
            $time = $start;
            $time->modify("+{$duration} minutes") <= $end;
            $time = $time->modify('+30 minutes')
        ) {
            $slotEnd = $time->modify("+{$duration} minutes");

            if ($time < new DateTimeImmutable()) {
                continue;
            }

            $busy = false;

            foreach ($bookings as $booking) {
                $bookingStart = new DateTimeImmutable($booking['starts_at']);
                $bookingEnd = new DateTimeImmutable($booking['ends_at']);

                if ($time < $bookingEnd && $slotEnd > $bookingStart) {
                    $busy = true;
                    break;
                }
            }

            if (!$busy) {
                $slots[] = $time->format('H:i');
            }
        }
    }

    return array_values(array_unique($slots));
}

// AJAX: получить мастеров для выбранной услуги.
if (isset($_GET['mode']) && $_GET['mode'] === 'masters') {
    header('Content-Type: application/json; charset=utf-8');

    $serviceId = (int)($_GET['service_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT e.employee_id, e.last_name, e.first_name, e.middle_name
         FROM employees e
         JOIN master_services ms ON ms.master_id = e.employee_id
         WHERE ms.service_id = ?
           AND e.position = 'Мастер'
           AND e.dismissed_at IS NULL
         ORDER BY e.last_name, e.first_name"
    );

    $stmt->execute([$serviceId]);
    echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}

// AJAX: получить свободное время.
if (isset($_GET['mode']) && $_GET['mode'] === 'slots') {
    header('Content-Type: application/json; charset=utf-8');

    $masterId = (int)($_GET['master_id'] ?? 0);
    $serviceId = (int)($_GET['service_id'] ?? 0);
    $date = $_GET['date'] ?? '';

    if (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
        !checkdate(
            (int)substr($date, 5, 2),
            (int)substr($date, 8, 2),
            (int)substr($date, 0, 4)
        ) ||
        $date < date('Y-m-d')
    ) {
        echo json_encode([]);
        exit;
    }

    echo json_encode(
        getAvailableSlots($pdo, $masterId, $serviceId, $date),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

$message = '';

$services = $pdo->query(
    "SELECT service_id, service_name, duration_minutes, price
     FROM services
     WHERE is_available = 1
     ORDER BY service_name"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerName = trim($_POST['customer_name'] ?? '');
    $customerPhone = trim($_POST['customer_phone'] ?? '');
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $masterId = (int)($_POST['master_id'] ?? 0);
    $date = $_POST['date'] ?? '';
    $time = $_POST['time'] ?? '';

    $validDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) &&
        checkdate(
            (int)substr($date, 5, 2),
            (int)substr($date, 8, 2),
            (int)substr($date, 0, 4)
        );

    if ($customerName === '' || $customerPhone === '') {
        $message = 'Заполните имя и телефон клиента.';
    } elseif (!$validDate || $date < date('Y-m-d')) {
        $message = 'Выберите корректную дату.';
    } elseif (!preg_match('/^\d{2}:\d{2}$/', $time)) {
        $message = 'Выберите время записи.';
    } else {
        try {
            $availableSlots = getAvailableSlots(
                $pdo,
                $masterId,
                $serviceId,
                $date
            );

            if (!in_array($time, $availableSlots, true)) {
                throw new RuntimeException(
                    'Это время уже недоступно. Обновите список свободного времени.'
                );
            }

            $serviceStmt = $pdo->prepare(
                "SELECT price, duration_minutes
                 FROM services
                 WHERE service_id = ? AND is_available = 1"
            );
            $serviceStmt->execute([$serviceId]);
            $service = $serviceStmt->fetch();

            if (!$service) {
                throw new RuntimeException('Услуга не найдена.');
            }

            $start = new DateTimeImmutable($date . ' ' . $time);
            $end = $start->modify(
                '+' . (int)$service['duration_minutes'] . ' minutes'
            );

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO appointments
                (employee_id, customer_name, customer_phone,
                 starts_at, ends_at, status)
                 VALUES (?, ?, ?, ?, ?, 'Запланирована')"
            );

            $stmt->execute([
                $masterId,
                $customerName,
                $customerPhone,
                $start->format('Y-m-d H:i:s'),
                $end->format('Y-m-d H:i:s')
            ]);

            $appointmentId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO appointment_services
                (appointment_id, service_id, price_at_booking, duration_at_booking)
                VALUES (?, ?, ?, ?)"
            );

            $stmt->execute([
                $appointmentId,
                $serviceId,
                $service['price'],
                $service['duration_minutes']
            ]);

            $pdo->commit();

            $message = 'Запись успешно создана! Номер записи: ' . $appointmentId;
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
    <title>Запись клиента</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f4f8;
            padding: 25px;
        }
        main {
            max-width: 650px;
            margin: auto;
            padding: 25px;
            background: white;
            border-radius: 10px;
        }
        label {
            display: block;
            margin: 16px 0;
        }
        input, select, button {
            display: block;
            box-sizing: border-box;
            width: 100%;
            padding: 10px;
            margin-top: 6px;
        }
        button {
            background: #1769aa;
            color: white;
            border: 0;
            cursor: pointer;
        }
        .message {
            padding: 12px;
            background: #e8f1fa;
            border-radius: 5px;
        }
    </style>
</head>
<body>
<main>
    <h1>Запись клиента на услугу</h1>

    <?php if ($message !== ''): ?>
        <p class="message"><?= escapeHtml($message) ?></p>
    <?php endif; ?>

    <form method="post" id="appointmentForm">
        <label>Имя клиента:
            <input type="text" name="customer_name" required>
        </label>

        <label>Телефон:
            <input type="tel" name="customer_phone" required>
        </label>

        <label>Услуга:
            <select name="service_id" id="service" required>
                <option value="">Сначала выберите услугу</option>
                <?php foreach ($services as $service): ?>
                    <option value="<?= (int)$service['service_id'] ?>">
                        <?= escapeHtml($service['service_name']) ?>
                        — <?= (int)$service['duration_minutes'] ?> мин.
                        — <?= escapeHtml($service['price']) ?> руб.
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Мастер:
            <select name="master_id" id="master" required disabled>
                <option value="">Сначала выберите услугу</option>
            </select>
        </label>

        <label>Дата:
            <input type="date"
                   name="date"
                   id="date"
                   min="<?= date('Y-m-d') ?>"
                   required>
        </label>

        <label>Свободное время:
            <select name="time" id="time" required disabled>
                <option value="">Сначала выберите мастера и дату</option>
            </select>
        </label>

        <button type="submit">Создать запись</button>
    </form>

    <p><a href="index.php">На главную</a></p>
</main>

<script>
const serviceSelect = document.getElementById('service');
const masterSelect = document.getElementById('master');
const dateInput = document.getElementById('date');
const timeSelect = document.getElementById('time');

serviceSelect.addEventListener('change', async function () {
    masterSelect.innerHTML = '<option value="">Загрузка...</option>';
    masterSelect.disabled = true;
    timeSelect.innerHTML = '<option value="">Сначала выберите мастера и дату</option>';
    timeSelect.disabled = true;

    if (!this.value) {
        masterSelect.innerHTML = '<option value="">Сначала выберите услугу</option>';
        return;
    }

    try {
        const response = await fetch(
            'appointments.php?mode=masters&service_id=' +
            encodeURIComponent(this.value)
        );

        const masters = await response.json();

        masterSelect.innerHTML = '<option value="">Выберите мастера</option>';

        masters.forEach(master => {
            const option = document.createElement('option');
            option.value = master.employee_id;
            option.textContent =
                master.last_name + ' ' +
                master.first_name + ' ' +
                (master.middle_name || '');
            masterSelect.appendChild(option);
        });

        masterSelect.disabled = masters.length === 0;

        if (masters.length === 0) {
            masterSelect.innerHTML =
                '<option value="">Для этой услуги нет мастеров</option>';
        }
    } catch (error) {
        masterSelect.innerHTML =
            '<option value="">Не удалось загрузить мастеров</option>';
    }
});

async function loadSlots() {
    timeSelect.innerHTML = '<option value="">Загрузка...</option>';
    timeSelect.disabled = true;

    if (!serviceSelect.value || !masterSelect.value || !dateInput.value) {
        timeSelect.innerHTML =
            '<option value="">Выберите услугу, мастера и дату</option>';
        return;
    }

    try {
        const params = new URLSearchParams({
            mode: 'slots',
            service_id: serviceSelect.value,
            master_id: masterSelect.value,
            date: dateInput.value
        });

        const response = await fetch('appointments.php?' + params);
        const slots = await response.json();

        timeSelect.innerHTML = '<option value="">Выберите время</option>';

        slots.forEach(slot => {
            const option = document.createElement('option');
            option.value = slot;
            option.textContent = slot;
            timeSelect.appendChild(option);
        });

        timeSelect.disabled = slots.length === 0;

        if (slots.length === 0) {
            timeSelect.innerHTML =
                '<option value="">Свободного времени нет</option>';
        }
    } catch (error) {
        timeSelect.innerHTML =
            '<option value="">Не удалось загрузить время</option>';
    }
}

masterSelect.addEventListener('change', loadSlots);
dateInput.addEventListener('change', loadSlots);
</script>
</body>
</html>