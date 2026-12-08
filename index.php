
<?php
require_once __DIR__ . "/config/db.php";

$departments = [];
$booking = null;
$error = "";

// Fetch departments
$result = $conn->query("
    SELECT id, department_name
    FROM departments
    ORDER BY department_name
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $departments[] = $row;
    }
}

// Fetch booking confirmation
if (!empty($_GET["booking"])) {

    $bookingId = trim($_GET["booking"]);

    $stmt = $conn->prepare("
        SELECT
            a.booking_id,
            a.visit_date,
            a.token_number,
            a.status,
            a.registration_type,
            p.patient_name,
            p.age,
            p.phone,
            d.department_name,

            (
                SELECT COUNT(*)
                FROM appointments q
                WHERE q.department_id = a.department_id
                AND q.visit_date = a.visit_date
                AND q.token_number < a.token_number
                AND q.status IN ('Waiting', 'Called')
            ) AS patients_ahead

        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN departments d ON a.department_id = d.id

        WHERE a.booking_id = ?
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param("s", $bookingId);
        $stmt->execute();
        $booking = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if (!$booking) {
        $error = "Booking details could not be found.";
    }
}

function safe($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediQ | Smart Hospital Queue Management</title>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f7fb;
    color: #263445;
    line-height: 1.6;
}

header {
    background: #087e8b;
    color: white;
    padding: 22px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.logo {
    font-size: 30px;
    font-weight: bold;
}

.logo span {
    color: #ffd166;
}

.container {
    width: 90%;
    max-width: 1150px;
    margin: 35px auto;
}

.hero {
    background: linear-gradient(120deg, #087e8b, #075985);
    color: white;
    padding: 40px;
    border-radius: 15px;
    margin-bottom: 25px;
}

.hero h1 {
    font-size: 30px;
    margin-bottom: 10px;
}

.card {
    background: white;
    padding: 30px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 4px 18px rgba(0,0,0,0.05);
}

.card h2 {
    color: #075985;
    margin-bottom: 8px;
}

.subtitle {
    color: #718096;
    margin-bottom: 25px;
}

form {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

label {
    font-weight: bold;
    margin-bottom: 7px;
}

input, select {
    width: 100%;
    padding: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font-size: 15px;
    background: white;
}

input:focus, select:focus {
    outline: none;
    border-color: #087e8b;
}

.full-width {
    grid-column: 1 / -1;
}

.primary-btn {
    background: #087e8b;
    color: white;
    padding: 14px 22px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

.primary-btn:hover {
    background: #06636d;
}

/* Queue preview */

.queue-preview {
    display: none;
    background: #effaff;
    border: 1px solid #b8e2ec;
    padding: 22px;
    border-radius: 12px;
    margin-top: 25px;
}

.queue-preview h3 {
    color: #075985;
    margin-bottom: 15px;
}

.queue-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin: 15px 0;
}

.queue-box {
    background: white;
    border-radius: 9px;
    padding: 16px;
    text-align: center;
}

.queue-box strong {
    display: block;
    font-size: 26px;
    color: #087e8b;
}

.queue-box span {
    font-size: 13px;
    color: #64748b;
}

/* OP Ticket */

.confirmation {
    text-align: center;
}

.ticket {
    border: 2px dashed #087e8b;
    padding: 30px;
    border-radius: 12px;
    max-width: 700px;
    margin: 25px auto;
    text-align: left;
    background: white;
}

.ticket h2 {
    text-align: center;
}

.token {
    text-align: center;
    font-size: 42px;
    font-weight: bold;
    color: #087e8b;
    margin: 15px;
}

.ticket p {
    padding: 9px 0;
    border-bottom: 1px solid #edf0f3;
}

.queue-ticket-info {
    background: #effaff;
    border: 1px solid #b8e2ec;
    border-radius: 10px;
    padding: 20px;
    margin-top: 20px;
}

.queue-ticket-info h3 {
    color: #075985;
    margin-bottom: 15px;
}

.ticket-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.ticket-stat {
    background: white;
    padding: 15px;
    border-radius: 8px;
    text-align: center;
}

.ticket-stat strong {
    display: block;
    font-size: 25px;
    color: #087e8b;
}

.ticket-stat span {
    color: #64748b;
    font-size: 13px;
}

#qrcode {
    display: flex;
    justify-content: center;
    margin: 25px auto;
}

.status {
    display: inline-block;
    padding: 5px 15px;
    border-radius: 20px;
    background: #fff1c7;
    color: #855900;
    font-weight: bold;
}

.note {
    font-size: 13px;
    color: #64748b;
    margin-top: 12px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.emergency-note {
    background: #fff4e5;
    border-left: 4px solid #e28b16;
    padding: 15px;
    margin-top: 20px;
    border-radius: 6px;
    font-size: 14px;
}

footer {
    text-align: center;
    padding: 25px;
    color: #718096;
}

@media(max-width: 700px) {

    form {
        grid-template-columns: 1fr;
    }

    .queue-grid,
    .ticket-stats {
        grid-template-columns: 1fr;
    }

    .hero {
        padding: 25px;
    }

    .card {
        padding: 20px;
    }

}

@media print {

    header,
    footer,
    .hero,
    .print-button,
    .subtitle {
        display: none;
    }

    body {
        background: white;
    }

    .container {
        width: 100%;
        margin: 0;
    }

    .card {
        box-shadow: none;
    }

}

</style>

</head>

<body>

<header>

    <div>
        <div class="logo">+ Medi<span>Q</span></div>
        <p>Smart Hospital OP Registration & Queue Management</p>
    </div>

    <div>Patient Portal</div>

</header>

<div class="container">

    <section class="hero">

        <h1>Skip the Long Waiting Queue.</h1>

        <p>
            Register for your hospital OP online, check the
            department waiting list and know your expected
            token before visiting the hospital.
        </p>

    </section>

    <?php if ($error): ?>

        <div class="error">
            <?= safe($error) ?>
        </div>

    <?php endif; ?>


    <?php if ($booking): ?>

        <!-- REGISTRATION CONFIRMATION -->

        <?php
            $patientsAhead = (int)$booking["patients_ahead"];
            $estimatedWait = $patientsAhead * 5;
        ?>

        <section class="card confirmation">

            <h2>Registration Confirmed!</h2>

            <p class="subtitle">
                Your OP registration has been successfully completed.
            </p>

            <div class="ticket">

                <h2>MediQ Digital OP Ticket</h2>

                <div class="token">
                    OP-<?= str_pad(
                        (int)$booking["token_number"],
                        3,
                        "0",
                        STR_PAD_LEFT
                    ) ?>
                </div>

                <p>
                    <strong>Booking ID:</strong>
                    <?= safe($booking["booking_id"]) ?>
                </p>

                <p>
                    <strong>Patient Name:</strong>
                    <?= safe($booking["patient_name"]) ?>
                </p>

                <p>
                    <strong>Age:</strong>
                    <?= safe($booking["age"]) ?>
                </p>

                <p>
                    <strong>Mobile:</strong>
                    <?= safe($booking["phone"]) ?>
                </p>

                <p>
                    <strong>Department:</strong>
                    <?= safe($booking["department_name"]) ?>
                </p>

                <p>
                    <strong>Visit Date:</strong>
                    <?= safe($booking["visit_date"]) ?>
                </p>

                <p>
                    <strong>Registration Type:</strong>
                    <?= safe($booking["registration_type"]) ?>
                </p>

                <p>
                    <strong>Status:</strong>

                    <span class="status">
                        <?= safe($booking["status"]) ?>
                    </span>

                </p>

                <!-- QUEUE INFORMATION -->

                <div class="queue-ticket-info">

                    <h3>Your Queue Information</h3>

                    <div class="ticket-stats">

                        <div class="ticket-stat">

                            <strong>
                                <?= $patientsAhead ?>
                            </strong>

                            <span>Patients Ahead of You</span>

                        </div>

                        <div class="ticket-stat">

                            <strong>
                                <?= $estimatedWait ?> min
                            </strong>

                            <span>Estimated Waiting Time</span>

                        </div>

                    </div>

                    <p class="note">
                        Your position is calculated using patients
                        with earlier tokens who are still waiting
                        or have been called. Waiting time is an estimate
                        based on 5 minutes per patient.
                    </p>

                </div>

                <!-- QR CODE -->

                <div id="qrcode"></div>

                <p style="text-align:center; border:none;">
                    Show this QR code to hospital staff for verification.
                </p>

            </div>

            <button
                class="primary-btn print-button"
                onclick="window.print()">

                Print OP Ticket

            </button>

            <p class="note">
                Please follow hospital staff instructions when you arrive.
                Emergency patients are handled through emergency triage.
            </p>

        </section>

        <script>

        new QRCode(document.getElementById("qrcode"), {
            text: <?= json_encode($booking["booking_id"]) ?>,
            width: 160,
            height: 160
        });

        </script>


    <?php else: ?>

        <!-- PATIENT REGISTRATION FORM -->

        <section class="card">

            <h2>Online OP Registration</h2>

            <p class="subtitle">
                Enter your details and check the hospital queue
                before confirming your registration.
            </p>

            <form
                action="backend/register.php"
                method="POST"
                id="bookingForm">

                <div class="form-group">

                    <label>Patient Name</label>

                    <input
                        type="text"
                        name="name"
                        maxlength="100"
                        placeholder="Enter patient name"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Age</label>

                    <input
                        type="number"
                        name="age"
                        min="1"
                        max="120"
                        placeholder="Enter age"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Mobile Number</label>

                    <input
                        type="tel"
                        name="phone"
                        pattern="[0-9]{10}"
                        maxlength="10"
                        placeholder="10-digit mobile number"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Select Department</label>

                    <select
                        name="department"
                        id="department"
                        required>

                        <option value="">
                            Choose Department
                        </option>

                        <?php foreach ($departments as $dept): ?>

                            <option value="<?= (int)$dept["id"] ?>">
                                <?= safe($dept["department_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group full-width">

                    <label>Visit Date</label>

                    <input
                        type="date"
                        name="date"
                        id="date"
                        min="<?= date("Y-m-d") ?>"
                        required
                    >

                </div>

                <!-- QUEUE PREVIEW -->

                <div
                    class="queue-preview full-width"
                    id="queuePreview">

                    <h3>Hospital Queue Information</h3>

                    <p>
                        Department:
                        <strong id="previewDepartment">-</strong>
                    </p>

                    <div class="queue-grid">

                        <div class="queue-box">

                            <strong id="previewPatients">-</strong>

                            <span>Patients Ahead</span>

                        </div>

                        <div class="queue-box">

                            <strong id="previewToken">-</strong>

                            <span>Expected OP Token</span>

                        </div>

                        <div class="queue-box">

                            <strong id="previewWait">-</strong>

                            <span>Estimated Waiting Time</span>

                        </div>

                    </div>

                    <p class="note">
                        Queue information is based on current
                        registrations. Actual waiting time may change.
                    </p>

                </div>

                <div class="full-width">

                    <button
                        type="submit"
                        class="primary-btn"
                        id="registerButton">

                        Register OP

                    </button>

                </div>

            </form>

            <div class="emergency-note">

                <strong>Important Emergency Notice</strong>

                <p>
                    This online registration is intended for routine
                    outpatient consultations only. If someone has a
                    serious injury, heavy bleeding, difficulty breathing
                    or another emergency, go directly to the hospital
                    emergency department or call emergency services.
                    Do not wait for an OP token.
                </p>

            </div>

        </section>

    <?php endif; ?>

</div>

<footer>

    MediQ Hospital Queue Management System

    <br>

    Smart Registration | Digital OP | Queue Information

</footer>


<?php if (!$booking): ?>

<script>

const departmentInput =
    document.getElementById("department");

const dateInput =
    document.getElementById("date");

const preview =
    document.getElementById("queuePreview");

let previewRequest = 0;

async function checkQueue() {

    const department = departmentInput.value;
    const date = dateInput.value;

    if (!department || !date) {

        preview.style.display = "none";
        return;

    }

    const requestNumber = ++previewRequest;

    preview.style.display = "block";

    document.getElementById("previewDepartment").textContent =
        "Checking...";

    document.getElementById("previewPatients").textContent = "-";
    document.getElementById("previewToken").textContent = "-";
    document.getElementById("previewWait").textContent = "-";

    try {

        const response = await fetch(
            "backend/queue_preview.php?department=" +
            encodeURIComponent(department) +
            "&date=" +
            encodeURIComponent(date)
        );

        const data = await response.json();

        if (requestNumber !== previewRequest) {
            return;
        }

        if (!response.ok || !data.success) {

            preview.style.display = "none";

            alert(data.message || "Unable to check the queue.");

            return;
        }

        document.getElementById("previewDepartment").textContent =
            data.department;

        document.getElementById("previewPatients").textContent =
            data.patients_ahead;

        document.getElementById("previewToken").textContent =
            "OP-" + String(data.next_token).padStart(3, "0");

        document.getElementById("previewWait").textContent =
            data.estimated_wait + " minutes";

    } catch (error) {

        if (requestNumber !== previewRequest) {
            return;
        }

        preview.style.display = "none";

        alert("Unable to connect to the queue system.");

    }

}

departmentInput.addEventListener("change", checkQueue);
dateInput.addEventListener("change", checkQueue);

</script>

<?php endif; ?>

</body>
</html>
