<?php
session_start();
require_once 'config.php';

// Проверка авторизации
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

// Получение ID новости из URL
$news_id = $_GET['id'] ?? null;
if (!$news_id) {
    header("Location: news.php");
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

// Получение данных новости
$news_stmt = $pdo->prepare("
    SELECT n.*, u.username as author_name, u.role as author_role,
           COUNT(CASE WHEN nr.reaction = 'like' THEN 1 END) as likes,
           COUNT(CASE WHEN nr.reaction = 'dislike' THEN 1 END) as dislikes,
           EXISTS(SELECT 1 FROM news_reactions WHERE news_id = n.id AND user_id = ? AND reaction = 'like') as user_liked,
           EXISTS(SELECT 1 FROM news_reactions WHERE news_id = n.id AND user_id = ? AND reaction = 'dislike') as user_disliked
    FROM news n
    LEFT JOIN users u ON n.author_id = u.id
    LEFT JOIN news_reactions nr ON n.id = nr.news_id
    WHERE n.id = ?
    GROUP BY n.id
");
$news_stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $news_id]);
$news = $news_stmt->fetch(PDO::FETCH_ASSOC);

if (!$news) {
    header("Location: news.php");
    exit();
}

// Генерация CSRF-токена
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — <?php echo htmlspecialchars($news['title']); ?></title>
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

    /* News single section */
    .news-single-section { margin-top: 30px; }
    .news-single { max-width: 800px; margin: 0 auto; }
    .news-single-image { 
      width: 100%; 
      max-height: 400px; 
      object-fit: cover; 
      border-radius: var(--radius); 
      margin-bottom: 24px; 
    }
    .news-single-title { 
      font-size: 32px; 
      font-weight: 800; 
      margin: 0 0 16px; 
      line-height: 1.2;
    }
    .news-single-meta { 
      display: flex; 
      gap: 16px; 
      margin-bottom: 24px; 
      color: var(--muted);
      flex-wrap: wrap;
    }
    .news-single-content { 
      line-height: 1.6; 
      margin-bottom: 32px;
      font-size: 16px;
    }
    .news-single-file { 
      display: inline-flex; 
      align-items: center; 
      gap: 8px; 
      padding: 12px 16px; 
      background: rgba(255,255,255,0.05); 
      border-radius: 8px; 
      text-decoration: none; 
      color: var(--accent2);
      margin-top: 16px;
      transition: background 0.2s;
    }
    .news-single-file:hover {
      background: rgba(255,255,255,0.1);
    }
    
    /* Reactions */
    .news-reactions { display: flex; gap: 12px; margin-bottom: 24px; }
    .reaction-btn { 
      display: flex; align-items: center; gap: 6px; 
      padding: 8px 16px; border-radius: 20px; 
      background: rgba(255,255,255,0.05); 
      border: 1px solid var(--glass-border);
      cursor: pointer;
      transition: background 0.2s;
    }
    .reaction-btn:hover { background: rgba(255,255,255,0.1); }
    .reaction-btn.like.active { background: var(--like); }
    .reaction-btn.dislike.active { background: var(--dislike); }
    .reaction-count { font-size: 14px; font-weight: 600; }
    
    /* Back button */
    .back-btn { 
      display: inline-flex; 
      align-items: center; 
      gap: 8px;
      padding: 10px 16px; 
      background: rgba(255,255,255,0.05); 
      color: var(--muted); 
      text-decoration: none; 
      border-radius: 8px; 
      font-weight: 600; 
      margin-top: 20px;
      transition: background 0.2s;
    }
    .back-btn:hover {
      background: rgba(255,255,255,0.1);
      color: #fff;
    }
    
    /* Delete button */
    .btn-danger {
      background: rgba(231, 76, 60, 0.2);
      color: #e74c3c;
      border: 1px solid rgba(231, 76, 60, 0.3);
      padding: 10px 16px;
      border-radius: 8px;
      cursor: pointer;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      transition: all 0.2s;
      margin-top: 20px;
    }
    .btn-danger:hover {
      background: rgba(231, 76, 60, 0.3);
      box-shadow: 0 6px 20px rgba(231, 76, 60, 0.2);
      transform: translateY(-2px);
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
    @media(max-width:768px){ 
      .news-single-title { font-size: 24px; }
      .news-single-meta { flex-direction: column; gap: 8px; }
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
        <a href="#contacts">Заявки</a>
        <a href="profile.php">Аккаунт</a>
        <?php 
        // Определение ролей с правами доступа к админ-панели
        $admin_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
        if (in_array($current_user['role'], $admin_roles)): ?>
          <a href="admin.php">Админ-панель</a>
        <?php endif; ?>
      </nav>
    </header>
    
    <section class="news-single-section">
      <div class="news-single">
        <!-- Сообщения об успехе/ошибке -->
        <?php if (isset($_SESSION['success_message'])): ?>
          <div class="message message-success">
            <?php echo $_SESSION['success_message']; ?>
            <?php unset($_SESSION['success_message']); ?>
          </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
          <div class="message message-error">
            <?php echo $_SESSION['error_message']; ?>
            <?php unset($_SESSION['error_message']); ?>
          </div>
        <?php endif; ?>
        
        <?php if (!empty($news['image'])): ?>
          <img src="<?php echo $news['image']; ?>" alt="<?php echo htmlspecialchars($news['title']); ?>" class="news-single-image">
        <?php endif; ?>
        
        <h1 class="news-single-title"><?php echo htmlspecialchars($news['title']); ?></h1>
        
        <div class="news-single-meta">
          <span><?php echo date('d.m.Y в H:i', strtotime($news['created_at'])); ?></span>
          <span>Автор: <?php echo htmlspecialchars($news['author_name']); ?> (<?php echo htmlspecialchars($news['author_role']); ?>)</span>
        </div>
        
        <div class="news-reactions">
          <div class="reaction-btn like <?php echo $news['user_liked'] ? 'active' : ''; ?>" data-news-id="<?php echo $news['id']; ?>" data-reaction="like">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M14 9V5C14 3.89543 13.1046 3 12 3C10.8954 3 10 3.89543 10 5V9H5C3.89543 9 3 9.89543 3 11V19C3 20.1046 3.89543 21 5 21H17C18.1046 21 19 20.1046 19 19V11C19 9.89543 18.1046 9 17 9H14Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M7 9V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="reaction-count"><?php echo $news['likes']; ?></span>
          </div>
          
          <div class="reaction-btn dislike <?php echo $news['user_disliked'] ? 'active' : ''; ?>" data-news-id="<?php echo $news['id']; ?>" data-reaction="dislike">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M10 15V19C10 20.1046 10.8954 21 12 21C13.1046 21 14 20.1046 14 19V15H19C20.1046 15 21 14.1046 21 13V5C21 3.89543 20.1046 3 19 3H7C5.89543 3 5 3.89543 5 5V13C5 14.1046 5.89543 15 7 15H10Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              <path d="M17 15V17C17 18.3261 16.4732 19.5979 15.5355 20.5355C14.5979 21.4732 13.3261 22 12 22C10.6739 22 9.40215 21.4732 8.46447 20.5355C7.52678 19.5979 7 18.3261 7 17V15" stroke="currentColor" stroke-width"2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="reaction-count"><?php echo $news['dislikes']; ?></span>
          </div>
        </div>
        
        <div class="news-single-content">
          <?php echo nl2br(htmlspecialchars($news['description'])); ?>
        </div>
        
        <?php if (!empty($news['file'])): ?>
          <a href="<?php echo $news['file']; ?>" class="news-single-file" download>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M14 2H6C4.89543 2 4 2.89543 4 4V20C4 21.1046 4.89543 22 6 22H18C19.1046 22 20 21.1046 20 20V8M14 2L20 8M14 2V8H20" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Скачать прикрепленный файл
          </a>
        <?php endif; ?>
        
        <!-- Кнопка удаления для пользователей с достаточными правами -->
        <?php 
        // Определение ролей с правами на удаление новостей
        $delete_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
        
        if (in_array($current_user['role'], $delete_roles)): 
          // Получение уровня текущего пользователя и автора новости
          $current_user_level = $role_hierarchy[$current_user['role']] ?? 0;
          $news_author_level = $role_hierarchy[$news['author_role']] ?? 0;
          
          // Проверка прав на удаление: пользователь может удалять новости авторов с уровнем ниже своего
          $can_delete = ($current_user_level >= $news_author_level);
          
          if ($can_delete): ?>
          <div style="text-align: right;">
            <form action="news_delete.php" method="POST" onsubmit="return confirm('Вы уверены, что хотите удалить эту новость?');">
              <input type="hidden" name="news_id" value="<?php echo $news['id']; ?>">
              <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
              <button type="submit" class="btn btn-danger">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-right: 8px;">
                  <path d="M3 6H5H21" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                  <path d="M8 6V4C8 3.46957 8.21071 2.96086 8.58579 2.58579C8.96086 2.21071 9.46957 2 10 2H14C14.5304 2 15.0391 2.21071 15.4142 2.58579C15.7893 2.96086 16 3.46957 16 4V6M19 6V20C19 20.5304 18.7893 21.0391 18.4142 21.4142C18.0391 21.7893 17.5304 22 17 22H7C6.46957 22 5.96086 21.7893 5.58579 21.4142C5.21071 21.0391 5 20.5304 5 20V6H19Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                Удалить новость
              </button>
            </form>
          </div>
          <?php endif; ?>
        <?php endif; ?>
        
        <div style="margin-top: 40px;">
          <a href="news.php" class="back-btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M19 12H5M5 12L12 19M5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Назад к списку новостей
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
    </footer>
  </div>

  <script>
    // Обработка лайков и дизлайков
    document.querySelectorAll('.reaction-btn').forEach(btn => {
      btn.addEventListener('click', function() {
        const newsId = this.dataset.newsId;
        const reaction = this.dataset.reaction;
        
        // Отправка запроса на сервер
        fetch('news_react.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
          },
          body: `news_id=${newsId}&reaction=${reaction}`
        })
        .then(response => response.json())
        .then(data => {
          if (data.success) {
            // Обновление счетчиков
            const likeBtn = document.querySelector(`.reaction-btn.like[data-news-id="${newsId}"]`);
            const dislikeBtn = document.querySelector(`.reaction-btn.dislike[data-news-id="${newsId}"]`);
            
            likeBtn.querySelector('.reaction-count').textContent = data.likes;
            dislikeBtn.querySelector('.reaction-count').textContent = data.dislikes;
            
            // Обновление активного состояния
            if (reaction === 'like') {
              likeBtn.classList.add('active');
              dislikeBtn.classList.remove('active');
            } else {
              dislikeBtn.classList.add('active');
              likeBtn.classList.remove('active');
            }
          } else {
            alert('Ошибка: ' + data.message);
          }
        })
        .catch(error => {
          console.error('Error:', error);
          alert('Произошла ошибка при отправке реакции');
        });
      });
    });
  </script>
</body>
</html>