<?php
require_once "security_init.php";

// Require authentication for call consultation
requireAuth();

$consultation_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$user_name = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];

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

// Generate unique room name using appointment ID and timestamp
$room_name = 'telemedics_' . $consultation_id . '_' . date('YmdHis');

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
    <title>Video Consultation - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(135deg, #1a1a1a, #2a2a2a);
            color: white;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            overflow: hidden;
        }
        
        .consultation-container {
            display: flex;
            flex-direction: column;
            height: 100vh;
        }
        
        .header {
            background: linear-gradient(90deg, #0055cc, #00b4b4);
            padding: 15px 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.3);
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
        }
        
        .header h2 {
            margin: 0;
            font-size: 1.5em;
            font-weight: 600;
        }
        
        .header-info {
            font-size: 0.9em;
        }
        
        .header-actions a {
            color: white;
            text-decoration: none;
            padding: 8px 15px;
            background: rgba(255,255,255,0.2);
            border-radius: 5px;
            margin-left: 10px;
            transition: background 0.3s;
        }
        
        .header-actions a:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .main-content {
            flex: 1;
            display: flex;
            overflow: hidden;
        }
        
        #jitsi-container {
            flex: 1;
            background: #000;
        }
        
        .sidebar {
            width: 300px;
            background: #1a1a1a;
            border-left: 1px solid #333;
            overflow-y: auto;
            padding: 20px;
            display: flex;
            flex-direction: column;
        }
        
        .sidebar-section {
            margin-bottom: 25px;
        }
        
        .sidebar-section h4 {
            color: #00b4b4;
            font-size: 1.1em;
            margin-bottom: 12px;
            border-bottom: 1px solid #333;
            padding-bottom: 8px;
        }
        
        .participant-list {
            list-style: none;
        }
        
        .participant-item {
            background: #2a2a2a;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 10px;
            border-left: 3px solid #00b4b4;
        }
        
        .participant-role {
            font-size: 0.8em;
            color: #888;
            margin-top: 5px;
        }
        
        .consultation-info {
            background: #2a2a2a;
            padding: 15px;
            border-radius: 5px;
            font-size: 0.9em;
        }
        
        .consultation-info p {
            margin: 8px 0;
        }
        
        .info-label {
            color: #00b4b4;
            font-weight: 600;
        }
        
        .status-badge {
            display: inline-block;
            background: #28a745;
            color: white;
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 0.8em;
            margin-top: 8px;
        }
        
        .footer {
            background: #0a0a0a;
            padding: 15px 20px;
            border-top: 1px solid #333;
            text-align: center;
            font-size: 0.9em;
            color: #888;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                display: none;
            }
            
            .header {
                flex-direction: column;
                gap: 10px;
            }
        }
    </style>
</head>
<body>
<div class="consultation-container">
    <!-- Header -->
    <div class="header">
        <div>
            <h2>🏥 TeleMedics Video Consultation</h2>
            <div class="header-info">
                Appointment ID: #<?php echo $consultation_id; ?> | 
                <?php echo ucfirst($user_role); ?>: <?php echo htmlspecialchars($user_name); ?>
            </div>
        </div>
        <div class="header-actions">
            <a href="logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Jitsi Meet Container -->
        <div id="jitsi-container"></div>
        
        <!-- Sidebar with Participant Info -->
        <div class="sidebar">
            <!-- Consultation Details -->
            <div class="sidebar-section">
                <h4>📋 Appointment Details</h4>
                <div class="consultation-info">
                    <p>
                        <span class="info-label">Date:</span><br>
                        <?php echo htmlspecialchars(date('M d, Y H:i', strtotime($consultation['appointment_date']))); ?>
                    </p>
                    <p>
                        <span class="info-label">Type:</span><br>
                        <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $consultation['appointment_type'] ?? 'Consultation'))); ?>
                    </p>
                    <p>
                        <span class="info-label">Status:</span><br>
                        <span class="status-badge"><?php echo ucfirst($consultation['status']); ?></span>
                    </p>
                </div>
            </div>
            
            <!-- Participants -->
            <div class="sidebar-section">
                <h4>👥 Participants</h4>
                <ul class="participant-list">
                    <li class="participant-item">
                        <div style="font-weight: 600;">👨‍⚕️ <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></div>
                        <div class="participant-role">Doctor</div>
                        <div style="font-size: 0.75em; color: #666; margin-top: 5px;">
                            <?php echo htmlspecialchars($doctor['email']); ?>
                        </div>
                    </li>
                    <li class="participant-item">
                        <div style="font-weight: 600;">👤 <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></div>
                        <div class="participant-role">Patient</div>
                        <div style="font-size: 0.75em; color: #666; margin-top: 5px;">
                            <?php echo htmlspecialchars($patient['email']); ?>
                        </div>
                    </li>
                </ul>
            </div>
            
            <!-- Features -->
            <div class="sidebar-section">
                <h4>⚙️ Features</h4>
                <div class="consultation-info" style="padding: 10px; font-size: 0.85em; line-height: 1.6;">
                    <p>✅ HD Video & Audio</p>
                    <p>✅ Screen Sharing</p>
                    <p>✅ Chat Messages</p>
                    <p>✅ Recording (Optional)</p>
                    <p>✅ Hand Raising</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        <p>🔒 Secure WebRTC-based consultation | All communications are encrypted</p>
    </div>
