<?php
session_start();
require_once 'config.php';

// Проверка авторизации и прав доступа
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

// Получение данных текущего пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch(PDO::FETCH_ASSOC);

// Проверка прав доступа (только администраторы и модераторы)
$allowed_roles = ['Администратор', 'Модератор', 'Разработчик', 'Высшее руководство', 'Владелец подпроекта', 'Заместитель ГР', 'Главный Разработчик'];
if (!in_array($current_user['role'], $allowed_roles)) {
    header("Location: news.php");
    exit();
}

// Обработка формы
$errors = [];
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    // Валидация
    if (empty($title)) {
        $errors[] = 'Заголовок обязателен для заполнения';
    }
    
    if (empty($description)) {
        $errors[] = 'Описание обязательно для заполнения';
    }
    
    // Если ошибок нет, сохраняем новость
    if (empty($errors)) {
        // Обработка загрузки изображения
        $image_path = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $image = $_FILES['image'];
            
            // Проверка типа файла
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            if (in_array($image['type'], $allowed_types)) {
                // Создание уникального имени файла
                $image_ext = pathinfo($image['name'], PATHINFO_EXTENSION);
                $image_name = uniqid() . '.' . $image_ext;
                $image_path = 'uploads/news/' . $image_name;
                
                // Создание папки, если её нет
                if (!file_exists('uploads/news')) {
                    mkdir('uploads/news', 0777, true);
                }
                
                // Перемещение файла
                move_uploaded_file($image['tmp_name'], $image_path);
            }
        }
        
        // Обработка загрузки файла
        $file_path = null;
        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['file'];
            
            // Создание уникального имени файла
            $file_ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $file_name = uniqid() . '.' . $file_ext;
            $file_path = 'uploads/news_files/' . $file_name;
            
            // Создание папки, если её нет
            if (!file_exists('uploads/news_files')) {
                mkdir('uploads/news_files', 0777, true);
            }
            
            // Перемещение файла
            move_uploaded_file($file['tmp_name'], $file_path);
        }
        
        // Сохранение в базу данных
        $insert_stmt = $pdo->prepare("INSERT INTO news (title, description, image, file, author_id) VALUES (?, ?, ?, ?, ?)");
        $insert_stmt->execute([$title, $description, $image_path, $file_path, $_SESSION['user_id']]);
        
        $success_message = 'Новость успешно добавлена!';
        
        // Перенаправление на страницу новостей
        header("Location: news.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Добавить новость</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&display=swap" rel="stylesheet">
  <style>
  :root{
      --bg:#060608;
      --card: rgba(255,255,255,0.03);
      --glass-border: rgba(255,255,255,0.06);
      --muted: #bdbdbd;
      --accent1: #9b5cff; /* violet */
      --accent2: #6be0ff; /* cyan */
      --accent-glow: rgba(155,92,255,0.18);
      --radius: 16px;
      --container: 1200px;
      --success: rgba(46, 204, 113, 0.2);
      --error: rgba(231, 76, 60, 0.2);
      --like: rgba(46, 204, 113, 0.3);
      --dislike: rgba(231, 76, 60, 0.3);
    }
    *{box-sizing:border-box}
    html,body{height:100%;}
    body{
      margin:0;
      font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial;
      background: linear-gradient(180deg,var(--bg) 0%, #020204 100%);
      color:#fff;
      -webkit-font-smoothing:antialiased;
      -moz-osx-font-smoothing:grayscale;
    }
    /* Background glows */
    .bg-glow-red, .bg-glow-blue {
      position:fixed; pointer-events:none; z-index:0; filter:blur(160px); border-radius:50%;
      mix-blend-mode:screen; opacity:0.9;
    }
    .bg-glow-red{ width:540px; height:540px; left:-160px; top:-120px; background:linear-gradient(135deg, rgba(155,30,60,0.42), rgba(155,30,60,0.12)); }
    .bg-glow-blue{ width:640px; height:640px; right:-200px; bottom:-120px; background:linear-gradient(135deg, rgba(20,100,255,0.36), rgba(20,100,255,0.12)); }

    /* Page container */
    .wrap{ max-width:var(--container); margin:32px auto; padding:0 24px; position:relative; z-index:2; }

    /* Header */
    header{ display:flex; align-items:center; gap:24px; }
    .logo{ font-weight:800; font-size:20px; letter-spacing:1px; color:#f5f5f5; }
    nav{ margin-left:auto; display:flex; gap:18px; align-items:center; }
    nav a{ color:var(--muted); text-decoration:none; font-weight:500; font-size:14px; padding:8px 12px; border-radius:10px; }
    nav a:hover{ color:#fff; background:linear-gradient(90deg, rgba(255,255,255,0.03), rgba(255,255,255,0.01)); }
    nav a.active{ color:#fff; background:linear-gradient(90deg, rgba(155,92,255,0.15), rgba(107,224,255,0.1)); }

    /* Glass panel helper */
    .glass{ background:var(--card); border-radius:var(--radius); border:1px solid var(--glass-border); backdrop-filter: blur(12px); }

    /* News section */
    .news-section { margin-top: 30px; }
    .news-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
    .news-header h2 { margin: 0; font-size: 28px; font-weight: 700; }
    
    /* News grid */
    .news-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 24px; }
    
    /* News card */
    .news-card { padding: 0; overflow: hidden; transition: transform 0.3s, box-shadow 0.3s; }
    .news-card:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,0,0,0.3); }
    .news-image { width: 100%; height: 200px; object-fit: cover; }
    .news-content { padding: 20px; }
    .news-title { font-size: 18px; font-weight: 700; margin: 0 0 12px; line-height: 1.4; }
    .news-description { color: var(--muted); margin: 0 0 16px; line-height: 1.5; font-size: 14px; }
    .news-meta { display: flex; justify-content: space-between; align-items: center; margin-top: 16px; }
    .news-date { color: var(--muted); font-size: 12px; }
    .news-author { color: var(--accent1); font-size: 12px; font-weight: 600; }
    
    /* Reactions */
    .news-reactions { display: flex; gap: 12px; margin-top: 16px; }
    .reaction-btn { 
      display: flex; align-items: center; gap: 6px; 
      padding: 6px 12px; border-radius: 20px; 
      background: rgba(255,255,255,0.05); 
      border: 1px solid var(--glass-border);
      cursor: pointer;
      transition: background 0.2s;
    }
    .reaction-btn:hover { background: rgba(255,255,255,0.1); }
    .reaction-btn.like.active { background: var(--like); }
    .reaction-btn.dislike.active { background: var(--dislike); }
    .reaction-count { font-size: 12px; font-weight: 600; }
    
    /* Read more button */
    .read-more { 
      display: inline-block; 
      padding: 8px 16px; 
      background: linear-gradient(90deg, var(--accent1), var(--accent2));
      color: #0b0b0b; 
      text-decoration: none; 
      border-radius: 6px; 
      font-weight: 600; 
      font-size: 12px;
      margin-top: 12px;
    }
    
    /* Add news button */
    .add-news-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 16px;
      background: linear-gradient(90deg, var(--accent1), var(--accent2));
      color: #0b0b0b;
      text-decoration: none;
      border-radius: 8px;
      font-weight: 600;
      font-size: 14px;
    }
    
    /* Footer */
    footer{ margin-top:50px; padding:36px 0 80px; color:var(--muted); }
    .footer-grid{ display:flex; gap:24px; justify-content:space-between; align-items:flex-start }

    /* Responsiveness */
    @media(max-width:1000px){ 
      .news-grid { grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); } 
    }
    @media(max-width:768px){ 
      .news-grid { grid-template-columns: 1fr; } 
      .news-header { flex-direction: column; align-items: flex-start; gap: 16px; }
    }
    @media(max-width:560px){ 
      .wrap{ padding:0 16px; } 
      header{ flex-direction:column; align-items:flex-start; } 
      nav{ margin-left:0; margin-top:8px; } 
      .logo{ font-size:18px; } 
    }
    /* Стили из предыдущего кода, дополненные для формы */
    .form-container { max-width: 800px; margin: 0 auto; }
    .form-group { margin-bottom: 20px; }
    .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #fff; }
    .form-group input, .form-group textarea, .form-group select {
      width: 100%;
      padding: 12px 16px;
      background: rgba(255,255,255,0.03);
      border: 1px solid var(--glass-border);
      border-radius: 10px;
      color: #fff;
      font-family: inherit;
      font-size: 14px;
    }
    .form-group textarea {
      min-height: 200px;
      resize: vertical;
    }
    .form-group input:focus, .form-group textarea:focus, .form-group select:focus {
      outline: none;
      border-color: var(--accent1);
      box-shadow: 0 0 0 2px var(--accent-glow);
    }
    .file-input { margin-top: 8px; }
  </style>
