<?php
session_start();
include 'db.php';

// Кіріп қойған адамды қайта кіргізбейміз
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . (($_SESSION['role'] ?? '') === 'admin' ? 'admin.php' : 'index.php'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Email немесе құпиясөз дұрыс толтырылмады!';
    } else {
        // Дайындалған сұраныс: SQL инъекциядан қорғау
        $stmt = $pdo->prepare("SELECT id, name, email, password, role FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        $ok = false;
        if ($user) {
            if (password_verify($password, $user['password'])) {
                $ok = true;
            } elseif (hash_equals((string)$user['password'], $password)) {
                // Ескі, хэштелмеген пароль болса: кіргізіп, дереу хэштеп жаңартамыз
                $ok = true;
                $upd = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $upd->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
        }

        if ($ok) {
            session_regenerate_id(true); // сессияны ұрлаудан қорғау
            $_SESSION['user_id']   = (int)$user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['role']      = $user['role'] ?: 'user';

            header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin.php' : 'index.php'));
            exit;
        } else {
            $error = 'Email немесе құпиясөз қате!';
        }
    }
}

include 'header.php';
?>

<section class="auth-section">

    <div class="auth-info">
        <div class="heart-logo">♡</div>
        <h1>MedBlue-ға<br>қош келдіңіз!</h1>
        <p>Денсаулығыңыз біз үшін маңызды!</p>
        <span class="medical-icon">🩺</span>
    </div>

    <div class="auth-box">

        <h2>Жүйеге кіру</h2>

        <?php if ($error): ?>
            <p class="error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="POST" action="login.php">

            <input type="email" name="email"
                   placeholder="Email" required
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">

            <input type="password" name="password"
                   placeholder="Құпиясөз" required>

            <button type="submit" class="main-btn full-btn">
                Кіру →
            </button>

        </form>

        <p>Аккаунтыңыз жоқ па?
            <a href="register.php">Тіркелу</a>
        </p>

    </div>

</section>

<?php include 'footer.php'; ?>