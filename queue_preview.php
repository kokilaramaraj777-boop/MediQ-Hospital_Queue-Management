<?php

require_once __DIR__ . "/../config/db.php";

header("Content-Type: application/json");

$department = (int)($_GET["department"] ?? 0);
$date = $_GET["date"] ?? "";

if ($department < 1 || $date === "") {
    echo json_encode([
        "success" => false,
        "message" => "Please select department and visit date."
    ]);
    exit;
}

$dateObject = DateTime::createFromFormat("Y-m-d", $date);

if (
    !$dateObject ||
    $dateObject->format("Y-m-d") !== $date ||
    $date < date("Y-m-d")
) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid visit date."
    ]);
    exit;
}

try {

    // Check whether department exists

    $stmt = $conn->prepare("
        SELECT id, department_name
        FROM departments
        WHERE id = ?
    ");

    $stmt->bind_param("i", $department);
    $stmt->execute();

    $departmentData = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$departmentData) {
        throw new Exception("Department not found.");
    }

    // Find the next token number

    $stmt = $conn->prepare("
        SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token
        FROM appointments
        WHERE department_id = ?
        AND visit_date = ?
    ");

    $stmt->bind_param("is", $department, $date);
    $stmt->execute();

    $nextToken = (int)$stmt->get_result()
                            ->fetch_assoc()["next_token"];

    $stmt->close();

    // Count patients ahead who are still waiting or being attended

    $stmt = $conn->prepare("
        SELECT COUNT(*) AS patients_ahead
        FROM appointments
        WHERE department_id = ?
        AND visit_date = ?
        AND token_number < ?
        AND status IN ('Waiting', 'Called')
    ");

    $stmt->bind_param(
        "isi",
        $department,
        $date,
        $nextToken
    );

    $stmt->execute();

    $patientsAhead = (int)$stmt->get_result()
                               ->fetch_assoc()["patients_ahead"];

    $stmt->close();

    // Estimated waiting time: 5 minutes per patient (demo assumption)

    $minutesPerPatient = 5;
    $estimatedWait = $patientsAhead * $minutesPerPatient;

    echo json_encode([
        "success" => true,
        "department" => $departmentData["department_name"],
        "patients_ahead" => $patientsAhead,
        "next_token" => $nextToken,
        "estimated_wait" => $estimatedWait
    ]);

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to check the queue."
    ]);
}

?>