
<?php
session_start();

require_once __DIR__ . "/../config/database.php";

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

$farmerId = (int) $_SESSION["user_id"];
$message = "";
$error = "";
$editPlan = null;
$today = date("Y-m-d");

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function getPlantingStatus($plan, $today) {
    if ($today < $plan["planting_date"]) {
        return ["Planned", "planned"];
    }

    if ($today < $plan["expected_harvest_date"]) {
        return ["Growing", "growing"];
    }

    return ["Harvest Due", "harvest-due"];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "delete") {
        $planId = (int)($_POST["plan_id"] ?? 0);

        if ($planId > 0) {
            $stmt = $pdo->prepare(
                "DELETE FROM planting_plans
                 WHERE id = ? AND farmer_id = ?"
            );

            $stmt->execute([$planId, $farmerId]);

            $message = $stmt->rowCount() > 0
                ? "Planting plan deleted successfully."
                : "Plan not found or you do not have permission to delete it.";
        } else {
            $error = "Invalid planting plan.";
        }
    } elseif ($action === "save") {
        $planId = (int)($_POST["plan_id"] ?? 0);
        $cropName = trim($_POST["crop_name"] ?? "");
        $area = trim($_POST["area"] ?? "");
        $plantingDate = $_POST["planting_date"] ?? "";
        $harvestDate = $_POST["harvest_date"] ?? "";
        $companyRequirement = trim(
            $_POST["company_requirement"] ?? ""
        );
        $notes = trim($_POST["notes"] ?? "");

        $validPlantingDate = DateTime::createFromFormat(
            "!Y-m-d",
            $plantingDate
        );

        $validHarvestDate = DateTime::createFromFormat(
            "!Y-m-d",
            $harvestDate
        );

        if (
            $cropName === "" ||
            strlen($cropName) > 150 ||
            !is_numeric($area) ||
            (float)$area <= 0 ||
            (float)$area > 99999999 ||
            !$validPlantingDate ||
            $validPlantingDate->format("Y-m-d") !== $plantingDate ||
            !$validHarvestDate ||
            $validHarvestDate->format("Y-m-d") !== $harvestDate ||
            $harvestDate < $plantingDate
        ) {
            $error = "Enter valid crop details. Harvest date must be on or after planting date.";
        } else {
            try {
                if ($planId > 0) {
                    // Confirm that this plan belongs to the logged-in farmer.
                    $check = $pdo->prepare(
                        "SELECT id FROM planting_plans
                         WHERE id = ? AND farmer_id = ?"
                    );
                    $check->execute([$planId, $farmerId]);

                    if (!$check->fetch()) {
                        $error = "Planting plan not found.";
                    } else {
                        $stmt = $pdo->prepare(
                            "UPDATE planting_plans
                             SET crop_name = ?,
                                 area_acres = ?,
                                 planting_date = ?,
                                 expected_harvest_date = ?,
                                 company_requirement = ?,
                                 notes = ?
                             WHERE id = ? AND farmer_id = ?"
                        );

                        $stmt->execute([
                            $cropName,
                            (float)$area,
                            $plantingDate,
                            $harvestDate,
                            $companyRequirement ?: null,
                            $notes ?: null,
                            $planId,
                            $farmerId
                        ]);

                        $message = "Planting plan updated successfully.";
                    }
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO planting_plans
                         (
                             farmer_id,
                             crop_name,
                             area_acres,
                             planting_date,
                             expected_harvest_date,
                             company_requirement,
                             notes
                         )
                         VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $farmerId,
                        $cropName,
                        (float)$area,
                        $plantingDate,
                        $harvestDate,
                        $companyRequirement ?: null,
                        $notes ?: null
                    ]);

                    $message = "Planting plan saved successfully.";
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "Could not save the plan. Please try again.";
            }
        }

        if ($error !== "" && $planId > 0) {
            $stmt = $pdo->prepare(
                "SELECT * FROM planting_plans
                 WHERE id = ? AND farmer_id = ?"
            );
            $stmt->execute([$planId, $farmerId]);
            $editPlan = $stmt->fetch() ?: null;
        }
    }
}

