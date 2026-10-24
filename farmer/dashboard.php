
<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "farmer"
) {
    header("Location: ../login.html");
    exit;
}

$name = htmlspecialchars(
    $_SESSION["full_name"] ?? "Farmer",
    ENT_QUOTES,
    "UTF-8"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Farmer Dashboard | SourceVia</title>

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
            padding: 22px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .brand {
            font-size: 24px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        .brand span {
            color: #b8d7a9;
        }

        header a {
            color: white;
            text-decoration: none;
            font-size: 14px;
            padding: 10px 16px;
            border: 1px solid #6c8a75;
            border-radius: 8px;
            transition: background 0.2s;
        }

        header a:hover {
            background: #2a5039;
        }

        main {
            max-width: 1250px;
            margin: 0 auto;
            padding: 40px 6%;
        }

        .welcome {
            background: linear-gradient(120deg, #ffffff, #e8f1e4);
            border: 1px solid #e0e8dc;
            border-radius: 18px;
            padding: 35px;
            margin-bottom: 35px;
        }

        .tag {
            color: #39734c;
            font-weight: bold;
            font-size: 12px;
            letter-spacing: 2px;
        }

        .welcome h1 {
            font-size: clamp(26px, 4vw, 38px);
            margin: 12px 0;
        }

        .welcome .intro-text {
            color: #66756b;
            line-height: 1.8;
            max-width: 650px;
            margin-bottom: 0;
        }

        .section-heading {
            margin: 30px 0 20px;
        }

        .section-heading h2 {
            margin: 0 0 8px;
            font-size: 24px;
        }

        .section-heading p {
            margin: 0;
            color: #748075;
            line-height: 1.6;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .card {
            background: white;
            border: 1px solid #e3e8df;
            border-radius: 16px;
            padding: 27px;
            box-shadow: 0 5px 18px rgba(32, 55, 43, 0.04);
            transition: transform 0.2s, box-shadow 0.2s;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(32, 55, 43, 0.09);
            border-color: #cbdcc8;
        }

        .card-icon {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #edf4eb;
            color: #24563b;
            border-radius: 13px;
            font-size: 23px;
            margin-bottom: 18px;
        }

        .card h3 {
            margin: 0 0 10px;
            font-size: 19px;
        }

        .card p {
            color: #66756b;
            line-height: 1.8;
            font-size: 14px;
            margin: 0 0 20px;
            flex-grow: 1;
        }

        .action-link {
            display: inline-block;
            padding: 12px 16px;
            background: #24563b;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            transition: background 0.2s;
        }

        .action-link:hover {
            background: #183b2b;
        }

        footer {
            text-align: center;
            color: #7b867c;
            font-size: 13px;
            padding: 25px 15px;
            border-top: 1px solid #e5e8e0;
        }

        @media (max-width: 650px) {
            header {
                padding: 18px 5%;
            }

            main {
                padding: 25px 5%;
            }

            .welcome {
                padding: 24px;
            }

            .cards {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
<header>
    <div class="brand">Source<span>Via</span></div>
    <a href="../api/logout.php">Log out ↗</a>
</header>

<main>
    <section class="welcome">
        <p class="tag">FARMER PORTAL</p>

        <h1>Welcome, <?= $name ?>!</h1>

        <p class="intro-text">
            Your farm is the source of trusted medicinal crops.
            Connect directly with Ayurvedic companies, showcase
            your harvest, and build reliable sourcing relationships
            through SourceVia.
        </p>
    </section>

    <div class="section-heading">
        <h2>Your Farm Workspace</h2>
        <p>
            Manage your medicinal crops, respond to company demand,
            and build trusted trade agreements.
        </p>
    </div>

    <section class="cards">
        <article class="card">
            <div class="card-icon">🌿</div>
            <h3>My Crop Listings</h3>
            <p>
                Add medicinal crops, manage available quantities,
                and share expected harvest dates, prices, and
                farm details with potential buyers.
            </p>
            <a href="crops.php" class="action-link">Manage My Crops →</a>
        </article>

        <article class="card">
            <div class="card-icon">🏢</div>
            <h3>Company Demand</h3>
            <p>
                Discover which medicinal crops registered companies
                need, including required quantities, target prices,
                and delivery schedules.
            </p>
            <a href="demands.php" class="action-link">
                Explore Company Demand →
            </a>
        </article>

        <article class="card">
            <div class="card-icon">🤝</div>
            <h3>Sourcing Requests</h3>
            <p>
                Review sourcing requests, compare offered prices,
                and track the status of your requests to companies.
            </p>
            <a href="requests.php" class="action-link">
                View Sourcing Requests →
            </a>
        </article>

        <article class="card">
            <div class="card-icon">📄</div>
            <h3>Trade Agreements</h3>
            <p>
                Review proposed agreements, check agreed quantities,
                prices and delivery terms, and track trade progress.
            </p>
            <a href="agreements.php" class="action-link">
                View Trade Agreements →
            </a>
        </article>

        <article class="card">
            <div class="card-icon">📅</div>
            <h3>Planting Planner</h3>
            <p>
                Plan medicinal crop cultivation, record planting and
                expected harvest dates, and prepare for future
                company requirements.
            </p>
            <a href="planner.php" class="action-link">
                Open Planting Planner →
            </a>
        </article>

        <article class="card">
            <div class="card-icon">📋</div>
            <h3>Medicinal Crop Passport</h3>
            <p>
                Maintain crop-batch, farm-source, harvest, and
                traceability information to support trusted supply.
            </p>
            <a href="passports.php" class="action-link">
                Manage Crop Passports →
            </a>
        </article>

        <article class="card">
            <div class="card-icon">🚚</div>
            <h3>Delivery Tracking</h3>
            <p>
                Record crop dispatch details, review expected arrival
                dates, and monitor delivery status for confirmed trades.
            </p>
            <a href="deliveries.php" class="action-link">
                Track My Deliveries →
            </a>
        </article>
    </section>
</main>

<footer>
    SourceVia · From Farm Source to Trusted Supply
</footer>
</body>
</html>
