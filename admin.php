<?php
session_start();
require_once 'config.php';

// Проверка авторизации и прав администратора
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

require_once 'config.php';

// Получение данных текущего пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch(PDO::FETCH_ASSOC);

// Проверка прав доступа (администраторы, модераторы и разработчики)
$allowed_roles = ['Администратор', 'Модератор', 'Разработчик', 'Тех. Поддержка', 'Высшее руководство', 'Владелец подпроекта', 'Заместитель ГР', 'Главный Разработчик'];
if (!in_array($current_user['role'], $allowed_roles)) {
    header("Location: profile.php");
    exit();
}

// Получение списка всех пользователей
$users_stmt = $pdo->prepare("SELECT id, username, email, role, created_at, avatar, description FROM users ORDER BY created_at DESC");
$users_stmt->execute();
$users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Определение иерархии ролей для проверки прав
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

// Обработка действий администратора
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $user_id = $_POST['user_id'] ?? '';
    
    // Получение данных о целевом пользователе
    $target_user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $target_user_stmt->execute([$user_id]);
    $target_user = $target_user_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Проверка прав на выполнение действия
    $can_edit = true;
    $error_message = '';
    
    // Проверка иерархии ролей
    $current_user_level = $role_hierarchy[$current_user['role']] ?? 0;
    $target_user_level = $role_hierarchy[$target_user['role']] ?? 0;
    $new_role_level = $role_hierarchy[$_POST['role']] ?? 0;
    
    // Администратор не может редактировать пользователей с ролью выше или равной своей
    if ($current_user_level <= $target_user_level && $current_user['id'] != $target_user['id']) {
        $can_edit = false;
        $error_message = "Вы не можете редактировать пользователей с ролью равной или выше вашей";
    }
    
    // Проверка, что новая роль не выше текущей роли пользователя
    if ($new_role_level > $current_user_level) {
        $can_edit = false;
        $error_message = "Вы не можете назначать роль выше вашей текущей роли";
    }
    
    // Нельзя изменять свою собственную роль
    if ($user_id == $current_user['id'] && isset($_POST['role']) && $_POST['role'] !== $current_user['role']) {
        $can_edit = false;
        $error_message = "Вы не можете изменить свою собственную роль";
    }
    
    if ($can_edit) {
        switch ($action) {
            case 'update_user':
                $username = trim($_POST['username']);
                $email = trim($_POST['email']);
                $role = trim($_POST['role']);
                $description = trim($_POST['description']);
                
                // Обновление данных пользователя
                $update_stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, role = ?, description = ? WHERE id = ?");
                $update_stmt->execute([$username, $email, $role, $description, $user_id]);
                
                // Обработка смены пароля
                if (!empty($_POST['password'])) {
                    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                    $password_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $password_stmt->execute([$password, $user_id]);
                }
                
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
                            default:
                                $source = null;
                        }
                        
                        if ($source) {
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
                            if (!empty($target_user['avatar']) && file_exists($target_user['avatar'])) {
                                unlink($target_user['avatar']);
                            }
                            
                            // Сохранение пути к аватару в базе данных
                            $update_avatar_stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                            $update_avatar_stmt->execute([$avatar_path, $user_id]);
                        }
                    }
                }
                
                $success_message = "Данные пользователя успешно обновлены";
                break;
                
            case 'delete_user':
                // Нельзя удалить самого себя
                if ($user_id == $current_user['id']) {
                    $error_message = "Вы не можете удалить свой собственный аккаунт";
                    break;
                }
                
                // Удаление пользователя
                $delete_stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $delete_stmt->execute([$user_id]);
                
                // Удаление аватара, если он существует
                if (!empty($target_user['avatar']) && file_exists($target_user['avatar'])) {
                    unlink($target_user['avatar']);
                }
                
                $success_message = "Пользователь успешно удален";
                break;
        }
        
        // Обновление списка пользователей после изменений
        $users_stmt->execute();
        $users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Определение доступных ролей для редактирования в зависимости от прав текущего пользователя
$available_roles = ['Игрок'];
$current_user_level = $role_hierarchy[$current_user['role']] ?? 0;

if ($current_user_level >= $role_hierarchy['Тех. Поддержка']) {
    $available_roles[] = 'Тех. поддержка';
}

if ($current_user_level >= $role_hierarchy['Модератор']) {
    $available_roles[] = 'Модератор';
}

if ($current_user_level >= $role_hierarchy['Администратор']) {
    $available_roles[] = 'Администратор';
}

if ($current_user_level >= $role_hierarchy['Разработчик']) {
    $available_roles[] = 'Разработчик';
}

if ($current_user_level >= $role_hierarchy['Владелец подпроекта']) {
    $available_roles[] = 'Владелец подпроекта';
}

if ($current_user_level >= $role_hierarchy['Высшее руководство']) {
    $available_roles[] = 'Высшее руководство';
}

