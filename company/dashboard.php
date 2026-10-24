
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

$name = htmlspecialchars(
    $_SESSION["full_name"] ?? "Company User",
    ENT_QUOTES,
    "UTF-8"
);

$companyId = (int) $_SESSION["user_id"];

// Dashboard statistics
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM crop_demands WHERE company_id = ?"
);
$stmt->execute([$companyId]);
$totalDemands = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM crop_demands
     WHERE company_id = ? AND status = 'open'"
);
$stmt->execute([$companyId]);
$openDemands = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM sourcing_requests WHERE company_id = ?"
);
$stmt->execute([$companyId]);
$totalRequests = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM sourcing_requests
     WHERE company_id = ? AND status = 'pending'"
);
$stmt->execute([$companyId]);
$pendingRequests = (int) $stmt->fetchColumn();

// Trade agreement statistics
$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'proposed'), 0) AS proposed,
        COALESCE(SUM(status = 'confirmed'), 0) AS confirmed,
        COALESCE(SUM(status = 'completed'), 0) AS completed
     FROM trade_agreements
     WHERE company_id = ?"
);
$stmt->execute([$companyId]);
$agreementStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalAgreements = (int) ($agreementStats["total"] ?? 0);
$proposedAgreements = (int) ($agreementStats["proposed"] ?? 0);
$confirmedAgreements = (int) ($agreementStats["confirmed"] ?? 0);
$completedAgreements = (int) ($agreementStats["completed"] ?? 0);

// Delivery statistics
$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status IN ('dispatched', 'delivered')), 0) AS in_transit,
        COALESCE(SUM(status = 'received'), 0) AS received
     FROM crop_deliveries
     WHERE company_id = ?"
);
$stmt->execute([$companyId]);
$deliveryStats = $stmt->fetch(PDO::FETCH_ASSOC);

$totalDeliveries = (int) ($deliveryStats["total"] ?? 0);
$inTransitDeliveries = (int) ($deliveryStats["in_transit"] ?? 0);
$receivedDeliveries = (int) ($deliveryStats["received"] ?? 0);

// Recent demands
$stmt = $pdo->prepare(
    "SELECT crop_name, required_quantity_kg, status, created_at
     FROM crop_demands
     WHERE company_id = ?
     ORDER BY created_at DESC
     LIMIT 5"
);
$stmt->execute([$companyId]);
$recentDemands = $stmt->fetchAll(PDO::FETCH_ASSOC);

function h($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Company Dashboard | SourceVia</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: #f5f5ef;
    color: #20372b;
}

header {
    background: #183b2b;
    color: white;
    padding: 20px 6%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
}

.brand {
    font-size: 24px;
    font-weight: bold;
    letter-spacing: 0.5px;
}

.brand span {
    color: #b8d7a9;
}