if (isset($_GET["edit"])) {
    $editId = (int)$_GET["edit"];

    $stmt = $pdo->prepare(
        "SELECT * FROM planting_plans
         WHERE id = ? AND farmer_id = ?"
    );
    $stmt->execute([$editId, $farmerId]);
    $editPlan = $stmt->fetch() ?: null;

    if (!$editPlan) {
        $error = "Planting plan not found.";
    }
}

$values = $editPlan ?: [
    "id" => 0,
    "crop_name" => "",
    "area_acres" => "",
    "planting_date" => "",
    "expected_harvest_date" => "",
    "company_requirement" => "",
    "notes" => ""
];

$stmt = $pdo->prepare(
    "SELECT * FROM planting_plans
     WHERE farmer_id = ?
     ORDER BY planting_date DESC, id DESC"
);
$stmt->execute([$farmerId]);
$plans = $stmt->fetchAll();

$name = h($_SESSION["full_name"] ?? "Farmer");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Planting Planner | SourceVia</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f5f7f1;
    color: #26372c;
}

header {
    background: #173f30;
    color: white;
    padding: 22px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

header a {
    color: white;
    text-decoration: none;
}

header a:hover {
    text-decoration: underline;
}

main {
    max-width: 1100px;
    margin: 32px auto;
    padding: 0 20px;
}

h1 {
    margin-bottom: 8px;
}

.intro {
    color: #647469;
    line-height: 1.7;
}

.panel {
    background: white;
    padding: 24px;
    border-radius: 16px;
    margin: 22px 0;
    box-shadow: 0 5px 22px #243b2a0c;
}

form.fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

label {
    font-size: 14px;
    font-weight: bold;
    display: block;
    margin-bottom: 7px;
}

input,
textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d6dfd4;
    border-radius: 8px;
    font: inherit;
}

input:focus,
textarea:focus {
    outline: 2px solid #9cc8a9;
    border-color: #286746;
}

textarea {
    min-height: 90px;
    resize: vertical;
}

.full {
    grid-column: 1 / -1;
}

button,
.button {
    display: inline-block;
    background: #286746;
    color: white;
    border: 0;
    padding: 11px 16px;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
    text-decoration: none;
    font-size: 14px;
}

button:hover,
.button:hover {
    background: #1b5035;
}

.secondary {
    background: #e8eee6;
    color: #294c36;
}

.secondary:hover {
    background: #dce7d9;
}

.delete {
    background: #a83e37;
}

.delete:hover {
    background: #832c27;
}

.notice {
    padding: 12px;
    border-radius: 8px;
    margin-bottom: 16px;
    background: #e3f5e8;
    color: #205c36;
}

.error {
    background: #ffeded;
    color: #a12b2b;
}

.plan {
    border: 1px solid #e0e7dc;
    padding: 20px;
    border-radius: 12px;
    margin: 14px 0;
}

.plan h3 {
    margin-top: 0;
    margin-bottom: 8px;
    color: #24583b;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    margin: 4px 0 14px;
}

.status.planned {
    background: #e8edf9;
    color: #34549a;
}

.status.growing {
    background: #e3f5e8;
    color: #205c36;
}

.status.harvest-due {
    background: #fff0dc;
    color: #925512;
}

.meta {
    color: #66766a;
    line-height: 1.9;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
    margin-top: 16px;
}

.actions form {
    margin: 0;
}

.empty {
    padding: 20px;
    background: #f8faf6;
    border-radius: 10px;
    color: #657366;
}

.status-guide {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 12px;
}

