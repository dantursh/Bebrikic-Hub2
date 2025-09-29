<?php
session_start();
require_once 'config.php';

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Необходима авторизация']);
    exit();
}

// Проверка метода запроса
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Неверный метод запроса']);
    exit();
}

// Получение данных из запроса
$news_id = $_POST['news_id'] ?? null;
$reaction = $_POST['reaction'] ?? null;

// Валидация данных
if (!$news_id || !$reaction || !in_array($reaction, ['like', 'dislike'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Неверные данные']);
    exit();
}

// Проверка существования новости
$news_stmt = $pdo->prepare("SELECT id FROM news WHERE id = ?");
$news_stmt->execute([$news_id]);
if (!$news_stmt->fetch()) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Новость не найдена']);
    exit();
}

// Проверка, есть ли уже реакция от пользователя
$existing_reaction_stmt = $pdo->prepare("SELECT reaction FROM news_reactions WHERE news_id = ? AND user_id = ?");
$existing_reaction_stmt->execute([$news_id, $_SESSION['user_id']]);
$existing_reaction = $existing_reaction_stmt->fetch();

if ($existing_reaction) {
    if ($existing_reaction['reaction'] === $reaction) {
        // Удаление реакции, если пользователь нажал на ту же кнопку
        $delete_stmt = $pdo->prepare("DELETE FROM news_reactions WHERE news_id = ? AND user_id = ?");
        $delete_stmt->execute([$news_id, $_SESSION['user_id']]);
    } else {
        // Изменение реакции, если пользователь выбрал другую
        $update_stmt = $pdo->prepare("UPDATE news_reactions SET reaction = ? WHERE news_id = ? AND user_id = ?");
        $update_stmt->execute([$reaction, $news_id, $_SESSION['user_id']]);
    }
} else {
    // Добавление новой реакции
    $insert_stmt = $pdo->prepare("INSERT INTO news_reactions (news_id, user_id, reaction) VALUES (?, ?, ?)");
    $insert_stmt->execute([$news_id, $_SESSION['user_id'], $reaction]);
}

// Получение обновленного количества реакций
$likes_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM news_reactions WHERE news_id = ? AND reaction = 'like'");
$likes_stmt->execute([$news_id]);
$likes = $likes_stmt->fetch()['count'];

$dislikes_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM news_reactions WHERE news_id = ? AND reaction = 'dislike'");
$dislikes_stmt->execute([$news_id]);
$dislikes = $dislikes_stmt->fetch()['count'];

// Возврат результата
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'likes' => $likes,
    'dislikes' => $dislikes
]);
exit();