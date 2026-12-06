<?php
include_once 'db.php';

$search = trim($_GET['search'] ?? '');
$specialty = $_GET['specialty'] ?? '';

// Мамандықтар тізімі базадан алынады
$specList = $pdo->query("SELECT DISTINCT specialty FROM doctors ORDER BY specialty")
                ->fetchAll(PDO::FETCH_COLUMN);

// Дәрігерлерді іздеу
$sql = "SELECT * FROM doctors WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= " AND (name LIKE ? OR specialty LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($specialty !== '') {
    $sql .= " AND specialty = ?";
    $params[] = $specialty;
}
$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$filteredDoctors = $stmt->fetchAll();
?>

<?php include 'header.php'; ?>

<style>
    .doctor-icon img {
        width: 100%;
        height: 135px;
        object-fit: cover;
        border-radius: 16px;
        display: block;
    }
</style>

<section class="doctors-section">

    <div class="doctor-banner">
        <div>
            <h1>Біздің тәжірибелі дәрігерлер</h1>
            <p>Сіздің денсаулығыңыз үшін ең үздік мамандар командасы</p>
            <a href="#doctor-list" class="main-btn">Жазылу →</a>
        </div>

        <img src="https://images.unsplash.com/photo-1612349317150-e413f6a5b16d?w=500"
             alt="Дәрігер">
    </div>

    <h2 id="doctor-list">Дәрігерлер тізімі</h2>

    <form method="GET" class="search-form">
        <input type="text" name="search"
               placeholder="Дәрігерді іздеу..."
               value="<?= htmlspecialchars($search) ?>">

        <select name="specialty">
            <option value="">Барлық мамандық</option>
            <?php foreach ($specList as $spec): ?>
                <option value="<?= htmlspecialchars($spec) ?>"
                    <?= $spec === $specialty ? 'selected' : '' ?>>
                    <?= htmlspecialchars($spec) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Іздеу</button>
    </form>

    <div class="doctor-grid">

        <?php foreach ($filteredDoctors as $doctor): ?>
        <div class="doctor-card">

            <div class="doctor-icon">
                <?php if (!empty($doctor['image'])): ?>
                    <img src="<?= htmlspecialchars($doctor['image']) ?>"
                         alt="<?= htmlspecialchars($doctor['name']) ?>">
                <?php else: ?>
                    👨‍⚕️
                <?php endif; ?>
            </div>

            <h3><?= htmlspecialchars($doctor['name']) ?></h3>

            <p><?= htmlspecialchars($doctor['specialty']) ?></p>

            <a href="booking.php?doctor=<?= urlencode($doctor['name']) ?>"
               class="main-btn">Жазылу</a>

        </div>
        <?php endforeach; ?>

        <?php if (empty($filteredDoctors)): ?>
            <p>Дәрігер табылмады.</p>
        <?php endif; ?>

    </div>

</section>

<?php include 'footer.php'; ?>