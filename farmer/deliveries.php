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

$farmerId = (int) $_SESSION["user_id"];
$error = "";

function h($value): string {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function validDate(string $date): bool {
    $parsed = DateTime::createFromFormat("!Y-m-d", $date);

    return $parsed !== false &&
        $parsed->format("Y-m-d") === $date;
}

/* Dispatch a confirmed agreement */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $agreementId = filter_input(
        INPUT_POST,
        "agreement_id",
        FILTER_VALIDATE_INT
    );

    $dispatchDate = trim($_POST["dispatch_date"] ?? "");
    $trackingReference = trim($_POST["tracking_reference"] ?? "");
    $notes = trim($_POST["delivery_notes"] ?? "");

    if (!$agreementId || $agreementId < 1) {
        $error = "Please select a valid agreement.";
    } elseif (
        $dispatchDate !== "" &&
        !validDate($dispatchDate)
    ) {
        $error = "Please enter a valid dispatch date.";
    } elseif (
        strlen($trackingReference) > 100 ||
        strlen($notes) > 5000
    ) {
        $error = "Tracking reference or notes are too long.";
    } elseif (
        $dispatchDate !== "" &&
        $dispatchDate > date("Y-m-d")
    ) {
        $error = "Dispatch date cannot be in the future.";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id, company_id, delivery_date
                 FROM trade_agreements
                 WHERE id = ?
                   AND farmer_id = ?
                   AND status = 'confirmed'
                 FOR UPDATE"
            );

            $stmt->execute([$agreementId, $farmerId]);
            $agreement = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$agreement) {
                throw new RuntimeException(
                    "Only your confirmed agreements can be dispatched."
                );
            }

            $stmt = $pdo->prepare(
                "SELECT id, status
                 FROM crop_deliveries
                 WHERE agreement_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$agreementId]);
            $delivery = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($delivery) {
                if ($delivery["status"] !== "awaiting_dispatch") {
                    throw new RuntimeException(
                        "This delivery has already been dispatched or processed."
                    );
                }

                $stmt = $pdo->prepare(
                    "UPDATE crop_deliveries
                     SET dispatch_date = ?,
                         tracking_reference = ?,
                         delivery_notes = ?,
                         status = 'dispatched',
                         updated_at = NOW()
                     WHERE id = ?
                       AND farmer_id = ?
                       AND status = 'awaiting_dispatch'"
                );

                $stmt->execute([
                    $dispatchDate !== "" ? $dispatchDate : date("Y-m-d"),
                    $trackingReference !== "" ? $trackingReference : null,
                    $notes !== "" ? $notes : null,
                    $delivery["id"],
                    $farmerId
                ]);

                if ($stmt->rowCount() === 0) {
                    throw new RuntimeException(
                        "The delivery could not be updated. Please refresh and try again."
                    );
                }
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO crop_deliveries
                     (
                         agreement_id,
                         farmer_id,
                         company_id,
                         dispatch_date,
                         expected_delivery_date,
                         tracking_reference,
                         delivery_notes,
                         status,
                         created_at,
                         updated_at
                     )
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'dispatched', NOW(), NOW())"
                );

                $stmt->execute([
                    $agreementId,
                    $farmerId,
                    $agreement["company_id"],
                    $dispatchDate !== "" ? $dispatchDate : date("Y-m-d"),
                    $agreement["delivery_date"],
                    $trackingReference !== "" ? $trackingReference : null,
                    $notes !== "" ? $notes : null
                ]);
            }

            $pdo->commit();

            header("Location: deliveries.php?dispatched=1");
            exit;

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
            $error = "A database error occurred. Please try again.";
        }
    }
}

/* Get confirmed agreements belonging to this farmer */
$stmt = $pdo->prepare(
    "SELECT
        ta.id AS agreement_id,
        ta.agreed_quantity_kg,
        ta.agreed_price_per_kg,
        ta.delivery_date,
        ta.delivery_location,
        c.crop_name,
        u.full_name AS company_name,
        cd.status AS delivery_status
     FROM trade_agreements ta
     INNER JOIN crops c ON c.id = ta.crop_id
     INNER JOIN users u ON u.id = ta.company_id
     LEFT JOIN crop_deliveries cd ON cd.agreement_id = ta.id
     WHERE ta.farmer_id = ?
       AND ta.status = 'confirmed'
     ORDER BY ta.created_at DESC"
);

