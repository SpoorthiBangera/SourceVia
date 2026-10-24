
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "company"
) {
    header("Location: ../login.html");
    exit;
}

$companyId = (int) $_SESSION["user_id"];
$message = "";
$error = "";

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* Create agreement from an accepted sourcing request */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $requestId = (int)($_POST["request_id"] ?? 0);
    $quantity = (float)($_POST["quantity"] ?? 0);
    $price = (float)($_POST["price"] ?? 0);
    $deliveryDate = $_POST["delivery_date"] ?? "";
    $deliveryLocation = trim($_POST["delivery_location"] ?? "");
    $terms = trim($_POST["terms"] ?? "");

    if (
        $requestId <= 0 || $quantity <= 0 || $price <= 0 ||
        !$deliveryDate || $deliveryLocation === ""
    ) {
        $error = "Please complete all required fields with valid values.";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT sr.id, sr.farmer_id, sr.crop_id,
                        sr.requested_quantity_kg, sr.status,
                        c.quantity_kg
                 FROM sourcing_requests sr
                 JOIN crops c ON c.id = sr.crop_id
                 WHERE sr.id = ? AND sr.company_id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$requestId, $companyId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$request ||
                $request["status"] !== "accepted" ||
                $quantity > (float)$request["requested_quantity_kg"] ||
                $quantity > (float)$request["quantity_kg"]
            ) {
                throw new Exception(
                    "Request is unavailable, not accepted, or quantity exceeds the available amount."
                );
            }

            $check = $pdo->prepare(
                "SELECT id FROM trade_agreements WHERE request_id = ?"
            );
            $check->execute([$requestId]);

            if ($check->fetch()) {
                throw new Exception(
                    "An agreement already exists for this request."
                );
            }

            $insert = $pdo->prepare(
                "INSERT INTO trade_agreements
                (request_id, company_id, farmer_id, crop_id,
                 agreed_quantity_kg, agreed_price_per_kg,
                 delivery_date, delivery_location, terms, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'proposed')"
            );

            $insert->execute([
                $requestId,
                $companyId,
                $request["farmer_id"],
                $request["crop_id"],
                $quantity,
                $price,
                $deliveryDate,
                $deliveryLocation,
                $terms
            ]);

            $pdo->commit();

            header("Location: agreements.php?created=1");
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e instanceof PDOException
                ? "Could not create the agreement. Please check the database and try again."
                : $e->getMessage();
        }
    }
}

/* Accepted requests without an existing agreement */
$stmt = $pdo->prepare(
    "SELECT sr.id AS request_id, sr.requested_quantity_kg,
            sr.offered_price_per_kg, sr.message,
            c.crop_name, c.quantity_kg,
            u.full_name AS farmer_name
     FROM sourcing_requests sr
     JOIN crops c ON c.id = sr.crop_id
     JOIN users u ON u.id = sr.farmer_id
     LEFT JOIN trade_agreements ta ON ta.request_id = sr.id
     WHERE sr.company_id = ?
       AND sr.status = 'accepted'
       AND ta.id IS NULL
     ORDER BY sr.created_at DESC"
);
$stmt->execute([$companyId]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Trade Agreement | SourceVia</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f4f7f3;color:#20352b}
header{background:#174b36;color:white;padding:20px 6%;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
header a{color:white;text-decoration:none}
main{max-width:850px;margin:32px auto;padding:0 18px}
.card{background:white;padding:26px;border-radius:14px;box-shadow:0 5px 22px #183c2510}
h1{margin-top:0;font-size:27px}
p{color:#68766d;line-height:1.5}
label{display:block;font-weight:bold;margin:17px 0 7px}
input,select,textarea{width:100%;padding:12px;border:1px solid #d5ded7;border-radius:8px;font:inherit}
textarea{min-height:90px;resize:vertical}
button{margin-top:22px;background:#216b49;color:white;border:0;border-radius:8px;padding:13px 20px;font-weight:bold;cursor:pointer}
button:hover{background:#174b36}
.alert{padding:13px;border-radius:8px;margin:15px 0}
.error{background:#fff0ed;color:#a52c20}
.success{background:#eaf7ed;color:#216b49}
.empty{padding:20px;background:#f5f8f5;border-radius:8px}
.actions{display:flex;gap:18px;flex-wrap:wrap;margin-top:18px}
.actions a{color:#216b49}
</style>
</head>
<body>
<header>
<strong>SourceVia | Company Portal</strong>
<a href="agreements.php">Back to Agreements</a>
</header>

<main>
<div class="card">
<h1>Create Trade Agreement</h1>
<p>Finalize quantity, price, delivery details, and terms for an accepted farmer sourcing request.</p>

<?php if ($error !== ""): ?>
<div class="alert error"><?= h($error) ?></div>
<?php endif; ?>

<?php if (count($requests) === 0): ?>
<div class="empty">
<strong>No accepted requests available.</strong>
<p>A farmer must accept your sourcing request before you can create an agreement.</p>
<a href="crops.php">Browse available crops</a>
</div>
<?php else: ?>

<form method="POST">
<label for="request_id">Accepted Sourcing Request *</label>
<select name="request_id" id="request_id" required>
<option value="">Select a request</option>
<?php foreach ($requests as $r): ?>
<option
value="<?= (int)$r["request_id"] ?>"
data-quantity="<?= h(min((float)$r["requested_quantity_kg"], (float)$r["quantity_kg"])) ?>"
data-price="<?= h($r["offered_price_per_kg"] ?? "") ?>"
>
Request #<?= (int)$r["request_id"] ?> —
<?= h($r["crop_name"]) ?> by <?= h($r["farmer_name"]) ?>
(max <?= h(min((float)$r["requested_quantity_kg"], (float)$r["quantity_kg"])) ?> kg)
</option>
<?php endforeach; ?>
</select>

<label for="quantity">Agreed Quantity (kg) *</label>
<input type="number" name="quantity" id="quantity" min="0.01" step="0.01" required>

<label for="price">Agreed Price per kg (₹) *</label>
<input type="number" name="price" id="price" min="0.01" step="0.01" required>

<label for="delivery_date">Delivery Date *</label>
<input type="date" name="delivery_date" id="delivery_date" min="<?= date('Y-m-d') ?>" required>

<label for="delivery_location">Delivery Location *</label>
<input type="text" name="delivery_location" id="delivery_location" maxlength="200" required placeholder="Enter delivery address or location">

<label for="terms">Agreement Terms</label>
<textarea name="terms" id="terms" placeholder="Quality standards, packaging, payment terms, and other conditions"></textarea>

<button type="submit">Create Agreement</button>
</form>

<script>
const requestSelect = document.getElementById("request_id");
const quantityInput = document.getElementById("quantity");
const priceInput = document.getElementById("price");

requestSelect.addEventListener("change", function () {
    const option = this.options[this.selectedIndex];
    quantityInput.max = option.dataset.quantity || "";
    quantityInput.value = option.dataset.quantity || "";
    priceInput.value = option.dataset.price || "";
});
</script>
<?php endif; ?>

<div class="actions">
<a href="dashboard.php">Company Dashboard</a>
<a href="deliveries.php">Delivery Tracking</a>
</div>
</div>
</main>
</body>
</html>
