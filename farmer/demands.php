
<?php
session_start();

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

require_once __DIR__ . "/../config/database.php";

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$farmerId = (int) $_SESSION["user_id"];
$message = "";
$messageType = "success";

/* Submit farmer response */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $demandId = filter_input(INPUT_POST, "demand_id", FILTER_VALIDATE_INT);
    $quantity = filter_input(INPUT_POST, "quantity", FILTER_VALIDATE_FLOAT);
    $price = filter_input(INPUT_POST, "price", FILTER_VALIDATE_FLOAT);
    $note = trim($_POST["message"] ?? "");

    if (
        !$demandId || $quantity === false || $quantity <= 0 ||
        $price === false || $price < 0
    ) {
        $message = "Please enter a valid quantity and price.";
        $messageType = "error";
    } else {
        try {
            // Confirm that the demand is still open.
            $check = $pdo->prepare(
                "SELECT id, company_id, crop_name, required_quantity_kg
                 FROM crop_demands
                 WHERE id = ? AND status = 'open'"
            );
            $check->execute([$demandId]);
            $demand = $check->fetch(PDO::FETCH_ASSOC);

            if (!$demand) {
                $message = "This demand is no longer available.";
                $messageType = "error";
            } else {
                // Find this farmer's matching crop listing.
                $cropStmt = $pdo->prepare(
                    "SELECT id FROM crops
                     WHERE farmer_id = ?
                       AND LOWER(TRIM(crop_name)) = LOWER(TRIM(?))
                     ORDER BY id DESC
                     LIMIT 1"
                );
                $cropStmt->execute([$farmerId, $demand["crop_name"]]);
                $cropId = $cropStmt->fetchColumn();

                if (!$cropId) {
                    $message = "You need to list this crop in My Crop Listings before responding to this demand.";
                    $messageType = "error";
                } else {
                    // Avoid a second request for the same demand.
                    $duplicate = $pdo->prepare(
                        "SELECT id FROM sourcing_requests
                         WHERE demand_id = ? AND farmer_id = ?
                         LIMIT 1"
                    );
                    $duplicate->execute([$demandId, $farmerId]);

                    if ($duplicate->fetch()) {
                        $message = "You have already responded to this demand.";
                        $messageType = "error";
                    } else {
                        $insert = $pdo->prepare(
                            "INSERT INTO sourcing_requests
                            (demand_id, crop_id, farmer_id, company_id,
                             requested_quantity_kg, offered_price_per_kg,
                             message, status, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())"
                        );

                        $insert->execute([
                            $demandId,
                            $cropId,
                            $farmerId,
                            (int) $demand["company_id"],
                            $quantity,
                            $price,
                            $note
                        ]);

                        header("Location: demands.php?submitted=1");
                        exit;
                    }
                }
            }
        } catch (PDOException $e) {
            $message = "Could not submit your response. Please check the database columns and try again.";
            $messageType = "error";
        }
    }
}

if (isset($_GET["submitted"])) {
    $message = "Your response was sent to the company successfully!";
    $messageType = "success";
}

/* Load open company demands */
$sql = "
    SELECT d.id, d.crop_name, d.required_quantity_kg,
           d.target_price_per_kg, d.delivery_date, d.location,
           d.requirements, d.created_at, u.full_name AS company_name
    FROM crop_demands d
    INNER JOIN users u ON d.company_id = u.id
    WHERE d.status = 'open'
      AND u.role = 'company'
      AND u.status = 'active'
    ORDER BY d.created_at DESC
";

$stmt = $pdo->query($sql);
$demands = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalDemands = count($demands);
$totalQuantity = 0;
$cropNames = [];

foreach ($demands as $demand) {
    $totalQuantity += (float) $demand["required_quantity_kg"];
    $cropKey = strtolower(trim($demand["crop_name"]));
    if ($cropKey !== "") {
        $cropNames[$cropKey] = $demand["crop_name"];
    }
}

$uniqueCrops = count($cropNames);
$name = h($_SESSION["full_name"] ?? "Farmer");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Company Demand Board | SourceVia</title>

