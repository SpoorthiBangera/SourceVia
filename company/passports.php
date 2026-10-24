
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "company"
) {
    header("Location: ../login.html");
    exit;
}

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$today = date("Y-m-d");
$search = trim($_GET["search"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");
$stageFilter = trim($_GET["stage"] ?? "");
$error = "";
$passports = [];

$validStatuses = ["cultivating", "harvested", "verified", "traded"];
$validStages = ["growing", "upcoming", "harvest", "unknown"];

if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = "";
}

if (!in_array($stageFilter, $validStages, true)) {
    $stageFilter = "";
}

function cultivationStage($plantingDate, $harvestDate, $today) {
    if (empty($plantingDate)) {
        return "unknown";
    }

    if ($plantingDate > $today) {
        return "upcoming";
    }

    if (!empty($harvestDate) && $harvestDate <= $today) {
        return "harvest";
    }

    return "growing";
}

function stageLabel($stage) {
    $labels = [
        "growing" => "Growing",
        "upcoming" => "Planting Upcoming",
        "harvest" => "Harvest Date Reached",
        "unknown" => "Dates Not Recorded"
    ];

    return $labels[$stage] ?? "Dates Not Recorded";
}

try {
    $sql = "
        SELECT
            cp.id,
            cp.batch_code,
            cp.planting_date,
            cp.harvest_date,
            cp.cultivation_method,
            cp.quality_notes,
            cp.status AS passport_status,
            cp.created_at,
            c.crop_name,
            c.scientific_name,
            c.quantity_kg,
            c.location,
            u.full_name AS farmer_name
        FROM crop_passports cp
        INNER JOIN crops c ON c.id = cp.crop_id
        INNER JOIN users u ON u.id = cp.farmer_id
        WHERE c.status = 'available'
          AND u.status = 'active'
    ";

    $params = [];

    if ($search !== "") {
        $sql .= "
            AND (
                c.crop_name LIKE ?
                OR c.scientific_name LIKE ?
                OR cp.batch_code LIKE ?
                OR u.full_name LIKE ?
                OR c.location LIKE ?
                OR cp.cultivation_method LIKE ?
                OR cp.quality_notes LIKE ?
            )
        ";

        $term = "%" . $search . "%";
        $params = array_fill(0, 7, $term);
    }

    if ($statusFilter !== "") {
        $sql .= " AND cp.status = ?";
        $params[] = $statusFilter;
    }

    $sql .= " ORDER BY cp.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $passports = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Could not load crop passports. Please check your database.";
}

$totalPassports = count($passports);
$growingCount = 0;
$upcomingCount = 0;
$harvestCount = 0;
$verifiedCount = 0;
$tradedCount = 0;

foreach ($passports as $p) {
    $stage = cultivationStage(
        $p["planting_date"],
        $p["harvest_date"],
        $today
    );

    if ($stage === "growing") {
        $growingCount++;
    } elseif ($stage === "upcoming") {
        $upcomingCount++;
    } elseif ($stage === "harvest") {
        $harvestCount++;
    }

    if ($p["passport_status"] === "verified") {
        $verifiedCount++;
    }

    if ($p["passport_status"] === "traded") {
        $tradedCount++;
    }
}

/*
 * Stage filtering is applied to the fetched records.
 * This keeps the existing database schema unchanged.
 */
if ($stageFilter !== "") {
    $passports = array_values(array_filter(
        $passports,
        function ($p) use ($stageFilter, $today) {
            return cultivationStage(
                $p["planting_date"],
                $p["harvest_date"],
                $today
            ) === $stageFilter;
        }
    ));
}

$visibleCount = count($passports);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Crop Passports | SourceVia</title>

<style>
:root {
    --green: #244a35;
    --dark: #183526;
    --cream: #f5f3eb;
    --white: #fff;
    --muted: #778178;
    --border: #e5e9e1;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #24352a;
    background: var(--cream);
}
.navbar {
    background: var(--dark);
    color: white;
    padding: 17px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}
.brand {
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -.5px;
}
.brand span { color: #c9d9b9; }
.nav-links {
    display: flex;
    gap: 18px;
    flex-wrap: wrap;
    align-items: center;
}
.nav-links a {
    color: #e8eee7;
    text-decoration: none;
    font-size: 13px;
}
.nav-links a:hover { color: #d9bd7a; }
.container {
    width: min(1180px, 92%);
    margin: 35px auto;
}
.eyebrow {
    color: #68816b;
    text-transform: uppercase;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
}
h1 {
    font-size: clamp(28px, 4vw, 39px);
    letter-spacing: -1px;
    margin: 10px 0;
    color: var(--dark);
}
.subtitle {
    color: var(--muted);
    line-height: 1.7;
    max-width: 750px;
    font-size: 14px;
}
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin: 25px 0;
}
.stat {
    padding: 20px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: white;
}
.stat-label {
    color: var(--muted);
    font-size: 12px;
    font-weight: 700;
}
.stat-number {
    display: block;
    font-size: 29px;
    font-weight: 800;
    color: var(--dark);
    margin: 8px 0 4px;
}
.stat-note { color: var(--muted); font-size: 11px; }
.filters {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 22px;
    margin: 25px 0;
}
.filters h2 {
    margin: 0 0 16px;
    font-size: 18px;
}
.filter-grid {
    display: grid;
    grid-template-columns: minmax(180px, 2fr) 1fr 1fr auto;
    gap: 12px;
    align-items: end;
}
.field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 7px;
}
input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #d8e0d5;
    border-radius: 9px;
    background: white;
    font: inherit;
    color: #24352a;
}
button, .reset {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 12px 17px;
    border-radius: 9px;
    border: 0;
    background: var(--green);
    color: white;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}
