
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

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = "";
$error = "";

$cropName = "";
$quantity = "";
$price = "";
$deliveryDate = "";
$location = "";
$requirements = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cropName = trim($_POST["crop_name"] ?? "");
    $quantity = trim($_POST["required_quantity_kg"] ?? "");
    $price = trim($_POST["target_price_per_kg"] ?? "");
    $deliveryDate = trim($_POST["delivery_date"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $requirements = trim($_POST["requirements"] ?? "");

    if ($cropName === "" || $quantity === "" ||
        !is_numeric($quantity) || (float)$quantity <= 0) {
        $error = "Enter a crop name and a valid required quantity.";
    } elseif ($price !== "" &&
        (!is_numeric($price) || (float)$price < 0)) {
        $error = "Enter a valid target price.";
    } elseif ($deliveryDate !== "" &&
        $deliveryDate < date("Y-m-d")) {
        $error = "Delivery date cannot be in the past.";
    } else {
        try {
            $companyId = (int)$_SESSION["user_id"];

            $check = $pdo->prepare(
                "SELECT id FROM users
                 WHERE id = ? AND role = 'company' AND status = 'active'"
            );
            $check->execute([$companyId]);

            if (!$check->fetch()) {
                $error = "Your company account must be active to publish demands.";
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO crop_demands
                    (company_id, crop_name, required_quantity_kg,
                     target_price_per_kg, delivery_date, location,
                     requirements, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'open')"
                );

                $stmt->execute([
                    $companyId,
                    $cropName,
                    $quantity,
                    $price === "" ? null : $price,
                    $deliveryDate === "" ? null : $deliveryDate,
                    $location === "" ? null : $location,
                    $requirements === "" ? null : $requirements
                ]);

                header("Location: demands.php?published=1");
                exit;
            }
        } catch (PDOException $e) {
            $error = "Unable to publish the demand. Please check your database table.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Publish Crop Demand | SourceVia</title>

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

header a {
    color: white;
    text-decoration: none;
}

main {
    max-width: 850px;
    margin: 35px auto;
    padding: 0 20px;
}

.panel {
    background: white;
    padding: 30px;
    border-radius: 16px;
    border: 1px solid #e4e9e1;
    box-shadow: 0 8px 25px rgba(24,59,43,.05);
}

.tag {
    color: #39734c;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 2px;
}

.intro {
    color: #69776d;
    line-height: 1.7;
}

label {
    display: block;
    font-weight: bold;
    margin: 18px 0 8px;
}

input, textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #d6dfd5;
    border-radius: 8px;
    font: inherit;
    background: #fff;
}

textarea {
    min-height: 110px;
    resize: vertical;
}

input:focus, textarea:focus {
    outline: 2px solid #8ab99a;
    border-color: #39734c;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0 18px;
}

button {
    width: 100%;
    margin-top: 24px;
    padding: 14px;
    border: 0;
    border-radius: 8px;
    background: #24573b;
    color: white;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

button:hover { background: #183b2b; }

.error {
    padding: 12px;
    border-radius: 8px;
    background: #fff0ed;
    color: #a52d20;
}

.note {
    color: #69776d;
    font-size: 13px;
    margin-top: 14px;
}

@media (max-width: 600px) {
    header { padding: 18px 5%; }
    main { padding: 0 5%; }
    .panel { padding: 20px; }
    .grid { grid-template-columns: 1fr; }
}
</style>
</head>

<body>
<header>
    <strong>SourceVia · Company Portal</strong>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
<section class="panel">
    <p class="tag">MEDICINAL CROP SOURCING</p>
    <h1>Publish a Crop Demand</h1>
    <p class="intro">
        Tell farmers which medicinal crops your company needs.
        Your published demand will appear on the Crop Demand Board.
    </p>

    <?php if ($error !== ""): ?>
        <p class="error"><?= h($error) ?></p>
    <?php endif; ?>

    <form method="POST" action="">
        <label for="crop_name">Medicinal crop name *</label>
        <input id="crop_name" name="crop_name"
               placeholder="e.g. Turmeric" required maxlength="150"
               value="<?= h($cropName) ?>">

        <div class="grid">
            <div>
                <label for="required_quantity_kg">Required quantity (kg) *</label>
                <input id="required_quantity_kg"
                       name="required_quantity_kg" type="number"
                       min="0.01" step="0.01" required
                       value="<?= h($quantity) ?>">
            </div>

            <div>
                <label for="target_price_per_kg">Target price per kg (₹)</label>
                <input id="target_price_per_kg"
                       name="target_price_per_kg" type="number"
                       min="0" step="0.01"
                       value="<?= h($price) ?>">
            </div>

            <div>
                <label for="delivery_date">Required delivery date</label>
                <input id="delivery_date" name="delivery_date"
                       type="date" min="<?= date("Y-m-d") ?>"
                       value="<?= h($deliveryDate) ?>">
            </div>

            <div>
                <label for="location">Delivery location</label>
                <input id="location" name="location"
                       maxlength="150"
                       placeholder="e.g. Mangaluru, Karnataka"
                       value="<?= h($location) ?>">
            </div>
        </div>

        <label for="requirements">Quality and sourcing requirements</label>
        <textarea id="requirements" name="requirements"
                  maxlength="5000"
                  placeholder="Required quality, grade, organic status, moisture level, etc."><?= h($requirements) ?></textarea>

        <button type="submit">Publish Crop Demand</button>
        <p class="note">* Required fields. Published demands are visible to farmers.</p>
    </form>
</section>
</main>
</body>
</html>
