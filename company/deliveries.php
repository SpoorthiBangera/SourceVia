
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
$name = htmlspecialchars(
    $_SESSION["full_name"] ?? "Company User",
    ENT_QUOTES,
    "UTF-8"
);

function h($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = "";
$error = "";

/* Confirm receipt of a dispatched crop */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $deliveryId = filter_input(INPUT_POST, "delivery_id", FILTER_VALIDATE_INT);

    if (!$deliveryId || $deliveryId < 1) {
        $error = "Invalid delivery selected.";
    } else {
        try {
            $stmt = $pdo->prepare(
                "UPDATE crop_deliveries
                 SET status = 'received',
                     actual_delivery_date = CURDATE()
                 WHERE id = ?
                   AND company_id = ?
                   AND status IN ('dispatched', 'delivered')"
            );

            $stmt->execute([$deliveryId, $companyId]);

            if ($stmt->rowCount() > 0) {
                header("Location: deliveries.php?received=1");
                exit;
            }

            $error = "This delivery cannot be confirmed. It may already be received or not yet dispatched.";
        } catch (PDOException $e) {
            $error = "Unable to update delivery. Please try again.";
        }
    }
}

if (isset($_GET["received"])) {
    $message = "Crop receipt confirmed successfully.";
}

/* Fetch this company's deliveries */
$stmt = $pdo->prepare(
    "SELECT
        cd.id,
        cd.dispatch_date,
        cd.expected_delivery_date,
        cd.actual_delivery_date,
        cd.tracking_reference,
        cd.delivery_notes,
        cd.status,
        cd.created_at,
        ta.agreed_quantity_kg,
        ta.agreed_price_per_kg,
        c.crop_name,
        u.full_name AS farmer_name,
        u.phone AS farmer_phone,
        u.email AS farmer_email
     FROM crop_deliveries cd
     INNER JOIN trade_agreements ta
        ON cd.agreement_id = ta.id
     INNER JOIN crops c
        ON ta.crop_id = c.id
     INNER JOIN users u
        ON cd.farmer_id = u.id
     WHERE cd.company_id = ?
     ORDER BY cd.created_at DESC"
);

$stmt->execute([$companyId]);
$deliveries = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($deliveries);
$dispatched = 0;
$received = 0;
$awaiting = 0;

