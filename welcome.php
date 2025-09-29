<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

require_once 'config.php';

// Получение информации о пользователе
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добро пожаловать</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .welcome-container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .logout-btn {
            background: #dc3545;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <div class="welcome-container">
        <h1>Добро пожаловать, <?php echo htmlspecialchars($user['username']); ?>!</h1>
        <p>Вы успешно вошли в систему.</p>
        <p>Ваш email: <?php echo htmlspecialchars($user['email'] ?? 'Не указан'); ?></p>
        <p>Дата регистрации: <?php echo $user['created_at']; ?></p>
        
        <form action="logout.php" method="POST">
            <button type="submit" class="logout-btn">Выйти</button>
        </form>
    </div>
</body>
</html>