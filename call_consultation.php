<?php
require_once "security_init.php";

// Require authentication for call consultation
requireAuth();

$consultation_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

if ($consultation_id <= 0) {
    $_SESSION['error_message'] = 'Invalid consultation ID';
    header('Location: patient_appointments.php');
    exit();
}

// Fetch consultation details
$stmt = $conn->prepare("SELECT * FROM appointments WHERE appointment_id = ?");
$stmt->bind_param("i", $consultation_id);
$stmt->execute();
$consultation = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$consultation) {
    $_SESSION['error_message'] = 'Consultation not found';
    header('Location: patient_appointments.php');
    exit();
}

// Verify user is either patient or doctor in this consultation
if ($user_role === 'patient' && $consultation['patient_id'] !== $user_id) {
    $_SESSION['error_message'] = 'Unauthorized access to this consultation';
    header('Location: patient_appointments.php');
    exit();
} elseif ($user_role === 'doctor' && $consultation['doctor_id'] !== $user_id) {
    $_SESSION['error_message'] = 'Unauthorized access to this consultation';
    header('Location: doctor_appointments.php');
    exit();
} elseif ($user_role !== 'patient' && $user_role !== 'doctor') {
    $_SESSION['error_message'] = 'Unauthorized access';
    header('Location: index.php');
    exit();
}

// Generate a unique room ID for video/audio call
$room_id = 'call_' . $consultation_id . '_' . time();

// Fetch doctor and patient info
$patient_stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE user_id = ?");
$patient_stmt->bind_param("i", $consultation['patient_id']);
$patient_stmt->execute();
$patient = $patient_stmt->get_result()->fetch_assoc();
$patient_stmt->close();

$doctor_stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE user_id = ?");
$doctor_stmt->bind_param("i", $consultation['doctor_id']);
$doctor_stmt->execute();
$doctor = $doctor_stmt->get_result()->fetch_assoc();
$doctor_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Video/Audio Call Consultation - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #1a1a1a;
            color: white;
            font-family: Arial, sans-serif;
        }
        .call-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        .call-header {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .call-info h3 {
            margin: 0;
            color: white;
        }
        .call-info p {
            margin: 5px 0;
            font-size: 0.9em;
        }
        .video-area {
            background: #000;
            border: 2px solid #00b4b4;
            border-radius: 5px;
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
            min-height: 400px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .video-placeholder {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            width: 100%;
            height: 400px;
            border-radius: 5px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2em;
        }
        .video-placeholder i {
            font-size: 3em;
            margin-bottom: 20px;
        }
        .controls {
            display: flex;
            gap: 10px;
            justify-content: center;
            margin-bottom: 20px;
        }
        .control-btn {
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            font-size: 1em;
            transition: all 0.3s;
        }
        .control-btn.active {
            background-color: #28a745;
            color: white;
        }
        .control-btn.inactive {
            background-color: #dc3545;
            color: white;
        }
        .control-btn:hover {
            opacity: 0.8;
        }
        .end-call-btn {
            background-color: #dc3545;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            font-size: 1.1em;
        }
        .end-call-btn:hover {
            background-color: #c82333;
        }
        .participants {
            background: #2a2a2a;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .participant-item {
            display: flex;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #444;
        }
        .participant-item:last-child {
            border-bottom: none;
        }
        .participant-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            border-radius: 50%;
            margin-right: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        .logout {
            padding: 8px 15px;
            background-color: #28a745;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
        }
        .status {
            padding: 10px;
            background-color: #ffc107;
            color: #000;
            border-radius: 3px;
            margin-bottom: 20px;
            text-align: center;
        }
    </style>
</head>
<body>
<div class="call-container">
    <div class="call-header">
        <div class="call-info">
            <h3>Video/Audio Consultation</h3>
            <p><strong>Appointment ID:</strong> <?php echo htmlspecialchars($consultation['appointment_id'] ?? 'N/A'); ?></p>
            <p><strong>Scheduled:</strong> <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($consultation['appointment_date']))); ?></p>
        </div>
        <a href="logout.php" class="logout">Logout</a>
    </div>

    <div class="status">
        <strong>⏱ Call Demo Mode:</strong> This is a demonstration interface. In production, integrate with WebRTC (Jitsi, Daily.co, etc.)
    </div>

    <div class="participants">
        <h5>Participants</h5>
        <div class="participant-item">
            <div class="participant-avatar">P</div>
            <div>
                <strong><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></strong>
                <br><small><?php echo htmlspecialchars($patient['email']); ?> (Patient)</small>
            </div>
        </div>
        <div class="participant-item">
            <div class="participant-avatar">D</div>
            <div>
                <strong><?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></strong>
                <br><small><?php echo htmlspecialchars($doctor['email']); ?> (Doctor)</small>
            </div>
        </div>
    </div>

    <div class="video-area">
        <div class="video-placeholder">
            <div>📹</div>
            <div>Video Conference Area</div>
            <small style="margin-top: 10px;">Ready for connection...</small>
        </div>
    </div>

    <div class="controls">
        <button class="control-btn active" onclick="toggleAudio(this)">🎤 Microphone ON</button>
        <button class="control-btn active" onclick="toggleVideo(this)">📹 Camera ON</button>
        <button class="end-call-btn" onclick="endCall()">📞 End Call</button>
    </div>

    <p style="text-align: center; color: #999; font-size: 0.9em;">
        <strong>Note:</strong> To use actual video/audio conferencing in production, integrate with:<br>
        - Jitsi Meet (Open source)<br>
        - Daily.co<br>
        - Twilio<br>
        - Or any WebRTC-based service
    </p>
</div>

<script>
function toggleAudio(btn) {
    if (btn.classList.contains('active')) {
        btn.classList.remove('active');
        btn.classList.add('inactive');
        btn.textContent = '🎤 Microphone OFF';
    } else {
        btn.classList.remove('inactive');
        btn.classList.add('active');
        btn.textContent = '🎤 Microphone ON';
    }
}

function toggleVideo(btn) {
    if (btn.classList.contains('active')) {
        btn.classList.remove('active');
        btn.classList.add('inactive');
        btn.textContent = '📹 Camera OFF';
    } else {
        btn.classList.remove('inactive');
        btn.classList.add('active');
        btn.textContent = '📹 Camera ON';
    }
}

function endCall() {
    if (confirm('Are you sure you want to end this call?')) {
        // In production, properly close the connection
        alert('Call ended. Redirecting...');
        window.location.href = 'doctor_appointments.php';
    }
}
</script>
</body>
</html>