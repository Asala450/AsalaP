<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$stmtRole = $pdo->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");
$stmtRole->execute([(int)$_SESSION['user_id']]);
$dbRole = $stmtRole->fetchColumn();

if ($dbRole !== 'admin') {
    $_SESSION['role'] = $dbRole ?: 'user';
    header('Location: index.php');
    exit;
}
$_SESSION['role'] = 'admin';
function e($s) {                       // XSS-тан қорғау
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf'])) {        // CSRF токен
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];

function checkCsrf() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Қауіпсіздік қатесі: сұраныс расталмады (CSRF).');
    }
}

// ---------- Файл жүктеу + тексеру ----------
function uploadImage(array $file, &$error) {
    // 1. Жүктеу қатесі бар ма
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = 'Файл таңдалмады немесе жүктеу кезінде қате болды.';
        return null;
    }
    // 2. Өлшемі (макс. 2 МБ)
    if ($file['size'] > 2 * 1024 * 1024) {
        $error = 'Файл 2 МБ-тан аспауы керек.';
        return null;
    }
    // 3. Нақты MIME түрін тексеру (атына сенбейміз)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        $error = 'Тек JPG, PNG немесе WEBP суреттерге рұқсат.';
        return null;
    }
    // 4. Шынымен сурет екенін тексеру
    if (@getimagesize($file['tmp_name']) === false) {
        $error = 'Бұл файл дұрыс сурет емес.';
        return null;
    }
    // 5. Кездейсоқ атпен сақтау (түпнұсқа атын қолданбаймыз)
    $dir = __DIR__ . '/images';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'Файлды сақтау мүмкін болмады.';
        return null;
    }
    return 'images/' . $name;
}

// ---------- Хабарлама (flash) ----------
function flash($type, $text) {
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
}

// ---------- 1. CREATE ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_doctor'])) {
    checkCsrf();

    $name      = trim($_POST['name'] ?? '');
    $specialty = trim($_POST['specialty'] ?? '');

    if ($name === '' || $specialty === '') {
        flash('err', 'Аты-жөні мен мамандығын толтырыңыз.');
    } elseif (mb_strlen($name) > 100 || mb_strlen($specialty) > 100) {
        flash('err', 'Мәтін тым ұзын (макс. 100 таңба).');
    } else {
        $error = '';
        $path  = uploadImage($_FILES['image_file'] ?? [], $error);

        if ($path === null) {
            flash('err', $error);
        } else {
            $stmt = $pdo->prepare("INSERT INTO doctors (name, specialty, image) VALUES (?, ?, ?)");
            $stmt->execute([$name, $specialty, $path]);
            flash('ok', 'Дәрігер сәтті қосылды!');
        }
    }
    header('Location: admin.php');
    exit;
}

// ---------- 2. DELETE (енді тек POST + CSRF) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_doctor'])) {
    checkCsrf();
    $id = (int)($_POST['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT image FROM doctors WHERE id = ?");
    $stmt->execute([$id]);
    $img = $stmt->fetchColumn();

    $stmt = $pdo->prepare("DELETE FROM doctors WHERE id = ?");
    $stmt->execute([$id]);

    // Жүктелген файлды ғана өшіреміз (басқа жолды қозғамаймыз)
    if ($img && preg_match('#^images/[a-f0-9]{16}\.(jpg|png|webp)$#', $img)) {
        $file = __DIR__ . '/' . $img;
        if (is_file($file)) {
            unlink($file);
        }
    }
    flash('ok', 'Дәрігер жойылды.');
    header('Location: admin.php');
    exit;
}

// ---------- 3. READ ----------
$stmt = $pdo->query("SELECT * FROM doctors ORDER BY id DESC");
$doctors = $stmt->fetchAll();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>

<!DOCTYPE html>
<html lang="kk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MedBlue — Дәрігерлерді басқару</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f7fb; }
        .container { max-width: 900px; margin: auto; background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        h2 { color: #0f2a52; }
        .form-box { background: #f1f5f9; padding: 18px; border-radius: 10px; margin-bottom: 24px; }
        .form-box label { display: block; font-size: 14px; color: #35507a; margin: 8px 0 4px; font-weight: bold; }
        input[type=text], input[type=file] { width: 100%; padding: 10px; box-sizing: border-box; border: 1px solid #c9dcf7; border-radius: 8px; background: #fff; }
        .btn-add { width: 100%; margin-top: 14px; padding: 12px; background: #1d5bbf; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; font-size: 15px; }
        .btn-add:hover { background: #154591; }
        .hint { font-size: 12px; color: #6b82a6; margin-top: 4px; }
        .msg { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-weight: bold; }
        .msg.ok  { background: #e1f6e7; color: #1c7a3a; }
        .msg.err { background: #fdeaea; color: #b42323; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: center; }
        th { background: #143d73; color: white; }
        td img { width: 56px; height: 56px; object-fit: cover; border-radius: 8px; }
        .btn-delete { background: #d32f2f; color: #fff; border: none; padding: 7px 14px; border-radius: 6px; cursor: pointer; }
        .btn-delete:hover { background: #b22424; }
        .btn-edit { color: #1976d2; font-weight: bold; text-decoration: none; margin-right: 10px; }
        form.inline { display: inline; }
    </style>
</head>
<body>
<div class="container">
    <h2>🩺 Дәрігерлерді басқару (14-апта)</h2>

    <?php if ($flash): ?>
        <div class="msg <?= e($flash['type']) ?>"><?= e($flash['text']) ?></div>
    <?php endif; ?>

    <!-- Жаңа дәрігер қосу -->
    <form method="POST" enctype="multipart/form-data" class="form-box">
        <h3 style="margin-top:0">Жаңа дәрігер қосу</h3>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

        <label>Аты-жөні</label>
        <input type="text" name="name" maxlength="100" placeholder="Дәрігердің аты-жөні" required>

        <label>Мамандығы</label>
        <input type="text" name="specialty" maxlength="100" placeholder="Мысалы: Кардиолог, Терапевт" required>

        <label>Фото (файл жүктеу)</label>
        <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" required>
        <div class="hint">JPG, PNG немесе WEBP, 2 МБ-қа дейін.</div>

        <button type="submit" name="add_doctor" class="btn-add">Қосу</button>
    </form>

    <!-- Дәрігерлер тізімі -->
    <h3>Дәрігерлер тізімі</h3>
    <table>
        <tr>
            <th>ID</th>
            <th>Сурет</th>
            <th>Аты-жөні</th>
            <th>Мамандығы</th>
            <th>Әрекет</th>
        </tr>
        <?php foreach ($doctors as $doctor): ?>
        <tr>
            <td><?= (int)$doctor['id'] ?></td>
            <td><img src="<?= e($doctor['image']) ?>" alt=""></td>
            <td><?= e($doctor['name']) ?></td>
            <td><?= e($doctor['specialty']) ?></td>
            <td>
                <a class="btn-edit" href="edit.php?id=<?= (int)$doctor['id'] ?>">Өңдеу</a>

                <form method="POST" class="inline"
                      onsubmit="return confirm('Шын мәнінде жойғыңыз келе ме?')">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int)$doctor['id'] ?>">
                    <button type="submit" name="delete_doctor" class="btn-delete">Жою</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
</body>
</html>