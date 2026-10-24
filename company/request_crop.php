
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
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cropId = filter_input(INPUT_POST, "crop_id", FILTER_VALIDATE_INT);
    $quantity = filter_input(INPUT_POST, "quantity", FILTER_VALIDATE_FLOAT);
    $priceInput = trim($_POST["price"] ?? "");
    $note = trim($_POST["message"] ?? "");

    $price = ($priceInput === "") ? null : filter_var(
        $priceInput,
        FILTER_VALIDATE_FLOAT
    );

    if (!$cropId || $quantity === false || $quantity <= 0) {
        $error = "Please enter a valid crop and quantity.";
    } elseif (
        $priceInput !== "" &&
        ($price === false || $price < 0)
    ) {
        $error = "Please enter a valid offered price.";
    } elseif (strlen($note) > 3000) {
        $error = "Your message is too long.";
    } else {
        try {
            // Confirm the crop exists, is available, and belongs to an active farmer.
            $check = $pdo->prepare(
                "SELECT c.id, c.farmer_id, c.quantity_kg
                 FROM crops c
                 INNER JOIN users u ON u.id = c.farmer_id
                 WHERE c.id = ?
                   AND c.status = 'available'
                   AND u.role = 'farmer'
                   AND u.status = 'active'"
            );
            $check->execute([$cropId]);
            $crop = $check->fetch();

            if (!$crop) {
                $error = "This crop is no longer available.";
            } elseif ($quantity > (float) $crop["quantity_kg"]) {
                $error = "Requested quantity exceeds the listed quantity.";
            } elseif ((int) $crop["farmer_id"] === $companyId) {
                $error = "You cannot request your own crop.";
            } else {
                $insert = $pdo->prepare(
                    "INSERT INTO sourcing_requests
                        (crop_id, farmer_id, company_id,
                         requested_quantity_kg, offered_price_per_kg, message)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );

                $insert->execute([
                    $cropId,
                    $crop["farmer_id"],
                    $companyId,
                    $quantity,
                    $price,
                    $note !== "" ? $note : null
                ]);

                $message = "Sourcing request sent successfully.";
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "Unable to send the request. Please try again.";
        }
    }
}

// Fetch the available crops for the form.
$stmt = $pdo->query(
    "SELECT c.id, c.crop_name, c.quantity_kg, c.expected_price,
            u.full_name AS farmer_name
     FROM crops c
     INNER JOIN users u ON u.id = c.farmer_id
     WHERE c.status = 'available'
       AND u.role = 'farmer'
       AND u.status = 'active'
     ORDER BY c.created_at DESC"
);

$crops = $stmt->fetchAll();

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
<title>Send Sourcing Request | SourceVia</title>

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
    max-width: 760px;
    margin: auto;
    padding: 35px 6%;
}

.panel {
    background: white;
    padding: 28px;
    border: 1px solid #e3e8df;
    border-radius: 16px;
    box-shadow: 0 5px 18px rgba(32,55,43,.04);
}

h1 { margin-top: 0; }

.intro, .hint {
    color: #69776d;
    line-height: 1.7;
}

label {
    display: block;
    margin: 18px 0 7px;
    font-weight: bold;
    font-size: 14px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d8dfd5;
    border-radius: 8px;
    background: white;
    font: inherit;
}

textarea {
    min-height: 100px;
    resize: vertical;
}

button {
    width: 100%;
    margin-top: 22px;
    padding: 13px;
    background: #24563b;
    color: white;
    border: 0;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
}

button:hover { background: #183b2b; }

.notice {
    padding: 12px;
    border-radius: 8px;
    margin: 15px 0;
    line-height: 1.5;
    background: #edf4eb;
    color: #24563b;
}

.error {
    background: #fff0ef;
    color: #a12b25;
}

.back {
    display: inline-block;
    margin-top: 20px;
    color: #24563b;
    font-weight: bold;
    text-decoration: none;
}

@media (max-width: 600px) {
    main { padding: 24px 5%; }
    .panel { padding: 21px; }
}
</style>
</head>

<body>
<header>
    <strong>SourceVia</strong>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <section class="panel">
        <h1>Send a Sourcing Request</h1>

        <p class="intro">
            Choose a farmer's available medicinal crop, enter the
            quantity your company needs, and submit your proposed terms.
        </p>

        <?php if ($message !== ""): ?>
            <div class="notice"><?= h($message) ?></div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="notice error"><?= h($error) ?></div>
        <?php endif; ?>

        <?php if (count($crops) === 0): ?>
            <div class="notice">
                No available farmer crops were found. A farmer must
                publish an available crop before you can request it.
            </div>
        <?php else: ?>

            <form method="post" action="request_crop.php">
                <label for="crop_id">Select medicinal crop</label>
                <select id="crop_id" name="crop_id" required>
                    <option value="">Choose a crop</option>

                    <?php foreach ($crops as $crop): ?>
                        <option value="<?= (int) $crop["id"] ?>"
                            <?= (string)($_POST["crop_id"] ?? "") === (string)$crop["id"] ? "selected" : "" ?>>
                            <?= h($crop["crop_name"]) ?>
                            — <?= h($crop["farmer_name"]) ?>
                            (<?= h($crop["quantity_kg"]) ?> kg available)
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="quantity">Required quantity (kg)</label>
                <input
                    id="quantity"
                    type="number"
                    name="quantity"
                    min="0.01"
                    step="0.01"
                    value="<?= h($_POST["quantity"] ?? "") ?>"
                    required
                >

                <label for="price">Your offered price per kg (₹)</label>
                <input
                    id="price"
                    type="number"
                    name="price"
                    min="0"
                    step="0.01"
                    value="<?= h($_POST["price"] ?? "") ?>"
                    placeholder="Optional"
                >

                <label for="message">Message to farmer</label>
                <textarea
                    id="message"
                    name="message"
                    maxlength="3000"
                    placeholder="Mention quality requirements or other sourcing details..."
                ><?= h($_POST["message"] ?? "") ?></textarea>

                <button type="submit">Send Sourcing Request →</button>
            </form>

        <?php endif; ?>

        <a class="back" href="crops.php">← Back to Crop Marketplace</a>
    </section>
</main>
</body>
</html>