</head>
<body>
  <div class="bg-glow-red"></div>
  <div class="bg-glow-blue"></div>
  
  <div class="wrap">
    <header>
      <div class="logo">BEBRIKIC</div>
      <nav>
        <a href="news.php">Новости</a>
        <a href="#projects">Проекты</a>
        <a href="#contacts">Заявки</a>
        <a href="profile.php">Аккаунт</a>
        <a href="admin.php">Админ-панель</a>
      </nav>
    </header>
    
    <section class="news-section">
      <div class="news-header">
        <h2>Добавить новость</h2>
        <a href="news.php" class="add-news-btn">← Назад к новостям</a>
      </div>
      
      <div class="glass form-container" style="padding: 24px;">
        <?php if (!empty($errors)): ?>
          <div class="message message-error" style="margin-bottom: 20px;">
            <?php foreach ($errors as $error): ?>
              <p><?php echo $error; ?></p>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        
        <?php if (!empty($success_message)): ?>
          <div class="message message-success" style="margin-bottom: 20px;">
            <?php echo $success_message; ?>
          </div>
        <?php endif; ?>
        
        <form action="news_edit.php" method="POST" enctype="multipart/form-data">
          <div class="form-group">
            <label for="title">Заголовок новости</label>
            <input type="text" id="title" name="title" required>
          </div>
          
          <div class="form-group">
            <label for="description">Описание новости</label>
            <textarea id="description" name="description" required></textarea>
          </div>
          
          <div class="form-group">
            <label for="image">Изображение (необязательно)</label>
            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/gif" class="file-input">
          </div>
          
          <div class="form-group">
            <label for="file">Прикрепленный файл (необязательно)</label>
            <input type="file" id="file" name="file" class="file-input">
          </div>
          
          <button type="submit" class="btn" style="width: 100%;">Опубликовать новость</button>
        </form>
      </div>
    </section>
    
    <footer>
        <div class="footer-grid">
        <div style="max-width:360px">
          <div style="font-weight:800;color:#fff;margin-bottom:6px">BEBRIKIC</div>
          <div style="color:var(--muted);font-size:14px">Игровой проект‑хаб. Новости, проекты и сообщество в одном месте.</div>
        </div>

        <div style="display:flex;gap:40px">
          <div>
            <div style="color:#fff;font-weight:700;margin-bottom:8px">Компания</div>
            <div style="color:var(--muted);display:flex;flex-direction:column;gap:6px">
              <a href="#" style="color:var(--muted);text-decoration:none">О нас</a>
              <a href="#" style="color:var(--muted);text-decoration:none">Команда</a>
              <a href="#" style="color:var(--muted);text-decoration:none">Контакты</a>
            </div>
          </div>

          <div>
            <div style="color:#fff;font-weight:700;margin-bottom:8px">Проекты</div>
            <div style="color:var(--muted);display:flex;flex-direction:column;gap:6px">
              <a href="#" style="color:var(--muted);text-decoration:none">Roblox</a>
              <a href="#" style="color:var(--muted);text-decoration:none">Minecraft</a>
              <a href="#" style="color:var(--muted);text-decoration:none">CRMP</a>
            </div>
          </div>
        </div>
      </div>

      <div style="margin-top:26px;color:var(--muted);font-size:13px">© 2025 BEBRIKIC — Все права защищены</div>
      <!-- Футер из предыдущего кода -->
    </footer>
  </div>
</body>
</html>