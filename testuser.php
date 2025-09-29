<?php
require_once 'config.php';

// Добавление тестового пользователя (выполнить один раз)
$username = 'admin';
$password = password_hash('password123', PASSWORD_DEFAULT);
$email = 'admin@example.com';

try {
    $stmt = $pdo->prepare("INSERT INTO users (username, password, email) VALUES (?, ?, ?)");
    $stmt->execute([$username, $password, $email]);
    echo "Тестовый пользователь добавлен!";
} catch (PDOException $e) {
    echo "Ошибка: " . $e->getMessage();
}
?>