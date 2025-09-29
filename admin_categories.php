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

// Иерархия ролей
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

// Проверка прав доступа (уровни 5-9 для категорий, 4-9 для подкатегорий)
$current_user_level = $role_hierarchy[$current_user['role']] ?? 0;
if ($current_user_level < 4) {
    header("Location: applications.php");
    exit();
}

// Получение всех категорий и подкатегорий
$categories_stmt = $pdo->prepare("
    SELECT c1.*, c2.name as parent_name 
    FROM application_categories c1 
    LEFT JOIN application_categories c2 ON c1.parent_id = c2.id 
    ORDER BY c1.parent_id IS NULL DESC, c1.parent_id, c1.name
");
$categories_stmt->execute();
$categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);

// Обработка создания категории
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create_category') {
        $name = trim($_POST['name']);
        $parent_id = $_POST['parent_id'] ?: null;
        
        // Проверка прав для создания категорий/подкатегорий
        if ($parent_id === null && $current_user_level < 5) {
            $_SESSION['error_message'] = "У вас недостаточно прав для создания категорий";
        } elseif ($parent_id !== null && $current_user_level < 4) {
            $_SESSION['error_message'] = "У вас недостаточно прав для создания подкатегорий";
        } elseif (empty($name)) {
            $_SESSION['error_message'] = "Название категории обязательно";
        } else {
            // Проверка на уникальность названия
            $check_stmt = $pdo->prepare("SELECT id FROM application_categories WHERE name = ? AND parent_id " . ($parent_id ? "= ?" : "IS NULL"));
            $params = $parent_id ? [$name, $parent_id] : [$name];
            $check_stmt->execute($params);
            
            if ($check_stmt->fetch()) {
                $_SESSION['error_message'] = "Категория с таким названием уже существует";
            } else {
                // Создание категории
                $insert_stmt = $pdo->prepare("INSERT INTO application_categories (name, parent_id) VALUES (?, ?)");
                $insert_stmt->execute([$name, $parent_id]);
                $_SESSION['success_message'] = $parent_id ? "Подкатегория успешно создана" : "Категория успешно создана";
            }
        }
    }
    
    // Обработка удаления категории
    elseif ($_POST['action'] === 'delete_category') {
        $category_id = $_POST['category_id'];
        
        // Проверка, есть ли подкатегории или заявки в этой категории
        $check_subcategories = $pdo->prepare("SELECT id FROM application_categories WHERE parent_id = ?");
        $check_subcategories->execute([$category_id]);
        
        $check_applications = $pdo->prepare("SELECT id FROM applications WHERE category_id = ?");
        $check_applications->execute([$category_id]);
        
        if ($check_subcategories->fetch()) {
            $_SESSION['error_message'] = "Нельзя удалить категорию, содержащую подкатегории";
        } elseif ($check_applications->fetch()) {
            $_SESSION['error_message'] = "Нельзя удалить категорию, содержащую заявки";
        } else {
            $delete_stmt = $pdo->prepare("DELETE FROM application_categories WHERE id = ?");
            $delete_stmt->execute([$category_id]);
            $_SESSION['success_message'] = "Категория успешно удалена";
        }
    }
    
    header("Location: admin_categories.php");
    exit();
}

