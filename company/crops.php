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
$message = "";
$messageType = "success";

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

/* Submit a sourcing request */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cropId = filter_input(INPUT_POST, "crop_id", FILTER_VALIDATE_INT);
    $quantity = filter_input(INPUT_POST, "quantity", FILTER_VALIDATE_FLOAT);
    $priceInput = trim($_POST["price"] ?? "");
    $details = trim($_POST["message"] ?? "");

    $price = $priceInput === "" ? null : filter_var(
        $priceInput,
        FILTER_VALIDATE_FLOAT
    );

    if (!$cropId || $quantity === false || $quantity <= 0) {
        $message = "Please enter a valid requested quantity.";
        $messageType = "error";
    } elseif (
        $priceInput !== "" &&
        ($price === false || $price < 0)
    ) {
        $message = "Please enter a valid offered price.";
        $messageType = "error";
    } elseif (strlen($details) > 2000) {
        $message = "Your message must be less than 2000 characters.";
        $messageType = "error";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT c.id, c.farmer_id, c.quantity_kg
                 FROM crops c
                 JOIN users u ON u.id = c.farmer_id
                 WHERE c.id = ?
                   AND c.status = 'available'
                   AND u.role = 'farmer'
                   AND u.status = 'active'
                 FOR UPDATE"
            );
            $stmt->execute([$cropId]);
            $crop = $stmt->fetch();

            if (!$crop) {
                throw new RuntimeException(
                    "This crop is no longer available."
                );
            }

            if ($quantity > (float)$crop["quantity_kg"]) {
                throw new RuntimeException(
                    "Requested quantity exceeds the available crop quantity."
                );
            }

            $stmt = $pdo->prepare(
                "INSERT INTO sourcing_requests
                    (crop_id, farmer_id, company_id,
                     requested_quantity_kg, offered_price_per_kg,
                     message, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending')"
            );

            $stmt->execute([
                $cropId,
                (int)$crop["farmer_id"],
                $companyId,
                $quantity,
                $price,
                $details !== "" ? $details : null
            ]);

            $pdo->commit();

            $message = "Sourcing request submitted successfully! The farmer can now review your request.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof RuntimeException) {
                $message = $e->getMessage();
            } else {
                error_log($e->getMessage());
                $message = "Could not submit the request. Please check your database tables and try again.";
            }

            $messageType = "error";
        }
    }
}

/* Load available crops */
$sql = "
    SELECT
        c.id, c.crop_name, c.scientific_name,
        c.quantity_kg, c.expected_price, c.harvest_date,
        c.location, c.description, c.created_at,
        u.full_name AS farmer_name
    FROM crops c
    INNER JOIN users u ON c.farmer_id = u.id
    WHERE c.status = 'available'
      AND u.role = 'farmer'
      AND u.status = 'active'
    ORDER BY c.created_at DESC
";

$stmt = $pdo->query($sql);
$crops = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Medicinal Crop Marketplace | SourceVia</title>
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
    gap: 12px;
}

.brand { font-size: 22px; font-weight: bold; }

header a {
    color: white;
    text-decoration: none;
    border: 1px solid #77917e;
    padding: 9px 13px;
    border-radius: 7px;
}

main {
    max-width: 1200px;
    margin: auto;
    padding: 35px 6%;
}

.intro { margin-bottom: 28px; }

.intro small {
    color: #438052;
    font-weight: bold;
    letter-spacing: 2px;
}

.intro h1 { font-size: 32px; margin: 12px 0; }

.intro p {
    color: #69766b;
    line-height: 1.7;
}

.notice {
    padding: 14px 17px;
    margin-bottom: 22px;
    border-radius: 9px;
    line-height: 1.6;
}