$stmt->execute([$farmerId]);
$agreements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Get the farmer's delivery history */
$stmt = $pdo->prepare(
    "SELECT
        cd.*,
        ta.delivery_location,
        ta.delivery_date,
        ta.agreed_quantity_kg,
        ta.agreed_price_per_kg,
        c.crop_name,
        u.full_name AS company_name
     FROM crop_deliveries cd
     INNER JOIN trade_agreements ta ON ta.id = cd.agreement_id
     INNER JOIN crops c ON c.id = ta.crop_id
     INNER JOIN users u ON u.id = cd.company_id
     WHERE cd.farmer_id = ?
     ORDER BY cd.created_at DESC"
);

$stmt->execute([$farmerId]);
$deliveries = $stmt->fetchAll(PDO::FETCH_ASSOC);

$dispatchable = array_filter(
    $agreements,
    fn($a) => in_array(
        $a["delivery_status"],
        [null, "awaiting_dispatch"],
        true
    )
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Farmer Delivery Tracking | SourceVia</title>

<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f5f5ef;color:#20372b}
header{background:#183b2b;color:white;padding:20px 6%;display:flex;justify-content:space-between;align-items:center;gap:12px}
header a{color:white;text-decoration:none;border:1px solid #6c8a75;padding:10px 13px;border-radius:8px}
main{max-width:1100px;margin:auto;padding:32px 6%}
.eyebrow{font-size:12px;font-weight:bold;letter-spacing:2px;color:#39734c}
p{line-height:1.6}
.muted{color:#69776d}
.panel,.delivery{background:white;border:1px solid #e3e8df;border-radius:13px;padding:23px;margin:20px 0}
label{display:block;font-weight:bold;margin:15px 0 7px}
input,select,textarea{width:100%;padding:12px;border:1px solid #d6dfd5;border-radius:8px;font:inherit}
textarea{min-height:80px}
button{background:#24563b;color:white;border:0;border-radius:8px;padding:12px 18px;margin-top:18px;font-weight:bold;cursor:pointer}
button:hover{background:#174b2e}
.notice{padding:14px;border-radius:8px;margin:15px 0}
.success{background:#e7f4e8;color:#205b35}
.error{background:#fff0ee;color:#8c302b}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:15px}
.details{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.detail{padding:13px;background:#f8f9f5;border-radius:8px;overflow-wrap:anywhere}
.detail span{display:block;font-size:12px;color:#748075;margin-bottom:7px}
.status{display:inline-block;padding:7px 11px;border-radius:20px;background:#e2efff;color:#245a99;font-size:12px;font-weight:bold;text-transform:capitalize}
.awaiting_dispatch{background:#fff2d6;color:#885b0c}
.dispatched{background:#e2efff;color:#245a99}
.delivered,.received{background:#e0f3e5;color:#21643a}
.empty{padding:20px;background:white;border-radius:10px;color:#69776d}
@media(max-width:650px){main{padding:24px 5%}.grid,.details{grid-template-columns:1fr}}
</style>
</head>

<body>
<header>
    <strong>SourceVia | Farmer Portal</strong>
    <a href="dashboard.php">← Dashboard</a>
</header>

<main>
    <div class="eyebrow">FARMER WORKSPACE</div>
    <h1>Delivery Tracking</h1>
    <p class="muted">
        Dispatch medicinal crops and keep delivery information available
        to the purchasing company.
    </p>

    <?php if (isset($_GET["dispatched"])): ?>
        <div class="notice success">
            Delivery dispatch details saved successfully.
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2>Dispatch a Confirmed Agreement</h2>

        <?php if (empty($dispatchable)): ?>
            <p class="muted">
                No confirmed agreements are waiting for dispatch.
            </p>
        <?php else: ?>
        <form method="POST">
            <label for="agreement_id">Confirmed agreement *</label>
            <select name="agreement_id" id="agreement_id" required>
                <option value="">Select an agreement</option>
                <?php foreach ($dispatchable as $a): ?>
                <option value="<?= (int)$a["agreement_id"] ?>">
                    #<?= (int)$a["agreement_id"] ?> —
                    <?= h($a["crop_name"]) ?> —
                    <?= h($a["company_name"]) ?> —
                    <?= number_format((float)$a["agreed_quantity_kg"], 2) ?> kg
                </option>
                <?php endforeach; ?>
            </select>

            <div class="grid">
                <div>
                    <label for="dispatch_date">Dispatch date</label>
                    <input type="date"
                           name="dispatch_date"
                           id="dispatch_date"
                           max="<?= date("Y-m-d") ?>"
                           value="<?= date("Y-m-d") ?>">
                </div>

                <div>
                    <label for="tracking_reference">Tracking reference</label>
                    <input type="text"
                           name="tracking_reference"
                           id="tracking_reference"
                           maxlength="100"
                           placeholder="e.g. SV-DEL-1001">
                </div>
            </div>

            <label for="delivery_notes">Delivery notes</label>
            <textarea name="delivery_notes"
                      id="delivery_notes"
                      maxlength="5000"
                      placeholder="Packaging, quality or dispatch details"></textarea>

            <button type="submit">Confirm Dispatch</button>
        </form>
        <?php endif; ?>
    </section>

    <h2>My Deliveries</h2>

    <?php if (empty($deliveries)): ?>
        <div class="empty">No deliveries recorded yet.</div>
    <?php else: ?>
        <?php foreach ($deliveries as $d): ?>
        <article class="delivery">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <h3>
                    <?= h($d["crop_name"]) ?>
                    — Delivery #<?= (int)$d["id"] ?>
                </h3>

                <span class="status <?= h($d["status"]) ?>">
                    <?= h(str_replace("_", " ", $d["status"])) ?>
                </span>
            </div>

            <div class="details">
                <div class="detail">
                    <span>Company</span>
                    <strong><?= h($d["company_name"]) ?></strong>
                </div>

                <div class="detail">
                    <span>Quantity</span>
                    <strong><?= number_format((float)$d["agreed_quantity_kg"], 2) ?> kg</strong>
                </div>

                <div class="detail">
                    <span>Agreed Price</span>
                    <strong>₹<?= number_format((float)$d["agreed_price_per_kg"], 2) ?>/kg</strong>
                </div>

                <div class="detail">
                    <span>Tracking Reference</span>
                    <strong><?= h($d["tracking_reference"] ?: "Not provided") ?></strong>
                </div>

                <div class="detail">
                    <span>Dispatch Date</span>
                    <strong><?= h($d["dispatch_date"] ?: "Not dispatched") ?></strong>
                </div>

                <div class="detail">
                    <span>Expected Delivery</span>
                    <strong><?= h($d["expected_delivery_date"] ?: "Not specified") ?></strong>
                </div>

                <div class="detail">
                    <span>Destination</span>
                    <strong><?= h($d["delivery_location"]) ?></strong>
                </div>

                <div class="detail">
                    <span>Agreement</span>
                    <strong>#<?= (int)$d["agreement_id"] ?></strong>
                </div>

                <div class="detail">
                    <span>Actual Receipt Date</span>
                    <strong><?= h($d["actual_delivery_date"] ?: "Pending") ?></strong>
                </div>
            </div>

            <?php if (!empty($d["delivery_notes"])): ?>
                <p><strong>Notes:</strong></p>
                <p><?= nl2br(h($d["delivery_notes"])) ?></p>
            <?php endif; ?>

            <?php if ($d["status"] === "received"): ?>
                <p class="muted">
                    The company has confirmed receipt of this crop.
                </p>
            <?php elseif ($d["status"] === "dispatched" || $d["status"] === "delivered"): ?>
                <p class="muted">
                    Your crop has been dispatched. Awaiting company receipt confirmation.
                </p>
            <?php elseif ($d["status"] === "awaiting_dispatch"): ?>
                <p class="muted">Waiting for dispatch.</p>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>