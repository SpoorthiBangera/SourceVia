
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
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$stmt = $pdo->query(
    "SELECT
        l.id,
        l.admin_id,
        l.target_user_id,
        l.action,
        l.old_status,
        l.new_status,
        l.details,
        l.created_at,
        target.full_name AS target_name,
        target.email AS target_email,
        admin.full_name AS admin_name
     FROM admin_activity_logs l
     LEFT JOIN users target ON target.id = l.target_user_id
     LEFT JOIN users admin ON admin.id = l.admin_id
     ORDER BY l.created_at DESC, l.id DESC"
);

$logs = $stmt->fetchAll();

$total = count($logs);
$approved = 0;
$suspended = 0;

foreach ($logs as $log) {
    if ($log["action"] === "account_approved") $approved++;
    if ($log["action"] === "account_suspended") $suspended++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Activity Log | SourceVia Admin</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    background: #f5f6f2;
    color: #20372b;
    font-family: "Segoe UI", Arial, sans-serif;
}

header {
    background: #173b2b;
    color: white;
    padding: 20px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
}

.brand { font-size: 25px; font-weight: 800; }
.brand span { color: #c8dfac; }

header a {
    color: white;
    text-decoration: none;
    border: 1px solid #ffffff55;
    border-radius: 8px;
    padding: 9px 13px;
}

main {
    max-width: 1250px;
    margin: 35px auto;
    padding: 0 22px 40px;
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
    margin-bottom: 28px;
    line-height: 1.6;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 26px;
}

.card, .table-card {
    background: white;
    border: 1px solid #e6e9e1;
    border-radius: 14px;
}

.card { padding: 22px; }

.card p {
    margin: 0;
    color: #718074;
    font-size: 14px;
}

.card strong {
    display: block;
    font-size: 29px;
    margin-top: 12px;
}

.table-card { overflow: hidden; }

.table-heading {
    padding: 22px;
    border-bottom: 1px solid #e8ebe5;
}

.table-heading h2 { margin: 0; font-size: 20px; }

.table-heading p {
    color: #738075;
    font-size: 14px;
    margin-bottom: 0;
}

.tools {
    padding: 16px 22px;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    border-bottom: 1px solid #edf0ea;
}

.tools input, .tools select {
    padding: 10px 12px;
    border: 1px solid #dce2d8;
    border-radius: 8px;
    background: white;
    font: inherit;
    color: #20372b;
}

.tools input { flex: 1; min-width: 180px; }

.table-wrap { overflow-x: auto; }

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

th, td {
    padding: 15px 17px;
    text-align: left;
    border-bottom: 1px solid #edf0ea;
    font-size: 13px;
    vertical-align: top;
}

th {
    background: #fafbf8;
    color: #657267;
    font-size: 12px;
    white-space: nowrap;
}

.pill {
    display: inline-block;
    border-radius: 20px;
    padding: 5px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.approved { background: #e3f4e6; color: #236b36; }
.suspended { background: #fce7e7; color: #a22a2a; }
.neutral { background: #f1eee3; color: #675d3b; }

.empty {
    padding: 35px;
    text-align: center;
    color: #738075;
}

footer {
    text-align: center;
    color: #7c877c;
    padding: 22px;
    font-size: 12px;
}

@media (max-width: 600px) {
    main { padding: 0 14px 30px; }
    .stats { grid-template-columns: 1fr; }
    h1 { font-size: 27px; }
}
</style>
</head>

<body>
<header>
    <div class="brand">Source<span>Via</span>
        <small style="font-size:12px;font-weight:400"> / ADMIN</small>
    </div>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <p class="eyebrow">ADMINISTRATION / AUDIT TRAIL</p>
    <h1>Activity log</h1>
    <p class="subtitle">
        Review recorded account approvals and suspensions with timestamps
        and the administrator responsible.
    </p>

    <section class="stats">
        <div class="card">
            <p>Total recorded actions</p>
            <strong><?= $total ?></strong>
        </div>
        <div class="card">
            <p>Accounts approved</p>
            <strong><?= $approved ?></strong>
        </div>
        <div class="card">
            <p>Accounts suspended</p>
            <strong><?= $suspended ?></strong>
        </div>
    </section>

    <section class="table-card">
        <div class="table-heading">
            <h2>Administrative records</h2>
            <p>Newest actions appear first.</p>
        </div>

        <div class="tools">
            <input
                type="search"
                id="search"
                placeholder="Search user, email or administrator..."
                aria-label="Search activity records"
            >

            <select id="actionFilter" aria-label="Filter action">
                <option value="">All actions</option>
                <option value="account_approved">Account approved</option>
                <option value="account_suspended">Account suspended</option>
            </select>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date and time</th>
                        <th>Action</th>
                        <th>Target account</th>
                        <th>Administrator</th>
                        <th>Status change</th>
                        <th>Details</th>
                    </tr>
                </thead>

                <tbody id="logRows">
                <?php if (!$logs): ?>
                    <tr>
                        <td colspan="6" class="empty">
                            No activity has been recorded yet.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                    <tr
                        data-action="<?= h($log["action"]) ?>"
                    >
                        <td><?= h($log["created_at"]) ?></td>

                        <td>
                            <?php if ($log["action"] === "account_approved"): ?>
                                <span class="pill approved">Account approved</span>
                            <?php elseif ($log["action"] === "account_suspended"): ?>
                                <span class="pill suspended">Account suspended</span>
                            <?php else: ?>
                                <span class="pill neutral"><?= h($log["action"]) ?></span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <strong><?= h($log["target_name"] ?? "Deleted account") ?></strong>
                            <br>
                            <?= h($log["target_email"] ?? "Account no longer available") ?>
                            <br>
                            <small>User ID: <?= (int)$log["target_user_id"] ?></small>
                        </td>

                        <td>
                            <?= h($log["admin_name"] ?? "Administrator") ?>
                            <br>
                            <small>Admin ID: <?= (int)$log["admin_id"] ?></small>
                        </td>

                        <td>
                            <?= h($log["old_status"] ?? "—") ?>
                            →
                            <?= h($log["new_status"]) ?>
                        </td>

                        <td><?= h($log["details"] ?? "") ?></td>
                    </tr>
                    <?php endforeach; ?>

                    <tr id="noMatches" hidden>
                        <td colspan="6" class="empty">
                            No matching activity records.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<footer>SourceVia · From Farm Source to Trusted Supply</footer>

<script>
const search = document.getElementById("search");
const actionFilter = document.getElementById("actionFilter");

function filterLogs() {
    const term = search.value.toLowerCase().trim();
    const action = actionFilter.value;
    const rows = [
        ...document.querySelectorAll("#logRows tr[data-action]")
    ];

    let visible = 0;

    rows.forEach(row => {
        const matchesText = row.innerText.toLowerCase().includes(term);
        const matchesAction = !action || row.dataset.action === action;
        const show = matchesText && matchesAction;

        row.hidden = !show;
        if (show) visible++;
    });

    const noMatches = document.getElementById("noMatches");
    if (noMatches) noMatches.hidden = visible !== 0;
}

search.addEventListener("input", filterLogs);
actionFilter.addEventListener("change", filterLogs);
</script>
</body>
</html>
