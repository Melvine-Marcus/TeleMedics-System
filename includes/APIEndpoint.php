<?php
/**
 * REST API Base Class
 * Provides common functionality for all API endpoints
 */

class APIResponse {
    private $status;
    private $data;
    private $message;
    private $errors;

    public function __construct($status = 'success', $data = [], $message = '') {
        $this->status = $status;
        $this->data = $data;
        $this->message = $message;
        $this->errors = [];
    }

    public function addError($field, $message) {
        $this->errors[$field] = $message;
        return $this;
    }

    public function toJson() {
        return json_encode([
            'status' => $this->status,
            'data' => $this->data,
            'message' => $this->message,
            'errors' => empty($this->errors) ? null : $this->errors,
            'timestamp' => date('c')
        ]);
    }

    public function send($http_code = 200) {
        http_response_code($http_code);
        header('Content-Type: application/json');
        echo $this->toJson();
        exit();
    }
}

class APIRequest {
    private $method;
    private $path;
    private $data;
    private $headers;
    private $token = null;

    public function __construct() {
        $this->method = $_SERVER['REQUEST_METHOD'];
        $this->path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $this->headers = getallheaders();
        $this->parseData();
        $this->extractToken();
    }

    private function parseData() {
        switch ($this->method) {
            case 'POST':
            case 'PUT':
            case 'PATCH':
                $input = file_get_contents('php://input');
                $this->data = json_decode($input, true) ?? $_POST;
                break;
            case 'GET':
                $this->data = $_GET;
                break;
            default:
                $this->data = [];
        }
    }

    private function extractToken() {
        $auth_header = $this->headers['Authorization'] ?? '';
        if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
            $this->token = $matches[1];
        }
    }

    public function getMethod() {
        return $this->method;
    }

    public function getPath() {
        return $this->path;
    }

    public function getData($key = null, $default = null) {
        if ($key === null) {
            return $this->data;
        }
        return $this->data[$key] ?? $default;
    }

    public function getToken(): ?string {
        return $this->token;
    }

    public function getHeader($name) {
        return $this->headers[$name] ?? null;
    }

    public function validate($rules) {
        $errors = [];

        foreach ($rules as $field => $requirements) {
            $value = $this->getData($field);

            if (in_array('required', $requirements) && (empty($value) || $value === null)) {
                $errors[$field] = "The $field field is required.";
                continue;
            }

            if (!empty($value)) {
                if (in_array('email', $requirements) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field] = "The $field must be a valid email.";
                }

                if (isset($requirements['min']) && strlen($value) < $requirements['min']) {
                    $errors[$field] = "The $field must be at least " . $requirements['min'] . " characters.";
                }

                if (isset($requirements['max']) && strlen($value) > $requirements['max']) {
                    $errors[$field] = "The $field must not exceed " . $requirements['max'] . " characters.";
                }

                if (in_array('numeric', $requirements) && !is_numeric($value)) {
                    $errors[$field] = "The $field must be numeric.";
                }

                if (in_array('alpha', $requirements) && !ctype_alpha($value)) {
                    $errors[$field] = "The $field must contain only letters.";
                }
            }
        }

        return empty($errors) ? true : $errors;
    }
}

class APIEndpoint {
    protected $conn;
    protected $request;
    protected $authenticated_user = null;
    protected $rate_limiter;

    public function __construct($db_connection) {
        $this->conn = $db_connection;
        $this->request = new APIRequest();
        $this->rate_limiter = null;
    }

    /**
     * Handle API request
     */
    public function handleRequest() {
        // Set CORS headers
        header('Access-Control-Allow-Origin: ' . APP_URL);
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');

        if ($this->request->getMethod() === 'OPTIONS') {
            http_response_code(200);
            exit();
        }

        // Route request
        $this->route();
    }

    /**
     * Route request (override in subclass)
     */
    protected function route() {
        $response = new APIResponse('error', [], 'Not implemented');
        $response->send(501);
    }

    /**
     * Authenticate using Bearer token
     */
    protected function authenticate() {
        require_once __DIR__ . '/includes/RateLimiter.php';

        $token = $this->request->getToken();

        if (!$token) {
            $response = new APIResponse('error', [], 'Missing authentication token');
            $response->send(401);
        }

        $this->authenticated_user = $this->verifyToken($token);

        if (!$this->authenticated_user) {
            $response = new APIResponse('error', [], 'Invalid or expired token');
            $response->send(401);
        }

        return $this->authenticated_user;
    }

