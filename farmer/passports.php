
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

$farmerId = (int) $_SESSION["user_id"];
$message = "";
$error = "";
$today = date("Y-m-d");

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

/*
|--------------------------------------------------------------------------
| Calculate a display-only cultivation stage
|--------------------------------------------------------------------------
| This does not change the saved passport workflow status.
*/
function cultivationStage($plantingDate, $harvestDate, $today) {
    if (empty($plantingDate)) {
        return "Dates Not Recorded";
    }

    if ($plantingDate > $today) {
        return "Planting Upcoming";
    }

    if (!empty($harvestDate) && $harvestDate <= $today) {
        return "Harvest Date Reached";
    }

    return "Growing";
}

function stageClass($stage) {
    switch ($stage) {
        case "Growing":
            return "growing";
        case "Planting Upcoming":
            return "upcoming";
        case "Harvest Date Reached":
            return "harvest";
        default:
            return "unknown";
    }
}

/*
|--------------------------------------------------------------------------
| Create passport
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cropId = (int)($_POST["crop_id"] ?? 0);
    $batchCode = trim($_POST["batch_code"] ?? "");
    $plantingDate = $_POST["planting_date"] ?? "";
    $harvestDate = $_POST["harvest_date"] ?? "";
    $method = trim($_POST["cultivation_method"] ?? "");
    $notes = trim($_POST["quality_notes"] ?? "");

    if ($cropId <= 0 || $batchCode === "") {
        $error = "Select a crop and enter a batch code.";
    } elseif (
        ($plantingDate !== "" &&
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $plantingDate)) ||
        ($harvestDate !== "" &&
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $harvestDate))
    ) {
        $error = "Please enter valid planting and harvest dates.";
    } elseif (
        ($plantingDate !== "" &&
            !checkdate(
                (int)substr($plantingDate, 5, 2),
                (int)substr($plantingDate, 8, 2),
                (int)substr($plantingDate, 0, 4)
            )) ||
        ($harvestDate !== "" &&
            !checkdate(
                (int)substr($harvestDate, 5, 2),
                (int)substr($harvestDate, 8, 2),
                (int)substr($harvestDate, 0, 4)
            ))
    ) {
        $error = "Please enter valid calendar dates.";
    } elseif (
        $plantingDate !== "" &&
        $harvestDate !== "" &&
        $harvestDate < $plantingDate
    ) {
        $error = "Harvest date cannot be earlier than planting date.";
    } else {
        $check = $pdo->prepare(
            "SELECT id FROM crops
             WHERE id = ? AND farmer_id = ?"
        );
        $check->execute([$cropId, $farmerId]);

        if (!$check->fetch()) {
            $error = "Please select your own crop listing.";
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO crop_passports
                    (
                        crop_id,
                        farmer_id,
                        batch_code,
                        planting_date,
                        harvest_date,
                        cultivation_method,
                        quality_notes
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                $stmt->execute([
                    $cropId,
                    $farmerId,
                    $batchCode,
                    $plantingDate ?: null,
                    $harvestDate ?: null,
                    $method ?: null,
                    $notes ?: null
                ]);

                $message = "Crop passport created successfully.";
            } catch (PDOException $e) {
                if ($e->getCode() === "23000") {
                    $error = "Batch code already exists. Choose another.";
                } else {
                    error_log($e->getMessage());
                    $error = "Could not create passport. Please check the database.";
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Fetch this farmer's crop listings
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare(
    "SELECT id, crop_name, quantity_kg
     FROM crops
     WHERE farmer_id = ?
     ORDER BY created_at DESC"
);
$stmt->execute([$farmerId]);
$crops = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Fetch this farmer's passports
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare(
    "SELECT
        cp.*,
        c.crop_name,
        c.scientific_name,
        c.quantity_kg,
        c.location
     FROM crop_passports cp
     JOIN crops c ON c.id = cp.crop_id
     WHERE cp.farmer_id = ?
     ORDER BY cp.created_at DESC"
);
$stmt->execute([$farmerId]);
$passports = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| Dashboard summary
|--------------------------------------------------------------------------
*/
$totalPassports = count($passports);
$growingCount = 0;
$harvestCount = 0;
$verifiedCount = 0;
$tradedCount = 0;

