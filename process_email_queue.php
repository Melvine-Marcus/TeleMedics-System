<?php
/**
 * Email Queue Processor Script
 * Run via cron job every 5 minutes
 * Cron syntax: SLASH5 * STAR * STAR * /usr/bin/php /path/to/process_email_queue.php
 * 
 * This script processes all pending emails from the email_queue table
 * and attempts to send them via configured SMTP settings.
 */

require_once 'config.php';

// Verify EmailService class exists
if (!file_exists(__DIR__ . '/includes/EmailService.php')) {
    error_log("ERROR: EmailService.php not found at " . __DIR__ . '/includes/EmailService.php');
    exit(1);
}

require_once 'includes/EmailService.php';

// Define email constants if not in config
if (!defined('SUPPORT_EMAIL')) {
    define('SUPPORT_EMAIL', 'support@telemedics.com');
}

if (!defined('MAIL_FROM_EMAIL')) {
    define('MAIL_FROM_EMAIL', MAIL_USER);
}

if (!defined('MAIL_FROM_NAME')) {
    define('MAIL_FROM_NAME', APP_NAME);
}

// Setup logging
$log_dir = sys_get_temp_dir();
$log_file = $log_dir . '/telemedics_email_queue.log';

// Sanitize log file path
if (!is_writable($log_dir)) {
    $log_dir = __DIR__;
    $log_file = $log_dir . '/email_queue.log';
}

function log_message($message, $type = 'INFO') {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    $log_entry = "[$timestamp] [$type] $message\n";
    
    if (!is_writable(dirname($log_file))) {
        error_log($log_entry); // Fallback to PHP error log
    } else {
        file_put_contents($log_file, $log_entry, FILE_APPEND);
    }
}

try {
    log_message("Email queue processor started");
    
    // Verify database connection
    if (!$conn || !$conn->ping()) {
        throw new Exception("Database connection failed");
    }
    
    // Create email service instance
    $emailService = new EmailService(
        MAIL_HOST,
        MAIL_PORT,
        MAIL_USER,
        MAIL_PASS,
        MAIL_FROM_EMAIL,
        MAIL_FROM_NAME,
        $conn
    );
    
    // Process queued emails (maximum 10 at a time)
    $sent = $emailService->processQueuedEmails(10);
    
    log_message("Successfully processed $sent email(s)", 'SUCCESS');
    
    // Additional logging for monitoring
    $stats_query = "SELECT 
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed
                   FROM email_queue";
    
    $stats_result = $conn->query($stats_query);
    if ($stats_result) {
        $stats = $stats_result->fetch_assoc();
        $pending = $stats['pending'] ?? 0;
        $failed = $stats['failed'] ?? 0;
        
        log_message("Queue Status - Pending: $pending, Sent: " . $stats['sent'] . ", Failed: $failed");
        
        // Alert if too many failures
        if ($failed > 50) {
            log_message("WARNING: High number of failed emails ($failed). Check SMTP settings.", 'WARNING');
        }
    }
    
    echo "✓ Email processing complete. Sent: $sent emails\n";
    exit(0);
    
} catch (Exception $e) {
    $error_msg = "Exception: " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine();
    log_message($error_msg, 'ERROR');
    
    echo "✗ Error processing emails: " . $e->getMessage() . "\n";
    exit(1);
}
?>
