<?php
declare(strict_types=1);

/** Shared PDO connection and queries for Task07. */
function getDatabaseConnection(): PDO
{
    $configuredPath = getenv('DB_PATH');
    $databasePath = ($configuredPath !== false && $configuredPath !== '')
        ? $configuredPath
        : __DIR__ . '/../Task06/service_station.db';

    if (!is_file($databasePath)) {
        throw new RuntimeException(
            "Database file not found: {$databasePath}. " .
            "Create it from Task06/db_init.sql first."
        );
    }

    $pdo = new PDO('sqlite:' . $databasePath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

/** Include active and dismissed mechanics to preserve historical work. */
function getMasters(PDO $pdo): array
{
    $statement = $pdo->prepare(
        "SELECT employee_id, last_name, first_name, middle_name
         FROM employees
         WHERE position = :position
         ORDER BY last_name, first_name, middle_name, employee_id"
    );
    $statement->execute([':position' => 'Мастер']);
    return $statement->fetchAll();
}

/** NULL master ID means all mechanics. */
function getPerformedServices(PDO $pdo, ?int $masterId = null): array
{
    $sql = "
        SELECT e.employee_id AS master_id, e.last_name, e.first_name, e.middle_name,
               ps.completed_at, s.service_name, ps.actual_price
        FROM performed_services AS ps
        INNER JOIN appointment_services AS aps
            ON aps.appointment_service_id = ps.appointment_service_id
        INNER JOIN appointments AS a ON a.appointment_id = aps.appointment_id
        INNER JOIN employees AS e ON e.employee_id = a.employee_id
        INNER JOIN services AS s ON s.service_id = aps.service_id
        WHERE e.position = :position
    ";
    $parameters = [':position' => 'Мастер'];

    if ($masterId !== null) {
        $sql .= " AND e.employee_id = :master_id";
        $parameters[':master_id'] = $masterId;
    }

    $sql .= "
        ORDER BY e.last_name, e.first_name, e.middle_name,
                 ps.completed_at, ps.performed_service_id
    ";

    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement->fetchAll();
}

function getEmployeeFullName(array $employee): string
{
    return trim(
        (string) $employee['last_name'] . ' ' .
        (string) $employee['first_name'] . ' ' .
        (string) ($employee['middle_name'] ?? '')
    );
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
