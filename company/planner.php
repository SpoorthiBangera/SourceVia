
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

$companyId = (int) $_SESSION["user_id"];
$name = htmlspecialchars(
    $_SESSION["full_name"] ?? "Company User",
    ENT_QUOTES,
    "UTF-8"
);

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$demands = [];
$crops = [];
$error = "";

try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM crop_demands
        WHERE company_id = ? AND status = 'open'
        ORDER BY delivery_date ASC, created_at DESC
    ");
    $stmt->execute([$companyId]);
    $demands = $stmt->fetchAll();

    $stmt = $pdo->query("
        SELECT
            c.id,
            c.crop_name,
            c.scientific_name,
            c.quantity_kg,
            c.expected_price,
            c.harvest_date,
            c.location,
            u.full_name AS farmer_name
        FROM crops c
        INNER JOIN users u ON u.id = c.farmer_id
        WHERE c.status = 'available'
          AND u.role = 'farmer'
          AND u.status = 'active'
        ORDER BY c.harvest_date ASC
    ");
    $crops = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());
    $error = "Unable to load planner data. Please check your database tables.";
}

$today = new DateTimeImmutable("today");

function harvestLabel($date, $today) {
    if (empty($date)) {
        return "Date not provided";
    }

    try {
        $harvest = new DateTimeImmutable($date);
        $days = (int)$today->diff($harvest)->format("%r%a");

        if ($days < 0) {
            return "Expected date passed";
        }

        if ($days === 0) {
            return "Expected today";
        }

        return $days . " days from now";
    } catch (Exception $e) {
        return "Date unavailable";
    }
}

