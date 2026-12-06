<?php
require_once "database.php";

// ---------- CREATE ----------
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "create") {
    $stmt = $pdo->prepare(
        "INSERT INTO bookings (patient_name, doctor_name, appointment_date) VALUES (:patient, :doctor, :bdate)"
    );
    $stmt->execute([
        ":patient" => trim($_POST["patient_name"]),
        ":doctor"  => trim($_POST["doctor_name"]),
        ":bdate"   => $_POST["appointment_date"]
    ]);
    header("Location: booking.php?saved=1");
    exit;
}

// ---------- UPDATE ----------
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update") {
    $stmt = $pdo->prepare(
        "UPDATE bookings SET patient_name = :patient, doctor_name = :doctor, appointment_date = :bdate WHERE id = :id"
    );
    $stmt->execute([
        ":patient" => trim($_POST["patient_name"]),
        ":doctor"  => trim($_POST["doctor_name"]),
        ":bdate"   => $_POST["appointment_date"],
        ":id"      => (int)$_POST["id"]
    ]);
    header("Location: booking.php?saved=1");
    exit;
}

// ---------- DELETE ----------
if (isset($_GET["delete"])) {
    $stmt = $pdo->prepare("DELETE FROM bookings WHERE id = :id");
    $stmt->execute([":id" => (int)$_GET["delete"]]);
    header("Location: booking.php?deleted=1");
    exit;
}

// ---------- Өңдеу үшін жазбаны алу ----------
$editRow = null;
if (isset($_GET["edit"])) {
    $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = :id");
    $stmt->execute([":id" => (int)$_GET["edit"]]);
    $editRow = $stmt->fetch();
}

// =====================================================
//  13-АПТА: ІЗДЕУ, СҮЗУ, СҰРЫПТАУ, ПАГИНАЦИЯ
// =====================================================
$perPage = 5; // бір бетте неше жазба көрсетіледі

$search   = trim($_GET["q"] ?? "");          // іздеу
$fDoctor  = trim($_GET["f_doctor"] ?? "");   // сүзгі: дәрігер (санат)
$dateFrom = trim($_GET["date_from"] ?? "");  // сүзгі: күні бастап
$dateTo   = trim($_GET["date_to"] ?? "");    // сүзгі: күні дейін
$sort     = $_GET["sort"] ?? "date_asc";     // сұрыптау

// Сұрыптауға рұқсат етілген нұсқалар (SQL инъекциядан қорғау)
$sortMap = [
    "date_asc"  => "appointment_date ASC, id DESC",
    "date_desc" => "appointment_date DESC, id DESC",
    "name_asc"  => "patient_name ASC",
    "name_desc" => "patient_name DESC",
    "new"       => "id DESC",
];
if (!isset($sortMap[$sort])) {
    $sort = "date_asc";
}

// WHERE шарттарын жинау
$where  = [];
$params = [];

if ($search !== "") {
    $where[] = "(patient_name LIKE :q1 OR doctor_name LIKE :q2)";
    $params[":q1"] = "%$search%";
    $params[":q2"] = "%$search%";
}
if ($fDoctor !== "") {
    $where[] = "doctor_name = :fd";
    $params[":fd"] = $fDoctor;
}
if ($dateFrom !== "") {
    $where[] = "appointment_date >= :df";
    $params[":df"] = $dateFrom;
}
if ($dateTo !== "") {
    $where[] = "appointment_date <= :dt";
    $params[":dt"] = $dateTo;
}
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// Барлық табылған жазба саны
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

// Пагинация есебі
$totalPages = max(1, (int)ceil($total / $perPage));
$page   = min(max(1, (int)($_GET["page"] ?? 1)), $totalPages);
$offset = ($page - 1) * $perPage;

