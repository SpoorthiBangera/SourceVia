
<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/database.php";

function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    respond(403, [
        "success" => false,
        "message" => "Administrator access required."
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "GET" &&
    $_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(405, [
        "success" => false,
        "message" => "Method not allowed."
    ]);
}

try {
    if ($_SERVER["REQUEST_METHOD"] === "GET") {
        $stmt = $pdo->query(
            "SELECT id, full_name, email, phone, role, status, created_at
             FROM users
             WHERE role IN ('farmer', 'company')
             ORDER BY created_at DESC"
        );

        respond(200, [
            "success" => true,
            "users" => $stmt->fetchAll()
        ]);
    }

    $input = json_decode(file_get_contents("php://input"), true);

    if (!is_array($input)) {
        respond(400, [
            "success" => false,
            "message" => "Invalid request data."
        ]);
    }

    $userId = filter_var(
        $input["user_id"] ?? null,
        FILTER_VALIDATE_INT
    );
    $status = $input["status"] ?? "";

    if (
        !$userId ||
        !in_array($status, ["active", "suspended"], true)
    ) {
        respond(422, [
            "success" => false,
            "message" => "Invalid user ID or status."
        ]);
    }

    $adminId = (int)$_SESSION["user_id"];

    $pdo->beginTransaction();

    // Lock the target account while processing the status change.
    $stmt = $pdo->prepare(
        "SELECT id, status
         FROM users
         WHERE id = ?
           AND role IN ('farmer', 'company')
         FOR UPDATE"
    );
    $stmt->execute([$userId]);
    $target = $stmt->fetch();

    if (!$target) {
        $pdo->rollBack();

        respond(404, [
            "success" => false,
            "message" => "Farmer or company account not found."
        ]);
    }

    $oldStatus = $target["status"];

    if ($oldStatus === $status) {
        $pdo->rollBack();

        respond(200, [
            "success" => true,
            "message" => "Account already has this status."
        ]);
    }

    // Update the account.
    $update = $pdo->prepare(
        "UPDATE users SET status = ? WHERE id = ?"
    );
    $update->execute([$status, $userId]);

    // Record the action in the activity log.
    $action = ($status === "active")
        ? "account_approved"
        : "account_suspended";

    $details = "Account status changed from "
        . $oldStatus . " to " . $status . ".";

    $log = $pdo->prepare(
        "INSERT INTO admin_activity_logs
         (admin_id, target_user_id, action, old_status, new_status, details)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    $log->execute([
        $adminId,
        $userId,
        $action,
        $oldStatus,
        $status,
        $details
    ]);

    $pdo->commit();

    respond(200, [
        "success" => true,
        "message" => "Account updated and activity recorded successfully."
    ]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    respond(500, [
        "success" => false,
        "message" => "Unable to process the request. Please try again."
    ]);
}
?>
