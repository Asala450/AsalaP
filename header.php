<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MedBlue – Медициналық жүйе</title>

    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="header">

    <a href="index.php" class="logo">
        <span>♡</span> MedBlue
    </a>

    <nav class="nav">
        <a href="index.php">Басты бет</a>
        <a href="doctors.php">Дәрігерлер</a>
        <a href="index.php#about">Жүйе туралы</a>
        <a href="index.php#services">Қызметтер</a>
        <a href="index.php#contact">Байланыс</a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
    <a href="admin.php">Админ</a>
<?php endif; ?>
    </nav>

    <?php if (!empty($_SESSION['user_id'])): ?>
    <a href="logout.php" class="login-btn">👤 <?= htmlspecialchars($_SESSION['user_name']) ?> · Шығу</a>
<?php else: ?>
    <a href="login.php" class="login-btn">♙ Кіру</a>
<?php endif; ?>

</header>
