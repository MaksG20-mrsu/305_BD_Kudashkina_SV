<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function textLength(string $value): int
{
    $matched = preg_match_all('/./us', $value, $matches);
    return $matched === false ? strlen($value) : $matched;
}

function printTable(array $headers, array $rows): void
{
    $widths = [];
    foreach ($headers as $index => $header) {
        $widths[$index] = textLength((string) $header);
    }
    foreach ($rows as $row) {
        foreach ($row as $index => $value) {
            $widths[$index] = max($widths[$index], textLength((string) $value));
        }
    }

    $border = '+';
    foreach ($widths as $width) {
        $border .= str_repeat('-', $width + 2) . '+';
    }

    $printRow = static function (array $values) use ($widths): void {
        echo '|';
        foreach ($values as $index => $value) {
            $value = (string) $value;
            echo ' ' . $value . str_repeat(' ', $widths[$index] - textLength($value)) . ' |';
        }
        echo PHP_EOL;
    };

    echo $border . PHP_EOL;
    $printRow($headers);
    echo $border . PHP_EOL;
    foreach ($rows as $row) {
        $printRow($row);
    }
    echo $border . PHP_EOL;
}

try {
    $pdo = getDatabaseConnection();
    $masters = getMasters($pdo);

    echo "Мастера СТО (номер — ФИО):" . PHP_EOL;
    if ($masters === []) {
        echo "В базе данных нет сотрудников с должностью «Мастер»." . PHP_EOL;
        exit(0);
    }

    $masterRows = [];
    $availableMasterIds = [];
    foreach ($masters as $master) {
        $id = (int) $master['employee_id'];
        $availableMasterIds[$id] = true;
        $masterRows[] = [$id, getEmployeeFullName($master)];
    }
    printTable(['Номер мастера', 'ФИО'], $masterRows);

    $selectedMasterId = null;
    while (true) {
        echo "Введите номер мастера или нажмите Enter для всех мастеров: ";
        $input = fgets(STDIN);
        if ($input === false) {
            echo PHP_EOL . "Не удалось прочитать ввод." . PHP_EOL;
            exit(1);
        }

        $input = trim($input);
        if ($input === '') {
            break;
        }
        if (!ctype_digit($input)) {
            echo "Ошибка: введите целое положительное число из списка или нажмите Enter." . PHP_EOL;
            continue;
        }

        $candidateId = (int) $input;
        if (!isset($availableMasterIds[$candidateId])) {
            echo "Ошибка: мастера с таким номером нет в списке. Повторите ввод." . PHP_EOL;
            continue;
        }
        $selectedMasterId = $candidateId;
        break;
    }

    $services = getPerformedServices($pdo, $selectedMasterId);
    echo PHP_EOL . "Оказанные услуги" .
        ($selectedMasterId === null ? " (все мастера)" : " (мастер №{$selectedMasterId})") .
        ":" . PHP_EOL;

    $rows = [];
    foreach ($services as $service) {
        $rows[] = [
            (int) $service['master_id'],
            getEmployeeFullName($service),
            (string) $service['completed_at'],
            (string) $service['service_name'],
            number_format((float) $service['actual_price'], 2, '.', ' ')
        ];
    }

    if ($rows === []) {
        echo "Оказанных услуг не найдено." . PHP_EOL;
    } else {
        printTable(['№ мастера', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость'], $rows);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Ошибка: " . $exception->getMessage() . PHP_EOL);
    exit(1);
}
