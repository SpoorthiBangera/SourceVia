
<?php
session_start();

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "company"
) {
    header("Location: ../login.html");
    exit;
}

require_once __DIR__ . "/../config/database.php";

$companyId = (int) $_SESSION["user_id"];
$message = "";
$messageType = "success";

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/* Approve or reject a farmer's response */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $requestId = filter_input(INPUT_POST, "request_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!$requestId || !in_array($action, ["approve", "reject"], true)) {
        $message = "Invalid request action.";
        $messageType = "error";
    } else {
        $newStatus = $action === "approve" ? "accepted" : "rejected";

        try {
            $update = $pdo->prepare(
                "UPDATE sourcing_requests
                 SET status = ?
                 WHERE id = ?
                   AND company_id = ?
                   AND status = 'pending'"
            );

            $update->execute([$newStatus, $requestId, $companyId]);

            if ($update->rowCount() > 0) {
                $message = $action === "approve"
                    ? "Farmer response approved successfully."
                    : "Farmer response rejected.";
            } else {
                $message = "This request may already have been reviewed or does not belong to your company.";
                $messageType = "error";
            }
        } catch (PDOException $e) {
            $message = "Could not update the request. Please try again.";
            $messageType = "error";
        }
    }
}

/* Load responses sent to this company */
$stmt = $pdo->prepare(
    "SELECT
        sr.id,
        sr.demand_id,
        sr.requested_quantity_kg,
        sr.offered_price_per_kg,
        sr.message,
        sr.status,
        sr.created_at,
        c.crop_name,
        farmer.full_name AS farmer_name,
        d.required_quantity_kg AS company_quantity,
        d.target_price_per_kg AS company_price,
        d.delivery_date,
        d.location
     FROM sourcing_requests sr
     INNER JOIN crops c ON c.id = sr.crop_id
     INNER JOIN users farmer ON farmer.id = sr.farmer_id
     LEFT JOIN crop_demands d ON d.id = sr.demand_id
     WHERE sr.company_id = ?
     ORDER BY sr.created_at DESC"
);

$stmt->execute([$companyId]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Sourcing Requests | SourceVia</title>

<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f5f5ef;color:#20372b}
header{background:#183b2b;color:white;padding:20px 6%;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.brand{font-size:22px;font-weight:bold}
header a{color:white;text-decoration:none;border:1px solid #6c8a75;padding:9px 13px;border-radius:8px}
main{max-width:1050px;margin:auto;padding:35px 6%}
.intro{color:#69776d;line-height:1.7;margin-bottom:25px}
.request{background:white;border:1px solid #e3e8df;border-radius:14px;padding:24px;margin-bottom:18px;box-shadow:0 5px 18px #20372b06}
.request h2{margin-top:0;font-size:21px;color:#24583b}
.details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:18px 0}
.detail{background:#f7f8f4;padding:13px;border-radius:8px;overflow-wrap:anywhere}
.detail small{display:block;color:#69776d;margin-bottom:6px}
.status{display:inline-block;padding:7px 11px;border-radius:20px;background:#fff2d9;color:#875b13;font-size:13px;text-transform:capitalize}
.status.accepted{background:#e5f4e8;color:#246638}
.status.rejected{background:#ffebeb;color:#a12b25}
.status.completed{background:#e5f4e8;color:#246638}
.message{padding:13px;border-radius:9px;background:#f7f8f4;line-height:1.6;overflow-wrap:anywhere}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}
.actions button{border:0;padding:11px 17px;border-radius:8px;color:white;font-weight:bold;cursor:pointer}
.approve{background:#286746}.approve:hover{background:#173f30}
.reject{background:#b83b32}.reject:hover{background:#922b24}
.notice{padding:14px 16px;border-radius:9px;margin:18px 0;line-height:1.6}
.notice.success{background:#e5f4e8;color:#246638}
.notice.error{background:#ffebeb;color:#a12b25}
.empty{background:white;padding:24px;border-radius:12px;line-height:1.6;border:1px solid #e3e8df}
@media(max-width:600px){main{padding:25px 5%}.details{grid-template-columns:1fr}.request{padding:18px}}
</style>
</head>

<body>
<header>
    <div class="brand">SourceVia</div>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <h1>My Sourcing Requests</h1>
    <p class="intro">
        Review farmer responses to your medicinal crop demands.
        Approve suitable offers or reject offers that do not meet your requirements.
    </p>

    <?php if ($message !== ""): ?>
        <div class="notice <?= h($messageType) ?>"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if (!$requests): ?>
        <div class="empty">
            <strong>No farmer responses yet.</strong>
            <p>When farmers respond to your published demands, their offers will appear here.</p>
            <a href="demands.php">View My Demands →</a>
        </div>
    <?php endif; ?>

    <?php foreach ($requests as $request): ?>
        <article class="request">
            <h2><?= h($request["crop_name"]) ?></h2>

            <span class="status <?= h(strtolower($request["status"])) ?>">
                <?= h(ucfirst($request["status"])) ?>
            </span>

            <div class="details">
                <div class="detail">
                    <small>Farmer</small>
                    <strong><?= h($request["farmer_name"]) ?></strong>
                </div>

                <div class="detail">
                    <small>Farmer's available offer</small>
                    <strong><?= number_format((float)$request["requested_quantity_kg"], 2) ?> kg</strong>
                </div>

                <div class="detail">
                    <small>Farmer's offered price per kg</small>
                    <strong>₹<?= number_format((float)$request["offered_price_per_kg"], 2) ?></strong>
                </div>

                <div class="detail">
                    <small>Your required quantity</small>
                    <strong>
                        <?= $request["company_quantity"] !== null
                            ? number_format((float)$request["company_quantity"], 2) . " kg"
                            : "Demand details unavailable" ?>
                    </strong>
                </div>

                <div class="detail">
                    <small>Your target price per kg</small>
                    <strong>
                        <?= $request["company_price"] !== null
                            ? "₹" . number_format((float)$request["company_price"], 2)
                            : "Not specified" ?>
                    </strong>
                </div>

                <div class="detail">
                    <small>Response submitted</small>
                    <?= h($request["created_at"]) ?>
                </div>
            </div>

            <?php if (!empty($request["message"])): ?>
                <p><strong>Farmer's message</strong></p>
                <div class="message"><?= nl2br(h($request["message"])) ?></div>
            <?php endif; ?>

            <?php if ($request["status"] === "pending"): ?>
                <div class="actions">
                    <form method="post" onsubmit="return confirm('Approve this farmer response?');">
                        <input type="hidden" name="request_id" value="<?= (int)$request["id"] ?>">
                        <input type="hidden" name="action" value="approve">
                        <button class="approve" type="submit">✓ Approve Response</button>
                    </form>

                    <form method="post" onsubmit="return confirm('Reject this farmer response?');">
                        <input type="hidden" name="request_id" value="<?= (int)$request["id"] ?>">
                        <input type="hidden" name="action" value="reject">
                        <button class="reject" type="submit">✕ Reject Response</button>
                    </form>
                </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</main>
</body>
</html>
