
<?php

require_once __DIR__ . "/../config/db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request.");
}

$name = trim($_POST["name"] ?? "");
$age = (int)($_POST["age"] ?? 0);
$phone = trim($_POST["phone"] ?? "");
$department = (int)($_POST["department"] ?? 0);
$date = $_POST["date"] ?? "";

// Validate patient details
if (
    $name === "" ||
    strlen($name) > 100 ||
    $age < 1 ||
    $age > 120 ||
    !preg_match('/^[0-9]{10}$/', $phone) ||
    $department < 1 ||
    $date === ""
) {
    exit("Please enter valid patient details.");
}

// Validate visit date
$dateObject = DateTime::createFromFormat("Y-m-d", $date);

if (
    !$dateObject ||
    $dateObject->format("Y-m-d") !== $date ||
    $date < date("Y-m-d")
) {
    exit("Please select a valid visit date.");
}

$transactionStarted = false;

try {

    $conn->begin_transaction();
    $transactionStarted = true;

    // Lock department row to help prevent duplicate tokens
    $stmt = $conn->prepare("
        SELECT id
        FROM departments
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->bind_param("i", $department);
    $stmt->execute();

    $exists = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$exists) {
        throw new Exception("Department not found.");
    }

    // Generate next token for this department and date
    $stmt = $conn->prepare("
        SELECT COALESCE(MAX(token_number), 0) + 1 AS next_token
        FROM appointments
        WHERE department_id = ?
        AND visit_date = ?
    ");

    $stmt->bind_param("is", $department, $date);
    $stmt->execute();

    $token = (int)$stmt->get_result()->fetch_assoc()["next_token"];
    $stmt->close();

    // Generate unique booking ID
    $bookingId = "MED" . strtoupper(bin2hex(random_bytes(4)));

    // Insert patient
    $stmt = $conn->prepare("
        INSERT INTO patients
        (patient_name, age, phone)
        VALUES (?, ?, ?)
    ");

    $stmt->bind_param("sis", $name, $age, $phone);
    $stmt->execute();

    $patientId = $conn->insert_id;
    $stmt->close();

    // Insert online appointment
    $stmt = $conn->prepare("
        INSERT INTO appointments
        (
            booking_id,
            patient_id,
            department_id,
            doctor_id,
            visit_date,
            token_number,
            registration_type,
            status
        )
        VALUES (?, ?, ?, NULL, ?, ?, 'online', 'Waiting')
    ");

    $stmt->bind_param(
        "siisi",
        $bookingId,
        $patientId,
        $department,
        $date,
        $token
    );

    $stmt->execute();
    $stmt->close();

    // Count earlier active patients.
    // This includes both online and walk-in registrations.
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS patients_ahead
        FROM appointments
        WHERE department_id = ?
        AND visit_date = ?
        AND token_number < ?
        AND status NOT IN ('Completed', 'Cancelled')
    ");

    $stmt->bind_param("isi", $department, $date, $token);
    $stmt->execute();

    $patientsAhead = (int)$stmt->get_result()
        ->fetch_assoc()["patients_ahead"];

    $stmt->close();

    // Estimate 5 minutes per patient.
    // This is a demonstration assumption, not a live hospital estimate.
    $averageMinutes = 5;
    $estimatedWait = $patientsAhead * $averageMinutes;

    $conn->commit();
    $transactionStarted = false;

    // Send queue information to the ticket page
    header(
        "Location: ../index.php?booking=" .
        urlencode($bookingId) .
        "&ahead=" . $patientsAhead .
        "&wait=" . $estimatedWait
    );

    exit;

} catch (Throwable $e) {

    if ($transactionStarted) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log($rollbackError->getMessage());
        }
    }

    error_log($e->getMessage());

    http_response_code(500);
    echo "Registration failed. Please check the server error log.";
}
?>
