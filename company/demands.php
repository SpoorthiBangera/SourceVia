
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "company"
) {
    header("Location: ../login.html");
    exit;
}

$stmt = $pdo->query(
    "SELECT d.id, d.crop_name, d.required_quantity_kg,
            d.target_price_per_kg, d.delivery_date,
            d.location, d.requirements, d.created_at,
            u.full_name AS company_name
     FROM crop_demands d
     INNER JOIN users u ON d.company_id = u.id
     WHERE d.status = 'open'
       AND u.role = 'company'
       AND u.status = 'active'
     ORDER BY d.created_at DESC"
);

$demands = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
<title>Crop Demand Board | SourceVia</title>

<style>
* {
    box-sizing: border-box;
}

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
    gap: 15px;
}

header a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

header a:hover {
    color: #c9e7bd;
}

main {
    max-width: 1100px;
    margin: 35px auto;
    padding: 0 20px;
}

.intro,
.demand-card {
    background: white;
    border: 1px solid #e4e9e1;
    border-radius: 16px;
    padding: 26px;
    margin-bottom: 20px;
    box-shadow: 0 5px 18px rgba(24, 59, 43, 0.04);
}

.tag {
    color: #39734c;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 2px;
}

h1 {
    margin: 10px 0;
    font-size: 32px;
}

.muted {
    color: #69776d;
    line-height: 1.7;
}

.demand-card h2 {
    margin: 0 0 8px;
    text-transform: capitalize;
}

.company {
    color: #39734c;
    font-weight: bold;
}

.details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin: 20px 0;
}

.detail {
    background: #f5f7f2;
    padding: 14px;
    border-radius: 9px;
}

.detail small {
    display: block;
    color: #69776d;
    margin-bottom: 6px;
}

.detail strong {
    overflow-wrap: anywhere;
}

.requirements {
    border-top: 1px solid #e4e9e1;
    padding-top: 15px;
    line-height: 1.7;
}

.empty {
    background: white;
    padding: 35px;
    text-align: center;
    border-radius: 16px;
    border: 1px solid #e4e9e1;
}

.back-link {
    display: inline-block;
    margin-top: 10px;
    padding: 11px 17px;
    background: #183b2b;
    color: white;
    text-decoration: none;
    border-radius: 8px;
}

@media (max-width: 600px) {
    header {
        padding: 18px 5%;
    }

    main {
        padding: 0 5%;
    }

    .details {
        grid-template-columns: 1fr;
    }

    h1 {
        font-size: 26px;
    }

    .intro,
    .demand-card {
        padding: 20px;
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
    <section class="intro">
        <p class="tag">MARKET OPPORTUNITIES</p>
        <h1>Crop Demand Board</h1>
        <p class="muted">
            Review medicinal crop requirements published by verified
            companies. Compare required quantities, target prices,
            delivery dates and quality requirements.
        </p>
    </section>

    <?php if (empty($demands)): ?>
        <section class="empty">
            <h2>No open demands yet</h2>
            <p class="muted">
                There are currently no open crop demands in the database.
                New company requirements will appear here when published.
            </p>
            <a class="back-link" href="dashboard.php">
                Return to Dashboard
            </a>
        </section>
    <?php else: ?>

        <?php foreach ($demands as $demand): ?>
            <article class="demand-card">
                <p class="tag">OPEN REQUIREMENT</p>

                <h2><?= h($demand["crop_name"]) ?></h2>

                <p class="company">
                    Published by <?= h($demand["company_name"]) ?>
                </p>

                <div class="details">
                    <div class="detail">
                        <small>Required quantity</small>
                        <strong>
                            <?= h($demand["required_quantity_kg"]) ?> kg
                        </strong>
                    </div>

                    <div class="detail">
                        <small>Target price per kg</small>
                        <strong>
                            <?php if (
                                $demand["target_price_per_kg"] !== null
                            ): ?>
                                ₹<?= h($demand["target_price_per_kg"]) ?>
                            <?php else: ?>
                                Not specified
                            <?php endif; ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <small>Delivery date</small>
                        <strong>
                            <?= h(
                                $demand["delivery_date"]
                                ?: "Not specified"
                            ) ?>
                        </strong>
                    </div>

                    <div class="detail">
                        <small>Delivery location</small>
                        <strong>
                            <?= h(
                                $demand["location"]
                                ?: "Not specified"
                            ) ?>
                        </strong>
                    </div>
                </div>

                <?php if (!empty($demand["requirements"])): ?>
                    <div class="requirements">
                        <strong>Quality and sourcing requirements</strong>
                        <p>
                            <?= nl2br(h($demand["requirements"])) ?>
                        </p>
                    </div>
                <?php endif; ?>

            </article>
        <?php endforeach; ?>

    <?php endif; ?>
</main>

</body>
</html>