<style>
*{box-sizing:border-box}
:root{--green:#173f30;--green-light:#286746;--text:#26372c;--muted:#718074;--background:#f5f7f1;--border:#e3e9df}
body{margin:0;font-family:Arial,sans-serif;background:var(--background);color:var(--text)}
header{background:var(--green);color:white;padding:19px 6%;display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}
.brand{font-size:21px;font-weight:bold;letter-spacing:.3px}.brand span{color:#b9d7a8}
header a{color:white;text-decoration:none;border:1px solid #77917e;padding:10px 14px;border-radius:8px;font-size:14px}
header a:hover{background:#24563b}
main{max-width:1180px;margin:0 auto;padding:35px 24px 50px}
.hero{background:linear-gradient(125deg,#173f30,#2c6748);color:white;padding:32px;border-radius:19px}
.eyebrow{color:#c9e2bc;font-size:11px;font-weight:bold;letter-spacing:2px}
.hero h1{font-size:clamp(27px,4vw,38px);margin:13px 0}
.hero p{color:#e0ebe1;line-height:1.8;max-width:680px;margin-bottom:0}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:22px 0 28px}
.stat{background:white;padding:22px;border-radius:14px;border:1px solid var(--border);box-shadow:0 5px 20px #243b2a08}
.stat-label{font-size:13px;color:var(--muted);margin-bottom:13px}
.stat-value{font-size:29px;font-weight:bold;color:var(--green);overflow-wrap:anywhere}
.stat-note{color:#89958b;font-size:12px;margin-top:7px}
.section-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:14px;flex-wrap:wrap;margin-bottom:18px}
.section-heading h2{margin:0 0 7px;font-size:23px}
.section-heading p{color:var(--muted);margin:0;line-height:1.6;font-size:14px}
.results-count{font-size:13px;color:var(--muted)}
.toolbar{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:12px;margin:20px 0}
.toolbar input,.toolbar select{width:100%;padding:13px 14px;border:1px solid #d7e0d3;background:white;border-radius:9px;font:inherit;color:var(--text)}
.demand-card{background:white;border:1px solid var(--border);border-radius:15px;padding:24px;margin-bottom:16px;box-shadow:0 5px 18px #20372b06;transition:border-color .2s,transform .2s}
.demand-card:hover{border-color:#b8cfb7;transform:translateY(-2px)}
.card-top{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;flex-wrap:wrap;margin-bottom:20px}
.crop-title{margin:0 0 9px;font-size:23px;color:#24583b}
.company{color:#68786b;font-size:14px;overflow-wrap:anywhere}
.open-label{display:inline-block;padding:7px 11px;border-radius:30px;background:#e4f5e8;color:#23653b;font-size:12px;font-weight:bold}
.details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.detail{background:#f7f9f5;padding:15px;border-radius:10px;min-width:0}
.detail span{display:block;color:var(--muted);font-size:12px;margin-bottom:8px}
.detail strong{font-size:16px;overflow-wrap:anywhere}.price{color:#286746}
.requirements{color:#59675d;line-height:1.7;margin-top:18px;padding-top:16px;border-top:1px solid #edf0e9;font-size:14px;overflow-wrap:anywhere}
.posted{color:#849086;font-size:12px;margin-top:15px}
.respond{margin-top:20px;padding:18px;background:#f7f9f5;border:1px solid #e3e9df;border-radius:12px}
.respond h4{margin:0 0 14px;color:#24583b;font-size:17px}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.respond label{display:block;font-size:13px;color:#536357;margin-bottom:6px}
.respond input,.respond textarea{width:100%;padding:11px;border:1px solid #d7e0d3;border-radius:8px;font:inherit;background:white}
.respond textarea{resize:vertical;min-height:70px}
.field-full{grid-column:1/-1}
.accept-btn{border:0;background:#286746;color:white;padding:12px 18px;border-radius:8px;font-weight:bold;cursor:pointer;margin-top:13px}
.accept-btn:hover{background:#173f30}
.notice{padding:14px 16px;border-radius:9px;margin:18px 0;line-height:1.6}
.notice.success{background:#e4f5e8;color:#205b35;border:1px solid #c5e7cd}
.notice.error{background:#fff0ec;color:#a33d28;border:1px solid #f2d0c7}
.empty{padding:38px 22px;text-align:center;background:white;border:1px solid var(--border);border-radius:14px;line-height:1.8}
.empty h3{margin-top:0;color:var(--green)}.empty p{color:var(--muted)}
.back{display:inline-block;margin-top:24px;color:#24563b;font-weight:bold;text-decoration:none}
[hidden]{display:none!important}
@media(max-width:650px){main{padding:22px 15px 35px}.hero{padding:24px 20px}.stats{grid-template-columns:1fr;gap:11px}.stat{padding:18px}.toolbar,.details,.form-grid{grid-template-columns:1fr}.demand-card{padding:18px}.crop-title{font-size:21px}}
</style>
</head>

<body>
<header>
    <div class="brand">Source<span>Via</span></div>
    <a href="dashboard.php">← Farmer Dashboard</a>
</header>

<main>
<section class="hero">
    <div class="eyebrow">DIRECT FARM-TO-COMPANY SOURCING</div>
    <h1>Company Demand Board</h1>
    <p>Hello, <?= $name ?>. Discover what medicinal crop buyers need, compare quantities and target prices, and respond to suitable sourcing requirements.</p>
</section>

<?php if ($message !== ""): ?>
<div class="notice <?= h($messageType) ?>"><?= h($message) ?></div>
<?php endif; ?>

<section class="stats">
    <div class="stat"><div class="stat-label">Open Company Demands</div><div class="stat-value"><?= $totalDemands ?></div><div class="stat-note">Active sourcing opportunities</div></div>
    <div class="stat"><div class="stat-label">Medicinal Crop Types</div><div class="stat-value"><?= $uniqueCrops ?></div><div class="stat-note">Different crops requested</div></div>
    <div class="stat"><div class="stat-label">Total Requested Quantity</div><div class="stat-value"><?= number_format($totalQuantity,2) ?></div><div class="stat-note">Kilograms across open demands</div></div>
</section>

<section>
<div class="section-heading">
    <div><h2>Available Company Requirements</h2><p>Explore active requirements from registered companies.</p></div>
    <div class="results-count" id="resultsCount"><?= $totalDemands ?> demands</div>
</div>

<div class="toolbar">
    <input type="search" id="searchInput" placeholder="Search crop, company or location..." aria-label="Search demands">
    <select id="cropFilter" aria-label="Filter by crop">
        <option value="all">All medicinal crops</option>
        <?php foreach ($cropNames as $crop): ?>
        <option value="<?= h(strtolower($crop)) ?>"><?= h($crop) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<?php if ($demands): ?>
<div id="demandList">
<?php foreach ($demands as $demand):
    $searchText = strtolower(
        $demand["crop_name"]." ".$demand["company_name"]." ".
        ($demand["location"]??"")." ".($demand["requirements"]??"")
    );
    $cropKey = strtolower(trim($demand["crop_name"]));
?>
<article class="demand-card" data-search="<?= h($searchText) ?>" data-crop="<?= h($cropKey) ?>">
    <div class="card-top">
        <div>
            <h3 class="crop-title"><?= h($demand["crop_name"]) ?></h3>
            <div class="company">Requested by <strong><?= h($demand["company_name"]) ?></strong></div>
        </div>
        <span class="open-label">● Open Demand</span>
    </div>

    <div class="details">
        <div class="detail"><span>Required quantity</span><strong><?= number_format((float)$demand["required_quantity_kg"],2) ?> kg</strong></div>
        <div class="detail"><span>Company target price per kg</span><strong class="price"><?= $demand["target_price_per_kg"] !== null ? "₹".number_format((float)$demand["target_price_per_kg"],2) : "Not specified" ?></strong></div>
        <div class="detail"><span>Expected delivery date</span><strong><?= !empty($demand["delivery_date"]) ? h(date("d M Y",strtotime($demand["delivery_date"]))) : "Not specified" ?></strong></div>
        <div class="detail"><span>Delivery location</span><strong><?= h($demand["location"] ?: "Not specified") ?></strong></div>
    </div>

    <?php if (!empty($demand["requirements"])): ?>
    <div class="requirements"><strong>Quality and sourcing requirements</strong><br><?= nl2br(h($demand["requirements"])) ?></div>
    <?php endif; ?>

    <div class="posted">Demand posted: <?= !empty($demand["created_at"]) ? h(date("d M Y",strtotime($demand["created_at"]))) : "Date unavailable" ?></div>

    <form class="respond" method="post" action="demands.php" onsubmit="return confirm('Send your sourcing response to this company?');">
        <h4>Respond to this demand</h4>
        <input type="hidden" name="demand_id" value="<?= (int)$demand["id"] ?>">
        <div class="form-grid">
            <div>
                <label>Quantity you can supply (kg)</label>
                <input type="number" name="quantity" min="0.01" step="0.01" max="<?= h($demand["required_quantity_kg"]) ?>" required placeholder="Enter quantity">
            </div>
            <div>
                <label>Your offered price per kg (₹)</label>
                <input type="number" name="price" min="0" step="0.01" required value="<?= h($demand["target_price_per_kg"] ?? "") ?>" placeholder="Enter price">
            </div>
            <div class="field-full">
                <label>Message to company (optional)</label>
                <textarea name="message" maxlength="1000" placeholder="Describe your crop availability or quality details"></textarea>
            </div>
        </div>
        <button type="submit" class="accept-btn">Send Sourcing Response →</button>
    </form>
</article>
<?php endforeach; ?>
</div>

<div class="empty" id="noResults" hidden><h3>No matching demands found</h3><p>Try another crop name, company, or location.</p></div>
<?php else: ?>
<div class="empty"><h3>No open company demands yet</h3><p>When an active company publishes a medicinal crop demand, it will appear here.</p></div>
<?php endif; ?>
</section>

<a class="back" href="dashboard.php">← Back to Farmer Dashboard</a>
</main>

<script>
const searchInput=document.getElementById("searchInput");
const cropFilter=document.getElementById("cropFilter");
const cards=document.querySelectorAll(".demand-card");
const noResults=document.getElementById("noResults");
const resultsCount=document.getElementById("resultsCount");

function filterDemands(){
    const term=searchInput.value.trim().toLowerCase();
    const selected=cropFilter.value;
    let count=0;
    cards.forEach(card=>{
        const visible=card.dataset.search.includes(term) &&
            (selected==="all" || card.dataset.crop===selected);
        card.hidden=!visible;
        if(visible) count++;
    });
    resultsCount.textContent=count+" demand"+(count===1?"":"s");
    if(noResults) noResults.hidden=count!==0;
}
searchInput.addEventListener("input",filterDemands);
cropFilter.addEventListener("change",filterDemands);
</script>
</body>
</html>
