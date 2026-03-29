<?php
require_once "security_init.php";

// Require authentication for text consultation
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

// Fetch consultation messages
$msg_stmt = $conn->prepare("SELECT * FROM consultation_messages WHERE appointment_id = ? ORDER BY created_at ASC");
$msg_stmt->bind_param("i", $consultation_id);
$msg_stmt->execute();
$messages = $msg_stmt->get_result();
$msg_stmt->close();

// Handle new message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Invalid request";
    } else {
        $message_text = trim($_POST['message'] ?? '');
        
        if (!empty($message_text)) {
            $insert_stmt = $conn->prepare("INSERT INTO consultation_messages (appointment_id, sender_user_id, sender_role, message_text, created_at) 
                                         VALUES (?, ?, ?, ?, NOW())");
            $insert_stmt->bind_param("iiss", $consultation_id, $user_id, $user_role, $message_text);
            
            if ($insert_stmt->execute()) {
                header("Refresh: 0");
                exit();
            }
            $insert_stmt->close();
        }
    }
}

// Fetch doctor and patient info
$patient_stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$patient_stmt->bind_param("i", $consultation['patient_id']);
$patient_stmt->execute();
$patient = $patient_stmt->get_result()->fetch_assoc();
$patient_stmt->close();

$doctor_stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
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
    <title>Text Consultation - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
        }
        .chat-container {
            max-width: 700px;
            margin: 20px auto;
            background: white;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            height: 600px;
            display: flex;
            flex-direction: column;
        }
        .chat-header {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            color: white;
            padding: 15px;
            border-radius: 5px 5px 0 0;
        }
        .messages-area {
            flex: 1;
            overflow-y: auto;
            padding: 15px;
            background-color: #fafafa;
        }
        .message {
            margin-bottom: 15px;
            display: flex;
            max-width: 80%;
        }
        .message.from-current-user {
            align-self: flex-end;
            margin-left: auto;
        }
        .message-bubble {
            background: white;
            border: 1px solid #ddd;
            padding: 10px 15px;
            border-radius: 10px;
            word-wrap: break-word;
        }
        .message.from-current-user .message-bubble {
            background: #0055cc;
            color: white;
            border: none;
        }
        .message-time {
            font-size: 0.75em;
            color: #999;
            margin-top: 5px;
        }
        .input-area {
            padding: 15px;
            border-top: 1px solid #ddd;
            background-color: white;
        }
        .input-area form {
            display: flex;
            gap: 10px;
        }
        .input-area input {
            flex: 1;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 3px;
        }
        .input-area button {
            padding: 10px 20px;
            background-color: #0055cc;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
        }
        .input-area button:hover {
            background-color: #004399;
        }
        .logout {
            float: right;
            margin-top: 10px;
        }
    </style>
</head>
<body>
<div class="chat-container">
    <div class="chat-header">
        <h3 style="margin: 0;">Text Consultation</h3>
        <small>Patient: <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></small>
        <br>
        <small>Doctor: <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></small>
        <a href="logout.php" class="logout btn btn-success btn-sm">Logout</a>
    </div>

    <div class="messages-area" id="messagesArea">
        <?php while ($msg = $messages->fetch_assoc()): ?>
            <?php 
            $is_current_user = ($msg['sender_user_id'] == $user_id);
            $sender_stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
            $sender_stmt->bind_param("i", $msg['sender_user_id']);
            $sender_stmt->execute();
            $sender = $sender_stmt->get_result()->fetch_assoc();
            $sender_stmt->close();
            ?>
            <div class="message <?php echo $is_current_user ? 'from-current-user' : ''; ?>">
                <div>
                    <div class="message-bubble">
                        <?php echo htmlspecialchars($msg['message_text']); ?>
                    </div>
                    <div class="message-time">
                        <?php echo htmlspecialchars($sender['first_name']); ?> - 
                        <?php echo htmlspecialchars(date('g:i A', strtotime($msg['created_at']))); ?>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>

    <div class="input-area">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            <input type="text" name="message" placeholder="Type your message..." required>
            <button type="submit" name="send_message">Send</button>
        </form>
    </div>
</div>

<script>
// Auto-scroll to bottom
document.getElementById('messagesArea').scrollTop = document.getElementById('messagesArea').scrollHeight;
</script>
</body>
</html>