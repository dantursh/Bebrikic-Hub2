<?php
session_start();

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

require_once 'config.php';

// Получение данных пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Обработка формы обновления профиля
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $description = trim($_POST['description']);
    $role = trim($_POST['role']);
    
    // Обработка загрузки аватара
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $avatar = $_FILES['avatar'];
        
        // Проверка типа файла
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        if (in_array($avatar['type'], $allowed_types)) {
            // Создание уникального имени файла
            $avatar_ext = pathinfo($avatar['name'], PATHINFO_EXTENSION);
            $avatar_name = uniqid() . '.' . $avatar_ext;
            $avatar_path = 'uploads/avatars/' . $avatar_name;
            
            // Создание папки, если её нет
            if (!file_exists('uploads/avatars')) {
                mkdir('uploads/avatars', 0777, true);
            }
            
            // Загрузка и изменение размера изображения
            list($width, $height) = getimagesize($avatar['tmp_name']);
            $new_width = 200;
            $new_height = 200;
            
            // Создание изображения в зависимости от типа
            switch ($avatar['type']) {
                case 'image/jpeg':
                    $source = imagecreatefromjpeg($avatar['tmp_name']);
                    break;
                case 'image/png':
                    $source = imagecreatefrompng($avatar['tmp_name']);
                    break;
                case 'image/gif':
                    $source = imagecreatefromgif($avatar['tmp_name']);
                    break;
            }
            
            // Создание нового изображения
            $thumb = imagecreatetruecolor($new_width, $new_height);
            
            // Прозрачность для PNG и GIF
            if ($avatar['type'] == 'image/png' || $avatar['type'] == 'image/gif') {
                imagecolortransparent($thumb, imagecolorallocatealpha($thumb, 0, 0, 0, 127));
                imagealphablending($thumb, false);
                imagesavealpha($thumb, true);
            }
            
            // Изменение размера
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
            
            // Сохранение
            switch ($avatar['type']) {
                case 'image/jpeg':
                    imagejpeg($thumb, $avatar_path, 90);
                    break;
                case 'image/png':
                    imagepng($thumb, $avatar_path);
                    break;
                case 'image/gif':
                    imagegif($thumb, $avatar_path);
                    break;
            }
            
            // Очистка памяти
            imagedestroy($source);
            imagedestroy($thumb);
            
            // Удаление старого аватара, если он существует
            if (!empty($user['avatar']) && file_exists($user['avatar'])) {
                unlink($user['avatar']);
            }
            
            // Сохранение пути к аватару в базе данных
            $update_avatar_stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $update_avatar_stmt->execute([$avatar_path, $_SESSION['user_id']]);
        }
    }
    
    // Обновление описания и роли
    $update_stmt = $pdo->prepare("UPDATE users SET description = ? WHERE id = ?");
    $update_stmt->execute([$description, $_SESSION['user_id']]);
    
    // Перенаправление для обновления данных на странице
    header("Location: profile.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Профиль</title>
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

    /* Profile section */
    .profile-section { margin-top: 30px; }
    .profile-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    
    .profile-card { padding: 28px; }
    .profile-header { display: flex; align-items: center; gap: 20px; margin-bottom: 24px; }
    .avatar-container { position: relative; }
    .avatar { width: 100px; height: 100px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(255,255,255,0.1); }
    .user-info h2 { margin: 0; font-size: 24px; font-weight: 700; }
    .user-info .role { color: var(--accent1); font-weight: 600; margin: 4px 0; }
    .user-info .joined { color: var(--muted); font-size: 14px; }
    
    .description { 
      background: rgba(255,255,255,0.02); 
      padding: 16px; 
      border-radius: 12px; 
      margin-top: 16px; 
      color: var(--muted);
      line-height: 1.6;
    }
    
    .stats-grid { 
      display: grid; 
      grid-template-columns: repeat(3, 1fr); 
      gap: 14px; 
      margin-top: 20px;
    }
    .stat-item { 
      text-align: center; 
      padding: 12px; 
      border-radius: 10px;
      background: rgba(255,255,255,0.02);
    }
    .stat-value { font-size: 20px; font-weight: 700; margin-bottom: 4px; }
    .stat-label { font-size: 12px; color: var(--muted); }
    
    /* Form elements */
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
      min-height: 120px;
      resize: vertical;
    }
    .form-group input:focus, .form-group textarea:focus, .form-group select:focus {
      outline: none;
      border-color: var(--accent1);
      box-shadow: 0 0 0 2px var(--accent-glow);
    }
    
    .btn {
      display: inline-block;
      padding: 12px 24px;
      border-radius: 10px;
      font-weight: 600;
      text-decoration: none;
      background: linear-gradient(90deg, var(--accent1), var(--accent2));
      color: #0b0b0b;
      border: none;
      cursor: pointer;
      font-family: inherit;
      font-size: 14px;
      transition: transform 0.2s, box-shadow 0.2s;
    }
    .btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px var(--accent-glow);
    }
    .btn-secondary {
      background: rgba(255,255,255,0.05);
      color: #fff;
      border: 1px solid var(--glass-border);
    }
    .btn-secondary:hover {
      background: rgba(255,255,255,0.1);
      box-shadow: 0 6px 20px rgba(0,0,0,0.2);
    }
    
    .avatar-upload {
      display: flex;
      align-items: center;
      gap: 16px;
      margin-bottom: 20px;
    }
    .avatar-preview {
      width: 80px;
      height: 80px;
      border-radius: 50%;
      object-fit: cover;
      border: 2px solid var(--glass-border);
    }
    
    /* Footer */
    footer{ margin-top:50px; padding:36px 0 80px; color:var(--muted); }
    .footer-grid{ display:flex; gap:24px; justify-content:space-between; align-items:flex-start }

    /* Responsiveness */
    @media(max-width:1000px){ 
      .profile-grid { grid-template-columns: 1fr; } 
      .stats-grid { grid-template-columns: repeat(2, 1fr); } 
    }
    @media(max-width:560px){ 
      .wrap{ padding:0 16px; } 
      header{ flex-direction:column; align-items:flex-start; } 
      nav{ margin-left:0; margin-top:8px; } 
      .logo{ font-size:18px; } 
      .profile-header { flex-direction: column; text-align: center; }
      .stats-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
  <div class="bg-glow-red"></div>
  <div class="bg-glow-blue"></div>
  
  <div class="wrap">
    <header>
      <div class="logo">BEBRIKIC</div>
      <nav>
        <a href="index.html">Главная</a>
        <a href="news.php">Новости</a>
        <a href="#projects">Проекты</a>
        <a href="#contacts">Заявки</a>
        <a href="admin.php">Админ-панель</a>
        
      </nav>
    </header>
    
    <section class="profile-section">
      <div class="profile-grid">
        <!-- Левая колонка - информация о профиле -->
        <div class="glass profile-card">
          <div class="profile-header">
            <div class="avatar-container">
              <img src="<?php echo !empty($user['avatar']) ? $user['avatar'] : 'https://via.placeholder.com/100?text=' . substr($user['username'], 0, 1); ?>" 
                   alt="Аватар" class="avatar">
            </div>
            <div class="user-info">
              <h2><?php echo htmlspecialchars($user['username']); ?></h2>
              <div class="role"><?php echo !empty($user['role']) ? htmlspecialchars($user['role']) : 'Игрок'; ?></div>
              <div class="joined">Зарегистрирован: <?php echo date('d.m.Y', strtotime($user['created_at'])); ?></div>
            </div>
          </div>
          
          <div class="description">
            <?php echo !empty($user['description']) ? nl2br(htmlspecialchars($user['description'])) : 'Расскажите о себе в настройках профиля...'; ?>
          </div>
          
          <!-- Блок уведомлений -->
<div class="glass" style="margin-top: 24px; padding: 20px;">
    <h3 style="margin-top: 0;">Уведомления</h3>
    
    <?php
    // Получение уведомлений пользователя
    $notifications_stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $notifications_stmt->execute([$_SESSION['user_id']]);
    $notifications = $notifications_stmt->fetchAll(PDO::FETCH_ASSOC);
    ?>
    
    <?php if (count($notifications) > 0): ?>
        <div class="notifications-list">
            <?php foreach ($notifications as $notification): ?>
                <div class="notification-item <?php echo $notification['is_read'] ? 'read' : 'unread'; ?>" 
                     style="padding: 12px; border-bottom: 1px solid var(--glass-border);">
                    <div style="display: flex; justify-content: space-between; align-items: start;">
                        <div>
                            <strong><?php echo htmlspecialchars($notification['title']); ?></strong>
                            <p style="margin: 8px 0 0; color: var(--muted);"><?php echo htmlspecialchars($notification['message']); ?></p>
                        </div>
                        <span style="font-size: 12px; color: var(--muted);">
                            <?php echo date('d.m.Y H:i', strtotime($notification['created_at'])); ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="color: var(--muted); text-align: center;">У вас пока нет уведомлений</p>
    <?php endif; ?>
</div>
          
          <div class="stats-grid">
            <div class="stat-item">
              <div class="stat-value">24</div>
              <div class="stat-label">Часов в игре</div>
            </div>
            <div class="stat-item">
              <div class="stat-value">5</div>
              <div class="stat-label">Друзей</div>
            </div>
            <div class="stat-item">
              <div class="stat-value">3</div>
              <div class="stat-label">Проекта</div>
            </div>
          </div>
        </div>
        
        <!-- Правая колонка - настройки профиля -->
        <div class="glass profile-card">
          <h3 style="margin-top: 0;">Настройки профиля</h3>
          
          <form action="profile.php" method="POST" enctype="multipart/form-data">
            <div class="avatar-upload">
              <img src="<?php echo !empty($user['avatar']) ? $user['avatar'] : 'https://via.placeholder.com/80?text=' . substr($user['username'], 0, 1); ?>" 
                   alt="Аватар" class="avatar-preview" id="avatarPreview">
              <div>
                <label for="avatar" class="btn btn-secondary">Изменить аватар</label>
                <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/gif" style="display: none;" onchange="previewAvatar(this)">
                <div style="font-size: 12px; color: var(--muted); margin-top: 8px;">JPG, PNG или GIF. Макс. 5MB</div>
              </div>
            </div>
            
            
            
            <div class="form-group">
              <label for="description">Описание профиля</label>
              <textarea id="description" name="description" placeholder="Расскажите о себе..."><?php echo !empty($user['description']) ? htmlspecialchars($user['description']) : ''; ?></textarea>
            </div>
            
            <button type="submit" class="btn">Сохранить изменения</button>
          </form>
          
          <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--glass-border);">
            <a href="logout.php" class="btn btn-secondary" style="width: 100%; text-align: center;">Выйти из аккаунта</a>
          </div>
        </div>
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
    </footer>
  </div>

  <script>
    function previewAvatar(input) {
      if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
          document.getElementById('avatarPreview').src = e.target.result;
        }
        reader.readAsDataURL(input.files[0]);
      }
    }
  </script>
</body>
</html>