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

// Проверка прав (уровни 2-9)
$current_user_level = $role_hierarchy[$current_user['role']] ?? 0;
if ($current_user_level < 2) {
    header("Location: applications.php");
    exit();
}

// Получение категорий
$categories_stmt = $pdo->prepare("SELECT * FROM application_categories ORDER BY name");
$categories_stmt->execute();
$categories = $categories_stmt->fetchAll(PDO::FETCH_ASSOC);

// Обработка формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $category_id = $_POST['category_id'] ?? null;
    $project = trim($_POST['project'] ?? '');
    $description = trim($_POST['description'] ?? '');
    
    // Сбор вопросов
    $questions = [];
    if (isset($_POST['questions']) && is_array($_POST['questions'])) {
        foreach ($_POST['questions'] as $question) {
            if (!empty(trim($question['text']))) {
                $questions[] = [
                    'text' => trim($question['text']),
                    'type' => $question['type'] ?? 'text',
                    'required' => isset($question['required'])
                ];
            }
        }
    }
    
    // Валидация
    $errors = [];
    if (empty($title)) $errors[] = 'Название заявки обязательно';
    if (empty($category_id)) $errors[] = 'Выберите категорию';
    if (count($questions) === 0) $errors[] = 'Добавьте хотя бы один вопрос';
    
    if (empty($errors)) {
        // Обработка загрузки баннера
        $banner_image = null;
        if (isset($_FILES['banner_image']) && $_FILES['banner_image']['error'] === UPLOAD_ERR_OK) {
            $image = $_FILES['banner_image'];
            
            // Проверка типа файла
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            if (in_array($image['type'], $allowed_types)) {
                // Создание уникального имени файла
                $image_ext = pathinfo($image['name'], PATHINFO_EXTENSION);
                $image_name = uniqid() . '.' . $image_ext;
                $image_path = 'uploads/application_banners/' . $image_name;
                
                // Создание папки, если её нет
                if (!file_exists('uploads/application_banners')) {
                    mkdir('uploads/application_banners', 0777, true);
                }
                
                // Перемещение файла
                move_uploaded_file($image['tmp_name'], $image_path);
                $banner_image = $image_path;
            }
        }
        
        // Сохранение заявки
        $insert_stmt = $pdo->prepare("
            INSERT INTO applications (category_id, title, description, project, banner_image, questions, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $insert_stmt->execute([
            $category_id,
            $title,
            $description,
            $project,
            $banner_image,
            json_encode($questions),
            $_SESSION['user_id']
        ]);
        
        $_SESSION['success_message'] = 'Заявка успешно создана!';
        header("Location: applications.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Создание заявки</title>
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
    /* Стили из applications.php */
    .question-item { 
      background: rgba(255,255,255,0.02); 
      padding: 16px; 
      border-radius: 10px;
      margin-bottom: 16px;
    }
    .remove-question { 
      background: rgba(231, 76, 60, 0.2);
      color: #e74c3c;
      border: none;
      padding: 8px 12px;
      border-radius: 6px;
      cursor: pointer;
      margin-top: 10px;
    }
    .add-question { 
      background: rgba(46, 204, 113, 0.2);
      color: #2ecc71;
      border: none;
      padding: 10px 16px;
      border-radius: 8px;
      cursor: pointer;
      margin-bottom: 20px;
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
        <a href="applications.php">Заявки</a>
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
        <h2>Создание заявки</h2>
        <a href="applications.php" class="back-btn">← Назад к заявкам</a>
      </div>
      
      <div class="glass" style="padding: 24px;">
        <?php if (!empty($errors)): ?>
          <div class="message message-error" style="margin-bottom: 20px;">
            <?php foreach ($errors as $error): ?>
              <p><?php echo $error; ?></p>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        
        <form action="application_create.php" method="POST" enctype="multipart/form-data">
          <div class="form-group">
            <label for="title">Название заявки *</label>
            <input type="text" id="title" name="title" required value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>">
          </div>
          
          <div class="form-group">
            <label for="category_id">Категория *</label>
            <select id="category_id" name="category_id" required>
              <option value="">Выберите категорию</option>
              <?php foreach ($categories as $category): ?>
                <option value="<?php echo $category['id']; ?>" <?php echo ($_POST['category_id'] ?? '') == $category['id'] ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($category['name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          
          <div class="form-group">
            <label for="project">Проект</label>
            <input type="text" id="project" name="project" value="<?php echo htmlspecialchars($_POST['project'] ?? ''); ?>" placeholder="К какому проекту относится заявка?">
          </div>
          
          <div class="form-group">
            <label for="description">Описание заявки</label>
            <textarea id="description" name="description" placeholder="Описание заявки..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
          </div>
          
          <div class="form-group">
            <label for="banner_image">Баннер заявки (необязательно)</label>
            <input type="file" id="banner_image" name="banner_image" accept="image/jpeg,image/png,image/gif">
          </div>
          
          <h3 style="margin: 30px 0 20px;">Вопросы для заполнения *</h3>
          <div id="questions-container">
            <div class="question-item">
              <div class="form-group">
                <label>Вопрос 1 *</label>
                <input type="text" name="questions[0][text]" placeholder="Текст вопроса" required>
              </div>
              <div class="form-group">
                <label>Тип ответа</label>
                <select name="questions[0][type]">
                  <option value="text">Текстовое поле</option>
                  <option value="textarea">Большой текст</option>
                </select>
              </div>
              <div class="form-group">
                <label>
                  <input type="checkbox" name="questions[0][required]" checked> Обязательный вопрос
                </label>
              </div>
            </div>
          </div>
          
          <button type="button" class="add-question" onclick="addQuestion()">
            + Добавить вопрос
          </button>
          
          <button type="submit" class="add-btn" style="width: 100%; justify-content: center;">
            Создать заявку
          </button>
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
      <!-- Футер из applications.php -->
    </footer>
  </div>

  <script>
    let questionCount = 1;
    
    function addQuestion() {
      questionCount++;
      const container = document.getElementById('questions-container');
      
      const questionHtml = `
        <div class="question-item">
          <div class="form-group">
            <label>Вопрос ${questionCount}</label>
            <input type="text" name="questions[${questionCount}][text]" placeholder="Текст вопроса" required>
          </div>
          <div class="form-group">
            <label>Тип ответа</label>
            <select name="questions[${questionCount}][type]">
              <option value="text">Текстовое поле</option>
              <option value="textarea">Большой текст</option>
            </select>
          </div>
          <div class="form-group">
            <label>
              <input type="checkbox" name="questions[${questionCount}][required]" checked> Обязательный вопрос
            </label>
          </div>
          <button type="button" class="remove-question" onclick="this.parentElement.remove()">Удалить вопрос</button>
        </div>
      `;
      
      container.insertAdjacentHTML('beforeend', questionHtml);
    }
  </script>
</body>
</html>