.success { background: #e4f5e6; color: #236b36; }
.error { background: #fce7e7; color: #a22a2a; }

.crop-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.crop-card {
    background: white;
    border: 1px solid #e3e8df;
    border-radius: 15px;
    padding: 24px;
    box-shadow: 0 5px 18px #20372b08;
}

.crop-label {
    display: inline-block;
    background: #edf4eb;
    color: #24563b;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 14px;
}

.crop-card h2 { margin: 0 0 7px; font-size: 23px; }

.scientific {
    color: #788477;
    font-style: italic;
    margin-bottom: 18px;
}

.farmer { margin-bottom: 18px; color: #4d6754; }

.details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.detail {
    background: #f6f8f3;
    border-radius: 9px;
    padding: 13px;
    overflow-wrap: anywhere;
}

.detail span {
    display: block;
    color: #718074;
    font-size: 12px;
    margin-bottom: 6px;
}

.detail strong { font-size: 15px; }

.description {
    color: #59675d;
    line-height: 1.7;
    margin-top: 18px;
    overflow-wrap: anywhere;
}

.request-form {
    border-top: 1px solid #e5eae1;
    margin-top: 22px;
    padding-top: 20px;
}

.request-form h3 { margin: 0 0 15px; }

.request-form label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin: 13px 0 6px;
}

.request-form input,
.request-form textarea {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #dce2d8;
    border-radius: 8px;
    font: inherit;
}

.request-form textarea {
    min-height: 75px;
    resize: vertical;
}

.request-form button {
    width: 100%;
    margin-top: 16px;
    padding: 13px;
    background: #24563b;
    color: white;
    border: 0;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
}

.request-form button:hover { background: #173b2b; }

.empty {
    background: white;
    border-radius: 14px;
    padding: 35px;
    text-align: center;
    line-height: 1.8;
}

.back {
    display: inline-block;
    margin-top: 25px;
    color: #24563b;
    font-weight: bold;
    text-decoration: none;
}

@media (max-width: 700px) {
    .crop-grid { grid-template-columns: 1fr; }
    main { padding: 25px 5%; }
}

@media (max-width: 400px) {
    .details { grid-template-columns: 1fr; }
}
</style>
</head>
<body>

<header>
    <div class="brand">SourceVia</div>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <section class="intro">
        <small>DIRECT FARM SOURCING</small>
        <h1>Medicinal Crop Marketplace</h1>
        <p>
            Discover medicinal crops offered by registered farmers.
            Submit a sourcing request directly to the farmer and negotiate
            quantity and price through SourceVia.
        </p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="notice <?= h($messageType) ?>" role="status">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($crops): ?>
        <section class="crop-grid">
        <?php foreach ($crops as $crop): ?>
            <article class="crop-card">
                <span class="crop-label">AVAILABLE CROP</span>
                <h2><?= h($crop["crop_name"]) ?></h2>

                <?php if ($crop["scientific_name"]): ?>
                    <div class="scientific">
                        <?= h($crop["scientific_name"]) ?>
                    </div>
                <?php endif; ?>

                <div class="farmer">
                    <strong>Farm source:</strong>
                    <?= h($crop["farmer_name"]) ?>
                </div>

                <div class="details">
                    <div class="detail">
                        <span>Available quantity</span>
                        <strong><?= number_format((float)$crop["quantity_kg"], 2) ?> kg</strong>
                    </div>
                    <div class="detail">
                        <span>Expected price per kg</span>
                        <strong>
                            <?= $crop["expected_price"] !== null
                                ? "₹" . number_format((float)$crop["expected_price"], 2)
                                : "Not specified" ?>
                        </strong>
                    </div>
                    <div class="detail">
                        <span>Harvest date</span>
                        <strong>
                            <?= $crop["harvest_date"]
                                ? h(date("d M Y", strtotime($crop["harvest_date"])))
                                : "Not specified" ?>
                        </strong>
                    </div>
                    <div class="detail">
                        <span>Farm location</span>
                        <strong><?= h($crop["location"] ?: "Not specified") ?></strong>
                    </div>
                </div>

                <?php if ($crop["description"]): ?>
                    <div class="description">
                        <strong>Crop details</strong><br>
                        <?= nl2br(h($crop["description"])) ?>
                    </div>
                <?php endif; ?>

                <form class="request-form" method="POST"
                      action="crops.php">
                    <h3>Request this crop</h3>

                    <input type="hidden" name="crop_id"
                           value="<?= (int)$crop["id"] ?>">

                    <label>Required quantity (kg)</label>
                    <input type="number" name="quantity"
                           min="0.01"
                           max="<?= h($crop["quantity_kg"]) ?>"
                           step="0.01" required
                           placeholder="e.g. 50">

                    <label>Your offered price per kg (₹)</label>
                    <input type="number" name="price"
                           min="0" step="0.01"
                           placeholder="Optional">

                    <label>Message to farmer</label>
                    <textarea name="message" maxlength="2000"
                        placeholder="Mention quality, delivery or other requirements"></textarea>

                    <button type="submit">Submit Sourcing Request →</button>
                </form>
            </article>
        <?php endforeach; ?>
        </section>
    <?php else: ?>
        <section class="empty">
            <h2>No available crops yet</h2>
            <p>Available crops from active farmers will appear here.</p>
        </section>
    <?php endif; ?>

    <a class="back" href="dashboard.php">← Back to Company Dashboard</a>
</main>
</body>
</html>