$availableKg = 0;
foreach ($crops as $crop) {
    $availableKg += (float)$crop["quantity_kg"];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sourcing Planner | SourceVia</title>

<style>
:root {
    --green: #244a35;
    --green-dark: #183526;
    --green-soft: #e9f1e9;
    --cream: #f6f5ef;
    --white: #ffffff;
    --text: #25352b;
    --muted: #758078;
    --border: #e3e8df;
    --gold: #c29a55;
    --shadow: 0 10px 35px rgba(31, 57, 39, .07);
}
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    color: var(--text);
    background: var(--cream);
}
.topbar {
    background: var(--green-dark);
    color: white;
    padding: 17px 5%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.brand {
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -.6px;
}
.brand span { color: #c8d9a9; }
.topbar-right {
    display: flex;
    align-items: center;
    gap: 17px;
    font-size: 13px;
}
.topbar a {
    color: white;
    text-decoration: none;
}
.back-link {
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 9px;
    padding: 9px 13px;
}
.container {
    width: min(1200px, 92%);
    margin: 35px auto 60px;
}
.hero {
    position: relative;
    overflow: hidden;
    background: linear-gradient(120deg, #244a35, #38664a);
    border-radius: 22px;
    padding: 35px;
    color: white;
    margin-bottom: 24px;
    box-shadow: var(--shadow);
}
.hero:after {
    content: "";
    position: absolute;
    width: 240px;
    height: 240px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50%;
    right: -50px;
    top: -100px;
    box-shadow: 0 0 0 25px rgba(255,255,255,.035),
                0 0 0 55px rgba(255,255,255,.025);
}
.eyebrow {
    color: #d8e7c7;
    font-size: 11px;
    letter-spacing: 2px;
    font-weight: 800;
    text-transform: uppercase;
}
h1 {
    font-size: clamp(27px, 4vw, 39px);
    letter-spacing: -1px;
    margin: 12px 0;
}
.hero p {
    color: #e2ebe2;
    max-width: 650px;
    line-height: 1.7;
    margin-bottom: 0;
}
.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 30px;
}
.stat, .panel {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 17px;
    box-shadow: var(--shadow);
}
.stat { padding: 22px; }
.stat-label {
    font-size: 12px;
    color: var(--muted);
    font-weight: 600;
}
.stat-number {
    font-size: 29px;
    font-weight: 800;
    color: var(--green);
    margin-top: 10px;
}
.stat-note {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}
.section-heading {
    display: flex;
    align-items: end;
    justify-content: space-between;
    gap: 15px;
    margin: 30px 0 15px;
    flex-wrap: wrap;
}
.section-heading h2 {
    margin: 0 0 6px;
    font-size: 22px;
    letter-spacing: -.5px;
}
.section-heading p {
    margin: 0;
    color: var(--muted);
    font-size: 13px;
}
.panel { padding: 22px; }
.search {
    width: 100%;
    max-width: 380px;
    border: 1px solid var(--border);
    background: #fbfcf9;
    border-radius: 10px;
    padding: 12px 14px;
    outline: none;
    font-size: 13px;
}
.search:focus { border-color: #6d9276; }
.table-wrap { overflow-x: auto; }
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 720px;
}
th {
    background: #f7f8f3;
    color: #647168;
    text-align: left;
    padding: 13px 12px;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .5px;
}
td {
    border-bottom: 1px solid #edf0e9;
    padding: 15px 12px;
    font-size: 13px;
    vertical-align: top;
}
tr:last-child td { border-bottom: 0; }
.crop-name { font-weight: 750; color: var(--green); }
.subtext {
    color: var(--muted);
    font-size: 11px;
    margin-top: 5px;
}
.pill {
    display: inline-block;
    border-radius: 20px;
    padding: 6px 9px;
    font-size: 11px;
    font-weight: 700;
    background: var(--green-soft);
    color: var(--green);
}
.pill.gold { background: #faf0dc; color: #886529; }
.empty {
    text-align: center;
    padding: 35px 15px;
    color: var(--muted);
    font-size: 14px;
}
.empty strong {
    display: block;
    color: var(--text);
    margin-bottom: 8px;
}
.btn {
    display: inline-block;
    text-decoration: none;
    background: var(--green);
    color: white;
    padding: 10px 14px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
}
.btn:hover { background: var(--green-dark); }
.note {
    margin-top: 17px;
    padding: 14px 16px;
    background: #f5f8f1;
    border: 1px solid #e0e9d9;
    border-radius: 11px;
    color: #586b5c;
    font-size: 12px;
    line-height: 1.7;
}
.error {
    padding: 15px;
    background: #fff0ed;
    color: #a33b2b;
    border-radius: 10px;
    margin-bottom: 18px;
}
footer {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 12px;
}
@media (max-width: 700px) {
    .stats { grid-template-columns: 1fr; }
    .hero { padding: 25px; }
    .panel { padding: 14px; }
    .topbar-right { flex-wrap: wrap; }
}
</style>
</head>

<body>
<header class="topbar">
    <div class="brand">Source<span>Via</span></div>
    <div class="topbar-right">
        <span>Welcome, <?= $name ?></span>
        <a class="back-link" href="dashboard.php">← Dashboard</a>
        <a class="back-link" href="../api/logout.php">Logout</a>
    </div>
</header>

<main class="container">
    <section class="hero">
        <div class="eyebrow">Company Workspace / Planning</div>
        <h1>Sourcing Planner</h1>
        <p>
            Compare your open medicinal crop demands with farmers'
            available listings and expected harvest dates. Plan your
            sourcing around quantity, price and delivery requirements.
        </p>
    </section>

    <?php if ($error !== ""): ?>
        <div class="error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">
            <div class="stat-label">Your Open Demands</div>
            <div class="stat-number"><?= count($demands) ?></div>
            <div class="stat-note">Requirements awaiting supply</div>
        </div>
        <div class="stat">
            <div class="stat-label">Available Crop Listings</div>
            <div class="stat-number"><?= count($crops) ?></div>
            <div class="stat-note">Listed by active farmers</div>
        </div>
        <div class="stat">
            <div class="stat-label">Total Listed Quantity</div>
            <div class="stat-number">
                <?= number_format($availableKg, 0) ?>
                <span style="font-size:14px">kg</span>
            </div>
            <div class="stat-note">Across available crop listings</div>
        </div>
    </section>

    <section class="section-heading">
        <div>
            <h2>Your sourcing requirements</h2>
            <p>Open demands created by your company.</p>
        </div>
        <a class="btn" href="demands.php">Manage Demands ↗</a>
    </section>

    <section class="panel">
        <?php if (empty($demands)): ?>
            <div class="empty">
                <strong>No open demands yet</strong>
                Create a crop demand to start planning your supply.
                <p><a class="btn" href="demands.php">Create a Demand</a></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Medicinal Crop</th>
                            <th>Required Quantity</th>
                            <th>Target Price/kg</th>
                            <th>Delivery Date</th>
                            <th>Matching Listings</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($demands as $demand): ?>
                        <?php
                        $matches = [];
                        foreach ($crops as $crop) {
                            if (strcasecmp(trim($crop["crop_name"]), trim($demand["crop_name"])) === 0) {
                                $matches[] = $crop;
                            }
                        }
                        $matchingKg = 0;
                        foreach ($matches as $match) {
                            $matchingKg += (float)$match["quantity_kg"];
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="crop-name"><?= h($demand["crop_name"]) ?></div>
                                <div class="subtext"><?= h($demand["location"] ?: "Location not specified") ?></div>
                            </td>
                            <td><?= number_format((float)$demand["required_quantity_kg"], 2) ?> kg</td>
                            <td>
                                <?= $demand["target_price_per_kg"] !== null
                                    ? "₹" . number_format((float)$demand["target_price_per_kg"], 2)
                                    : "Not specified" ?>
                            </td>
                            <td><?= !empty($demand["delivery_date"]) ? h(date("d M Y", strtotime($demand["delivery_date"]))) : "Flexible" ?></td>
                            <td>
                                <?php if (count($matches) > 0): ?>
                                    <span class="pill"><?= count($matches) ?> listing(s)</span>
                                    <div class="subtext"><?= number_format($matchingKg, 2) ?> kg listed</div>
                                <?php else: ?>
                                    <span class="pill gold">No exact match</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="section-heading">
        <div>
            <h2>Farm supply and harvest outlook</h2>
            <p>Review available crops and their expected harvest dates.</p>
        </div>
        <a class="btn" href="crops.php">Open Marketplace ↗</a>
    </section>

    <section class="panel">
        <?php if (empty($crops)): ?>
            <div class="empty">
                <strong>No available crop listings</strong>
                Available farmer listings will appear here when published.
            </div>
        <?php else: ?>
            <input
                class="search"
                id="cropSearch"
                type="search"
                placeholder="Search crop, farmer or location..."
                aria-label="Search crop listings"
                style="margin-bottom:18px"
            >
            <div class="table-wrap">
                <table id="cropTable">
                    <thead>
                        <tr>
                            <th>Crop</th>
                            <th>Farmer</th>
                            <th>Available Quantity</th>
                            <th>Expected Price/kg</th>
                            <th>Expected Harvest</th>
                            <th>Location</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($crops as $crop): ?>
                        <tr class="crop-row">
                            <td>
                                <div class="crop-name"><?= h($crop["crop_name"]) ?></div>
                                <?php if (!empty($crop["scientific_name"])): ?>
                                    <div class="subtext"><?= h($crop["scientific_name"]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= h($crop["farmer_name"]) ?></td>
                            <td><?= number_format((float)$crop["quantity_kg"], 2) ?> kg</td>
                            <td>
                                <?= $crop["expected_price"] !== null
                                    ? "₹" . number_format((float)$crop["expected_price"], 2)
                                    : "Not specified" ?>
                            </td>
                            <td>
                                <?php if (!empty($crop["harvest_date"])): ?>
                                    <?= h(date("d M Y", strtotime($crop["harvest_date"]))) ?>
                                    <div class="subtext"><?= h(harvestLabel($crop["harvest_date"], $today)) ?></div>
                                <?php else: ?>
                                    Not provided
                                <?php endif; ?>
                            </td>
                            <td><?= h($crop["location"] ?: "Not specified") ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="note">
            <strong>Planning tip:</strong> A matching crop name and listed quantity do not
            guarantee that a delivery can be fulfilled. Confirm harvest timing, quality,
            final price and delivery arrangements with the farmer before creating an agreement.
        </div>
    </section>
</main>

<footer>© <?= date("Y") ?> SourceVia · From Farm Source to Trusted Supply</footer>

<script>
const searchInput = document.getElementById("cropSearch");

if (searchInput) {
    searchInput.addEventListener("input", function () {
        const query = this.value.toLowerCase().trim();

        document.querySelectorAll(".crop-row").forEach(function (row) {
            row.style.display = row.innerText.toLowerCase().includes(query)
                ? ""
                : "none";
        });
    });
}
</script>
</body>
</html>