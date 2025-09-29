<?php
session_start();
require_once 'config.php';

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

// Получение данных текущего пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch(PDO::FETCH_ASSOC);

// Новая иерархия ролей
$role_hierarchy = [
    'Игрок' => 1,
    'Тех. поддержка' => 2,
    'Модератор' => 3,
    'Администратор' => 4,
    'Разработчик' => 5,
    'Владелец подпроекта' => 6,
    'Высшее руководство' => 7,
    'Заместитель ГР' => 8,
    'Главный Разработчик' => 9
];

// Проверка прав доступа
$delete_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
if (!in_array($current_user['role'], $delete_roles)) {
    $_SESSION['error_message'] = "У вас недостаточно прав для удаления новостей";
    header("Location: news.php");
    exit();
}

// Получение ID новости
$news_id = $_POST['news_id'] ?? null;
if (!$news_id) {
    $_SESSION['error_message'] = "Не указана новость для удаления";
    header("Location: news.php");
    exit();
}

// Проверка CSRF-токена
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    $_SESSION['error_message'] = "Ошибка безопасности: недействительный токен";
    header("Location: news.php");
    exit();
}

// Получение данных новости
$news_stmt = $pdo->prepare("SELECT n.*, u.role as author_role FROM news n LEFT JOIN users u ON n.author_id = u.id WHERE n.id = ?");
$news_stmt->execute([$news_id]);
$news = $news_stmt->fetch(PDO::FETCH_ASSOC);

if (!$news) {
    $_SESSION['error_message'] = "Новость не найдена";
    header("Location: news.php");
    exit();
}

// Проверка прав на удаление
$current_user_level = $role_hierarchy[$current_user['role']] ?? 0;
$news_author_level = $role_hierarchy[$news['author_role']] ?? 0;

// Пользователь может удалять новости авторов с уровнем ниже своего
if ($current_user_level < $news_author_level) {
    $_SESSION['error_message'] = "У вас недостаточно прав для удаления этой новости";
    header("Location: news.php");
    exit();
}

// Удаление связанных реакций
$delete_reactions_stmt = $pdo->prepare("DELETE FROM news_reactions WHERE news_id = ?");
$delete_reactions_stmt->execute([$news_id]);

// Удаление файлов новости
if (!empty($news['image']) && file_exists($news['image'])) {
    unlink($news['image']);
}

if (!empty($news['file']) && file_exists($news['file'])) {
    unlink($news['file']);
}

// Удаление новости
$delete_stmt = $pdo->prepare("DELETE FROM news WHERE id = ?");
$delete_stmt->execute([$news_id]);

$_SESSION['success_message'] = "Новость успешно удалена";
header("Location: news.php");
exit();
?>