.header-right {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.welcome-user {
    font-size: 14px;
    color: #e3eee2;
}

header a {
    color: white;
    text-decoration: none;
    padding: 10px 15px;
    border: 1px solid #6c8a75;
    border-radius: 8px;
    font-size: 14px;
}

header a:hover {
    background: #2a5039;
}

main {
    max-width: 1250px;
    margin: auto;
    padding: 35px 6%;
}

.welcome {
    background: linear-gradient(120deg, #ffffff, #e8f1e4);
    border: 1px solid #e3e9df;
    border-radius: 18px;
    padding: 34px;
    margin-bottom: 28px;
    position: relative;
    overflow: hidden;
}

.tag {
    color: #39734c;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 2px;
}

.welcome h1 {
    font-size: clamp(27px, 4vw, 38px);
    margin: 12px 0;
}

.muted {
    color: #69776d;
    line-height: 1.8;
}

.welcome .muted {
    max-width: 680px;
}

.action {
    display: inline-block;
    margin-top: 8px;
    padding: 12px 16px;
    background: #24563b;
    color: white;
    border-radius: 8px;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
    transition: background 0.2s, transform 0.2s;
}

.action:hover {
    background: #183b2b;
    transform: translateY(-1px);
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 35px;
}

.stat {
    background: white;
    border: 1px solid #e3e8df;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 5px 18px rgba(32, 55, 43, 0.04);
}

.stat p {
    color: #69776d;
    font-size: 13px;
    line-height: 1.6;
    margin: 0 0 12px;
}

.stat h2 {
    margin: 0;
    font-size: 31px;
    color: #24563b;
}

.section-heading {
    margin: 32px 0 18px;
}

.section-heading h2 {
    margin: 0 0 8px;
    font-size: 24px;
}

.section-heading p {
    margin: 0;
}

.cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.card {
    background: white;
    border: 1px solid #e3e8df;
    border-radius: 16px;
    padding: 25px;
    box-shadow: 0 5px 18px rgba(32, 55, 43, 0.04);
    transition: transform 0.2s, box-shadow 0.2s;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}

.card:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 24px rgba(32, 55, 43, 0.08);
    border-color: #cbdcc8;
}

.card-icon {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #edf4eb;
    border-radius: 12px;
    font-size: 22px;
    margin-bottom: 17px;
}

.card h3 {
    margin: 0 0 10px;
    font-size: 19px;
}

.card p {
    color: #69776d;
    line-height: 1.8;
    font-size: 14px;
    margin: 0 0 18px;
}

.card .action {
    margin-top: auto;
}

.status {
    display: inline-block;
    padding: 7px 11px;
    background: #edf4eb;
    color: #24563b;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.agreement-stats {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin: 0 0 20px;
}

.agreement-stat {
    background: #f5f7f2;
    border: 1px solid #e8ede4;
    border-radius: 9px;
    padding: 12px;
}

.agreement-stat span {
    display: block;
    color: #69776d;
    font-size: 12px;
    margin-bottom: 7px;
}

.agreement-stat strong {
    color: #24563b;
    font-size: 22px;
}

.recent {
    background: white;
    border: 1px solid #e3e8df;
    border-radius: 15px;
    padding: 24px;
    box-shadow: 0 5px 18px rgba(32, 55, 43, 0.04);
}

.demand-row {
    padding: 17px 0;
    border-bottom: 1px solid #e6e9e2;
}

.demand-row:first-child {
    padding-top: 0;
}

.demand-row:last-child {
    border-bottom: none;
}

.demand-row h3 {
    margin: 0 0 8px;
    font-size: 17px;
}

.demand-row p {
    margin: 0 0 10px;
    font-size: 14px;
}

footer {
    text-align: center;
    color: #7b867c;
    font-size: 13px;
    padding: 25px 15px;
    border-top: 1px solid #e5e8e0;
    margin-top: 15px;
}

@media (max-width: 900px) {
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 650px) {
    header {
        padding: 18px 5%;
    }

    main {
        padding: 25px 5%;
    }

    .welcome {
        padding: 24px;
    }

    .stats,
    .cards {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 400px) {
    .agreement-stats {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<header>
    <div class="brand">Source<span>Via</span></div>

    <div class="header-right">
        <span class="welcome-user">
            Welcome, <?= $name ?>
        </span>
        <a href="../api/logout.php">Log out ↗</a>
    </div>
</header>

<main>

    <section class="welcome">
        <p class="tag">COMPANY PORTAL</p>

        <h1>Welcome, <?= $name ?>!</h1>

        <p class="muted">
            Source medicinal crops directly from farmers.
            Publish your requirements, compare crop availability,
            and build reliable, traceable supply relationships.
        </p>

        <a class="action" href="publish_demand.php">
            + Publish Crop Demand
        </a>
    </section>

    <section class="stats">

        <article class="stat">
            <p>Total Published Demands</p>
            <h2><?= $totalDemands ?></h2>
        </article>

        <article class="stat">
            <p>Open Demands</p>
            <h2><?= $openDemands ?></h2>
        </article>

        <article class="stat">
            <p>Total Sourcing Requests</p>
            <h2><?= $totalRequests ?></h2>
        </article>

        <article class="stat">
            <p>Pending Responses</p>
            <h2><?= $pendingRequests ?></h2>
        </article>

    </section>

    <div class="section-heading">
        <h2>Company Workspace</h2>
        <p class="muted">
            Manage your medicinal crop sourcing activities.
        </p>
    </div>

    <section class="cards">

        <article class="card">
            <div class="card-icon">📢</div>
            <h3>Crop Demand Board</h3>
            <p>
                Publish medicinal crop requirements, specify
                quantities and target prices, and track your demands.
            </p>
            <a class="action" href="demands.php">Manage Demands →</a>
        </article>

        <article class="card">
            <div class="card-icon">🌿</div>
            <h3>Medicinal Crop Marketplace</h3>
            <p>
                Explore crops listed by registered farmers.
                Compare available quantities, expected prices,
                harvest dates, and farm locations.
            </p>
            <a class="action" href="crops.php">Explore Available Crops →</a>
        </article>

        <article class="card">
            <div class="card-icon">🤝</div>
            <h3>My Sourcing Requests</h3>
            <p>
                Track requests sent to farmers, review quantities
                and offered prices, and check farmer responses.
            </p>
            <a class="action" href="my_requests.php">Track My Requests →</a>
        </article>

        <article class="card">
            <div class="card-icon">📄</div>
            <h3>Trade Agreements</h3>
            <p>
                Manage proposed sourcing agreements, review farmer
                confirmations, and track completed medicinal crop trades.
            </p>

            <div class="agreement-stats">
                <div class="agreement-stat">
                    <span>Total</span>
                    <strong><?= $totalAgreements ?></strong>
                </div>
                <div class="agreement-stat">
                    <span>Proposed</span>
                    <strong><?= $proposedAgreements ?></strong>
                </div>
                <div class="agreement-stat">
                    <span>Confirmed</span>
                    <strong><?= $confirmedAgreements ?></strong>
                </div>
            </div>

            <a class="action" href="agreements.php">Manage Agreements →</a>
        </article>

        <article class="card">
            <div class="card-icon">📅</div>
            <h3>Sourcing Planner</h3>
            <p>
                Plan future crop requirements using company demands
                and farmers' expected harvest schedules. Compare
                available quantities and expected harvest dates.
            </p>
            <a class="action" href="planner.php">Open Sourcing Planner →</a>
        </article>

        <article class="card">
            <div class="card-icon">🔎</div>
            <h3>Medicinal Crop Passport</h3>
            <p>
                Review medicinal crop batch details, farmer information,
                cultivation methods, harvest dates and recorded quality
                notes before making sourcing decisions.
            </p>
            <a class="action" href="passports.php">Explore Crop Passports →</a>
        </article>

        <article class="card">
            <div class="card-icon">🚚</div>
            <h3>Delivery Tracking</h3>
            <p>
                Monitor crop dispatches, review tracking references,
                check expected arrival dates, and confirm receipt
                when medicinal crops arrive at your location.
            </p>

            <div class="agreement-stats">
                <div class="agreement-stat">
                    <span>Total Deliveries</span>
                    <strong><?= $totalDeliveries ?></strong>
                </div>
                <div class="agreement-stat">
                    <span>In Transit</span>
                    <strong><?= $inTransitDeliveries ?></strong>
                </div>
                <div class="agreement-stat">
                    <span>Received</span>
                    <strong><?= $receivedDeliveries ?></strong>
                </div>
            </div>

            <a class="action" href="deliveries.php">Track Deliveries →</a>
        </article>

    </section>

    <div class="section-heading">
        <h2>Recently Published Demands</h2>
        <p class="muted">
            A quick view of your latest crop requirements.
        </p>
    </div>

    <section class="recent">

        <?php if (empty($recentDemands)): ?>

            <p class="muted">
                No demands yet. Publish your first crop requirement
                to get started.
            </p>

        <?php else: ?>

            <?php foreach ($recentDemands as $demand): ?>
                <article class="demand-row">
                    <h3><?= h($demand["crop_name"]) ?></h3>

                    <p class="muted">
                        Required quantity:
                        <?= h($demand["required_quantity_kg"]) ?> kg
                    </p>

                    <span class="status">
                        <?= h(ucfirst($demand["status"])) ?>
                    </span>
                </article>
            <?php endforeach; ?>

            <a class="action" href="demands.php">View All Demands →</a>

        <?php endif; ?>

    </section>

</main>

<footer>
    SourceVia · From Farm Source to Trusted Supply
</footer>

</body>
</html>
