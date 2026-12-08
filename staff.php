
<?php
require_once __DIR__ . "/config/db.php";

date_default_timezone_set("Asia/Kolkata");

$visitDate = $_GET["date"] ?? date("Y-m-d");
$selectedDepartment = $_GET["department"] ?? "all";
$message = "";

/* CALL NEXT PATIENT */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    if ($action === "call_next") {

        $departmentId = (int)$_POST["department_id"];
        $date = $_POST["visit_date"];

        $stmt = $conn->prepare("
            SELECT id
            FROM appointments
            WHERE department_id = ?
              AND visit_date = ?
              AND status = 'Waiting'
            ORDER BY token_number ASC
            LIMIT 1
        ");

        $stmt->bind_param("is", $departmentId, $date);
        $stmt->execute();

        $result = $stmt->get_result();
        $nextPatient = $result->fetch_assoc();
        $stmt->close();

        if ($nextPatient) {

            $update = $conn->prepare("
                UPDATE appointments
                SET status = 'Called'
                WHERE id = ?
            ");

            $update->bind_param("i", $nextPatient["id"]);
            $update->execute();
            $update->close();

        }
    }

    /* MARK PATIENT COMPLETED */
    if ($action === "complete") {

        $appointmentId = (int)$_POST["appointment_id"];

        $stmt = $conn->prepare("
            UPDATE appointments
            SET status = 'Completed'
            WHERE id = ? AND status = 'Called'
        ");

        $stmt->bind_param("i", $appointmentId);
        $stmt->execute();
        $stmt->close();
    }

    header(
        "Location: staff.php?date=" .
        urlencode($visitDate) .
        "&department=" .
        urlencode($selectedDepartment)
    );

    exit;
}


/* GET DEPARTMENTS */
$departments = [];

$departmentResult = $conn->query("
    SELECT id, department_name
    FROM departments
    ORDER BY department_name
");

if ($departmentResult) {
    while ($row = $departmentResult->fetch_assoc()) {
        $departments[] = $row;
    }
}


/* GET APPOINTMENTS */
$stmt = $conn->prepare("
    SELECT
        a.id,
        a.booking_id,
        a.token_number,
        a.registration_type,
        a.status,
        a.visit_date,
        a.department_id,
        p.patient_name,
        p.age,
        p.phone,
        d.department_name

    FROM appointments a

    JOIN patients p
        ON a.patient_id = p.id

    JOIN departments d
        ON a.department_id = d.id

    WHERE a.visit_date = ?

    ORDER BY a.department_id, a.token_number
");

$stmt->bind_param("s", $visitDate);
$stmt->execute();

$result = $stmt->get_result();

$appointments = [];

while ($row = $result->fetch_assoc()) {

    if (
        $selectedDepartment !== "all" &&
        $row["department_id"] != $selectedDepartment
    ) {
        continue;
    }

    $appointments[] = $row;
}

$stmt->close();


/* DASHBOARD STATISTICS */
$total = count($appointments);
$waiting = 0;
$called = 0;
$completed = 0;
$walkins = 0;

foreach ($appointments as $patient) {

    if ($patient["status"] === "Waiting") {
        $waiting++;
    }

    if ($patient["status"] === "Called") {
        $called++;
    }

    if ($patient["status"] === "Completed") {
        $completed++;
    }

    if ($patient["registration_type"] === "walkin") {
        $walkins++;
    }
}


/* QUEUE POSITION AND ESTIMATED WAIT */
$queueAhead = [];

foreach ($appointments as $index => $patient) {

    $departmentId = $patient["department_id"];

    if (!isset($queueAhead[$departmentId])) {
        $queueAhead[$departmentId] = 0;
    }

    if ($patient["status"] === "Waiting") {

        $appointments[$index]["patients_ahead"] =
            $queueAhead[$departmentId];

        $appointments[$index]["estimated_wait"] =
            $queueAhead[$departmentId] * 10;

        $queueAhead[$departmentId]++;

    } else {

        $appointments[$index]["patients_ahead"] = 0;
        $appointments[$index]["estimated_wait"] = 0;

        if ($patient["status"] === "Called") {
            $queueAhead[$departmentId]++;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediQ | Staff Dashboard</title>

<link rel="stylesheet" href="style.css?v=3">

<style>

body {
    background: #f4f7fb;
    font-family: Arial, sans-serif;
    color: #243247;
    margin: 0;
}

.dashboard {
    max-width: 1250px;
    margin: 30px auto;
    padding: 20px;
}

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.dashboard-header h1 {
    color: #123c69;
    margin-bottom: 5px;
}

.back-link {
    text-decoration: none;
    background: #123c69;
    color: white;
    padding: 12px 18px;
    border-radius: 8px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.stat-card h2 {
    font-size: 30px;
    margin: 5px 0;
}

.stat-card p {
    color: #64748b;
    margin: 0;
}

.filters,
.queue-section {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.filters form {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 15px;
}

.filters label {
    display: block;
    margin-bottom: 7px;
    font-weight: bold;
}

.filters input,
.filters select {
    padding: 11px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    min-width: 180px;
}

button {
    cursor: pointer;
}

.primary-button {
    background: #0874c9;
    color: white;
    border: none;
    padding: 12px 18px;
    border-radius: 7px;
}

.complete-button {
    background: #15803d;
    color: white;
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
}

.queue-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.queue-table th,
.queue-table td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

.queue-table th {
    background: #f1f5f9;
    color: #334155;
}

.table-container {
    overflow-x: auto;
}

.status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.status-Waiting {
    background: #fef3c7;
    color: #92400e;
}

.status-Called {
    background: #dbeafe;
    color: #1d4ed8;
}

.status-Completed {
    background: #dcfce7;
    color: #166534;
}

.status-Cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.call-next {
    margin-top: 20px;
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: end;
}

.call-next select {
    padding: 11px;
    border-radius: 7px;
    border: 1px solid #cbd5e1;
}

.empty-message {
    padding: 25px;
    text-align: center;
    color: #64748b;
}

@media(max-width: 750px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 450px) {

    .stats {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<div class="dashboard">

    <div class="dashboard-header">

        <div>
            <h1>+ MediQ</h1>
            <p>Hospital Staff Dashboard</p>
        </div>

        <a href="index.php" class="back-link">
            Patient Portal
        </a>

    </div>


    <!-- STATISTICS -->

    <div class="stats">

        <div class="stat-card">
            <p>Total Patients</p>
            <h2><?php echo $total; ?></h2>
        </div>

        <div class="stat-card">
            <p>Waiting</p>
            <h2><?php echo $waiting; ?></h2>
        </div>

        <div class="stat-card">
            <p>Currently Called</p>
            <h2><?php echo $called; ?></h2>
        </div>

        <div class="stat-card">
            <p>Completed</p>
            <h2><?php echo $completed; ?></h2>
        </div>

    </div>


    <!-- FILTERS -->

    <div class="filters">

        <h2>Patient Queue Management</h2>

        <form method="GET">

            <div>

                <label>Visit Date</label>

                <input
                    type="date"
                    name="date"
                    value="<?php echo htmlspecialchars($visitDate); ?>"
                >

            </div>

            <div>

                <label>Department</label>

                <select name="department">

                    <option value="all">All Departments</option>

                    <?php foreach ($departments as $department): ?>

                        <option
                            value="<?php echo $department['id']; ?>"
                            <?php
                            echo (
                                $selectedDepartment == $department['id']
                            ) ? "selected" : "";
                            ?>
                        >

                            <?php
                            echo htmlspecialchars(
                                $department["department_name"]
                            );
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button type="submit" class="primary-button">
                View Queue
            </button>

        </form>


        <!-- CALL NEXT PATIENT -->

        <form method="POST" class="call-next">

            <input
                type="hidden"
                name="action"
                value="call_next"
            >

            <input
                type="hidden"
                name="visit_date"
                value="<?php echo htmlspecialchars($visitDate); ?>"
            >

            <div>

                <label>Select Department to Call Next</label>

                <select name="department_id" required>

                    <?php foreach ($departments as $department): ?>

                        <option value="<?php echo $department['id']; ?>">

                            <?php
                            echo htmlspecialchars(
                                $department["department_name"]
                            );
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button type="submit" class="primary-button">
                Call Next Patient
            </button>

        </form>

        <p>
            Walk-in registrations:
            <strong><?php echo $walkins; ?></strong>
        </p>

    </div>


    <!-- WAITING LIST -->

    <div class="queue-section">

        <h2>Live Patient Waiting List</h2>

        <p>
            Queue for:
            <strong><?php echo htmlspecialchars($visitDate); ?></strong>
        </p>

        <div class="table-container">

            <table class="queue-table">

                <thead>

                    <tr>
                        <th>Token</th>
                        <th>Patient</th>
                        <th>Department</th>
                        <th>Registration</th>
                        <th>Patients Ahead</th>
                        <th>Estimated Wait</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($appointments) > 0): ?>

                    <?php foreach ($appointments as $patient): ?>

                        <tr>

                            <td>
                                <strong>
                                    OP-<?php echo str_pad(
                                        $patient["token_number"],
                                        3,
                                        "0",
                                        STR_PAD_LEFT
                                    ); ?>
                                </strong>
                            </td>

                            <td>

                                <?php
                                echo htmlspecialchars(
                                    $patient["patient_name"]
                                );
                                ?>

                                <br>

                                <small>
                                    Age: <?php echo (int)$patient["age"]; ?>
                                </small>

                            </td>

                            <td>
                                <?php
                                echo htmlspecialchars(
                                    $patient["department_name"]
                                );
                                ?>
                            </td>

                            <td>
                                <?php
                                echo ucfirst(
                                    htmlspecialchars(
                                        $patient["registration_type"]
                                    )
                                );
                                ?>
                            </td>

                            <td>
                                <?php
                                echo $patient["status"] === "Waiting"
                                    ? $patient["patients_ahead"]
                                    : "-";
                                ?>
                            </td>

                            <td>
                                <?php
                                echo $patient["status"] === "Waiting"
                                    ? $patient["estimated_wait"] . " min"
                                    : "-";
                                ?>
                            </td>

                            <td>

                                <span class="status status-<?php
                                    echo htmlspecialchars(
                                        $patient["status"]
                                    );
                                ?>">

                                    <?php
                                    echo htmlspecialchars(
                                        $patient["status"]
                                    );
                                    ?>

                                </span>

                            </td>

                            <td>

                                <?php if ($patient["status"] === "Called"): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="complete"
                                        >

                                        <input
                                            type="hidden"
                                            name="appointment_id"
                                            value="<?php echo $patient['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="visit_date"
                                            value="<?php echo htmlspecialchars($visitDate); ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="complete-button"
                                        >
                                            Complete
                                        </button>

                                    </form>

                                <?php else: ?>

                                    -

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="8" class="empty-message">

                            No patient registrations found for this date.

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <p style="text-align:center;color:#64748b;">
        MediQ Hospital Queue Management System
    </p>

</div>


<!-- AUTO REFRESH EVERY 20 SECONDS -->

<script>

    setTimeout(function() {

        window.location.reload();

    }, 20000);

</script>

</body>
</html>
