
<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Only POST requests are allowed."
    ]);
    exit;
}

$raw = file_get_contents("php://input");
$input = json_decode($raw, true);

if (!is_array($input)) {
    $input = $_POST;
}

$name = trim((string)($input["full_name"] ?? ""));
$email = strtolower(trim((string)($input["email"] ?? "")));
$phone = trim((string)($input["phone"] ?? ""));
$password = (string)($input["password"] ?? "");
$role = trim((string)($input["role"] ?? ""));

$problems = [];

if ($name === "") {
    $problems[] = "Full name is missing.";
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $problems[] = "Email is missing or invalid.";
}

if (strlen($password) < 8) {
    $problems[] = "Password must contain at least 8 characters.";
}

if (!in_array($role, ["farmer", "company"], true)) {
    $problems[] = "Please select Farmer or Company.";
}

if (!empty($problems)) {
    http_response_code(422);
    echo json_encode([
        "success" => false,
        "message" => implode(" ", $problems)
    ]);
    exit;
}

try {
    $check = $pdo->prepare(
        "SELECT id FROM users WHERE email = ? LIMIT 1"
    );
    $check->execute([$email]);

    if ($check->fetch()) {
        http_response_code(409);
        echo json_encode([
            "success" => false,
            "message" => "This email is already registered."
        ]);
        exit;
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $insert = $pdo->prepare(
        "INSERT INTO users
        (full_name, email, phone, password_hash, role, status)
        VALUES (?, ?, ?, ?, ?, 'pending')"
    );

    $insert->execute([
        $name,
        $email,
        $phone,
        $passwordHash,
        $role
    ]);

    echo json_encode([
        "success" => true,
        "message" => "Registration successful. Your account is awaiting admin approval."
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Registration failed. Please try again."
    ]);
}
?>
