```php
<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.html");
    exit;
}

require_once __DIR__ . "/../config/database.php";

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function countQuery(PDO $pdo, string $sql): int {
    try {
        return (int)$pdo->query($sql)->fetchColumn();
    } catch (PDOException $e) {
        error_log("SourceVia dashboard: " . $e->getMessage());
        return 0;
    }
}

$dbError = "";

try {
    // Registered farmer and company accounts
    $stmt = $pdo->query(
        "SELECT id, full_name, email, phone, role, status, created_at
         FROM users
         WHERE role IN ('farmer', 'company')
         ORDER BY created_at DESC"
    );

    $users = $stmt->fetchAll();

    $total = count($users);
    $pending = 0;
    $active = 0;
    $suspended = 0;

    foreach ($users as $user) {
        if ($user["status"] === "pending") $pending++;
        if ($user["status"] === "active") $active++;
        if ($user["status"] === "suspended") $suspended++;
    }
} catch (PDOException $e) {
    error_log("SourceVia users query: " . $e->getMessage());
    $users = [];
    $total = $pending = $active = $suspended = 0;
    $dbError = "Could not load registered users. Check the database connection and users table.";
}

// Platform statistics
$cropTotal = countQuery($pdo, "SELECT COUNT(*) FROM crops");
$availableCrops = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM crops WHERE status = 'available'"
);

$requestTotal = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM sourcing_requests"
);
$pendingRequests = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM sourcing_requests WHERE status = 'pending'"
);

$agreementTotal = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM trade_agreements"
);
$confirmedAgreements = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM trade_agreements WHERE status = 'confirmed'"
);

$deliveryTotal = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM crop_deliveries"
);
$inTransitDeliveries = countQuery(
    $pdo,
    "SELECT COUNT(*) FROM crop_deliveries
     WHERE status IN ('dispatched', 'delivered')"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard | SourceVia</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: #f5f6f2;
    color: #20372b;
}

header {
    background: #173b2b;
    color: white;
    padding: 20px 5%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.brand { font-size: 25px; font-weight: 800; }
.brand span { color: #c8dfac; }

.header-actions {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.header-actions a {
    color: white;
    text-decoration: none;
    border: 1px solid #ffffff55;
    padding: 9px 14px;
    border-radius: 8px;
    font-size: 13px;
}

.header-actions a:hover { background: #ffffff18; }

main {
    max-width: 1350px;
    margin: 35px auto;
    padding: 0 22px 45px;
}

.eyebrow {
    color: #52765b;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1.4px;
}

h1 { margin: 8px 0; font-size: 32px; }

.subtitle {
    color: #738075;
    margin-bottom: 30px;
    line-height: 1.6;
}

.section-title { font-size: 20px; margin: 30px 0 15px; }

.section-description {
    color: #738075;
    font-size: 14px;
    margin-top: -7px;
    margin-bottom: 18px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.card {
    background: white;
    border: 1px solid #e6e9e1;
    border-radius: 14px;
    padding: 21px;
    min-width: 0;
    box-shadow: 0 3px 12px #20372b05;
}

.card p { margin: 0; color: #718074; font-size: 13px; }

.card strong {
    display: block;
    font-size: 30px;
    margin-top: 12px;
    color: #20372b;
}

.card small {
    display: block;
    margin-top: 8px;
    color: #788579;
    line-height: 1.5;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.stat-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: #edf4e9;
    color: #315d3d;
    font-size: 19px;
    flex-shrink: 0;
}

.workflow {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}

.workflow-card {
    background: white;
    border: 1px solid #e6e9e1;
    border-radius: 13px;
    padding: 18px;
}

.workflow-card h3 { font-size: 15px; margin: 0 0 10px; }
.workflow-card strong { font-size: 25px; color: #315d3d; }

.workflow-card p {
    font-size: 13px;
    color: #738075;
    line-height: 1.5;
    margin-bottom: 0;
}

.table-card {
    background: white;
    border: 1px solid #e6e9e1;
    border-radius: 14px;
    overflow: hidden;
    margin-top: 30px;
}

.table-heading { padding: 22px; border-bottom: 1px solid #e8ebe5; }
.table-heading h2 { margin: 0; font-size: 20px; }
.table-heading p { color: #738075; font-size: 14px; margin-bottom: 0; }

.table-tools {
    padding: 16px 22px;
    border-bottom: 1px solid #edf0ea;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.table-tools input,
.table-tools select {
    padding: 10px 12px;
    border: 1px solid #dce2d8;
    border-radius: 8px;
    font: inherit;
    color: #20372b;
    background: white;
    max-width: 100%;
}

.table-tools input { width: 280px; }

.table-wrap { overflow-x: auto; }

table {
    border-collapse: collapse;
    width: 100%;
    min-width: 850px;
}

th, td {
    padding: 15px 18px;
    text-align: left;
    border-bottom: 1px solid #edf0ea;
    font-size: 14px;
}

th {
    background: #fafbf8;
    color: #657267;
    font-size: 12px;
    white-space: nowrap;
}

tbody tr:hover { background: #fbfcf9; }

.pill {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    background: #f1eee3;
    font-size: 12px;
    text-transform: capitalize;
}

.pill.active { background: #e3f4e6; color: #236b36; }
.pill.pending { background: #fff1d7; color: #875b0c; }
.pill.suspended { background: #fce7e7; color: #a22a2a; }

.action { display: flex; gap: 7px; }

.action button {
    border: 0;
    border-radius: 7px;
    padding: 8px 10px;
    cursor: pointer;
    font-weight: 650;
}

.action button:disabled { opacity: .55; cursor: wait; }
.approve { background: #e2f3e5; color: #236b36; }
.suspend { background: #fce7e7; color: #a22a2a; }

#notice {
    padding: 0 22px;
    color: #236b36;
    font-size: 14px;
}

.error-message {
    padding: 14px 18px;
    margin: 18px 0;
    background: #fff1d7;
    color: #875b0c;
    border: 1px solid #f0d9a7;
    border-radius: 10px;
}

.empty { text-align: center; padding: 35px; color: #738075; }
footer { text-align: center; color: #7c877c; font-size: 12px; padding: 20px; }
[hidden] { display: none !important; }

@media (max-width: 950px) {
    .stats, .workflow { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 520px) {
    main { padding: 0 14px 30px; }
    .stats, .workflow { grid-template-columns: 1fr; }
    h1 { font-size: 27px; }
    .table-tools input, .table-tools select { width: 100%; }
}
</style>
</head>

<body>
<header>
    <div class="brand">
        Source<span>Via</span>
        <small style="font-size:12px;font-weight:400"> / ADMIN</small>
    </div>

    <nav class="header-actions">
        <a href="activity_logs.php">Activity Log ↗</a>
        <a href="../api/logout.php">Sign out</a>
    </nav>
</header>

<main>
    <p class="eyebrow">ADMINISTRATION / PLATFORM OVERVIEW</p>
    <h1>Welcome to SourceVia</h1>
    <p class="subtitle">
        Monitor registrations, medicinal crop supply, company sourcing
        requests, trade agreements and delivery progress.
    </p>

    <?php if ($dbError !== ""): ?>
        <div class="error-message"><?= h($dbError) ?></div>
    <?php endif; ?>

    <h2 class="section-title">Account overview</h2>

    <section class="stats">
        <div class="card">
            <div class="stat-top"><p>Total accounts</p><span class="stat-icon">♙</span></div>
            <strong><?= $total ?></strong>
            <small>Registered farmers and companies</small>
        </div>

        <div class="card">
            <div class="stat-top"><p>Awaiting approval</p><span class="stat-icon">◷</span></div>
            <strong><?= $pending ?></strong>
            <small>Accounts needing admin review</small>
        </div>

        <div class="card">
            <div class="stat-top"><p>Active accounts</p><span class="stat-icon">✓</span></div>
            <strong><?= $active ?></strong>
            <small>Approved platform participants</small>
        </div>

        <div class="card">
            <div class="stat-top"><p>Suspended accounts</p><span class="stat-icon">!</span></div>
            <strong><?= $suspended ?></strong>
            <small>Accounts with access suspended</small>
        </div>
    </section>

    <h2 class="section-title">Sourcing activity</h2>
    <p class="section-description">Live totals from the SourceVia database.</p>

    <section class="stats">
        <div class="card">
            <div class="stat-top"><p>Crop listings</p><span class="stat-icon">♧</span></div>
            <strong><?= $cropTotal ?></strong>
            <small><?= $availableCrops ?> currently available</small>
        </div>

        <div class="card">
            <div class="stat-top"><p>Sourcing requests</p><span class="stat-icon">↗</span></div>
            <strong><?= $requestTotal ?></strong>
            <small><?= $pendingRequests ?> awaiting farmer response</small>
        </div>

        <div class="card">
            <div class="stat-top"><p>Trade agreements</p><span class="stat-icon">▤</span></div>
            <strong><?= $agreementTotal ?></strong>
            <small><?= $confirmedAgreements ?> confirmed agreements</small>
        </div>

        <div class="card">
            <div class="stat-top"><p>Delivery records</p><span class="stat-icon">⇢</span></div>
            <strong><?= $deliveryTotal ?></strong>
            <small><?= $inTransitDeliveries ?> dispatched or delivered</small>
        </div>
    </section>

    <h2 class="section-title">Platform workflow</h2>
    <p class="section-description">
        The key stages connecting farmers directly with medicinal crop buyers.
    </p>

    <section class="workflow">
        <div class="workflow-card">
            <h3>01 · Crop supply</h3>
            <strong><?= $availableCrops ?></strong>
            <p>Medicinal crop listings currently available to companies.</p>
        </div>
        <div class="workflow-card">
            <h3>02 · Buyer requests</h3>
            <strong><?= $pendingRequests ?></strong>
            <p>Sourcing requests waiting for a farmer's decision.</p>
        </div>
        <div class="workflow-card">
            <h3>03 · Agreements</h3>
            <strong><?= $confirmedAgreements ?></strong>
            <p>Confirmed trade agreements between farmers and companies.</p>
        </div>
        <div class="workflow-card">
            <h3>04 · Deliveries</h3>
            <strong><?= $inTransitDeliveries ?></strong>
            <p>Dispatched or delivered shipments awaiting final receipt.</p>
        </div>
    </section>

    <section class="table-card">
        <div class="table-heading">
            <h2>Registered users</h2>
            <p>Review farmer and company registrations and manage account access.</p>
        </div>

        <p id="notice" role="status" aria-live="polite"></p>

        <div class="table-tools">
            <input type="search" id="userSearch"
                   placeholder="Search name, email or phone..."
                   aria-label="Search users">

            <select id="roleFilter" aria-label="Filter account type">
                <option value="">All account types</option>
                <option value="farmer">Farmers</option>
                <option value="company">Companies</option>
            </select>

            <select id="statusFilter" aria-label="Filter account status">
                <option value="">All statuses</option>
                <option value="pending">Pending</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
            </select>
        </div>

        <div class="table-wrap">
            <table id="usersTable">
                <thead>
                    <tr>
                        <th>Name</th><th>Email</th><th>Phone</th>
                        <th>Account type</th><th>Status</th>
                        <th>Registered</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="7" class="empty">
                            No farmer or company accounts found in the connected database.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                    <tr data-role="<?= h($user["role"]) ?>"
                        data-status="<?= h($user["status"]) ?>">
                        <td><?= h($user["full_name"]) ?></td>
                        <td><?= h($user["email"]) ?></td>
                        <td><?= h($user["phone"]) ?></td>
                        <td><?= h(ucfirst($user["role"])) ?></td>
                        <td><span class="pill <?= h($user["status"]) ?>"><?= h($user["status"]) ?></span></td>
                        <td><?= h($user["created_at"]) ?></td>
                        <td>
                            <div class="action">
                                <?php if ($user["status"] !== "active"): ?>
                                <button type="button" class="approve"
                                        data-id="<?= (int)$user["id"] ?>"
                                        data-status="active">Approve</button>
                                <?php endif; ?>

                                <?php if ($user["status"] !== "suspended"): ?>
                                <button type="button" class="suspend"
                                        data-id="<?= (int)$user["id"] ?>"
                                        data-status="suspended">Suspend</button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr id="noMatches" hidden>
                        <td colspan="7" class="empty">No users match your filters.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<footer>SourceVia · From Farm Source to Trusted Supply</footer>

<script>
const searchInput = document.getElementById("userSearch");
const roleFilter = document.getElementById("roleFilter");
const statusFilter = document.getElementById("statusFilter");
const userRows = [...document.querySelectorAll("#usersTable tbody tr[data-role]")];
const noMatches = document.getElementById("noMatches");

function filterUsers() {
    const search = searchInput.value.toLowerCase().trim();
    const role = roleFilter.value;
    const status = statusFilter.value;
    let visible = 0;

    userRows.forEach(row => {
        const show =
            row.innerText.toLowerCase().includes(search) &&
            (!role || row.dataset.role === role) &&
            (!status || row.dataset.status === status);

        row.hidden = !show;
        if (show) visible++;
    });

    if (noMatches) noMatches.hidden = visible !== 0;
}

searchInput.addEventListener("input", filterUsers);
roleFilter.addEventListener("change", filterUsers);
statusFilter.addEventListener("change", filterUsers);

document.querySelectorAll("#usersTable button[data-id]").forEach(button => {
    button.addEventListener("click", async () => {
        const userId = Number(button.dataset.id);
        const status = button.dataset.status;

        if (!confirm(`Change this account status to ${status}?`)) return;

        button.disabled = true;
        const notice = document.getElementById("notice");

        try {
            const response = await fetch("../api/admin_users.php", {
                method: "POST",
                headers: {"Content-Type": "application/json"},
                body: JSON.stringify({user_id: userId, status: status})
            });

            const result = await response.json();
            notice.textContent = result.message || "Request processed.";

            if (response.ok && result.success) {
                window.location.reload();
            } else {
                button.disabled = false;
            }
        } catch (error) {
            notice.textContent = "Could not update the account. Check the connection and try again.";
            button.disabled = false;
        }
    });
});
</script>
</body>
</html>
```