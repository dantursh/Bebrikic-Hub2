<?php
session_start();
require_once 'config.php';

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

// Получение ID заявки из URL
$application_id = $_GET['id'] ?? null;
if (!$application_id) {
    header("Location: applications.php");
    exit();
}

// Получение данных текущего пользователя
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch(PDO::FETCH_ASSOC);

// Получение данных заявки
$app_stmt = $pdo->prepare("
    SELECT a.*, ac.name as category_name, u.username as author_name 
    FROM applications a 
    LEFT JOIN application_categories ac ON a.category_id = ac.id 
    LEFT JOIN users u ON a.created_by = u.id 
    WHERE a.id = ?
");
$app_stmt->execute([$application_id]);
$application = $app_stmt->fetch(PDO::FETCH_ASSOC);

if (!$application) {
    header("Location: applications.php");
    exit();
}

// Декодирование вопросов
$questions = json_decode($application['questions'], true);

// Обработка отправки заявки
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $answers = [];
    $user_comment = trim($_POST['user_comment'] ?? '');
    
    // Сбор ответов на вопросы
    foreach ($questions as $index => $question) {
        $answer = trim($_POST['answer_' . $index] ?? '');
        if (!empty($answer)) {
            $answers[] = [
                'question' => $question['text'],
                'answer' => $answer
            ];
        }
    }
    
    // Обработка загрузки файла
    $attached_file = null;
    if (isset($_FILES['attached_file']) && $_FILES['attached_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['attached_file'];
        
        // Создание уникального имени файла
        $file_ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $file_name = uniqid() . '.' . $file_ext;
        $file_path = 'uploads/applications/' . $file_name;
        
        // Создание папки, если её нет
        if (!file_exists('uploads/applications')) {
            mkdir('uploads/applications', 0777, true);
        }
        
        // Перемещение файла
        if (move_uploaded_file($file['tmp_name'], $file_path)) {
            $attached_file = $file_path;
        }
    }
    
    // Сохранение заявки
    $insert_stmt = $pdo->prepare("
        INSERT INTO application_responses (application_id, user_id, answers, attached_file, user_comment) 
        VALUES (?, ?, ?, ?, ?)
    ");
    $insert_stmt->execute([
        $application_id,
        $_SESSION['user_id'],
        json_encode($answers),
        $attached_file,
        $user_comment
    ]);
    
    // Создание уведомления для администрации
    $admin_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
    $admin_ids_stmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('" . implode("','", $admin_roles) . "')");
    $admin_ids_stmt->execute();
    $admin_ids = $admin_ids_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($admin_ids as $admin_id) {
        $notify_stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message) 
            VALUES (?, 'Новая заявка', ?)
        ");
        $notify_stmt->execute([
            $admin_id,
            "Пользователь " . $current_user['username'] . " отправил заявку: " . $application['title']
        ]);
    }
    
    $_SESSION['success_message'] = "Заявка успешно отправлена!";
    header("Location: applications.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — <?php echo htmlspecialchars($application['title']); ?></title>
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
    /* Стили из applications.php, дополненные для формы */
    .application-view { max-width: 800px; margin: 0 auto; }
    .application-banner { 
      width: 100%; 
      max-height: 300px; 
      object-fit: cover; 
      border-radius: var(--radius);
      margin-bottom: 24px;
    }
    .application-title { font-size: 28px; font-weight: 700; margin: 0 0 16px; }
    .application-meta { 
      display: flex; 
      gap: 20px; 
      margin-bottom: 24px; 
      color: var(--muted);
      flex-wrap: wrap;
    }
    .application-description { 
      line-height: 1.6; 
      margin-bottom: 32px;
      font-size: 16px;
    }
    
    /* Form styles */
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
      min-height: 100px;
      resize: vertical;
    }
    .form-group input:focus, .form-group textarea:focus, .form-group select:focus {
      outline: none;
      border-color: var(--accent1);
      box-shadow: 0 0 0 2px var(--accent-glow);
    }
    .question { 
      background: rgba(255,255,255,0.02); 
      padding: 16px; 
      border-radius: 10px;
      margin-bottom: 16px;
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
      <div class="application-view">
        <?php if (!empty($application['banner_image'])): ?>
          <img src="<?php echo $application['banner_image']; ?>" alt="<?php echo htmlspecialchars($application['title']); ?>" class="application-banner">
        <?php endif; ?>
        
        <h1 class="application-title"><?php echo htmlspecialchars($application['title']); ?></h1>
        
        <div class="application-meta">
          <span>Категория: <?php echo htmlspecialchars($application['category_name']); ?></span>
          <span>Проект: <?php echo htmlspecialchars($application['project'] ?? 'Не указан'); ?></span>
          <span>Автор: <?php echo htmlspecialchars($application['author_name']); ?></span>
        </div>
        
        <?php if (!empty($application['description'])): ?>
          <div class="application-description">
            <?php echo nl2br(htmlspecialchars($application['description'])); ?>
          </div>
        <?php endif; ?>
        
        <form action="application_view.php?id=<?php echo $application_id; ?>" method="POST" enctype="multipart/form-data">
          <h3 style="margin-bottom: 20px;">Заполните заявку</h3>
          
          <?php foreach ($questions as $index => $question): ?>
            <div class="question">
              <div class="form-group">
                <label for="answer_<?php echo $index; ?>">
                  <?php echo ($index + 1) . '. ' . htmlspecialchars($question['text']); ?>
                  <?php if ($question['required'] ?? false): ?>
                    <span style="color: #e74c3c;">*</span>
                  <?php endif; ?>
                </label>
                
                <?php if ($question['type'] === 'textarea'): ?>
                  <textarea 
                    id="answer_<?php echo $index; ?>" 
                    name="answer_<?php echo $index; ?>" 
                    <?php if ($question['required'] ?? false) echo 'required'; ?>
                    placeholder="Введите ваш ответ..."
                  ></textarea>
                <?php else: ?>
                  <input 
                    type="text" 
                    id="answer_<?php echo $index; ?>" 
                    name="answer_<?php echo $index; ?>" 
                    <?php if ($question['required'] ?? false) echo 'required'; ?>
                    placeholder="Введите ваш ответ..."
                  >
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
          
          <div class="form-group">
            <label for="attached_file">Прикрепить файл (необязательно)</label>
            <input type="file" id="attached_file" name="attached_file">
          </div>
          
          <div class="form-group">
            <label for="user_comment">Комментарий (необязательно)</label>
            <textarea id="user_comment" name="user_comment" placeholder="Дополнительные комментарии к заявке..."></textarea>
          </div>
          
          <button type="submit" class="add-btn" style="width: 100%; justify-content: center;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M22 2L11 13M22 2L15 22L11 13M11 13L2 9L22 2" stroke="#0b0b0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Отправить заявку
          </button>
        </form>
        
        <div style="margin-top: 40px;">
          <a href="applications.php" class="back-btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M19 12H5M5 12L12 19M5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Назад к списку заявок
          </a>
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
      <!-- Футер из applications.php -->
    </footer>
  </div>
</body>
</html>