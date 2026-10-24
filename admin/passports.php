
<?php
session_start();
require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.html");
    exit;
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $passportId = (int)($_POST["passport_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($passportId > 0 && $action === "verify") {
        $stmt = $pdo->prepare(
            "UPDATE crop_passports
             SET status = 'verified'
             WHERE id = :id"
        );
        $stmt->execute(["id" => $passportId]);

        if ($stmt->rowCount() > 0) {
            $message = "Crop passport verified successfully.";
        } else {
            $check = $pdo->prepare(
                "SELECT id, status FROM crop_passports WHERE id = ?"
            );
            $check->execute([$passportId]);
            $existing = $check->fetch(PDO::FETCH_ASSOC);

            if ($existing && $existing["status"] === "verified") {
                $message = "This passport is already verified.";
            } else {
                $error = "Passport not found or could not be verified.";
            }
        }
    } elseif ($passportId > 0 && $action === "review") {
        $stmt = $pdo->prepare(
            "UPDATE crop_passports
             SET status = 'cultivating'
             WHERE id = :id AND status = 'verified'"
        );
        $stmt->execute(["id" => $passportId]);

        $message = "Passport returned for review.";
    } else {
        $error = "Invalid action.";
    }
}

$stmt = $pdo->query(
    "SELECT cp.id, cp.batch_code, cp.planting_date,
            cp.harvest_date, cp.cultivation_method,
            cp.quality_notes, cp.status, cp.created_at,
            c.crop_name, c.scientific_name,
            u.full_name AS farmer_name, u.email AS farmer_email
     FROM crop_passports cp
     INNER JOIN crops c ON c.id = cp.crop_id
     INNER JOIN users u ON u.id = cp.farmer_id
     ORDER BY cp.id DESC"
);

$passports = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($passports);
$verified = 0;
$pending = 0;

foreach ($passports as $passport) {
    if ($passport["status"] === "verified") {
        $verified++;
    } else {
        $pending++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Crop Passport Verification | SourceVia</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f4f7f2;color:#20332a}
header{background:#173f32;color:white;padding:20px 6%;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
header a{color:white;text-decoration:none;margin-left:16px}
main{max-width:1200px;margin:30px auto;padding:0 20px}
h1{margin-bottom:8px}
.muted{color:#718077}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px;margin:24px 0}
.stat,.panel{background:white;border-radius:14px;padding:22px;box-shadow:0 5px 20px #173f3210}
.stat strong{display:block;font-size:28px;color:#236648;margin-top:8px}
.notice{padding:13px;border-radius:8px;margin:14px 0;background:#e3f4e8;color:#17633b}
.error{background:#ffeded;color:#a12626}
.table-wrap{overflow-x:auto;background:white;border-radius:14px}
table{border-collapse:collapse;width:100%;min-width:850px}
th,td{padding:15px;text-align:left;border-bottom:1px solid #e8eee8;font-size:14px}
th{background:#edf4ed;color:#315b43}
.badge{padding:6px 10px;border-radius:20px;background:#fff0cf;color:#805700;font-size:12px}
.verified{background:#dcf5e4;color:#17633b}
button{border:0;border-radius:7px;padding:9px 13px;cursor:pointer;font-weight:bold}
.verify{background:#236648;color:white}
.review{background:#fff0cf;color:#805700}
.small{font-size:12px;color:#718077}
.empty{padding:30px;text-align:center}
</style>
</head>
<body>
<header>
    <div><strong>SourceVia Admin</strong> · Crop Passport Verification</div>
    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="../api/logout.php">Logout</a>
    </nav>
</header>

<main>
    <h1>Medicinal Crop Passports</h1>
    <p class="muted">Review farmer batch records and verify crop traceability information.</p>

    <?php if ($message): ?>
        <div class="notice"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error"><?= h($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">Total Passports<strong><?= $total ?></strong></div>
        <div class="stat">Awaiting Verification<strong><?= $pending ?></strong></div>
        <div class="stat">Verified Batches<strong><?= $verified ?></strong></div>
    </section>

    <section class="panel" style="margin-bottom:18px">
        <strong>Verification checklist</strong>
        <p class="muted">Check the batch code, farmer identity, planting and harvest dates, cultivation method, and quality notes before verifying. Verification records an admin review; it does not independently certify crop quality.</p>
    </section>

    <div class="table-wrap">
    <?php if (!$passports): ?>
        <div class="empty">No crop passports have been submitted yet.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Batch / Crop</th>
                    <th>Farmer</th>
                    <th>Planting / Harvest</th>
                    <th>Cultivation</th>
                    <th>Quality Notes</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($passports as $p): ?>
                <tr>
                    <td>
                        <strong><?= h($p["batch_code"]) ?></strong><br>
                        <?= h($p["crop_name"]) ?><br>
                        <span class="small"><?= h($p["scientific_name"] ?? "") ?></span>
                    </td>
                    <td>
                        <?= h($p["farmer_name"]) ?><br>
                        <span class="small"><?= h($p["farmer_email"]) ?></span>
                    </td>
                    <td>
                        <?= h($p["planting_date"]) ?><br>
                        <span class="small">Harvest: <?= h($p["harvest_date"]) ?></span>
                    </td>
                    <td><?= h($p["cultivation_method"]) ?></td>
                    <td><?= h($p["quality_notes"] ?: "Not provided") ?></td>
                    <td>
                        <span class="badge <?= $p["status"] === "verified" ? "verified" : "" ?>">
                            <?= h(ucwords(str_replace("_", " ", $p["status"]))) ?>
                        </span>
                    </td>
                    <td>
                    <?php if ($p["status"] !== "verified"): ?>
                        <form method="post" onsubmit="return confirm('Verify this crop passport?');">
                            <input type="hidden" name="passport_id" value="<?= (int)$p["id"] ?>">
                            <input type="hidden" name="action" value="verify">
                            <button class="verify" type="submit">Verify</button>
                        </form>
                    <?php else: ?>
                        <form method="post" onsubmit="return confirm('Return this passport for review?');">
                            <input type="hidden" name="passport_id" value="<?= (int)$p["id"] ?>">
                            <input type="hidden" name="action" value="review">
                            <button class="review" type="submit">Return for Review</button>
                        </form>
                    <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>
</main>
</body>
</html>
