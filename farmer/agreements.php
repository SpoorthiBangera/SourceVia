
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

$farmerId = (int)$_SESSION["user_id"];
$error = "";

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $agreementId = filter_input(
        INPUT_POST,
        "agreement_id",
        FILTER_VALIDATE_INT
    );
    $action = $_POST["action"] ?? "";

    if (!$agreementId || !in_array($action, ["confirm", "reject"], true)) {
        $error = "Invalid agreement action.";
    } else {
        try {
            if ($action === "confirm") {
                $stmt = $pdo->prepare(
                    "UPDATE trade_agreements
                     SET status = 'confirmed'
                     WHERE id = ?
                       AND farmer_id = ?
                       AND status = 'proposed'"
                );
                $stmt->execute([$agreementId, $farmerId]);

                if ($stmt->rowCount() === 0) {
                    $error = "This agreement is no longer available for confirmation.";
                } else {
                    header("Location: agreements.php?confirmed=1");
                    exit;
                }
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE trade_agreements
                     SET status = 'cancelled'
                     WHERE id = ?
                       AND farmer_id = ?
                       AND status = 'proposed'"
                );
                $stmt->execute([$agreementId, $farmerId]);

                if ($stmt->rowCount() === 0) {
                    $error = "This agreement is no longer available for rejection.";
                } else {
                    header("Location: agreements.php?rejected=1");
                    exit;
                }
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "A database error occurred. Please try again.";
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT ta.*, c.crop_name,
            u.full_name AS company_name,
            u.email AS company_email,
            u.phone AS company_phone
     FROM trade_agreements ta
     INNER JOIN crops c ON c.id = ta.crop_id
     INNER JOIN users u ON u.id = ta.company_id
     WHERE ta.farmer_id = ?
     ORDER BY ta.created_at DESC"
);
$stmt->execute([$farmerId]);
$agreements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($agreements);
$proposed = 0;
$confirmed = 0;
$completed = 0;

foreach ($agreements as $a) {
    if ($a["status"] === "proposed") $proposed++;
    if ($a["status"] === "confirmed") $confirmed++;
    if ($a["status"] === "completed") $completed++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Trade Agreements | SourceVia</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f5f5ef;color:#20372b}
header{background:#183b2b;color:white;padding:20px 6%;display:flex;justify-content:space-between;align-items:center;gap:12px}
.brand{font-size:23px;font-weight:bold}
.brand span{color:#b8d7a9}
header a{color:white;text-decoration:none;border:1px solid #6c8a75;padding:10px 13px;border-radius:8px}
main{max-width:1100px;margin:auto;padding:35px 6%}
.intro p,.muted{color:#69776d;line-height:1.7}
.eyebrow{color:#39734c;font-size:12px;font-weight:bold;letter-spacing:2px}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px;margin:25px 0}
.stat,.agreement{background:white;border:1px solid #e3e8df;border-radius:13px;padding:21px}
.stat span{display:block;color:#718074;font-size:13px;margin-bottom:9px}
.stat strong{font-size:27px}
.agreement{margin-bottom:20px;box-shadow:0 4px 15px #20372b08}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
.top h3{margin-top:0}
.status{padding:7px 11px;border-radius:20px;font-size:12px;font-weight:bold;text-transform:capitalize;white-space:nowrap}
.proposed{background:#fff2d6;color:#885b0c}
.confirmed{background:#e2efff;color:#245a99}
.completed{background:#e0f3e5;color:#21643a}
.cancelled{background:#fbe6e4;color:#a03932}
.details{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:20px 0}
.detail{padding:14px;background:#f8f9f5;border-radius:8px;overflow-wrap:anywhere}
.detail span{display:block;color:#748075;font-size:12px;margin-bottom:7px}
button{padding:12px 17px;border:0;border-radius:8px;font-weight:bold;cursor:pointer}
.confirm{background:#24563b;color:white}
.reject{background:#fff0ee;color:#9a352e;border:1px solid #f0d0cb}
.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}
.notice{padding:14px 17px;border-radius:9px;margin:18px 0}
.success{color:#205b35;background:#e7f4e8}
.error{color:#8c302b;background:#fff0ee}
.empty{background:white;border:1px solid #e3e8df;border-radius:13px;padding:25px;line-height:1.7;color:#69776d}
footer{text-align:center;padding:25px;color:#7b867c;font-size:13px}
@media(max-width:650px){main{padding:25px 5%}.stats{grid-template-columns:1fr}.details{grid-template-columns:1fr 1fr}.top{flex-direction:column}}
@media(max-width:420px){.details{grid-template-columns:1fr}}
</style>
</head>
<body>
<header>
    <div class="brand">Source<span>Via</span></div>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <div class="eyebrow">FARMER WORKSPACE</div>
    <h1>My Trade Agreements</h1>
    <div class="intro">
        <p>Review company offers and confirm or reject proposed agreements before the trade proceeds.</p>
    </div>

    <?php if (isset($_GET["confirmed"])): ?>
        <div class="notice success">Agreement confirmed successfully.</div>
    <?php endif; ?>

    <?php if (isset($_GET["rejected"])): ?>
        <div class="notice success">Agreement rejected successfully.</div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat"><span>Total Agreements</span><strong><?= $total ?></strong></div>
        <div class="stat"><span>Awaiting Your Response</span><strong><?= $proposed ?></strong></div>
        <div class="stat"><span>Confirmed</span><strong><?= $confirmed ?></strong></div>
    </section>

    <div class="eyebrow">AGREEMENT RECORDS</div>
    <h2>Company Offers</h2>

    <?php if (empty($agreements)): ?>
        <div class="empty">
            <strong>No trade agreements yet.</strong>
            <p>When a company creates an agreement from your accepted sourcing request, it will appear here.</p>
        </div>
    <?php else: ?>
        <?php foreach ($agreements as $a): ?>
        <article class="agreement">
            <div class="top">
                <div>
                    <h3><?= h($a["crop_name"]) ?></h3>
                    <p class="muted">
                        Agreement #<?= (int)$a["id"] ?> ·
                        <?= h(date("d M Y", strtotime($a["created_at"]))) ?>
                    </p>
                </div>
                <span class="status <?= h($a["status"]) ?>">
                    <?= h($a["status"]) ?>
                </span>
            </div>

            <div class="details">
                <div class="detail">
                    <span>Company</span>
                    <strong><?= h($a["company_name"]) ?></strong>
                </div>
                <div class="detail">
                    <span>Quantity</span>
                    <strong><?= number_format((float)$a["agreed_quantity_kg"], 2) ?> kg</strong>
                </div>
                <div class="detail">
                    <span>Price per kg</span>
                    <strong>₹<?= number_format((float)$a["agreed_price_per_kg"], 2) ?></strong>
                </div>
                <div class="detail">
                    <span>Total Trade Value</span>
                    <strong>₹<?= number_format((float)$a["agreed_quantity_kg"] * (float)$a["agreed_price_per_kg"], 2) ?></strong>
                </div>
                <div class="detail">
                    <span>Delivery Date</span>
                    <strong><?= h(date("d M Y", strtotime($a["delivery_date"]))) ?></strong>
                </div>
                <div class="detail">
                    <span>Delivery Location</span>
                    <strong><?= h($a["delivery_location"]) ?></strong>
                </div>
            </div>

            <p><strong>Company email:</strong> <?= h($a["company_email"]) ?></p>
            <p><strong>Company phone:</strong> <?= h($a["company_phone"] ?: "Not provided") ?></p>

            <?php if (!empty($a["terms"])): ?>
                <p><strong>Agreement Terms</strong></p>
                <p><?= nl2br(h($a["terms"])) ?></p>
            <?php endif; ?>

            <?php if ($a["status"] === "proposed"): ?>
                <p class="muted">Please review the quantity, price and delivery terms before responding.</p>
                <form method="POST" class="actions"
                      onsubmit="return confirm('Confirm this trade agreement?');">
                    <input type="hidden" name="agreement_id" value="<?= (int)$a["id"] ?>">
                    <button class="confirm" type="submit" name="action" value="confirm">
                        Confirm Agreement
                    </button>
                    <button class="reject" type="submit" name="action" value="reject"
                            formnovalidate
                            onclick="return confirm('Reject this agreement?');">
                        Reject Agreement
                    </button>
                </form>
            <?php elseif ($a["status"] === "confirmed"): ?>
                <p class="muted">You confirmed this agreement. Coordinate delivery with the company.</p>
            <?php elseif ($a["status"] === "completed"): ?>
                <p class="muted">This trade agreement is marked as completed.</p>
            <?php else: ?>
                <p class="muted">This agreement has been cancelled.</p>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<footer>SourceVia · From Farm Source to Trusted Supply</footer>
</body>
</html>
