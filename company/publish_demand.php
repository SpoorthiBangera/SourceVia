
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

function h($value)
{
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$cropName = "";
$quantity = "";
$price = "";
$deliveryDate = "";
$location = "";
$requirements = "";
$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cropName = trim($_POST["crop_name"] ?? "");
    $quantity = trim($_POST["required_quantity_kg"] ?? "");
    $price = trim($_POST["target_price_per_kg"] ?? "");
    $deliveryDate = trim($_POST["delivery_date"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $requirements = trim($_POST["requirements"] ?? "");

    $dateObject = DateTime::createFromFormat(
        "!Y-m-d",
        $deliveryDate
    );

    $validDate = $dateObject &&
        $dateObject->format("Y-m-d") === $deliveryDate;

    if (
        $cropName === "" ||
        !is_numeric($quantity) ||
        (float) $quantity <= 0 ||
        !is_numeric($price) ||
        (float) $price < 0 ||
        $deliveryDate === "" ||
        $location === ""
    ) {
        $error = "Please enter valid details in all required fields.";
    } elseif (
        !$validDate ||
        $deliveryDate < date("Y-m-d")
    ) {
        $error = "Please choose a valid delivery date that is today or later.";
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO crop_demands
                (
                    company_id,
                    crop_name,
                    required_quantity_kg,
                    target_price_per_kg,
                    delivery_date,
                    location,
                    requirements,
                    status,
                    created_at
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, 'open', NOW())"
            );

            $stmt->execute([
                $companyId,
                $cropName,
                (float) $quantity,
                (float) $price,
                $deliveryDate,
                $location,
                $requirements
            ]);

            $success = "Demand published successfully! Farmers can now view your requirement.";

            $cropName = "";
            $quantity = "";
            $price = "";
            $deliveryDate = "";
            $location = "";
            $requirements = "";
        } catch (PDOException $e) {
            error_log(
                "SourceVia demand submission error: " .
                $e->getMessage()
            );

            $error = "The demand could not be saved. Please check the database table structure and try again.";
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
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: "Segoe UI", Arial, sans-serif;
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
            gap: 15px;
        }

        header a {
            color: white;
            text-decoration: none;
            border: 1px solid #6c8a75;
            padding: 10px 14px;
            border-radius: 8px;
        }

        main {
            max-width: 850px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .panel {
            background: white;
            border: 1px solid #e3e8df;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 5px 18px rgba(32, 55, 43, 0.05);
        }

        .tag {
            color: #39734c;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 2px;
        }

        h1 {
            margin: 10px 0;
        }

        .intro {
            color: #69776d;
            line-height: 1.7;
        }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
            margin-top: 25px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            font-weight: 600;
            font-size: 14px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #d5ded3;
            border-radius: 8px;
            font: inherit;
            background: #fff;
            color: #20372b;
        }

        input:focus,
        textarea:focus,
        select:focus {
            outline: 2px solid #b8d7a9;
            border-color: #39734c;
        }

        textarea {
            min-height: 110px;
            resize: vertical;
        }

        button,
        .secondary {
            display: inline-block;
            padding: 12px 17px;
            border: none;
            border-radius: 8px;
            font-weight: bold;
            font-size: 14px;
            text-decoration: none;
            cursor: pointer;
        }

        button {
            background: #24563b;
            color: white;
        }

        button:hover {
            background: #183b2b;
        }

        .secondary {
            color: #24563b;
            border: 1px solid #cbdcc8;
            background: white;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 25px;
        }

        .message {
            padding: 13px 15px;
            border-radius: 8px;
            margin: 18px 0;
            line-height: 1.5;
        }

        .success {
            background: #e8f4e5;
            color: #24563b;
        }

        .error {
            background: #fff0ed;
            color: #9b2c20;
        }

        @media (max-width: 600px) {
            header {
                padding: 18px 5%;
            }

            main {
                padding: 0 5%;
            }

            .panel {
                padding: 22px;
            }

            .grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }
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
        <h1>Publish Crop Demand</h1>

        <p class="intro">
            Tell registered farmers which medicinal crops your company
            needs. Published requirements will appear on the Crop Demand Board.
        </p>

        <?php if ($success !== ""): ?>
            <div class="message success">
                <?= h($success) ?>
                <p>
                    <a href="demands.php">View the Crop Demand Board →</a>
                </p>
            </div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="message error">
                <?= h($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="publish_demand.php">
            <div class="grid">
                <div class="field">
                    <label for="crop_name">Medicinal plant name *</label>
                    <input
                        id="crop_name"
                        name="crop_name"
                        list="medicinal-crops"
                        value="<?= h($cropName) ?>"
                        placeholder="e.g. Ashwagandha"
                        required
                    >

                    <datalist id="medicinal-crops">
                        <option value="Ashwagandha">
                        <option value="Tulsi">
                        <option value="Shatavari">
                        <option value="Guduchi">
                        <option value="Turmeric">
                    </datalist>
                </div>

                <div class="field">
                    <label for="required_quantity_kg">Required quantity (kg) *</label>
                    <input
                        id="required_quantity_kg"
                        type="number"
                        name="required_quantity_kg"
                        min="0.01"
                        step="0.01"
                        value="<?= h($quantity) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="target_price_per_kg">Target price per kg (₹) *</label>
                    <input
                        id="target_price_per_kg"
                        type="number"
                        name="target_price_per_kg"
                        min="0"
                        step="0.01"
                        value="<?= h($price) ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="delivery_date">Required delivery date *</label>
                    <input
                        id="delivery_date"
                        type="date"
                        name="delivery_date"
                        min="<?= date("Y-m-d") ?>"
                        value="<?= h($deliveryDate) ?>"
                        required
                    >
                </div>

                <div class="field full">
                    <label for="location">Delivery location *</label>
                    <input
                        id="location"
                        name="location"
                        value="<?= h($location) ?>"
                        placeholder="e.g. Raichur, Karnataka"
                        required
                    >
                </div>

                <div class="field full">
                    <label for="requirements">
                        Quality and sourcing requirements
                    </label>
                    <textarea
                        id="requirements"
                        name="requirements"
                        placeholder="Specify quality grade, drying, packaging, harvest or other requirements."
                    ><?= h($requirements) ?></textarea>
                </div>
            </div>

            <div class="actions">
                <button type="submit">Publish Demand →</button>
                <a class="secondary" href="demands.php">
                    View Demand Board
                </a>
            </div>
        </form>
    </section>
</main>
</body>
</html>