foreach ($deliveries as $delivery) {
    if ($delivery["status"] === "dispatched" ||
        $delivery["status"] === "delivered") {
        $dispatched++;
    }

    if ($delivery["status"] === "received") {
        $received++;
    }

    if ($delivery["status"] === "awaiting_dispatch") {
        $awaiting++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Tracking | SourceVia</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f5f7f4;
            color: #23352c;
        }

        header {
            background: #173d2c;
            color: white;
            padding: 20px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        header h2 { margin: 0; }

        header a {
            color: white;
            text-decoration: none;
            margin-left: 16px;
        }

        main {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .intro { margin-bottom: 24px; }

        .intro p { color: #64756b; }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 25px;
        }

        .stat, .delivery-card {
            background: white;
            border: 1px solid #e2e9e2;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 14px rgba(25, 55, 35, 0.04);
        }

        .stat span {
            display: block;
            color: #64756b;
            font-size: 14px;
        }

        .stat strong {
            display: block;
            font-size: 28px;
            margin-top: 10px;
            color: #1d563a;
        }

        .notice {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .success {
            background: #e7f6e9;
            color: #206b37;
        }

        .error {
            background: #fff0ed;
            color: #a33224;
        }

        .delivery-card { margin-bottom: 18px; }

        .delivery-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .delivery-top h3 { margin: 0; }

        .status {
            display: inline-block;
            border-radius: 20px;
            padding: 7px 12px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
            background: #edf0ed;
            color: #45534a;
        }

        .status.dispatched {
            background: #e3efff;
            color: #2459a6;
        }

        .status.received {
            background: #e1f5e7;
            color: #20703a;
        }

        .status.delivered {
            background: #e9e4ff;
            color: #5841a0;
        }

        .details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 18px;
        }

        .detail-label {
            display: block;
            color: #758278;
            font-size: 12px;
            margin-bottom: 6px;
        }

        .detail-value {
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .notes {
            background: #f7f9f6;
            padding: 12px;
            border-radius: 8px;
            margin-top: 16px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        button {
            background: #21633e;
            color: white;
            border: 0;
            border-radius: 7px;
            padding: 11px 16px;
            cursor: pointer;
            font-weight: bold;
            margin-top: 16px;
        }

        button:hover { background: #174b2e; }

        .empty {
            background: white;
            border-radius: 12px;
            padding: 35px 20px;
            text-align: center;
            color: #64756b;
        }

        @media (max-width: 600px) {
            header { padding: 18px 5%; }
            header a { margin-left: 0; margin-right: 12px; }
            main { padding: 0 12px; }
        }
    </style>
</head>

<body>
<header>
    <h2>SourceVia</h2>
    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="crops.php">Marketplace</a>
        <a href="agreements.php">Agreements</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main>
    <section class="intro">
        <h1>Delivery Tracking</h1>
        <p>Welcome, <?= $name ?>. Monitor farmer dispatches and confirm crop receipt.</p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="notice success"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">
            <span>Total Deliveries</span>
            <strong><?= $total ?></strong>
        </div>
        <div class="stat">
            <span>In Transit</span>
            <strong><?= $dispatched ?></strong>
        </div>
        <div class="stat">
            <span>Received</span>
            <strong><?= $received ?></strong>
        </div>
        <div class="stat">
            <span>Awaiting Dispatch</span>
            <strong><?= $awaiting ?></strong>
        </div>
    </section>

    <h2>Delivery Records</h2>

    <?php if (empty($deliveries)): ?>
        <div class="empty">
            <h3>No deliveries yet</h3>
            <p>When a farmer dispatches a crop under your confirmed agreement, it will appear here.</p>
            <a href="agreements.php">View trade agreements</a>
        </div>
    <?php else: ?>

        <?php foreach ($deliveries as $delivery): ?>
            <article class="delivery-card">
                <div class="delivery-top">
                    <h3>
                        <?= h($delivery["crop_name"]) ?>
                        — Delivery #<?= (int)$delivery["id"] ?>
                    </h3>

                    <span class="status <?= h($delivery["status"]) ?>">
                        <?= h(str_replace("_", " ", $delivery["status"])) ?>
                    </span>
                </div>

                <div class="details">
                    <div>
                        <span class="detail-label">Farmer</span>
                        <div class="detail-value"><?= h($delivery["farmer_name"]) ?></div>
                    </div>

                    <div>
                        <span class="detail-label">Farmer Contact</span>
                        <div class="detail-value"><?= h($delivery["farmer_phone"] ?: "Not provided") ?></div>
                        <div><?= h($delivery["farmer_email"]) ?></div>
                    </div>

                    <div>
                        <span class="detail-label">Quantity</span>
                        <div class="detail-value">
                            <?= number_format((float)$delivery["agreed_quantity_kg"], 2) ?> kg
                        </div>
                    </div>

                    <div>
                        <span class="detail-label">Agreed Price</span>
                        <div class="detail-value">
                            ₹<?= number_format((float)$delivery["agreed_price_per_kg"], 2) ?>/kg
                        </div>
                    </div>

                    <div>
                        <span class="detail-label">Dispatch Date</span>
                        <div class="detail-value"><?= h($delivery["dispatch_date"] ?: "Not dispatched") ?></div>
                    </div>

                    <div>
                        <span class="detail-label">Expected Delivery</span>
                        <div class="detail-value"><?= h($delivery["expected_delivery_date"] ?: "Not specified") ?></div>
                    </div>

                    <div>
                        <span class="detail-label">Actual Receipt Date</span>
                        <div class="detail-value"><?= h($delivery["actual_delivery_date"] ?: "Pending") ?></div>
                    </div>

                    <div>
                        <span class="detail-label">Tracking Reference</span>
                        <div class="detail-value"><?= h($delivery["tracking_reference"] ?: "Not provided") ?></div>
                    </div>
                </div>

                <?php if (!empty($delivery["delivery_notes"])): ?>
                    <div class="notes">
                        <strong>Farmer's delivery notes:</strong><br>
                        <?= h($delivery["delivery_notes"]) ?>
                    </div>
                <?php endif; ?>

                <?php if (in_array($delivery["status"], ["dispatched", "delivered"], true)): ?>
                    <form method="POST"
                          onsubmit="return confirm('Confirm that this crop delivery has been received?');">
                        <input type="hidden" name="delivery_id"
                               value="<?= (int)$delivery["id"] ?>">
                        <button type="submit">Confirm Crop Received</button>
                    </form>
                <?php elseif ($delivery["status"] === "received"): ?>
                    <p style="color:#20703a;font-weight:bold;">✓ Receipt confirmed</p>
                <?php else: ?>
                    <p>Waiting for the farmer to dispatch this crop.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>

    <?php endif; ?>
</main>
</body>
</html>