foreach ($passports as $p) {
    $stage = cultivationStage(
        $p["planting_date"],
        $p["harvest_date"],
        $today
    );

    if ($stage === "Growing") {
        $growingCount++;
    }

    if ($stage === "Harvest Date Reached") {
        $harvestCount++;
    }

    if ($p["status"] === "verified") {
        $verifiedCount++;
    }

    if ($p["status"] === "traded") {
        $tradedCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Medicinal Crop Passport | SourceVia</title>

<style>
:root {
    --green: #244a35;
    --dark: #183526;
    --cream: #f6f4ec;
    --muted: #738074;
    --border: #e1e7dd;
}
* {
    box-sizing: border-box;
}
body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    color: #26392c;
    background: var(--cream);
}
header {
    background: var(--dark);
    color: white;
    padding: 19px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
header a {
    color: white;
    text-decoration: none;
}
.brand {
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -0.5px;
}
.brand span {
    color: #b8d6a5;
}
main {
    max-width: 1150px;
    margin: 32px auto;
    padding: 0 20px;
}
.back {
    color: var(--green);
    text-decoration: none;
    font-weight: 700;
}
.hero {
    padding: 34px;
    color: white;
    border-radius: 18px;
    background: linear-gradient(120deg, #183526, #527950);
    margin: 22px 0;
    position: relative;
    overflow: hidden;
}
.eyebrow {
    text-transform: uppercase;
    letter-spacing: 1.8px;
    font-size: 11px;
    font-weight: 800;
    color: #d5e7c8;
}
.hero h1 {
    margin: 12px 0;
    font-size: clamp(27px, 4vw, 38px);
}
.hero p {
    line-height: 1.8;
    max-width: 700px;
    color: #edf4e9;
    margin-bottom: 0;
}
.summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 24px;
}
.stat {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 19px;
}
.stat-label {
    color: var(--muted);
    font-size: 12px;
    font-weight: 700;
}
.stat-value {
    display: block;
    font-size: 28px;
    font-weight: 800;
    margin: 9px 0 4px;
    color: var(--dark);
}
.stat small {
    color: var(--muted);
    font-size: 12px;
}
.panel {
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 25px;
    margin-bottom: 24px;
}
.panel-heading {
    margin: 0 0 7px;
    font-size: 21px;
}
.panel-intro {
    color: var(--muted);
    line-height: 1.7;
    margin: 0 0 22px;
    font-size: 14px;
}
.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.full {
    grid-column: 1 / -1;
}
label {
    font-size: 13px;
    font-weight: 700;
}
input, select, textarea {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #d8e0d5;
    border-radius: 9px;
    font: inherit;
    color: #26392c;
    background: #fff;
}
input:focus, select:focus, textarea:focus {
    outline: 2px solid #b8d6a5;
    border-color: var(--green);
}
textarea {
    min-height: 95px;
    resize: vertical;
}
button {
    border: 0;
    border-radius: 9px;
    padding: 13px 20px;
    background: var(--green);
    color: white;
    font-weight: 700;
    cursor: pointer;
    font: inherit;
}
button:hover {
    background: #315e43;
}
.notice {
    padding: 14px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 14px;
}
.success {
    background: #e5f5e6;
    color: #205b2b;
}
.error {
    background: #fff0ec;
    color: #a33524;
}
.cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}
.passport {
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 21px;
    background: #fff;
    min-width: 0;
}
.passport-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}
.passport h3 {
    margin: 0 0 6px;
    font-size: 19px;
}
.scientific {
    color: var(--muted);
    font-size: 13px;
    font-style: italic;
}
.batch {
    display: inline-block;
    background: #edf4e9;
    color: var(--green);
    padding: 8px 10px;
    border-radius: 7px;
    overflow-wrap: anywhere;
    font-weight: 800;
    font-size: 12px;
    margin: 17px 0 5px;
}
.badges {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    margin: 10px 0 16px;
}
.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #f0f2e8;
    color: #43533e;
    font-size: 11px;
    font-weight: 800;
    text-transform: capitalize;
}
.growing {
    background: #e4f5e7;
    color: #216338;
}
.upcoming {
    background: #e8efff;
    color: #2e4e8b;
}
.harvest {
    background: #fff0d7;
    color: #8a5411;
}
.unknown {
    background: #f0f1ed;
    color: #667064;
}
.verified {
    background: #dff4e7;
    color: #1f653d;
}
.traded {
    background: #e7e8ff;
    color: #41438b;
}
.details {
    font-size: 13px;
    line-height: 1.9;
    overflow-wrap: anywhere;
}
.details strong {
    color: #344c39;
}
.detail-divider {
    height: 1px;
    background: #edf0e9;
    margin: 14px 0;
}
.empty {
    text-align: center;
    padding: 28px 12px;
    color: var(--muted);
    line-height: 1.8;
}
.muted {
    color: var(--muted);
    line-height: 1.7;
}
.section-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 20px;
}
.count {
    background: #edf4e9;
    color: var(--green);
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
}
@media(max-width: 800px) {
    .summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media(max-width: 600px) {
    .grid, .cards, .summary {
        grid-template-columns: 1fr;
    }
    .full {
        grid-column: auto;
    }
    .panel, .hero {
        padding: 20px;
    }
    main {
        padding: 0 14px;
    }
}
</style>
</head>

<body>
<header>
    <a class="brand" href="dashboard.php">Source<span>Via</span></a>
    <div>
        Welcome, <?= h($_SESSION["full_name"] ?? "Farmer") ?>
        &nbsp; | &nbsp;
        <a href="../api/logout.php">Logout</a>
    </div>
</header>

<main>
    <p><a class="back" href="dashboard.php">← Farmer Dashboard</a></p>

    <section class="hero">
        <div class="eyebrow">Traceability · Cultivation · Trust</div>
        <h1>Medicinal Crop Passport</h1>
        <p>
            Give every medicinal crop batch a digital identity.
            Record its source, planting and harvest dates, cultivation
            method and quality observations so sourcing companies can
            review its background.
        </p>
    </section>

    <section class="summary">
        <div class="stat">
            <span class="stat-label">Total Passports</span>
            <strong class="stat-value"><?= $totalPassports ?></strong>
            <small>Registered crop batches</small>
        </div>
        <div class="stat">
            <span class="stat-label">Currently Growing</span>
            <strong class="stat-value"><?= $growingCount ?></strong>
            <small>Planting date reached</small>
        </div>
        <div class="stat">
            <span class="stat-label">Harvest Date Reached</span>
            <strong class="stat-value"><?= $harvestCount ?></strong>
            <small>Review harvest progress</small>
        </div>
        <div class="stat">
            <span class="stat-label">Verified / Traded</span>
            <strong class="stat-value"><?= $verifiedCount + $tradedCount ?></strong>
            <small><?= $verifiedCount ?> verified · <?= $tradedCount ?> traded</small>
        </div>
    </section>

    <?php if ($message): ?>
        <div class="notice success"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2 class="panel-heading">Create a Crop Passport</h2>
        <p class="panel-intro">
            Create one unique passport for each batch you want to track.
            Choose a crop already registered in your crop listings.
        </p>

        <?php if (!$crops): ?>
            <div class="empty">
                <strong>No crop listings found.</strong><br>
                Add a crop listing before creating its passport.<br><br>
                <a class="back" href="crops.php">Go to My Crop Listings →</a>
            </div>
        <?php else: ?>
        <form method="POST">
            <div class="grid">
                <div class="field full">
                    <label for="crop_id">Your Crop *</label>
                    <select id="crop_id" name="crop_id" required>
                        <option value="">Select a crop listing</option>
                        <?php foreach ($crops as $crop): ?>
                            <option
                                value="<?= (int)$crop["id"] ?>"
                                <?= (isset($_POST["crop_id"]) &&
                                    (int)$_POST["crop_id"] === (int)$crop["id"])
                                    ? "selected" : "" ?>
                            >
                                <?= h($crop["crop_name"]) ?>
                                — <?= h($crop["quantity_kg"]) ?> kg
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="batch_code">Unique Batch Code *</label>
                    <input
                        id="batch_code"
                        name="batch_code"
                        maxlength="50"
                        placeholder="SV-ASH-001"
                        value="<?= h($_POST["batch_code"] ?? "") ?>"
                        required
                    >
                    <small class="muted">Every batch needs a unique code.</small>
                </div>

                <div class="field">
                    <label for="cultivation_method">Cultivation Method</label>
                    <select id="cultivation_method" name="cultivation_method">
                        <option value="">Select method</option>
                        <?php
                        $methods = ["Organic", "Natural", "Conventional", "Other"];
                        foreach ($methods as $option):
                        ?>
                            <option
                                value="<?= h($option) ?>"
                                <?= ($_POST["cultivation_method"] ?? "") === $option
                                    ? "selected" : "" ?>
                            >
                                <?= h($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="planting_date">Planting Date</label>
                    <input
                        type="date"
                        id="planting_date"
                        name="planting_date"
                        value="<?= h($_POST["planting_date"] ?? "") ?>"
                    >
                </div>

                <div class="field">
                    <label for="harvest_date">Expected / Actual Harvest Date</label>
                    <input
                        type="date"
                        id="harvest_date"
                        name="harvest_date"
                        value="<?= h($_POST["harvest_date"] ?? "") ?>"
                    >
                    <small class="muted">
                        Enter the planned date or actual date when harvested.
                    </small>
                </div>

                <div class="field full">
                    <label for="quality_notes">Cultivation and Quality Notes</label>
                    <textarea
                        id="quality_notes"
                        name="quality_notes"
                        placeholder="Growing conditions, handling methods, quality observations..."
                    ><?= h($_POST["quality_notes"] ?? "") ?></textarea>
                </div>

                <div class="field full">
                    <button type="submit">Create Crop Passport →</button>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="section-title">
            <div>
                <h2 class="panel-heading">My Crop Passports</h2>
                <p class="panel-intro" style="margin:6px 0 0">
                    Review batch details and current cultivation progress.
                </p>
            </div>
            <span class="count"><?= $totalPassports ?> Batches</span>
        </div>

        <?php if (!$passports): ?>
            <div class="empty">
                <strong>Your passport collection is empty.</strong><br>
                Create your first passport above to start recording batch traceability.
            </div>
        <?php else: ?>
        <div class="cards">
            <?php foreach ($passports as $p): ?>
                <?php
                $stage = cultivationStage(
                    $p["planting_date"],
                    $p["harvest_date"],
                    $today
                );

                $savedStatus = $p["status"] ?? "cultivating";
                $savedClass = in_array(
                    $savedStatus,
                    ["cultivating", "harvested", "verified", "traded"],
                    true
                ) ? $savedStatus : "cultivating";
                ?>
                <article class="passport">
                    <div class="passport-top">
                        <div>
                            <h3><?= h($p["crop_name"]) ?></h3>
                            <div class="scientific">
                                <?= h($p["scientific_name"] ?: "Scientific name not provided") ?>
                            </div>
                        </div>
                    </div>

                    <div class="batch">
                        BATCH: <?= h($p["batch_code"]) ?>
                    </div>

                    <div class="badges">
                        <span class="status <?= h(stageClass($stage)) ?>">
                            <?= h($stage) ?>
                        </span>
                        <span class="status <?= h($savedClass) ?>">
                            Passport: <?= h($savedStatus) ?>
                        </span>
                    </div>

                    <div class="details">
                        <strong>Listed Quantity:</strong>
                        <?= h($p["quantity_kg"]) ?> kg<br>

                        <strong>Farm Location:</strong>
                        <?= h($p["location"] ?: "Not provided") ?><br>

                        <strong>Planting Date:</strong>
                        <?= h($p["planting_date"] ?: "Not recorded") ?><br>

                        <strong>Harvest Date:</strong>
                        <?= h($p["harvest_date"] ?: "Not recorded") ?><br>

                        <strong>Cultivation Method:</strong>
                        <?= h($p["cultivation_method"] ?: "Not specified") ?>
                    </div>

                    <div class="detail-divider"></div>

                    <div class="details">
                        <strong>Quality Notes</strong><br>
                        <?= nl2br(h($p["quality_notes"] ?: "No notes added.")) ?>
                        <br><br>
                        <strong>Passport Created:</strong>
                        <?= h($p["created_at"]) ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
