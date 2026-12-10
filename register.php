<?php
include 'db.php';
include 'header.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        $error = 'Барлық ақпаратты дұрыс толтырыңыз. Құпиясөз кемінде 8 таңба болуы керек.';
    } else {
        // Email бұрын тіркелген-тіркелмегенін тексеру
        $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $checkStmt->execute([$email]);

        if ($checkStmt->fetch()) {
            $error = 'Бұл Email арқылы аккаунт тіркелген!';
        } else {
            // Құпиясөзді қауіпсіз хэштеп, дерекқорға сақтау
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $role = 'user';

            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
            if ($stmt->execute([$name, $email, $hashedPassword, $role])) {
                $message = 'Тіркелу сәтті өтті! Енді жүйеге кіре аласыз.';
            } else {
                $error = 'Дерекқорға сақтау кезінде қате шықты.';
            }
        }
    }
}
?>

<section class="auth-section">

    <div class="auth-info">
        <div class="heart-logo">♡</div>
        <h1>MedBlue</h1>
        <p>Өз денсаулығыңызға қамқорлық жасаңыз!</p>
    </div>

    <div class="auth-box">

        <h2>Тіркелу</h2>

        <?php if ($message): ?>
            <p class="success"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p class="error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="POST" action="register.php">

            <input type="text" name="name"
                   placeholder="Аты-жөніңіз" required
                   value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">

            <input type="email" name="email"
                   placeholder="Email" required
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">

            <input type="password" name="password"
                   placeholder="Құпиясөз (кемінде 8 таңба)" required>

            <button type="submit" class="main-btn full-btn">
                Тіркелу →
            </button>

        </form>

        <p>Аккаунтыңыз бар ма?
            <a href="login.php">Кіру</a>
        </p>

    </div>

</section>

<?php include 'footer.php'; ?>