</div>

<!-- Jitsi Meet API -->
<script src="https://meet.jit.si/external_api.js"></script>

<script>
// Initialize Jitsi Meet conference
const domain = "meet.jit.si";
const options = {
    roomName: "<?php echo $room_name; ?>",
    width: "100%",
    height: "100%",
    parentNode: document.querySelector("#jitsi-container"),
    configOverwrite: {
        disableSimulcast: false,
        enableWelcomePage: false,
        disableAudioLevels: false,
        enableEmailInStats: false
    },
    interfaceConfigOverwrite: {
        DISABLE_DOMINANT_SPEAKER_INDICATOR: false,
        DISABLE_FOCUS_INDICATOR: false,
        DISABLE_JOIN_LEAVE_NOTIFICATIONS: false,
        DISABLE_VIDEO_BACKGROUND: false,
        SHOW_JITSI_WATERMARK: true,
        ALLOW_USER_INTERACTION: true,
        DEFAULT_BACKGROUND: "https://meet.jit.si/authError.html",
        TOOLBOX_BUTTONS: ['microphone', 'camera', 'desktop', 'fullscreen', 'fodeviceselection', 'hangup', 'chat', 'recording', 'livestream', 'etherpad', 'settings', 'raisehand', 'videoquality', 'filmstrip', 'feedback', 'stats', 'shortcuts', 'tileview', 'toggle-camera', 'videoquality', 'download', 'help']
    },
    userInfo: {
        displayName: "<?php echo htmlspecialchars($user_name); ?>",
        email: "<?php echo htmlspecialchars($_SESSION['email']); ?>"
    }
};

const api = new JitsiMeetExternalAPI(domain, options);

// Handle conference events
api.addEventListeners({
    onConferenceJoined: () => {
        console.log("✅ Successfully joined consultation");
    },
    onConferenceLeft: () => {
        console.log("Consultation ended");
        // Optionally redirect after a delay
        setTimeout(() => {
            if ("<?php echo $user_role; ?>" === "patient") {
                window.location.href = "patient_dashboard.php";
            } else {
                window.location.href = "doctor_dashboard.php";
            }
        }, 2000);
    },
    onParticipantJoined: (id) => {
        console.log("Participant joined:", id);
    },
    onParticipantLeft: (id) => {
        console.log("Participant left:", id);
    },
    onScreenSharingStatusChanged: (sharing) => {
        console.log("Screen sharing:", sharing ? "enabled" : "disabled");
    },
    onMicrophoneStatusChanged: (status) => {
        console.log("Microphone:", status ? "on" : "off");
    },
    onCameraStatusChanged: (status) => {
        console.log("Camera:", status ? "on" : "off");
    }
});

// Log consultation start
console.log("🎥 Video consultation started - Appointment ID: <?php echo $consultation_id; ?>");
</script>
</body>
</html>
}

function endConsultation() {
    if (confirm('Are you sure you want to end this consultation?')) {
        alert('Consultation ended');
        window.history.back();
    }
}
</script>
</body>
</html>