    /**
     * Verify API token
     */
    protected function verifyToken($token) {
        $query = "SELECT u.*, at.scope FROM api_tokens at
                  JOIN users u ON at.user_id = u.id
                  WHERE at.token_hash = ? 
                  AND at.is_active = 1
                  AND (at.expires_at IS NULL OR at.expires_at > NOW())
                  LIMIT 1";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return null;
        }

        $token_hash = hash('sha256', $token);
        $stmt->bind_param("s", $token_hash);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();

        if ($result->num_rows === 0) {
            return null;
        }

        $user = $result->fetch_assoc();

        // Update last used timestamp
        $update_query = "UPDATE api_tokens SET last_used = NOW() WHERE token_hash = ?";
        $update_stmt = $this->conn->prepare($update_query);
        if ($update_stmt) {
            $update_stmt->bind_param("s", $token_hash);
            $update_stmt->execute();
            $update_stmt->close();
        }

        return $user;
    }

    /**
     * Generate API token for user
     */
    public static function generateToken($db_connection, $user_id, $name = 'API Token', $scope = null) {
        // Generate random token
        $token = bin2hex(random_bytes(32));
        $token_hash = hash('sha256', $token);

        $scope_json = $scope ? json_encode($scope) : json_encode([]);

        $query = "INSERT INTO api_tokens (user_id, token, token_hash, name, scope) 
                  VALUES (?, ?, ?, ?, ?)";
        
        $stmt = $db_connection->prepare($query);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("issss", $user_id, $token, $token_hash, $name, $scope_json);
        
        if ($stmt->execute()) {
            $stmt->close();
            return $token; // Return plain token (only shown once)
        }

        $stmt->close();
        return null;
    }

    /**
     * Check rate limit
     */
    protected function checkRateLimit($action, $limit = 100, $window = 3600) {
        require_once __DIR__ . '/includes/RateLimiter.php';

        $this->rate_limiter = new RateLimiter($this->conn, $this->authenticated_user['email'] ?? $_SERVER['REMOTE_ADDR']);
        $limit_check = $this->rate_limiter->checkLimit($action, $limit, $window);

        if ($limit_check['limited']) {
            $response = new APIResponse('error', [], 'Rate limit exceeded. Try again in ' . $limit_check['reset_in'] . ' seconds');
            $response->send(429);
        }

        // Set rate limit headers
        header('X-RateLimit-Limit: ' . $limit);
        header('X-RateLimit-Remaining: ' . $limit_check['remaining']);
        header('X-RateLimit-Reset: ' . (time() + $limit_check['reset_in']));
    }

    /**
     * Sanitize input
     */
    protected function sanitize($data) {
        if (is_array($data)) {
            return array_map(function($item) {
                return htmlspecialchars(trim($item), ENT_QUOTES, 'UTF-8');
            }, $data);
        }
        return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Send paginated response
     */
    protected function paginate($query, $count_query, $page = 1, $limit = 20) {
        $page = max(1, (int)$page);
        $limit = min($limit, 100); // Max 100 per page
        $offset = ($page - 1) * $limit;

        // Get total count
        $count_result = $this->conn->query($count_query);
        $total = $count_result->fetch_assoc()['total'];

        // Get paginated results
        $paginated_query = $query . " LIMIT $offset, $limit";
        $result = $this->conn->query($paginated_query);

        return [
            'data' => $result->fetch_all(MYSQLI_ASSOC),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'last_page' => ceil($total / $limit)
            ]
        ];
    }

    /**
     * Return success response
     */
    protected function success($data = [], $message = 'Success', $http_code = 200) {
        $response = new APIResponse('success', $data, $message);
        $response->send($http_code);
    }

    /**
     * Return error response
     */
    protected function error($message = 'Error', $errors = [], $http_code = 400) {
        $response = new APIResponse('error', [], $message);
        
        foreach ($errors as $field => $error) {
            $response->addError($field, $error);
        }

        $response->send($http_code);
    }
}
?>
