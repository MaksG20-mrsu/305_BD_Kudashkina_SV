<?php
require_once __DIR__ . '/db.php';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Автосервис</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f4f8;
            margin: 0;
            padding: 40px 20px;
        }
        main {
            max-width: 700px;
            margin: auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
        }
        a {
            display: block;
            padding: 15px;
            margin: 12px 0;
            background: #e8f1fa;
            color: #174e80;
            text-decoration: none;
            border-radius: 6px;
        }
        a:hover {
            background: #d6e8f8;
        }
    </style>
</head>
<body>
<main>
    <h1>Управление автосервисом</h1>

    <a href="masters.php">Добавление мастера и назначение услуг</a>
    <a href="schedules.php">Управление графиками работы</a>
    <a href="appointments.php">Запись клиента на услугу</a>
</main>
</body>
</html>