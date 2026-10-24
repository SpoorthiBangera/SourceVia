
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

$message = "";
$farmerId = (int) $_SESSION["user_id"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cropName = trim($_POST["crop_name"] ?? "");
    $scientificName = trim($_POST["scientific_name"] ?? "");
    $quantity = filter_var(
        $_POST["quantity_kg"] ?? "",
        FILTER_VALIDATE_FLOAT
    );
    $priceInput = trim($_POST["expected_price"] ?? "");
    $harvestDate = trim($_POST["harvest_date"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $description = trim($_POST["description"] ?? "");

    $price = $priceInput === "" ? null : filter_var(
        $priceInput,
        FILTER_VALIDATE_FLOAT
    );

    if (
        $cropName === "" ||
        $quantity === false ||
        $quantity <= 0 ||
        ($priceInput !== "" &&
            ($price === false || $price < 0))
    ) {
        $message = "Enter a crop name, a valid quantity, and a valid price.";
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO crops
                (farmer_id, crop_name, scientific_name,
                 quantity_kg, expected_price, harvest_date,
                 location, description)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $farmerId,
                $cropName,
                $scientificName ?: null,
                $quantity,
                $price,
                $harvestDate ?: null,
                $location ?: null,
                $description ?: null
            ]);

            $message = "Crop listing added successfully!";
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $message = "Could not save the crop. Check your entries and database table.";
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT id, crop_name, scientific_name, quantity_kg,
            expected_price, harvest_date, location, status
     FROM crops
     WHERE farmer_id = ?
     ORDER BY created_at DESC"
);
$stmt->execute([$farmerId]);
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
<title>My Crop Listings | SourceVia</title>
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
header a { color: white; text-decoration: none; }
main { max-width: 1050px; margin: 35px auto; padding: 0 20px; }
.panel {
    background: white;
    padding: 26px;
    border-radius: 16px;
    margin-bottom: 24px;
    box-shadow: 0 5px 20px #20372b0b;
}
h1 { margin-top: 0; }
p.muted { color: #69776d; line-height: 1.5; }
form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}
.field { display: flex; flex-direction: column; gap: 7px; }
.full { grid-column: 1 / -1; }
label { font-size: 14px; font-weight: bold; }
input, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d8dfd7;
    border-radius: 8px;
    font: inherit;
}
textarea { min-height: 90px; resize: vertical; }
button {
    border: 0;
    border-radius: 8px;
    padding: 13px 20px;
    background: #24563b;
    color: white;
    font-weight: bold;
    cursor: pointer;
}
.message {
    background: #edf5ed;
    padding: 12px;
    border-radius: 8px;
    margin-bottom: 18px;
}
.crop {
    border: 1px solid #e1e7df;
    border-radius: 10px;
    padding: 16px;
    margin-top: 12px;
}
.crop h3 { margin: 0 0 8px; }
@media (max-width: 600px) {
    form { grid-template-columns: 1fr; }
    .full { grid-column: auto; }
}
</style>
</head>
<body>
<header>
    <strong>SourceVia · Farmer Portal</strong>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <section class="panel">
        <h1>My Crop Listings</h1>
        <p class="muted">
            Share your medicinal crops with companies looking for trusted farm sources.
        </p>

        <?php if ($message !== ""): ?>
            <p class="message"><?= h($message) ?></p>
        <?php endif; ?>

        <form method="post" action="crops.php">
            <div class="field">
                <label for="crop_name">Crop name *</label>
                <input id="crop_name" name="crop_name"
                       placeholder="e.g. Ashwagandha" required>
            </div>

            <div class="field">
                <label for="scientific_name">Scientific name</label>
                <input id="scientific_name" name="scientific_name"
                       placeholder="e.g. Withania somnifera">
            </div>

            <div class="field">
                <label for="quantity_kg">Available quantity (kg) *</label>
                <input id="quantity_kg" name="quantity_kg"
                       type="number" min="0.01" step="0.01" required>
            </div>

            <div class="field">
                <label for="expected_price">Expected price per kg (₹)</label>
                <input id="expected_price" name="expected_price"
                       type="number" min="0" step="0.01">
            </div>

            <div class="field">
                <label for="harvest_date">Expected harvest date</label>
                <input id="harvest_date" name="harvest_date" type="date">
            </div>

            <div class="field">
                <label for="location">Farm location</label>
                <input id="location" name="location"
                       placeholder="Village, district">
            </div>

            <div class="field full">
                <label for="description">Crop details</label>
                <textarea id="description" name="description"
                          placeholder="Quality, cultivation method, or other details"></textarea>
            </div>

            <div class="field full">
                <button type="submit">Add Crop Listing</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>My Submitted Crops</h2>

        <?php if (!$crops): ?>
            <p class="muted">You haven't added any crops yet.</p>
        <?php else: ?>
            <?php foreach ($crops as $crop): ?>
                <article class="crop">
                    <h3><?= h($crop["crop_name"]) ?></h3>
                    <?php if ($crop["scientific_name"]): ?>
                        <p><?= h($crop["scientific_name"]) ?></p>
                    <?php endif; ?>
                    <p>
                        Quantity: <?= h($crop["quantity_kg"]) ?> kg
                        · Status: <?= h($crop["status"]) ?>
                    </p>
                    <?php if ($crop["expected_price"] !== null): ?>
                        <p>Expected price: ₹<?= h($crop["expected_price"]) ?> per kg</p>
                    <?php endif; ?>
                    <?php if ($crop["harvest_date"]): ?>
                        <p>Harvest date: <?= h($crop["harvest_date"]) ?></p>
                    <?php endif; ?>
                    <?php if ($crop["location"]): ?>
                        <p>Location: <?= h($crop["location"]) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
