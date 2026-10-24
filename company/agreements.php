
<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "company"
) {
    header("Location: ../login.html");
    exit;
}

require_once __DIR__ . "/../config/database.php";

$companyId = (int) $_SESSION["user_id"];
$error = "";
$old = [];

function h($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function statusClass($status) {
    $allowed = ["proposed", "confirmed", "completed", "cancelled"];
    return in_array($status, $allowed, true) ? $status : "proposed";
}

/* Process company actions */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    try {
        if ($action === "create") {
            $requestId = filter_input(
                INPUT_POST,
                "request_id",
                FILTER_VALIDATE_INT
            );

            $quantity = trim($_POST["agreed_quantity_kg"] ?? "");
            $price = trim($_POST["agreed_price_per_kg"] ?? "");
            $deliveryDate = trim($_POST["delivery_date"] ?? "");
            $location = trim($_POST["delivery_location"] ?? "");
            $terms = trim($_POST["terms"] ?? "");

            $old = $_POST;

            if (
                !$requestId ||
                !is_numeric($quantity) ||
                (float) $quantity <= 0 ||
                !is_numeric($price) ||
                (float) $price <= 0 ||
                $deliveryDate === "" ||
                $deliveryDate < date("Y-m-d") ||
                $location === ""
            ) {
                throw new RuntimeException(
                    "Enter a valid request, quantity, price, future delivery date and location."
                );
            }

            if (strlen($location) > 200 || strlen($terms) > 5000) {
                throw new RuntimeException(
                    "Location or agreement terms exceed the allowed length."
                );
            }

            $pdo->beginTransaction();

            /* Only use a response approved by this company */
            $stmt = $pdo->prepare(
                "SELECT
                    sr.id,
                    sr.farmer_id,
                    sr.crop_id,
                    sr.requested_quantity_kg,
                    sr.offered_price_per_kg,
                    c.quantity_kg
                 FROM sourcing_requests sr
                 INNER JOIN crops c ON c.id = sr.crop_id
                 WHERE sr.id = ?
                   AND sr.company_id = ?
                   AND sr.status = 'accepted'
                 FOR UPDATE"
            );

            $stmt->execute([$requestId, $companyId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$request) {
                throw new RuntimeException(
                    "Approve the farmer's sourcing response before creating an agreement."
                );
            }

            if (
                (float) $quantity > (float) $request["requested_quantity_kg"] ||
                (float) $quantity > (float) $request["quantity_kg"]
            ) {
                throw new RuntimeException(
                    "Agreed quantity cannot exceed the farmer's offered quantity or available crop quantity."
                );
            }

            /* Prevent duplicate agreements */
            $stmt = $pdo->prepare(
                "SELECT id
                 FROM trade_agreements
                 WHERE request_id = ?
                 LIMIT 1"
            );

            $stmt->execute([$requestId]);

            if ($stmt->fetch()) {
                throw new RuntimeException(
                    "An agreement already exists for this request."
                );
            }

            /* Create the agreement */
            $stmt = $pdo->prepare(
                "INSERT INTO trade_agreements (
                    request_id,
                    company_id,
                    farmer_id,
                    crop_id,
                    agreed_quantity_kg,
                    agreed_price_per_kg,
                    delivery_date,
                    delivery_location,
                    terms,
                    status,
                    created_at
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'proposed', NOW())"
            );

            $stmt->execute([
                $requestId,
                $companyId,
                (int) $request["farmer_id"],
                (int) $request["crop_id"],
                $quantity,
                $price,
                $deliveryDate,
                $location,
                $terms === "" ? null : $terms
            ]);

            $pdo->commit();

            header("Location: agreements.php?created=1");
            exit;
        }

        if (in_array($action, ["complete", "cancel"], true)) {
            $agreementId = filter_input(
                INPUT_POST,
                "agreement_id",
                FILTER_VALIDATE_INT
            );

            if (!$agreementId) {
                throw new RuntimeException("Invalid agreement.");
            }

            if ($action === "complete") {
                $stmt = $pdo->prepare(
                    "UPDATE trade_agreements
                     SET status = 'completed'
                     WHERE id = ?
                       AND company_id = ?
                       AND status = 'confirmed'"
                );

                $stmt->execute([$agreementId, $companyId]);

                if ($stmt->rowCount() === 0) {
                    throw new RuntimeException(
                        "Only confirmed agreements can be completed."
                    );
                }

                header("Location: agreements.php?completed=1");
                exit;
            }

            $stmt = $pdo->prepare(
                "UPDATE trade_agreements
                 SET status = 'cancelled'
                 WHERE id = ?
                   AND company_id = ?
                   AND status = 'proposed'"
            );

            $stmt->execute([$agreementId, $companyId]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException(
                    "Only proposed agreements can be cancelled."
                );
            }

            header("Location: agreements.php?cancelled=1");
            exit;
        }

        throw new RuntimeException("Invalid action.");

    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());
        $error = "A database error occurred. Please check the database tables and try again.";
    }
}

