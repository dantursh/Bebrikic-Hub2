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

$current_user_level = $role_hierarchy[$current_user['role']] ?? 0;

// Получение категорий (родительских)
$categories_stmt = $pdo->prepare("SELECT * FROM application_categories WHERE parent_id IS NULL ORDER BY name");
$categories_stmt->execute();
$categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);

// Получение всех подкатегорий
$subcategories_stmt = $pdo->prepare("SELECT * FROM application_categories WHERE parent_id IS NOT NULL ORDER BY name");
$subcategories_stmt->execute();
$subcategories = $subcategories_stmt->fetchAll(PDO::FETCH_ASSOC);

// Получение всех заявок
$applications_stmt = $pdo->prepare("
    SELECT a.*, ac.name as category_name, ac.parent_id, u.username as author_name 
    FROM applications a 
    LEFT JOIN application_categories ac ON a.category_id = ac.id 
    LEFT JOIN users u ON a.created_by = u.id 
    ORDER BY a.created_at DESC
");
$applications_stmt->execute();
$applications = $applications_stmt->fetchAll(PDO::FETCH_ASSOC);

// Группировка заявок по категориям
$applications_by_category = [];
foreach ($applications as $app) {
    $applications_by_category[$app['category_id']][] = $app;
}

// Группировка подкатегорий по родительским категориям
$subcategories_by_parent = [];
foreach ($subcategories as $sub) {
    $subcategories_by_parent[$sub['parent_id']][] = $sub;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Заявки</title>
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

    /* Applications section */
    .applications-section { margin-top: 30px; }
    .applications-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; }
    .applications-header h2 { margin: 0; font-size: 28px; font-weight: 700; }
    
    /* Categories */
    .categories-list { display: flex; flex-direction: column; gap: 16px; }
    .category { padding: 20px; }
    .category-header { 
      display: flex; 
      align-items: center; 
      justify-content: space-between; 
      cursor: pointer;
      padding: 10px 0;
    }
    .category-title { 
      font-size: 20px; 
      font-weight: 700; 
      margin: 0;
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .category-toggle { 
      transition: transform 0.3s;
      color: var(--muted);
    }
    .category-toggle.open { transform: rotate(180deg); }
    
    .subcategories { 
      margin-left: 24px; 
      margin-top: 12px;
      display: none;
    }
    .subcategories.open { display: block; }
    
    .subcategory { 
      margin-bottom: 16px;
      padding: 16px;
      border-left: 2px solid var(--accent1);
    }
    .subcategory-title { 
      font-size: 18px; 
      font-weight: 600; 
      margin: 0 0 12px;
    }
    
    .applications-grid { 
      display: grid; 
      grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); 
      gap: 16px;
      margin-top: 16px;
    }
    
    .application-card { 
      padding: 16px; 
      transition: transform 0.2s;
      cursor: pointer;
    }
    .application-card:hover { 
      transform: translateY(-2px);
      background: rgba(255,255,255,0.05);
    }
    .application-title { 
      font-size: 16px; 
      font-weight: 600; 
      margin: 0 0 8px;
    }
    .application-meta { 
      font-size: 12px; 
      color: var(--muted);
      margin: 0;
    }
    
    /* Add button */
    .add-btn {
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
    @media(max-width:768px){ 
      .applications-grid { grid-template-columns: 1fr; } 
      .applications-header { flex-direction: column; align-items: flex-start; gap: 16px; }
      .subcategories { margin-left: 16px; }
    }
    @media(max-width:560px){ 
      .wrap{ padding:0 16px; } 
      header{ flex-direction:column; align-items:flex-start; } 
      nav{ margin-left:0; margin-top:8px; } 
      .logo{ font-size:18px; } 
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
        <a href="news.php">Новости</a>
        <a href="#projects">Проекты</a>
        <a href="applications.php" class="active">Заявки</a>
        <a href="profile.php">Аккаунт</a>
        <?php 
        $admin_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
        if (in_array($current_user['role'], $admin_roles)): ?>
          <a href="admin.php">Админ-панель</a>
        <?php endif; ?>
      </nav>
    </header>
    
    <section class="applications-section">
      <div class="applications-header">
  <h2>Система заявок</h2>
  <div style="display: flex; gap: 12px;">
    <?php 
    // Проверка прав на создание заявок (уровни 2-9)
    if ($current_user_level >= 2): ?>
      <a href="application_create.php" class="add-btn">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
          <path d="M12 5V19M5 12H19" stroke="#0b0b0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        Создать заявку
      </a>
    <?php endif; ?>
    
    <?php 
    // Проверка прав на управление категориями (уровни 4-9)
    if ($current_user_level >= 4): ?>
      <a href="admin_categories.php" class="add-btn" style="background: rgba(155, 92, 255, 0.8);">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
          <path d="M12 5V19M5 12H19" stroke="#0b0b0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        Управление категориями
      </a>
    <?php endif; ?>
  </div>
</div>
      
      <div class="categories-list">
        <?php if (count($categories) > 0): ?>
          <?php foreach ($categories as $category): ?>
            <div class="glass category">
              <div class="category-header" onclick="toggleCategory(<?php echo $category['id']; ?>)">
                <h3 class="category-title">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M3 9L12 2L21 9V20C21 20.5304 20.7893 21.0391 20.4142 21.4142C20.0391 21.7893 19.5304 22 19 22H5C4.46957 22 3.96086 21.7893 3.58579 21.4142C3.21071 21.0391 3 20.5304 3 20V9Z" stroke="var(--accent1)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                  </svg>
                  <?php echo htmlspecialchars($category['name']); ?>
                </h3>
                <svg class="category-toggle" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M6 9L12 15L18 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
              </div>
              
              <!-- Подкатегории -->
              <?php if (isset($subcategories_by_parent[$category['id']])): ?>
                <div class="subcategories" id="subcategories-<?php echo $category['id']; ?>">
                  <?php foreach ($subcategories_by_parent[$category['id']] as $subcategory): ?>
                    <div class="subcategory">
                      <h4 class="subcategory-title"><?php echo htmlspecialchars($subcategory['name']); ?></h4>
                      
                      <!-- Заявки в подкатегории -->
                      <?php if (isset($applications_by_category[$subcategory['id']])): ?>
                        <div class="applications-grid">
                          <?php foreach ($applications_by_category[$subcategory['id']] as $app): ?>
                            <div class="glass application-card" onclick="window.location.href='application_view.php?id=<?php echo $app['id']; ?>'">
                              <h5 class="application-title"><?php echo htmlspecialchars($app['title']); ?></h5>
                              <p class="application-meta">
                                Проект: <?php echo htmlspecialchars($app['project'] ?? 'Не указан'); ?><br>
                                Автор: <?php echo htmlspecialchars($app['author_name']); ?>
                              </p>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      <?php else: ?>
                        <p style="color: var(--muted); font-size: 14px;">Заявок в этой подкатегории пока нет</p>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              
              <!-- Заявки в основной категории -->
              <?php if (isset($applications_by_category[$category['id']])): ?>
                <div class="applications-grid" id="applications-<?php echo $category['id']; ?>">
                  <?php foreach ($applications_by_category[$category['id']] as $app): ?>
                    <div class="glass application-card" onclick="window.location.href='application_view.php?id=<?php echo $app['id']; ?>'">
                      <h5 class="application-title"><?php echo htmlspecialchars($app['title']); ?></h5>
                      <p class="application-meta">
                        Проект: <?php echo htmlspecialchars($app['project'] ?? 'Не указан'); ?><br>
                        Автор: <?php echo htmlspecialchars($app['author_name']); ?>
                      </p>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="glass" style="padding: 40px; text-align: center;">
            <h3>Категории заявок пока не созданы</h3>
            <p style="color: var(--muted);">Администрация скоро добавит категории для заявок</p>
          </div>
        <?php endif; ?>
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
    function toggleCategory(categoryId) {
      const subcategories = document.getElementById('subcategories-' + categoryId);
      const applications = document.getElementById('applications-' + categoryId);
      const toggle = event.currentTarget.querySelector('.category-toggle');
      
      if (subcategories) {
        subcategories.classList.toggle('open');
      }
      if (applications) {
        applications.style.display = applications.style.display === 'none' ? 'grid' : 'none';
      }
      
      toggle.classList.toggle('open');
    }
    
    // Автоматически открываем первую категорию
    window.onload = function() {
      const firstCategory = document.querySelector('.category-header');
      if (firstCategory) {
        firstCategory.click();
      }
    };
  </script>
</body>
</html>