if ($current_user_level >= $role_hierarchy['Заместитель ГР']) {
    $available_roles[] = 'Заместитель ГР';
}

if ($current_user_level >= $role_hierarchy['Главный Разработчик']) {
    $available_roles[] = 'Главный Разработчик';
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Админ-панель</title>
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

    /* Admin section */
    .admin-section { margin-top: 30px; }
    .admin-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 24px; }
    
    .admin-card { padding: 28px; }
    .admin-header { display: flex; align-items: center; gap: 20px; margin-bottom: 24px; }
    .admin-info h2 { margin: 0; font-size: 24px; font-weight: 700; }
    .admin-info .role { color: var(--accent1); font-weight: 600; margin: 4px 0; }
    
    /* User list */
    .user-list { max-height: 600px; overflow-y: auto; }
    .user-item { 
      padding: 16px; 
      border-bottom: 1px solid var(--glass-border); 
      cursor: pointer;
      transition: background 0.2s;
    }
    .user-item:hover { background: rgba(255,255,255,0.05); }
    .user-item.selected { background: rgba(155,92,255,0.1); }
    .user-item:last-child { border-bottom: none; }
    .user-avatar { 
      width: 40px; 
      height: 40px; 
      border-radius: 50%; 
      object-fit: cover; 
      margin-right: 12px;
      vertical-align: middle;
    }
    .user-details { display: inline-block; vertical-align: middle; }
    .user-name { font-weight: 600; margin: 0; }
    .user-role { 
      font-size: 12px; 
      color: var(--muted); 
      margin: 4px 0 0; 
      display: inline-block;
      padding: 2px 8px;
      border-radius: 10px;
      background: rgba(255,255,255,0.05);
    }
    .user-email { font-size: 12px; color: var(--muted); margin: 4px 0 0; }
    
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
    .btn-danger {
      background: rgba(231, 76, 60, 0.2);
      color: #e74c3c;
    }
    .btn-danger:hover {
      background: rgba(231, 76, 60, 0.3);
      box-shadow: 0 6px 20px rgba(231, 76, 60, 0.2);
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
    
    /* Messages */
    .message {
      padding: 12px 16px;
      border-radius: 10px;
      margin-bottom: 20px;
      font-weight: 500;
    }
    .message-success {
      background: var(--success);
      color: #2ecc71;
    }
    .message-error {
      background: var(--error);
      color: #e74c3c;
    }
    
    /* Admin navigation */
    .admin-nav {
      display: flex;
      gap: 10px;
      margin-bottom: 20px;
      flex-wrap: wrap;
    }
    .admin-nav a {
      padding: 10px 16px;
      background: rgba(255,255,255,0.05);
      border-radius: 8px;
      text-decoration: none;
      color: var(--muted);
      transition: all 0.2s;
    }
    .admin-nav a:hover, .admin-nav a.active {
      background: linear-gradient(90deg, rgba(155,92,255,0.15), rgba(107,224,255,0.1));
      color: #fff;
    }
    
    /* Footer */
    footer{ margin-top:50px; padding:36px 0 80px; color:var(--muted); }
    .footer-grid{ display:flex; gap:24px; justify-content:space-between; align-items:flex-start }

    /* Responsiveness */
    @media(max-width:1000px){ 
      .admin-grid { grid-template-columns: 1fr; } 
    }
    @media(max-width:560px){ 
      .wrap{ padding:0 16px; } 
      header{ flex-direction:column; align-items:flex-start; } 
      nav{ margin-left:0; margin-top:8px; } 
      .logo{ font-size:18px; } 
      .admin-nav { flex-direction: column; }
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
        <a href="applications.php">Заявки</a>
        <a href="profile.php">Аккаунт</a>
      </nav>
    </header>
    
    <section class="admin-section">
      <div class="glass admin-card">
        <div class="admin-header">
          <div class="admin-info">
            <h2>Админ-панель</h2>
            <div class="role"><?php echo htmlspecialchars($current_user['role']); ?> (Уровень: <?php echo $current_user_level; ?>)</div>
          </div>
        </div>
        
        <!-- Навигация по админ-панели -->
        <div class="admin-nav">
          <a href="admin.php" class="active">Пользователи</a>
          <a href="admin_categories.php">Категории заявок</a>
        </div>
        
        <p style="color: var(--muted); margin-bottom: 20px;">
          Управление пользователями системы. Выберите пользователя из списка для редактирования.
          <br><strong>Ваш уровень прав:</strong> <?php echo $current_user_level; ?> из 9
        </p>
        
        <div class="user-list">
          <?php foreach ($users as $user): ?>
            <div class="user-item glass" onclick="selectUser(<?php echo $user['id']; ?>)">
              <img src="<?php echo !empty($user['avatar']) ? $user['avatar'] : 'https://via.placeholder.com/40?text=' . substr($user['username'], 0, 1); ?>" 
                   alt="Аватар" class="user-avatar">
              <div class="user-details">
                <div class="user-name"><?php echo htmlspecialchars($user['username']); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($user['role']); ?> (Уровень: <?php echo $role_hierarchy[$user['role']] ?? 0; ?>)</div>
                <div class="user-email"><?php echo htmlspecialchars($user['email']); ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      
      <div class="glass admin-card">
        <h3 style="margin-top: 0;">Редактирование пользователя</h3>
        
        <?php if (isset($success_message)): ?>
          <div class="message message-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
          <div class="message message-error"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <form id="userForm" action="admin.php" method="POST" enctype="multipart/form-data">
          <input type="hidden" name="action" value="update_user">
          <input type="hidden" name="user_id" id="user_id">
          
          <div class="avatar-upload">
            <img src="https://via.placeholder.com/80?text=?" alt="Аватар" class="avatar-preview" id="avatarPreview">
            <div>
              <label for="avatar" class="btn btn-secondary">Изменить аватар</label>
              <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/gif" style="display: none;" onchange="previewAvatar(this)">
              <div style="font-size: 12px; color: var(--muted); margin-top: 8px;">JPG, PNG или GIF. Макс. 5MB</div>
            </div>
          </div>
          
          <div class="form-group">
            <label for="username">Имя пользователя</label>
            <input type="text" id="username" name="username" required>
          </div>
          
          <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required>
          </div>
          
          <div class="form-group">
            <label for="password">Новый пароль (оставьте пустым, чтобы не изменять)</label>
            <input type="password" id="password" name="password">
          </div>
          
          <div class="form-group">
            <label for="role">Роль</label>
            <select id="role" name="role">
              <?php foreach ($available_roles as $role): ?>
                <option value="<?php echo $role; ?>"><?php echo $role; ?> (Уровень: <?php echo $role_hierarchy[$role] ?? 0; ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          
          <div class="form-group">
            <label for="description">Описание профиля</label>
            <textarea id="description" name="description" placeholder="Описание пользователя..."></textarea>
          </div>
          
          <div style="display: flex; gap: 12px;">
            <button type="submit" class="btn">Сохранить изменения</button>
            <button type="button" class="btn btn-danger" onclick="confirmDelete()">Удалить пользователя</button>
          </div>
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
    </footer>
  </div>

  <script>
    // Данные пользователей из PHP
    const users = <?php echo json_encode($users); ?>;
    const roleHierarchy = <?php echo json_encode($role_hierarchy); ?>;
    let selectedUser = null;
    
    function selectUser(userId) {
      // Сброс выделения
      document.querySelectorAll('.user-item').forEach(item => {
        item.classList.remove('selected');
      });
      
      // Выделение выбранного пользователя
      event.currentTarget.classList.add('selected');
      
      // Поиск данных пользователя
      selectedUser = users.find(user => user.id == userId);
      
      if (selectedUser) {
        // Заполнение формы данными пользователя
        document.getElementById('user_id').value = selectedUser.id;
        document.getElementById('username').value = selectedUser.username;
        document.getElementById('email').value = selectedUser.email;
        document.getElementById('role').value = selectedUser.role;
        document.getElementById('description').value = selectedUser.description || '';
        
        // Установка аватара
        const avatarPreview = document.getElementById('avatarPreview');
        avatarPreview.src = selectedUser.avatar || `https://via.placeholder.com/80?text=${selectedUser.username.charAt(0)}`;
        
        // Скрытие/показ кнопки удаления для текущего пользователя
        const deleteBtn = document.querySelector('.btn-danger');
        if (selectedUser.id == <?php echo $current_user['id']; ?>) {
          deleteBtn.style.display = 'none';
        } else {
          deleteBtn.style.display = 'inline-block';
        }
      }
    }
    
    function previewAvatar(input) {
      if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
          document.getElementById('avatarPreview').src = e.target.result;
        }
        reader.readAsDataURL(input.files[0]);
      }
    }
    
    function confirmDelete() {
      if (!selectedUser) {
        alert('Сначала выберите пользователя для удаления');
        return;
      }
      
      if (selectedUser.id == <?php echo $current_user['id']; ?>) {
        alert('Вы не можете удалить свой собственный аккаунт');
        return;
      }
      
      if (confirm(`Вы уверены, что хотите удалить пользователя ${selectedUser.username}?`)) {
        // Создаем скрытую форму для удаления
        const form = document.getElementById('userForm');
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_user';
        form.appendChild(actionInput);
        form.submit();
      }
    }
    
    // Выделяем первого пользователя при загрузке страницы
    window.onload = function() {
      if (users.length > 0) {
        // Имитируем клик по первому пользователю
        const firstUser = document.querySelector('.user-item');
        if (firstUser) {
          firstUser.click();
        }
      }
    };
  </script>
</body>
</html>