// Получение только родительских категорий для выпадающего списка
$parent_categories_stmt = $pdo->prepare("SELECT * FROM application_categories WHERE parent_id IS NULL ORDER BY name");
$parent_categories_stmt->execute();
$parent_categories = $parent_categories_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Управление категориями</title>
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

    /* Categories management section */
    .categories-management { margin-top: 30px; }
    
    .create-category-form {
      background: var(--card);
      padding: 24px;
      border-radius: var(--radius);
      border: 1px solid var(--glass-border);
      margin-bottom: 30px;
    }
    
    .categories-list { display: flex; flex-direction: column; gap: 16px; }
    
    .category-item {
      background: var(--card);
      padding: 20px;
      border-radius: var(--radius);
      border: 1px solid var(--glass-border);
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    
    .category-info h3 { margin: 0 0 8px; font-size: 18px; }
    .category-info .parent-category { color: var(--muted); font-size: 14px; }
    
    .category-actions { display: flex; gap: 10px; }
    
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
    
    .btn-danger {
      background: rgba(231, 76, 60, 0.2);
      color: #e74c3c;
      border: 1px solid rgba(231, 76, 60, 0.3);
      padding: 8px 16px;
      border-radius: 6px;
      cursor: pointer;
      font-size: 12px;
      transition: background 0.2s;
    }
    .btn-danger:hover {
      background: rgba(231, 76, 60, 0.3);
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
    
    /* Footer */
    footer{ margin-top:50px; padding:36px 0 80px; color:var(--muted); }
    .footer-grid{ display:flex; gap:24px; justify-content:space-between; align-items:flex-start }

    /* Responsiveness */
    @media(max-width:1000px){ 
      .category-item { flex-direction: column; align-items: flex-start; gap: 15px; }
      .category-actions { align-self: flex-end; }
    }
    @media(max-width:768px){ 
      .categories-list { gap: 12px; } 
    }
    @media(max-width:560px){ 
      .wrap{ padding:0 16px; } 
      header{ flex-direction:column; align-items:flex-start; } 
      nav{ margin-left:0; margin-top:8px; } 
      .logo{ font-size:18px; } 
      .category-actions { align-self: stretch; justify-content: flex-end; }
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
        <a href="admin.php">Админ-панель</a>
      </nav>
    </header>
    
    <section class="categories-management">
      <div class="glass" style="padding: 24px;">
        <h2 style="margin-top: 0;">Управление категориями заявок</h2>
        
        <!-- Сообщения -->
        <?php if (isset($_SESSION['success_message'])): ?>
          <div class="message message-success"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
          <div class="message message-error"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
        <?php endif; ?>

        <!-- Форма создания категории -->
        <div class="create-category-form">
          <h3>Создать новую категорию</h3>
          <form method="POST">
            <input type="hidden" name="action" value="create_category">
            
            <div class="form-group">
              <label for="name">Название категории</label>
              <input type="text" id="name" name="name" required>
            </div>
            
            <div class="form-group">
              <label for="parent_id">Родительская категория (оставьте пустым для создания основной категории)</label>
              <select id="parent_id" name="parent_id">
                <option value="">-- Основная категория --</option>
                <?php foreach ($parent_categories as $cat): ?>
                  <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            
            <button type="submit" class="btn">
              <?php echo ($current_user_level >= 5) ? 'Создать категорию' : 'Создать подкатегорию'; ?>
            </button>
          </form>
        </div>

        <!-- Список категорий -->
        <div class="categories-list">
          <h3>Существующие категории</h3>
          
          <?php if (count($categories) > 0): ?>
            <?php foreach ($categories as $category): ?>
              <div class="category-item">
                <div class="category-info">
                  <h3><?php echo htmlspecialchars($category['name']); ?></h3>
                  <?php if ($category['parent_id']): ?>
                    <div class="parent-category">Подкатегория: <?php echo htmlspecialchars($category['parent_name']); ?></div>
                  <?php else: ?>
                    <div class="parent-category">Основная категория</div>
                  <?php endif; ?>
                </div>
                
                <div class="category-actions">
                  <?php 
                  // Проверка прав на удаление
                  $can_delete = false;
                  if ($category['parent_id'] === null && $current_user_level >= 5) {
                      $can_delete = true;
                  } elseif ($category['parent_id'] !== null && $current_user_level >= 4) {
                      $can_delete = true;
                  }
                  
                  if ($can_delete): ?>
                  <form method="POST" onsubmit="return confirm('Вы уверены, что хотите удалить эту категорию?');">
                    <input type="hidden" name="action" value="delete_category">
                    <input type="hidden" name="category_id" value="<?php echo $category['id']; ?>">
                    <button type="submit" class="btn-danger">Удалить</button>
                  </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="glass" style="padding: 40px; text-align: center;">
              <p>Категории пока не созданы</p>
            </div>
          <?php endif; ?>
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
</body>
</html>