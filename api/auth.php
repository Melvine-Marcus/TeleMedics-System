<?php
/**
 * Authentication API Endpoints
 * POST /api/auth/register
 * POST /api/auth/login
 * POST /api/auth/refresh-token
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/APIEndpoint.php';
require_once __DIR__ . '/AuthHelper.php';

class AuthAPIEndpoint extends APIEndpoint {
    public function route() {
        $method = $this->request->getMethod();
        $path = $this->request->getPath();

        // Remove API prefix
        $path = str_replace('/api', '', $path);

        if ($method === 'POST') {
            if (strpos($path, '/auth/register') !== false) {
                $this->register();
            } elseif (strpos($path, '/auth/login') !== false) {
                $this->login();
            } elseif (strpos($path, '/auth/logout') !== false) {
                $this->logout();
            } elseif (strpos($path, '/auth/refresh-token') !== false) {
                $this->refreshToken();
            } else {
                $this->error('Invalid endpoint', [], 404);
            }
        } else {
            $this->error('Method not allowed', [], 405);
        }
    }

    /**
     * User Registration
     * POST /api/auth/register
     * 
     * Request Body:
     * {
     *   "first_name": "John",
     *   "last_name": "Doe", 
     *   "email": "john@example.com",
     *   "password": "SecurePassword123",
     *   "password_confirmation": "SecurePassword123",
     *   "role": "patient"
     * }
     */
    private function register() {
        $this->checkRateLimit('api_register', 5, 3600); // 5 registrations per hour

        // Validate input
        $rules = [
            'first_name' => ['required'],
            'last_name' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'min' => 8, 'max' => 255],
            'password_confirmation' => ['required'],
            'role' => ['required']
        ];

        $validation_errors = $this->request->validate($rules);
        if ($validation_errors !== true) {
            $this->error('Validation failed', $validation_errors, 422);
        }

        $first_name = $this->sanitize($this->request->getData('first_name'));
        $last_name = $this->sanitize($this->request->getData('last_name'));
        $email = $this->sanitize($this->request->getData('email'));
        $password = $this->request->getData('password');
        $password_confirm = $this->request->getData('password_confirmation');
        $role = $this->sanitize($this->request->getData('role'));

        // Validate password confirmation
        if ($password !== $password_confirm) {
            $this->error('Validation failed', ['password_confirmation' => 'Passwords do not match'], 422);
        }

        // Validate role
        if (!in_array($role, ['patient', 'doctor'])) {
            $this->error('Validation failed', ['role' => 'Invalid role. Must be patient or doctor'], 422);
        }

        // Check if email exists
        $existing_user = AuthHelper::getUserByEmail($this->conn, $email);
        if ($existing_user) {
            $this->error('Validation failed', ['email' => 'Email already exists'], 422);
        }

        // Hash password
        $password_hash = AuthHelper::hashPassword($password);

        // Create username from email
        $username = explode('@', $email)[0];

        // Insert user
        $query = "INSERT INTO users (first_name, last_name, email, password_hash, username, role, is_active) 
                  VALUES (?, ?, ?, ?, ?, ?, 1)";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            $this->error('Server error: ' . $this->conn->error, [], 500);
        }

        $stmt->bind_param("ssssss", $first_name, $last_name, $email, $password_hash, $username, $role);
        
        if (!$stmt->execute()) {
            $this->error('Failed to create user: ' . $stmt->error, [], 500);
        }

        $user_id = $stmt->insert_id;
        $stmt->close();

        // Create default notification preferences
        $pref_query = "INSERT INTO notification_preferences (user_id) VALUES (?)";
        $pref_stmt = $this->conn->prepare($pref_query);
        if ($pref_stmt) {
            $pref_stmt->bind_param("i", $user_id);
            $pref_stmt->execute();
            $pref_stmt->close();
        }

        // Log activity
        AuthHelper::logActivity($this->conn, $user_id, 'Registration', "User registered via API", $_SERVER['REMOTE_ADDR']);

        // Generate API token
        $api_token = self::generateToken($this->conn, $user_id, 'API Registration Token', ['all']);

        $this->success([
            'user' => [
                'id' => $user_id,
                'first_name' => $first_name,
                'last_name' => $last_name,
                'email' => $email,
                'role' => $role
            ],
            'api_token' => $api_token
        ], 'User registered successfully', 201);
    }

    /**
     * User Login
     * POST /api/auth/login
     * 
     * Request Body:
     * {
     *   "email": "john@example.com",
     *   "password": "SecurePassword123"
     * }
     */
    private function login() {
        $this->checkRateLimit('api_login', 10, 300); // 10 logins per 5 minutes

        // Validate input
        $rules = [
            'email' => ['required', 'email'],
            'password' => ['required']
        ];

        $validation_errors = $this->request->validate($rules);
        if ($validation_errors !== true) {
            $this->error('Invalid credentials', $validation_errors, 422);
        }

        $email = $this->sanitize($this->request->getData('email'));
        $password = $this->request->getData('password');

        // Find user
        $user = AuthHelper::getUserByEmail($this->conn, $email);
        if (!$user) {
            AuthHelper::logActivity($this->conn, null, 'Failed Login Attempt', "Invalid email: $email", $_SERVER['REMOTE_ADDR']);
            $this->error('Invalid credentials', [], 401);
        }

        // Verify password
        if (!AuthHelper::verifyPassword($password, $user['password'])) {
            AuthHelper::logActivity($this->conn, $user['id'], 'Failed Login Attempt', "Invalid password", $_SERVER['REMOTE_ADDR']);
            $this->error('Invalid credentials', [], 401);
        }

        // Check if user is active
        if (!$user['is_active']) {
            $this->error('Account is disabled', [], 403);
        }

        // Generate API token
        $api_token = self::generateToken($this->conn, $user['id'], 'API Session Token', ['all']);

        // Log successful login
        AuthHelper::logActivity($this->conn, $user['id'], 'Login', "User logged in via API", $_SERVER['REMOTE_ADDR']);

        // Update last login
        $update_query = "UPDATE users SET last_login = NOW() WHERE user_id = ?";
        $update_stmt = $this->conn->prepare($update_query);
        if ($update_stmt) {
            $update_stmt->bind_param("i", $user['id']);
            $update_stmt->execute();
            $update_stmt->close();
        }

        $this->success([
            'user' => [
                'id' => $user['id'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'email' => $user['email'],
                'role' => $user['role'],
                'last_login' => $user['last_login']
            ],
            'api_token' => $api_token,
            'expires_in' => 86400 // 24 hours
        ], 'Login successful');
    }

    /**
     * Logout
     * POST /api/auth/logout
     * Requires: Bearer token
     */
    private function logout() {
        $this->authenticate();

        // Invalidate token
        $token = $this->request->getToken();
        $token_hash = hash('sha256', $token);

        $query = "UPDATE api_tokens SET is_active = 0 WHERE token_hash = ?";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("s", $token_hash);
            $stmt->execute();
            $stmt->close();
        }

        AuthHelper::logActivity($this->conn, $this->authenticated_user['id'], 'Logout', "User logged out via API", $_SERVER['REMOTE_ADDR']);

        $this->success([], 'Logged out successfully');
    }

    /**
     * Refresh Token
     * POST /api/auth/refresh-token
     * Requires: Bearer token
     */
    private function refreshToken() {
        $this->authenticate();

        // Invalidate old token
        $old_token = $this->request->getToken();
        $old_token_hash = hash('sha256', $old_token);

        $query = "UPDATE api_tokens SET is_active = 0 WHERE token_hash = ?";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("s", $old_token_hash);
            $stmt->execute();
            $stmt->close();
        }

        // Generate new token
        $new_token = self::generateToken($this->conn, $this->authenticated_user['id'], 'API Refresh Token', ['all']);

        $this->success([
            'api_token' => $new_token,
            'expires_in' => 86400
        ], 'Token refreshed successfully');
    }
}

// Handle the request
$endpoint = new AuthAPIEndpoint($conn);
$endpoint->handleRequest();
?>
