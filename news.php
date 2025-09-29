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

// Получение всех новостей с информацией об авторе и количестве реакций
$news_stmt = $pdo->prepare("
    SELECT n.*, u.username as author_name, u.role as author_role,
           COUNT(CASE WHEN nr.reaction = 'like' THEN 1 END) as likes,
           COUNT(CASE WHEN nr.reaction = 'dislike' THEN 1 END) as dislikes,
           EXISTS(SELECT 1 FROM news_reactions WHERE news_id = n.id AND user_id = ? AND reaction = 'like') as user_liked,
           EXISTS(SELECT 1 FROM news_reactions WHERE news_id = n.id AND user_id = ? AND reaction = 'dislike') as user_disliked
    FROM news n
    LEFT JOIN users u ON n.author_id = u.id
    LEFT JOIN news_reactions nr ON n.id = nr.news_id
    GROUP BY n.id
    ORDER BY n.created_at DESC
");
$news_stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$news = $news_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>BEBRIKIC — Новости</title>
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
    .news-card { padding: 0; overflow: hidden; transition: transform 0.3s, box-shadow 0.3s; position: relative; }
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
    
    /* Delete button */
    .news-delete-btn {
      background: rgba(231, 76, 60, 0.8);
      color: white;
      border: none;
      border-radius: 50%;
      width: 30px;
      height: 30px;
      cursor: pointer;
      font-size: 14px;
      position: absolute;
      top: 10px;
      right: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: background 0.2s;
      z-index: 10;
    }
    .news-delete-btn:hover {
      background: rgba(231, 76, 60, 1);
      transform: scale(1.1);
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
    
    <section class="news-section">
      <div class="news-header">
        <h2>Последние новости</h2>
        <?php 
        // Определение ролей с правами на создание новостей
        $news_creation_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
        if (in_array($current_user['role'], $news_creation_roles)): ?>
          <a href="news_edit.php" class="add-news-btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path d="M12 5V19M5 12H19" stroke="#0b0b0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Добавить новость
          </a>
        <?php endif; ?>
      </div>
      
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
      
      <div class="news-grid">
        <?php if (count($news) > 0): ?>
          <?php foreach ($news as $item): ?>
            <div class="glass news-card">
              <!-- Кнопка удаления для пользователей с достаточными правами -->
              <?php 
              // Определение ролей с правами на удаление новостей
              $delete_roles = ['Модератор', 'Администратор', 'Разработчик', 'Владелец подпроекта', 'Высшее руководство', 'Заместитель ГР', 'Главный Разработчик'];
              
              if (in_array($current_user['role'], $delete_roles)): 
                // Получение уровня текущего пользователя и автора новости
                $current_user_level = $role_hierarchy[$current_user['role']] ?? 0;
                $news_author_level = $role_hierarchy[$item['author_role']] ?? 0;
                
                // Проверка прав на удаление: пользователь может удалять новости авторов с уровнем ниже своего
                $can_delete = ($current_user_level >= $news_author_level);
                
                if ($can_delete): ?>
                  <form action="news_delete.php" method="POST" style="display: inline;">
                    <input type="hidden" name="news_id" value="<?php echo $item['id']; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <button type="submit" onclick="return confirm('Вы уверены, что хотите удалить эту новость?')" 
                            class="news-delete-btn">
                      ×
                    </button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
              
              <?php if (!empty($item['image'])): ?>
                <img src="<?php echo $item['image']; ?>" alt="<?php echo htmlspecialchars($item['title']); ?>" class="news-image">
              <?php else: ?>
                <div style="height: 200px; background: linear-gradient(135deg, rgba(155,92,255,0.1), rgba(107,224,255,0.1)); display: flex; align-items: center; justify-content: center;">
                  <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M4 16L8 12L4 8M12 8H20M12 12H20M12 16H20" stroke="var(--accent1)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                  </svg>
                </div>
              <?php endif; ?>
              
              <div class="news-content">
                <h3 class="news-title"><?php echo htmlspecialchars($item['title']); ?></h3>
                <p class="news-description">
                  <?php 
                  $description = strip_tags($item['description']);
                  if (strlen($description) > 150) {
                    echo htmlspecialchars(substr($description, 0, 150)) . '...';
                  } else {
                    echo htmlspecialchars($description);
                  }
                  ?>
                </p>
                
                <div class="news-reactions">
                  <div class="reaction-btn like <?php echo $item['user_liked'] ? 'active' : ''; ?>" data-news-id="<?php echo $item['id']; ?>" data-reaction="like">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path d="M14 9V5C14 3.89543 13.1046 3 12 3C10.8954 3 10 3.89543 10 5V9H5C3.89543 9 3 9.89543 3 11V19C3 20.1046 3.89543 21 5 21H17C18.1046 21 19 20.1046 19 19V11C19 9.89543 18.1046 9 17 9H14Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                      <path d="M7 9V7C7 5.67392 7.52678 4.40215 8.46447 3.46447C9.40215 2.52678 10.6739 2 12 2C13.3261 2 14.5979 2.52678 15.5355 3.46447C16.4732 4.40215 17 5.67392 17 7V9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span class="reaction-count"><?php echo $item['likes']; ?></span>
                  </div>
                  
                  <div class="reaction-btn dislike <?php echo $item['user_disliked'] ? 'active' : ''; ?>" data-news-id="<?php echo $item['id']; ?>" data-reaction="dislike">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path d="M10 15V19C10 20.1046 10.8954 21 12 21C13.1046 21 14 20.1046 14 19V15H19C20.1046 15 21 14.1046 21 13V5C21 3.89543 20.1046 3 19 3H7C5.89543 3 5 3.89543 5 5V13C5 14.1046 5.89543 15 7 15H10Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                      <path d="M17 15V17C17 18.3261 16.4732 19.5979 15.5355 20.5355C14.5979 21.4732 13.3261 22 12 22C10.6739 22 9.40215 21.4732 8.46447 20.5355C7.52678 19.5979 7 18.3261 7 17V15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span class="reaction-count"><?php echo $item['dislikes']; ?></span>
                  </div>
                </div>
                
                <div class="news-meta">
                  <div>
                    <span class="news-date"><?php echo date('d.m.Y', strtotime($item['created_at'])); ?></span>
                    <span class="news-author">by <?php echo htmlspecialchars($item['author_name']); ?> (<?php echo htmlspecialchars($item['author_role']); ?>)</span>
                  </div>
                  <a href="news_single.php?id=<?php echo $item['id']; ?>" class="read-more">Подробнее</a>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="glass" style="grid-column: 1 / -1; padding: 40px; text-align: center;">
            <h3>Новостей пока нет</h3>
            <p style="color: var(--muted);">Будьте первым, кто добавит новость!</p>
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