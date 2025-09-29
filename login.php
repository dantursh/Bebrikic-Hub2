<?php
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    
    try {
        // Поиск пользователя в базе данных
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && password_verify($password, $user['password'])) {
            // Успешный вход
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            
            // Перенаправление на защищенную страницу
            header("Location: profile.php");
            exit();
        } else {
            // Неверные учетные данные
            echo "Неверный логин или пароль!";
        }
    } catch (PDOException $e) {
        die("Ошибка входа: " . $e->getMessage());
    }
}
?>