@media(max-width: 650px) {
    form.fields {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    header {
        align-items: flex-start;
    }

    .panel {
        padding: 18px;
    }
}
</style>
</head>

<body>

<header>
    <strong>SourceVia | Planting Planner</strong>
    <a href="dashboard.php">← Back to Dashboard</a>
</header>

<main>

    <h1>Planting Planner</h1>

    <p class="intro">
        Hello, <?= $name ?>. Plan medicinal crop cultivation, estimate harvest
        dates, and record company requirements for future sourcing.
    </p>

    <section class="panel" id="plan-form">

        <h2>
            <?= $editPlan ? "Edit Planting Plan" : "Create a Planting Plan" ?>
        </h2>

        <?php if ($message): ?>
            <div class="notice"><?= h($message) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="notice error"><?= h($error) ?></div>
        <?php endif; ?>

        <form class="fields" method="POST" action="planner.php">

            <input type="hidden" name="action" value="save">

            <input
                type="hidden"
                name="plan_id"
                value="<?= (int)$values["id"] ?>"
            >

            <div>
                <label for="crop_name">Medicinal Crop Name *</label>
                <input
                    id="crop_name"
                    name="crop_name"
                    maxlength="150"
                    required
                    value="<?= h($values["crop_name"]) ?>"
                    placeholder="e.g. Ashwagandha"
                >
            </div>

            <div>
                <label for="area">Cultivation Area (acres) *</label>
                <input
                    id="area"
                    name="area"
                    type="number"
                    min="0.01"
                    max="99999999"
                    step="0.01"
                    required
                    value="<?= h($values["area_acres"]) ?>"
                    placeholder="e.g. 2.5"
                >
            </div>

            <div>
                <label for="planting_date">Planned Planting Date *</label>
                <input
                    id="planting_date"
                    name="planting_date"
                    type="date"
                    required
                    value="<?= h($values["planting_date"]) ?>"
                >
            </div>

            <div>
                <label for="harvest_date">Expected Harvest Date *</label>
                <input
                    id="harvest_date"
                    name="harvest_date"
                    type="date"
                    required
                    value="<?= h($values["expected_harvest_date"]) ?>"
                >
            </div>

            <div class="full">
                <label for="company_requirement">
                    Company Requirement (optional)
                </label>
                <input
                    id="company_requirement"
                    name="company_requirement"
                    maxlength="255"
                    value="<?= h($values["company_requirement"]) ?>"
                    placeholder="e.g. 100 kg for future sourcing"
                >
            </div>

            <div class="full">
                <label for="notes">Cultivation Notes (optional)</label>
                <textarea
                    id="notes"
                    name="notes"
                    placeholder="Season, cultivation plans, or other details"
                ><?= h($values["notes"]) ?></textarea>
            </div>

            <div class="full actions">
                <button type="submit">
                    <?= $editPlan ? "Update Planting Plan" : "Save Planting Plan" ?>
                </button>

                <?php if ($editPlan): ?>
                    <a class="button secondary" href="planner.php">
                        Cancel Edit
                    </a>
                <?php endif; ?>
            </div>

        </form>
    </section>

    <section class="panel">

        <h2>My Planting Plans</h2>

        <p class="intro">
            Status is calculated automatically from the planting and expected
            harvest dates.
        </p>

        <div class="status-guide">
            <span class="status planned">Planned</span>
            <span class="status growing">Growing</span>
            <span class="status harvest-due">Harvest Due</span>
        </div>

        <?php if (!$plans): ?>

            <div class="empty">
                No planting plans yet. Create your first plan using the form above.
            </div>

        <?php else: ?>

            <?php foreach ($plans as $plan): ?>

                <?php
                [$statusLabel, $statusClass] =
                    getPlantingStatus($plan, $today);
                ?>

                <article class="plan">

                    <h3><?= h($plan["crop_name"]) ?></h3>

                    <span class="status <?= h($statusClass) ?>">
                        <?= h($statusLabel) ?>
                    </span>

                    <div class="meta">

                        <strong>Plan ID:</strong>
                        #<?= (int)$plan["id"] ?><br>

                        <strong>Area:</strong>
                        <?= h($plan["area_acres"]) ?> acres<br>

                        <strong>Planting:</strong>
                        <?= h($plan["planting_date"]) ?><br>

                        <strong>Expected harvest:</strong>
                        <?= h($plan["expected_harvest_date"]) ?><br>

                        <strong>Company requirement:</strong>
                        <?= h($plan["company_requirement"] ?: "Not specified") ?><br>

                        <strong>Notes:</strong><br>
                        <?= nl2br(h($plan["notes"] ?: "None")) ?>

                    </div>

                    <div class="actions">

                        <a
                            class="button"
                            href="planner.php?edit=<?= (int)$plan["id"] ?>#plan-form"
                        >
                            Edit Plan
                        </a>

                        <form
                            method="POST"
                            action="planner.php"
                            onsubmit="return confirm('Are you sure you want to delete this planting plan?');"
                        >
                            <input
                                type="hidden"
                                name="action"
                                value="delete"
                            >

                            <input
                                type="hidden"
                                name="plan_id"
                                value="<?= (int)$plan["id"] ?>"
                            >

                            <button class="delete" type="submit">
                                Delete Plan
                            </button>
                        </form>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