// Ағымдағы беттің жазбалары
$stmt = $pdo->prepare(
    "SELECT * FROM bookings $whereSql ORDER BY {$sortMap[$sort]} LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$hasFilters = ($search !== "" || $fDoctor !== "" || $dateFrom !== "" || $dateTo !== "");

// Сілтеме жасаушы функция: ағымдағы іздеу/сүзгілерді сақтайды
function bkUrl(array $extra = []) {
    $keep = array_intersect_key($_GET, array_flip(["q", "f_doctor", "date_from", "date_to", "sort", "page"]));
    $q = array_merge($keep, $extra);
    $q = array_filter($q, function ($v) { return $v !== "" && $v !== null; });
    return "booking.php" . ($q ? "?" . http_build_query($q) : "");
}

// Дәрігерлер тізімі (форма мен сүзгі үшін)
$doctorList = $pdo->query("SELECT name, specialty FROM doctors ORDER BY name")->fetchAll();

$selectedDoctor = $editRow["doctor_name"] ?? ($_GET["doctor"] ?? "");
$months = ["", "қаң", "ақп", "нау", "сәу", "мам", "мау", "шіл", "там", "қыр", "қаз", "қар", "жел"];
?>

<?php include 'header.php'; ?>

<style>
    .bk { --navy:#0f2a52; --blue:#1b4a85; --soft:#eaf2ff; --line:#d3e3fa; }
    .bk, .bk * { box-sizing: border-box; }
    .bk { max-width: 1120px; margin: 36px auto 60px; padding: 0 20px; }

    /* Баннер */
    .bk-hero {
        display: flex; align-items: center; justify-content: space-between; gap: 24px;
        background: linear-gradient(135deg, #dcebff 0%, #b6d4f7 100%);
        border-radius: 28px; padding: 40px 48px; margin-bottom: 28px;
        position: relative; overflow: hidden;
    }
    .bk-hero::after {
        content: "🩺"; position: absolute; right: 40px; bottom: -30px;
        font-size: 150px; opacity: .14; transform: rotate(-12deg);
    }
    .bk-hero h1 { margin: 0 0 8px; font-size: 38px; color: var(--navy); }
    .bk-hero p  { margin: 0; color: #35507a; font-size: 17px; }

    /* Хабарламалар */
    .bk-alert { padding: 14px 20px; border-radius: 14px; margin-bottom: 22px; font-weight: 600; }
    .bk-alert.ok  { background: #e1f6e7; color: #1c7a3a; }
    .bk-alert.del { background: #fdeaea; color: #b42323; }

    .bk-grid { display: grid; grid-template-columns: 360px 1fr; gap: 28px; align-items: start; }
    .bk-card {
        background: #fff; border: 1px solid var(--line); border-radius: 24px;
        padding: 28px; box-shadow: 0 10px 30px rgba(15,42,82,.07);
    }
    .bk-card h2 { margin: 0 0 20px; font-size: 22px; color: var(--navy); }

    /* Форма */
    .bk-form { position: sticky; top: 20px; }
    .bk-field { margin-bottom: 18px; }
    .bk-field label { display: block; font-size: 14px; font-weight: 600; color: #35507a; margin-bottom: 8px; }
    .bk .bk-input {
        width: 100%; padding: 13px 15px; font-size: 15px; font-family: inherit;
        border: 1.5px solid var(--line); border-radius: 14px; background: #f6faff;
        color: var(--navy); height: auto; margin: 0; transition: .2s;
    }
    .bk .bk-input:focus { outline: none; border-color: var(--blue); background: #fff; box-shadow: 0 0 0 4px rgba(27,74,133,.12); }
    .bk .bk-btn {
        width: 100%; padding: 15px; border: none; border-radius: 999px; cursor: pointer;
        background: var(--blue); color: #fff; font-size: 16px; font-weight: 700; transition: .2s;
    }
    .bk .bk-btn:hover { background: #143a6b; transform: translateY(-2px); box-shadow: 0 8px 18px rgba(27,74,133,.3); }
    .bk-cancel { display: block; text-align: center; margin-top: 14px; color: #5b77a3; text-decoration: none; font-size: 14px; }

    /* Іздеу / сүзгі панелі */
    .bk-listhead { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
    .bk-listhead h2 { margin: 0; }
    .bk-count { background: var(--soft); color: var(--blue); padding: 6px 16px; border-radius: 999px; font-weight: 700; font-size: 14px; }

    .bk-filter {
        display: grid; grid-template-columns: 1fr 1fr; gap: 12px;
        background: #f4f8ff; border: 1px solid var(--line);
        border-radius: 18px; padding: 16px; margin-bottom: 22px;
    }
    .bk-filter .full { grid-column: 1 / -1; }
    .bk-filter label { display: block; font-size: 12px; font-weight: 700; color: #5b77a3; margin-bottom: 5px; text-transform: uppercase; letter-spacing: .4px; }
    .bk-filter-actions { grid-column: 1 / -1; display: flex; gap: 10px; align-items: center; }
    .bk .bk-btn-sm {
        padding: 12px 26px; border: none; border-radius: 999px; cursor: pointer;
        background: var(--blue); color: #fff; font-size: 15px; font-weight: 700;
    }
    .bk .bk-btn-sm:hover { background: #143a6b; }
    .bk-reset { color: #5b77a3; text-decoration: none; font-size: 14px; padding: 10px 14px; }
    .bk-reset:hover { text-decoration: underline; }

    /* Жазбалар */
    .bk-item {
        display: flex; align-items: center; gap: 18px; padding: 16px 18px; margin-bottom: 14px;
        border: 1px solid var(--line); border-radius: 18px; background: #fbfdff; transition: .2s;
    }
    .bk-item:hover { transform: translateX(4px); box-shadow: 0 8px 22px rgba(15,42,82,.09); border-color: #a9c8f2; }
    .bk-date {
        min-width: 64px; text-align: center; padding: 10px 6px; border-radius: 16px;
        background: linear-gradient(160deg, #1b4a85, #0f2a52); color: #fff;
    }
    .bk-date strong { display: block; font-size: 24px; line-height: 1; }
    .bk-date span   { font-size: 12px; text-transform: uppercase; letter-spacing: .5px; opacity: .85; }
    .bk-info { flex: 1; min-width: 0; }
    .bk-info h3 { margin: 0 0 4px; font-size: 17px; color: var(--navy); }
    .bk-info p  { margin: 0; color: #5b77a3; font-size: 14px; }
    .bk-actions { display: flex; gap: 8px; }
    .bk-icon {
        width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center;
        justify-content: center; text-decoration: none; font-size: 17px; transition: .2s;
    }
    .bk-icon.edit { background: #e4eefc; }
    .bk-icon.edit:hover { background: #cfe1fa; }
    .bk-icon.del  { background: #fde7e7; }
    .bk-icon.del:hover  { background: #f9cccc; }

    .bk-empty { text-align: center; padding: 50px 10px; color: #6b82a6; }
    .bk-empty div { font-size: 54px; margin-bottom: 10px; }

    /* Пагинация */
    .bk-pager { display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 24px; flex-wrap: wrap; }
    .bk-pager a, .bk-pager span {
        min-width: 42px; height: 42px; padding: 0 14px; border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        text-decoration: none; font-weight: 700; font-size: 15px;
        border: 1px solid var(--line); color: var(--blue); background: #fff; transition: .2s;
    }
    .bk-pager a:hover { background: var(--soft); border-color: #a9c8f2; }
    .bk-pager .active { background: var(--blue); color: #fff; border-color: var(--blue); }
    .bk-pager .disabled { color: #b4c4dc; background: #f4f8ff; }
    .bk-pageinfo { text-align: center; color: #6b82a6; font-size: 13px; margin-top: 12px; }

    @media (max-width: 900px) {
        .bk-grid { grid-template-columns: 1fr; }
        .bk-form { position: static; }
        .bk-hero { padding: 28px; }
        .bk-hero h1 { font-size: 28px; }
        .bk-filter { grid-template-columns: 1fr; }
    }
</style>

<main class="bk">

    <section class="bk-hero">
        <div>
            <h1>📅 Дәрігерге жазылу</h1>
            <p>Қолайлы күнді таңдаңыз, біз сізді күтеміз.</p>
        </div>
    </section>

    <?php if (isset($_GET["saved"])): ?>
        <div class="bk-alert ok">✅ Жазылу сәтті сақталды!</div>
    <?php elseif (isset($_GET["deleted"])): ?>
        <div class="bk-alert del">🗑️ Жазылу жойылды.</div>
    <?php endif; ?>

    <div class="bk-grid">

        <!-- ================= ФОРМА ================= -->
        <div class="bk-card bk-form">
            <h2><?= $editRow ? "✏️ Жазылуды өңдеу" : "Жаңа жазылу" ?></h2>

            <form method="POST">
                <input type="hidden" name="action" value="<?= $editRow ? "update" : "create" ?>">
                <?php if ($editRow): ?>
                    <input type="hidden" name="id" value="<?= (int)$editRow["id"] ?>">
                <?php endif; ?>

                <div class="bk-field">
                    <label>Науқас аты-жөні</label>
                    <input class="bk-input" type="text" name="patient_name"
                           placeholder="Мысалы: Айгерім Нұрлан" required
                           value="<?= htmlspecialchars($editRow["patient_name"] ?? "") ?>">
                </div>

                <div class="bk-field">
                    <label>Дәрігер</label>
                    <select class="bk-input" name="doctor_name" required>
                        <option value="">— Дәрігерді таңдаңыз —</option>
                        <?php
                        $found = false;
                        foreach ($doctorList as $d):
                            $isSel = ($d["name"] === $selectedDoctor);
                            if ($isSel) $found = true;
                        ?>
                            <option value="<?= htmlspecialchars($d["name"]) ?>" <?= $isSel ? "selected" : "" ?>>
                                <?= htmlspecialchars($d["name"]) ?> — <?= htmlspecialchars($d["specialty"]) ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if (!$found && $selectedDoctor !== ""): ?>
                            <option value="<?= htmlspecialchars($selectedDoctor) ?>" selected>
                                <?= htmlspecialchars($selectedDoctor) ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="bk-field">
                    <label>Қабылдау күні</label>
                    <input class="bk-input" type="date" name="appointment_date" required
                           min="<?= date('Y-m-d') ?>"
                           value="<?= htmlspecialchars($editRow["appointment_date"] ?? "") ?>">
                </div>

                <button type="submit" class="bk-btn">
                    <?= $editRow ? "Өзгерісті сақтау" : "Жазылу →" ?>
                </button>

                <?php if ($editRow): ?>
                    <a class="bk-cancel" href="<?= htmlspecialchars(bkUrl()) ?>">Болдырмау</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- ================= ТІЗІМ ================= -->
        <div class="bk-card">
            <div class="bk-listhead">
                <h2>Жазылулар тізімі</h2>
                <span class="bk-count">Табылды: <?= $total ?></span>
            </div>

            <!-- Іздеу + сүзгі + сұрыптау -->
            <form method="GET" class="bk-filter">
                <div class="full">
                    <label>🔎 Іздеу</label>
                    <input class="bk-input" type="text" name="q"
                           placeholder="Науқас немесе дәрігер аты..."
                           value="<?= htmlspecialchars($search) ?>">
                </div>

                <div>
                    <label>Дәрігер (сүзгі)</label>
                    <select class="bk-input" name="f_doctor">
                        <option value="">Барлық дәрігер</option>
                        <?php foreach ($doctorList as $d): ?>
                            <option value="<?= htmlspecialchars($d["name"]) ?>"
                                <?= $d["name"] === $fDoctor ? "selected" : "" ?>>
                                <?= htmlspecialchars($d["name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Сұрыптау</label>
                    <select class="bk-input" name="sort">
                        <option value="date_asc"  <?= $sort === "date_asc"  ? "selected" : "" ?>>Күні: жақынынан</option>
                        <option value="date_desc" <?= $sort === "date_desc" ? "selected" : "" ?>>Күні: алысынан</option>
                        <option value="name_asc"  <?= $sort === "name_asc"  ? "selected" : "" ?>>Аты: А → Я</option>
                        <option value="name_desc" <?= $sort === "name_desc" ? "selected" : "" ?>>Аты: Я → А</option>
                        <option value="new"       <?= $sort === "new"       ? "selected" : "" ?>>Жаңадан қосылған</option>
                    </select>
                </div>

                <div>
                    <label>Күні (бастап)</label>
                    <input class="bk-input" type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
                </div>

                <div>
                    <label>Күні (дейін)</label>
                    <input class="bk-input" type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
                </div>

                <div class="bk-filter-actions">
                    <button type="submit" class="bk-btn-sm">Қолдану</button>
                    <?php if ($hasFilters || $sort !== "date_asc"): ?>
                        <a class="bk-reset" href="booking.php">✕ Тазалау</a>
                    <?php endif; ?>
                </div>
            </form>

            <!-- Жазбалар -->
            <?php foreach ($bookings as $row):
                $ts = strtotime($row["appointment_date"]);
            ?>
            <div class="bk-item">
                <div class="bk-date">
                    <strong><?= date("d", $ts) ?></strong>
                    <span><?= $months[(int)date("n", $ts)] ?></span>
                </div>

                <div class="bk-info">
                    <h3><?= htmlspecialchars($row["patient_name"]) ?></h3>
                    <p>👨‍⚕️ <?= htmlspecialchars($row["doctor_name"]) ?> · <?= date("d.m.Y", $ts) ?></p>
                </div>

                <div class="bk-actions">
                    <a class="bk-icon edit" href="<?= htmlspecialchars(bkUrl(["edit" => (int)$row["id"]])) ?>" title="Өңдеу">✏️</a>
                    <a class="bk-icon del" href="booking.php?delete=<?= (int)$row["id"] ?>" title="Жою"
                       onclick="return confirm('Жазылуды жою керек пе?')">🗑️</a>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if (empty($bookings)): ?>
                <div class="bk-empty">
                    <div><?= $hasFilters ? "🔍" : "📭" ?></div>
                    <?= $hasFilters ? "Іздеу бойынша ештеңе табылмады." : "Әзірге жазылу жоқ." ?>
                </div>
            <?php endif; ?>

            <!-- Пагинация -->
            <?php if ($totalPages > 1): ?>
                <div class="bk-pager">
                    <?php if ($page > 1): ?>
                        <a href="<?= htmlspecialchars(bkUrl(["page" => $page - 1])) ?>">← Алдыңғы</a>
                    <?php else: ?>
                        <span class="disabled">← Алдыңғы</span>
                    <?php endif; ?>

                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <?php if ($i === $page): ?>
                            <span class="active"><?= $i ?></span>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars(bkUrl(["page" => $i])) ?>"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= htmlspecialchars(bkUrl(["page" => $page + 1])) ?>">Келесі →</a>
                    <?php else: ?>
                        <span class="disabled">Келесі →</span>
                    <?php endif; ?>
                </div>
                <div class="bk-pageinfo">
                    <?= $page ?> / <?= $totalPages ?> бет · барлығы <?= $total ?> жазылу
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<?php include 'footer.php'; ?>