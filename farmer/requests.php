
<?php
session_start();

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

require_once __DIR__ . "/../config/database.php";

$farmerId = (int) $_SESSION["user_id"];
$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $requestId = filter_input(
        INPUT_POST,
        "request_id",
        FILTER_VALIDATE_INT
    );

    $action = $_POST["action"] ?? "";

    if (
        !$requestId ||
        !in_array($action, ["accepted", "rejected"], true)
    ) {
        $message = "Invalid request.";
    } else {
        $stmt = $pdo->prepare(
            "UPDATE sourcing_requests
             SET status = ?
             WHERE id = ?
               AND farmer_id = ?
               AND status = 'pending'"
        );

        $stmt->execute([$action, $requestId, $farmerId]);

        $message = $stmt->rowCount() > 0
            ? "Sourcing request " . $action . " successfully."
            : "Request not found or already processed.";
    }
}

$stmt = $pdo->prepare(
    "SELECT sr.*, c.crop_name, u.full_name AS company_name,
            u.email AS company_email, u.phone AS company_phone
     FROM sourcing_requests sr
     INNER JOIN crops c ON c.id = sr.crop_id
     INNER JOIN users u ON u.id = sr.company_id
     WHERE sr.farmer_id = ?
     ORDER BY sr.created_at DESC"
);

$stmt->execute([$farmerId]);
$requests = $stmt->fetchAll();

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
<title>Sourcing Requests | SourceVia</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f5f5ef;
    color: #20372b;
}

header {
    background: #183b2b;
    color: white;
    padding: 20px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

header strong { font-size: 22px; }

header a {
    color: white;
    text-decoration: none;
    border: 1px solid #6c8a75;
    padding: 9px 13px;
    border-radius: 8px;
}

main {
    max-width: 1050px;
    margin: auto;
    padding: 35px 6%;
}

h1 { margin-bottom: 8px; }

.intro {
    color: #69776d;
    line-height: 1.7;
    margin-bottom: 25px;
}

.request {
    background: white;
    border: 1px solid #e3e8df;
    border-radius: 14px;
    padding: 23px;
    margin-bottom: 18px;
}

.request h2 {
    margin-top: 0;
    font-size: 21px;
}

.details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin: 18px 0;
}

.detail {
    background: #f7f8f4;
    padding: 13px;
    border-radius: 8px;
    overflow-wrap: anywhere;
}

.detail small {
    display: block;
    color: #69776d;
    margin-bottom: 6px;
}

.status {
    display: inline-block;
    padding: 7px 11px;
    background: #fff2d9;
    color: #875b13;
    border-radius: 20px;
    font-size: 13px;
    text-transform: capitalize;
}

.status.accepted,
.status.completed {
    background: #e5f4e8;
    color: #246638;
}

.status.rejected {
    background: #ffebeb;
    color: #a12b25;
}

.actions {
    display: flex;
    gap: 10px;
    margin-top: 18px;
}

button {
    padding: 11px 17px;
    border: 0;
    border-radius: 8px;
    color: white;
    font-weight: bold;
    cursor: pointer;
}

.accept { background: #24563b; }
.reject { background: #a12b25; }

.notice, .empty {
    background: white;
    padding: 18px;
    border-radius: 12px;
    margin: 18px 0;
    line-height: 1.6;
}

.notice { background: #edf4eb; }

@media (max-width: 600px) {
    main { padding: 25px 5%; }
    .details { grid-template-columns: 1fr; }
}
</style>
</head>

<body>
<header>
    <strong>SourceVia</strong>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <h1>Company Sourcing Requests</h1>

    <p class="intro">
        Review company offers for your medicinal crops.
        Check the quantity and proposed price before responding.
    </p>

    <?php if ($message !== ""): ?>
        <div class="notice"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if (count($requests) === 0): ?>
        <div class="empty">
            <strong>No sourcing requests yet.</strong>
            <p>When a company requests one of your listed crops,
            the request will appear here.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($requests as $request): ?>
        <article class="request">
            <h2><?= h($request["crop_name"]) ?></h2>

            <span class="status <?= h($request["status"]) ?>">
                <?= h($request["status"]) ?>
            </span>

            <div class="details">
                <div class="detail">
                    <small>Company</small>
                    <strong><?= h($request["company_name"]) ?></strong>
                </div>

                <div class="detail">
                    <small>Requested quantity</small>
                    <strong>
                        <?= h($request["requested_quantity_kg"]) ?> kg
                    </strong>
                </div>

                <div class="detail">
                    <small>Offered price per kg</small>
                    <strong>
                        <?php if ($request["offered_price_per_kg"] !== null): ?>
                            ₹<?= h($request["offered_price_per_kg"]) ?>
                        <?php else: ?>
                            Not specified
                        <?php endif; ?>
                    </strong>
                </div>

                <div class="detail">
                    <small>Request date</small>
                    <strong><?= h($request["created_at"]) ?></strong>
                </div>

                <div class="detail">
                    <small>Company email</small>
                    <?= h($request["company_email"]) ?>
                </div>

                <div class="detail">
                    <small>Company phone</small>
                    <?= h($request["company_phone"] ?: "Not provided") ?>
                </div>
            </div>

            <?php if (!empty($request["message"])): ?>
                <p><strong>Company message:</strong></p>
                <p><?= nl2br(h($request["message"])) ?></p>
            <?php endif; ?>

            <?php if ($request["status"] === "pending"): ?>
                <form method="post" action="requests.php"
                      class="actions"
                      onsubmit="return confirm('Are you sure you want to ' + this.action.value + ' this request?');">

                    <input type="hidden" name="request_id"
                           value="<?= (int) $request["id"] ?>">

                    <button class="accept" name="action"
                            value="accepted" type="submit">
                        Accept Request
                    </button>

                    <button class="reject" name="action"
                            value="rejected" type="submit">
                        Reject Request
                    </button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</main>
</body>
</html>