.reset {
    margin-top: 12px;
    background: #edf3e8;
    color: var(--green);
}
.results-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin: 30px 0 18px;
}
.results-heading h2 { margin: 0; font-size: 21px; }
.result-count {
    font-size: 12px;
    font-weight: 800;
    color: var(--green);
    background: #e5eddf;
    border-radius: 20px;
    padding: 8px 12px;
}
.passport-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
    gap: 20px;
}
.passport-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 8px 28px rgba(28,55,35,.045);
    min-width: 0;
}
.card-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
}
.batch-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    color: var(--muted);
}
.batch-code {
    font-weight: 800;
    color: var(--green);
    margin-top: 5px;
    overflow-wrap: anywhere;
}
.status {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    text-transform: capitalize;
    background: #edf3e8;
    color: #315e39;
    white-space: nowrap;
}
.status.verified { background: #dcefe0; color: #24633a; }
.status.traded { background: #e6e9f8; color: #414d8b; }
.status.harvested { background: #fff0d8; color: #875b19; }
.status.growing { background: #e4f5e7; color: #216338; }
.status.upcoming { background: #e8efff; color: #2e4e8b; }
.status.harvest-stage { background: #fff0d8; color: #875b19; }
.status.unknown { background: #f0f1ed; color: #667064; }
.stage-line {
    margin-top: 15px;
    padding: 11px 12px;
    border-radius: 9px;
    background: #f6f7f2;
    font-size: 12px;
    color: #536455;
}
.crop-name {
    font-size: 22px;
    margin: 18px 0 4px;
    color: var(--dark);
}
.scientific {
    color: var(--muted);
    font-size: 13px;
    font-style: italic;
    overflow-wrap: anywhere;
}
.details {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px 12px;
    margin-top: 20px;
    padding-top: 18px;
    border-top: 1px solid var(--border);
}
.detail-label {
    font-size: 11px;
    color: var(--muted);
    margin-bottom: 5px;
}
.detail-value {
    font-size: 13px;
    font-weight: 700;
    overflow-wrap: anywhere;
}
.notes {
    margin-top: 19px;
    padding: 14px;
    background: #f7f7f1;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.7;
    color: #5c675e;
    overflow-wrap: anywhere;
}
.farmer {
    font-size: 12px;
    margin-top: 15px;
    color: #526456;
}
.empty {
    padding: 42px 20px;
    background: white;
    border: 1px dashed #cbd5c8;
    border-radius: 16px;
    text-align: center;
    color: var(--muted);
    line-height: 1.8;
}
.back-link {
    display: inline-block;
    margin-top: 25px;
    color: var(--green);
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
}
.footer {
    padding: 25px 5%;
    text-align: center;
    color: var(--muted);
    font-size: 12px;
}
@media(max-width: 850px) {
    .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .filter-grid { grid-template-columns: 1fr 1fr; }
}
@media(max-width: 600px) {
    .container { margin-top: 25px; }
    .summary-grid, .filter-grid { grid-template-columns: 1fr; }
    .passport-card { padding: 18px; }
    .nav-links { gap: 12px; }
}
</style>
</head>

<body>
<header class="navbar">
    <div class="brand">Source<span>Via</span></div>
    <nav class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="crops.php">Marketplace</a>
        <a href="my_requests.php">My Requests</a>
        <a href="agreements.php">Agreements</a>
        <a href="../api/logout.php">Logout</a>
    </nav>
</header>

<main class="container">
    <div class="eyebrow">Traceability · Trusted sourcing</div>
    <h1>Medicinal Crop Passports</h1>
    <p class="subtitle">
        Review batch-level information from active farmers. Search crop
        records, inspect cultivation details and quality notes, and filter
        batches by passport status or cultivation stage before sourcing.
    </p>

    <section class="summary-grid">
        <div class="stat">
            <span class="stat-label">Available Passports</span>
            <strong class="stat-number"><?= $totalPassports ?></strong>
            <span class="stat-note">Matching search and passport status</span>
        </div>
        <div class="stat">
            <span class="stat-label">Growing Batches</span>
            <strong class="stat-number"><?= $growingCount ?></strong>
            <span class="stat-note">Planting date reached</span>
        </div>
        <div class="stat">
            <span class="stat-label">Verified Passports</span>
            <strong class="stat-number"><?= $verifiedCount ?></strong>
            <span class="stat-note">Saved verified status</span>
        </div>
        <div class="stat">
            <span class="stat-label">Traded Passports</span>
            <strong class="stat-number"><?= $tradedCount ?></strong>
            <span class="stat-note">Saved traded status</span>
        </div>
    </section>

    <section class="filters">
        <h2>Find a Crop Batch</h2>

        <form method="GET" action="passports.php">
            <div class="filter-grid">
                <div class="field">
                    <label for="search">Search records</label>
                    <input
                        id="search"
                        name="search"
                        type="search"
                        placeholder="Crop, batch, farmer, location..."
                        value="<?= h($search) ?>"
                    >
                </div>

                <div class="field">
                    <label for="status">Passport status</label>
                    <select id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($validStatuses as $status): ?>
                            <option
                                value="<?= h($status) ?>"
                                <?= $statusFilter === $status ? "selected" : "" ?>
                            >
                                <?= h(ucfirst($status)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="stage">Cultivation stage</label>
                    <select id="stage" name="stage">
                        <option value="">All stages</option>
                        <?php
                        $stageOptions = [
                            "growing" => "Growing",
                            "upcoming" => "Planting Upcoming",
                            "harvest" => "Harvest Date Reached",
                            "unknown" => "Dates Not Recorded"
                        ];
                        foreach ($stageOptions as $key => $label):
                        ?>
                            <option
                                value="<?= h($key) ?>"
                                <?= $stageFilter === $key ? "selected" : "" ?>
                            >
                                <?= h($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <button type="submit">Apply Filters</button>
                </div>
            </div>

            <a class="reset" href="passports.php">Reset Filters</a>
        </form>
    </section>

    <?php if ($error !== ""): ?>
        <div class="empty"><?= h($error) ?></div>
    <?php else: ?>

        <div class="results-heading">
            <h2>Crop Batch Records</h2>
            <span class="result-count">
                <?= $visibleCount ?> result<?= $visibleCount === 1 ? "" : "s" ?>
            </span>
        </div>

        <?php if (!$passports): ?>
            <div class="empty">
                <h3>No matching crop passports</h3>
                <p>Try changing your search term or filters.</p>
                <a class="back-link" href="passports.php">View all passports →</a>
                <br>
                <a class="back-link" href="crops.php">Explore marketplace →</a>
            </div>
        <?php else: ?>

            <div class="passport-grid">
                <?php foreach ($passports as $passport): ?>
                    <?php
                    $stage = cultivationStage(
                        $passport["planting_date"],
                        $passport["harvest_date"],
                        $today
                    );

                    $savedStatus = $passport["passport_status"] ?? "cultivating";

                    $statusClass = in_array(
                        $savedStatus,
                        $validStatuses,
                        true
                    ) ? $savedStatus : "cultivating";
                    ?>
                    <article class="passport-card">
                        <div class="card-top">
                            <div>
                                <div class="batch-label">Batch identification</div>
                                <div class="batch-code">
                                    <?= h($passport["batch_code"]) ?>
                                </div>
                            </div>

                            <span class="status <?= h($statusClass) ?>">
                                <?= h($savedStatus) ?>
                            </span>
                        </div>

                        <div class="stage-line">
                            Cultivation stage:
                            <strong><?= h(stageLabel($stage)) ?></strong>
                        </div>

                        <h2 class="crop-name">
                            <?= h($passport["crop_name"]) ?>
                        </h2>

                        <div class="scientific">
                            <?= h(
                                $passport["scientific_name"]
                                ?: "Scientific name not provided"
                            ) ?>
                        </div>

                        <div class="details">
                            <div>
                                <div class="detail-label">Listed quantity</div>
                                <div class="detail-value">
                                    <?= number_format((float)$passport["quantity_kg"], 2) ?> kg
                                </div>
                            </div>

                            <div>
                                <div class="detail-label">Farm location</div>
                                <div class="detail-value">
                                    <?= h($passport["location"] ?: "Not provided") ?>
                                </div>
                            </div>

                            <div>
                                <div class="detail-label">Planting date</div>
                                <div class="detail-value">
                                    <?= h($passport["planting_date"] ?: "Not recorded") ?>
                                </div>
                            </div>

                            <div>
                                <div class="detail-label">Harvest date</div>
                                <div class="detail-value">
                                    <?= h($passport["harvest_date"] ?: "Not recorded") ?>
                                </div>
                            </div>

                            <div>
                                <div class="detail-label">Cultivation method</div>
                                <div class="detail-value">
                                    <?= h($passport["cultivation_method"] ?: "Not recorded") ?>
                                </div>
                            </div>

                            <div>
                                <div class="detail-label">Passport created</div>
                                <div class="detail-value">
                                    <?= h(date(
                                        "d M Y",
                                        strtotime($passport["created_at"])
                                    )) ?>
                                </div>
                            </div>
                        </div>

                        <div class="notes">
                            <strong>Quality and cultivation notes</strong><br>
                            <?= nl2br(h(
                                $passport["quality_notes"]
                                ?: "No additional notes recorded."
                            )) ?>
                        </div>

                        <div class="farmer">
                            Farmer: <strong><?= h($passport["farmer_name"]) ?></strong>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    <?php endif; ?>

    <a class="back-link" href="dashboard.php">← Back to company dashboard</a>
</main>

<footer class="footer">
    SourceVia · From Farm Source to Trusted Supply
</footer>
</body>
</html>
