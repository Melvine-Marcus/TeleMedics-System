-- TeleMedics: Insert Default Admin User
-- Run this SQL script to create the initial admin account

-- Delete existing admin if needed (optional - uncomment to reset)
-- DELETE FROM users WHERE username = 'MarcusM' AND role = 'admin';

-- Insert default admin user
-- Username: MarcusM
-- Email: makokhanmelvin04@gmail.com
-- Phone: 0795207374
-- Password: M@eng2026 (hashed with bcrypt)
-- Password hash generated from: password_hash('M@eng2026', PASSWORD_BCRYPT)

INSERT INTO users (
    first_name, 
    last_name, 
    email, 
    password, 
    phone, 
    username,
    role, 
    is_active, 
    created_at, 
    updated_at
) VALUES (
    'Marcus',
    'M',
    'makokhanmelvin04@gmail.com',
    '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK',
    '0795207374',
    'MarcusM',
    'admin',
    1,
    NOW(),
    NOW()
) ON DUPLICATE KEY UPDATE 
    email = 'makokhanmelvin04@gmail.com',
    phone = '0795207374',
    role = 'admin',
    is_active = 1;

-- Verify insertion
SELECT id, username, email, phone, role, is_active, created_at FROM users WHERE username = 'MarcusM';

-- Note: The password hash above corresponds to 'M@eng2026'
-- To generate a new hash for a different password, use PHP:
-- echo password_hash('your_password', PASSWORD_BCRYPT);

-- Set notification preferences for admin
INSERT INTO notification_preferences (user_id, enable_email, enable_sms, enable_push, system_announcement)
SELECT id, 1, 1, 1, 1 FROM users WHERE username = 'MarcusM'
ON DUPLICATE KEY UPDATE enable_email = 1;