/* Approved responses without existing agreements */
$stmt = $pdo->prepare(
    "SELECT
        sr.id,
        sr.requested_quantity_kg,
        sr.offered_price_per_kg,
        c.crop_name,
        c.quantity_kg,
        u.full_name AS farmer_name
     FROM sourcing_requests sr
     INNER JOIN crops c ON c.id = sr.crop_id
     INNER JOIN users u ON u.id = sr.farmer_id
     LEFT JOIN trade_agreements ta ON ta.request_id = sr.id
     WHERE sr.company_id = ?
       AND sr.status = 'accepted'
       AND ta.id IS NULL
     ORDER BY sr.created_at DESC"
);

$stmt->execute([$companyId]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Existing agreements */
$stmt = $pdo->prepare(
    "SELECT
        ta.*,
        c.crop_name,
        u.full_name AS farmer_name,
        u.email AS farmer_email
     FROM trade_agreements ta
     INNER JOIN crops c ON c.id = ta.crop_id
     INNER JOIN users u ON u.id = ta.farmer_id
     WHERE ta.company_id = ?
     ORDER BY ta.created_at DESC"
);

$stmt->execute([$companyId]);
$agreements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($agreements);
$proposed = 0;
$confirmed = 0;
$completed = 0;
$cancelled = 0;

foreach ($agreements as $agreement) {
    switch ($agreement["status"]) {
        case "proposed":
            $proposed++;
            break;
        case "confirmed":
            $confirmed++;
            break;
        case "completed":
            $completed++;
            break;
        case "cancelled":
            $cancelled++;
            break;
    }
}

$defaultRequest = (string) ($old["request_id"] ?? "");
$defaultQuantity = $old["agreed_quantity_kg"] ?? "";
$defaultPrice = $old["agreed_price_per_kg"] ?? "";
$defaultDate = $old["delivery_date"] ?? "";
$defaultLocation = $old["delivery_location"] ?? "";
$defaultTerms = $old["terms"] ?? "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Trade Agreements | SourceVia</title>

<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f5f5ef;color:#20372b}
header{background:#183b2b;color:white;padding:20px 6%;display:flex;align-items:center;justify-content:space-between;gap:15px}
.brand{font-size:23px;font-weight:bold}
.brand span{color:#b8d7a9}
header a{color:white;text-decoration:none;border:1px solid #6c8a75;border-radius:8px;padding:10px 13px;font-size:13px}
main{max-width:1200px;margin:auto;padding:35px 6%}
.eyebrow{color:#39734c;font-size:12px;font-weight:bold;letter-spacing:2px}
.intro p,.muted{color:#69776d;line-height:1.7}
.panel,.agreement{background:white;border:1px solid #e3e8df;border-radius:15px;padding:25px;margin-bottom:22px;box-shadow:0 4px 15px rgba(32,55,43,.04)}
.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:25px 0 32px}
.stat{background:white;padding:20px;border:1px solid #e3e8df;border-radius:12px}
.stat span{display:block;color:#718074;font-size:13px;margin-bottom:10px}
.stat strong{font-size:28px}
label{display:block;margin:17px 0 7px;font-weight:bold}
input,select,textarea{width:100%;padding:12px;border:1px solid #d6dfd5;border-radius:8px;font:inherit;background:white}
textarea{min-height:95px;resize:vertical}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}
button,.button{display:inline-block;padding:12px 17px;border:0;border-radius:8px;font-weight:bold;cursor:pointer;text-decoration:none}
.primary{background:#24563b;color:white}
.danger{background:#fff0ee;color:#9a352e;border:1px solid #f0d0cb}
.full{width:100%;margin-top:22px}
.notice{padding:14px 17px;border-radius:9px;margin:18px 0;line-height:1.6}
.success{color:#205b35;background:#e7f4e8}
.error{color:#8c302b;background:#fff0ee}
.status{display:inline-block;padding:7px 11px;border-radius:20px;font-size:12px;font-weight:bold;text-transform:capitalize}
.proposed{background:#fff2d6;color:#885b0c}
.confirmed{background:#e2efff;color:#245a99}
.completed{background:#e0f3e5;color:#21643a}
.cancelled{background:#fbe6e4;color:#a03932}
.agreement-top{display:flex;justify-content:space-between;gap:15px;align-items:flex-start}
.agreement h3{margin-top:0}
.details{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:20px 0}
.detail{background:#f8f9f5;border-radius:9px;padding:14px;overflow-wrap:anywhere}
.detail span{display:block;color:#748075;font-size:12px;margin-bottom:7px}
.detail strong{line-height:1.5}
.terms{background:#f8f9f5;border-radius:9px;padding:14px;line-height:1.7;overflow-wrap:anywhere}
.actions{display:flex;gap:10px;margin-top:18px}
.empty{background:#f5f7f2;border-radius:10px;padding:18px;color:#69776d;line-height:1.7}
footer{text-align:center;padding:25px;color:#7b867c;font-size:13px}
@media(max-width:750px){main{padding:25px 5%}.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.details{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:500px){header{padding:18px 5%}.panel,.agreement{padding:18px}.grid,.details{grid-template-columns:1fr}.agreement-top{flex-direction:column}}
</style>
</head>

<body>
<header>
    <div class="brand">Source<span>Via</span></div>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
<section class="intro">
    <div class="eyebrow">COMPANY WORKSPACE</div>
    <h1>Trade Agreements</h1>
    <p>Create agreements from approved farmer responses, review agreed terms and monitor your medicinal crop trades.</p>
</section>

<?php if (isset($_GET["created"])): ?>
<div class="notice success">Trade agreement created successfully. The farmer can now review the proposed agreement.</div>
<?php endif; ?>

<?php if (isset($_GET["completed"])): ?>
<div class="notice success">Agreement marked as completed.</div>
<?php endif; ?>

<?php if (isset($_GET["cancelled"])): ?>
<div class="notice success">Proposed agreement cancelled.</div>
<?php endif; ?>

<?php if ($error !== ""): ?>
<div class="notice error"><?= h($error) ?></div>
<?php endif; ?>

<section class="stats">
    <div class="stat"><span>Total Agreements</span><strong><?= $total ?></strong></div>
    <div class="stat"><span>Awaiting Confirmation</span><strong><?= $proposed ?></strong></div>
    <div class="stat"><span>Confirmed</span><strong><?= $confirmed ?></strong></div>
    <div class="stat"><span>Completed</span><strong><?= $completed ?></strong></div>
</section>

<section class="panel">
    <div class="eyebrow">FORMALISE YOUR TRADE</div>
    <h2>Create a Trade Agreement</h2>
    <p class="muted">Create an agreement from a farmer response your company has approved.</p>

    <?php if (empty($requests)): ?>
        <div class="empty">
            No approved farmer responses are waiting for an agreement.
            <p>Review farmer responses in My Sourcing Requests. Once approved, they will become available here.</p>
            <a href="my_requests.php">Review Sourcing Responses →</a>
        </div>
    <?php else: ?>
    <form method="POST" action="agreements.php">
        <input type="hidden" name="action" value="create">

        <label for="request_id">Approved sourcing response *</label>
        <select name="request_id" id="request_id" required>
            <option value="">Select a response</option>
            <?php foreach ($requests as $r): ?>
            <option
                value="<?= (int) $r["id"] ?>"
                data-max="<?= h(min((float) $r["requested_quantity_kg"], (float) $r["quantity_kg"])) ?>"
                data-price="<?= h($r["offered_price_per_kg"] ?? "") ?>"
                <?= $defaultRequest === (string) $r["id"] ? "selected" : "" ?>>
                Request #<?= (int) $r["id"] ?> —
                <?= h($r["crop_name"]) ?> —
                <?= h($r["farmer_name"]) ?> —
                <?= h($r["requested_quantity_kg"]) ?> kg
            </option>
            <?php endforeach; ?>
        </select>

        <div class="grid">
            <div>
                <label for="agreed_quantity_kg">Agreed quantity (kg) *</label>
                <input id="agreed_quantity_kg" name="agreed_quantity_kg"
                       type="number" min="0.01" step="0.01" required
                       value="<?= h($defaultQuantity) ?>">
            </div>
            <div>
                <label for="agreed_price_per_kg">Agreed price per kg (₹) *</label>
                <input id="agreed_price_per_kg" name="agreed_price_per_kg"
                       type="number" min="0.01" step="0.01" required
                       value="<?= h($defaultPrice) ?>">
            </div>
            <div>
                <label for="delivery_date">Delivery date *</label>
                <input id="delivery_date" name="delivery_date" type="date"
                       min="<?= date("Y-m-d") ?>" required
                       value="<?= h($defaultDate) ?>">
            </div>
            <div>
                <label for="delivery_location">Delivery location *</label>
                <input id="delivery_location" name="delivery_location"
                       maxlength="200" required
                       placeholder="e.g. Mangaluru, Karnataka"
                       value="<?= h($defaultLocation) ?>">
            </div>
        </div>

        <label for="terms">Agreement terms</label>
        <textarea id="terms" name="terms" maxlength="5000"
                  placeholder="Specify quality, packaging, payment and delivery conditions"><?= h($defaultTerms) ?></textarea>

        <button class="primary full" type="submit">Create Trade Agreement →</button>
    </form>
    <?php endif; ?>
</section>

<section>
    <div class="eyebrow">TRADE RECORDS</div>
    <h2>All Trade Agreements</h2>

    <?php if (empty($agreements)): ?>
        <div class="empty">No agreements have been created yet.</div>
    <?php else: ?>
        <?php foreach ($agreements as $a): ?>
        <?php
            $quantity = (float) $a["agreed_quantity_kg"];
            $price = (float) $a["agreed_price_per_kg"];
        ?>
        <article class="agreement">
            <div class="agreement-top">
                <div>
                    <h3><?= h($a["crop_name"]) ?></h3>
                    <small>
                        Agreement #<?= (int) $a["id"] ?> ·
                        Created <?= h(date("d M Y", strtotime($a["created_at"]))) ?>
                    </small>
                </div>
                <span class="status <?= h(statusClass($a["status"])) ?>">
                    <?= h(ucfirst($a["status"])) ?>
                </span>
            </div>

            <div class="details">
                <div class="detail"><span>Farmer</span><strong><?= h($a["farmer_name"]) ?></strong></div>
                <div class="detail"><span>Agreed Quantity</span><strong><?= number_format($quantity, 2) ?> kg</strong></div>
                <div class="detail"><span>Agreed Price per kg</span><strong>₹<?= number_format($price, 2) ?></strong></div>
                <div class="detail"><span>Total Trade Value</span><strong>₹<?= number_format($quantity * $price, 2) ?></strong></div>
                <div class="detail"><span>Delivery Date</span><strong><?= h(date("d M Y", strtotime($a["delivery_date"]))) ?></strong></div>
                <div class="detail"><span>Delivery Location</span><strong><?= h($a["delivery_location"]) ?></strong></div>
            </div>

            <p><strong>Farmer email:</strong> <?= h($a["farmer_email"] ?: "Not provided") ?></p>

            <?php if (!empty($a["terms"])): ?>
                <p><strong>Agreement Terms</strong></p>
                <div class="terms"><?= nl2br(h($a["terms"])) ?></div>
            <?php endif; ?>

            <?php if ($a["status"] === "proposed"): ?>
                <p class="muted">Waiting for the farmer to confirm this agreement.</p>
                <form method="POST" class="actions"
                      onsubmit="return confirm('Cancel this proposed agreement?');">
                    <input type="hidden" name="agreement_id" value="<?= (int) $a["id"] ?>">
                    <button class="danger" type="submit" name="action" value="cancel">Cancel Proposal</button>
                </form>
            <?php elseif ($a["status"] === "confirmed"): ?>
                <p class="muted">Agreement confirmed. Mark it completed after the trade is fulfilled.</p>
                <form method="POST" class="actions"
                      onsubmit="return confirm('Mark this agreement as completed?');">
                    <input type="hidden" name="agreement_id" value="<?= (int) $a["id"] ?>">
                    <button class="primary" type="submit" name="action" value="complete">Mark as Completed</button>
                </form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
</main>

<footer>SourceVia · From Farm Source to Trusted Supply</footer>

<script>
const requestSelect = document.getElementById("request_id");
const quantityInput = document.getElementById("agreed_quantity_kg");
const priceInput = document.getElementById("agreed_price_per_kg");

function updateRequestFields() {
    if (!requestSelect || !quantityInput || !priceInput) return;

    const option = requestSelect.options[requestSelect.selectedIndex];

    if (!option || !option.value) {
        quantityInput.removeAttribute("max");
        return;
    }

    const maxQuantity = option.dataset.max || "";
    quantityInput.max = maxQuantity;

    if (!quantityInput.value || Number(quantityInput.value) > Number(maxQuantity)) {
        quantityInput.value = maxQuantity;
    }

    if (option.dataset.price && !priceInput.value) {
        priceInput.value = option.dataset.price;
    }
}

if (requestSelect) {
    requestSelect.addEventListener("change", function () {
        quantityInput.value = "";
        priceInput.value = "";
        updateRequestFields();
    });

    updateRequestFields();
}
</script>
</body>
</html>
