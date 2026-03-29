# TeleMedics Performance Optimization Guide

## Quick Performance Audit

### Current Performance Metrics

Before optimization, establish baselines:

```php
<?php
// Add to config.php to measure performance
define('ENABLE_QUERY_LOG', APP_ENV === 'development');
define('ENABLE_TIMING_LOG', APP_ENV === 'development');

// Measure page load times
if (ENABLE_TIMING_LOG) {
    $GLOBALS['start_time'] = microtime(true);
    
    register_shutdown_function(function() {
        $duration = microtime(true) - $GLOBALS['start_time'];
        error_log("Page load time: {$duration}ms - " . $_SERVER['REQUEST_URI']);
    });
}
?>
```

---

## 1. Database Optimization

### Query Optimization

**Slow Query Log**
```bash
# Enable in MySQL
SET GLOBAL slow_query_log = 'ON';
SET GLOBAL long_query_time = 2;
```

**Common Optimization Patterns**

❌ **Bad Query** - N+1 Problem
```php
$doctors = $conn->query("SELECT * FROM users WHERE role = 'doctor'");
while ($doctor = $doctors->fetch_assoc()) {
    // This query runs once per doctor!
    $appointments = $conn->query("SELECT * FROM appointments WHERE doctor_id = " . $doctor['id']);
}
```

✅ **Good Query** - Single JOIN
```php
$query = "SELECT d.*, COUNT(a.id) as appointment_count
          FROM users d
          LEFT JOIN appointments a ON a.doctor_id = d.id
          WHERE d.role = 'doctor'
          GROUP BY d.id";
```

### Index Optimization

**Verify Indexes Are Working**
```sql
-- See which indexes are used
EXPLAIN SELECT * FROM appointments 
WHERE doctor_id = 2 AND appointment_date > NOW();

-- Look for 'Using index' or early filtering
```

**Add Missing Indexes**
```sql
-- Create composite indexes for common queries
CREATE INDEX idx_appointment_lookup ON appointments(doctor_id, appointment_date);
CREATE INDEX idx_patient_records ON medical_records(patient_id, record_date);
CREATE INDEX idx_user_email ON users(email);

-- Check index size doesn't explode
SELECT table_name, ROUND(index_length/1024/1024, 2) as index_size_mb
FROM information_schema.TABLES
WHERE table_schema = 'telemedics_db';
```

### Query Result Caching

**Simple Redis Caching**
```php
<?php
class CacheManager {
    private $ttl = 3600; // 1 hour default
    private $redis;
    
    public function __construct() {
        // Initialize Redis connection
        // $this->redis = new Redis();
        // $this->redis->connect('localhost', 6379);
    }
    
    public function get($key) {
        // return $this->redis->get($key);
        return null; // Fallback if Redis unavailable
    }
    
    public function set($key, $value, $ttl = null) {
        // $this->redis->setex($key, $ttl ?? $this->ttl, $value);
    }
    
    public function delete($key) {
        // $this->redis->del($key);
    }
    
    public function flush() {
        // $this->redis->flushAll();
    }
}

// Usage
$cache = new CacheManager();
$doctors = $cache->get('doctors_list');

if (!$doctors) {
    $result = $conn->query("SELECT * FROM users WHERE role = 'doctor'");
    $doctors = $result->fetch_all(MYSQLI_ASSOC);
    $cache->set('doctors_list', json_encode($doctors), 86400); // 24 hours
}
?>
```

### Connection Pooling

**Use Connection Pooling for High Load**
```bash
# ProxySQL example
# Installs between application and MySQL
# Automatically pools connections

sudo apt-get install proxysql
sudo service proxysql start

# Configure in /etc/proxysql-admin.cnf
```

---

## 2. PHP Optimization

### Opcode Caching

**Enable OPcache** (Already enabled in most PHP 7.2+)
```ini
; /etc/php/8.0/apache2/php.ini
opcache.enable=1
opcache.memory_consumption=128
opcache.interned_strings_buffer=8
opcache.max_accelerated_files=4000
opcache.revalidate_freq=0
opcache.fast_shutdown=1
```

Verify:
```php
<?php
echo phpinfo();
// Look for "Zend OPcache" section
?>
```

### Code Optimization

**Lazy Loading**
```php
// Load medical records only when needed
public function getMedicalRecords($patient_id, $limit = 10, $offset = 0) {
    $query = "SELECT * FROM medical_records 
              WHERE patient_id = ? 
              ORDER BY record_date DESC 
              LIMIT ? OFFSET ?";
    
    $stmt = $this->conn->prepare($query);
    $stmt->bind_param("iii", $patient_id, $limit, $offset);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
```

**String Optimization**
```php
// ❌ Bad - Multiple string concatenation
$email_body = "<p>" . $user['first_name'] . " " . $user['last_name'] . "</p>";
$email_body .= "<p>" . $user['email'] . "</p>";

// ✅ Good - Use sprintf or heredoc
$email_body = sprintf(
    "<p>%s %s</p><p>%s</p>",
    htmlspecialchars($user['first_name']),
    htmlspecialchars($user['last_name']),
    htmlspecialchars($user['email'])
);
```

**Reduce Memory Usage**
```php
// ❌ Bad - loads everything into memory
$all_users = $conn->query("SELECT * FROM users")->fetch_all();

// ✅ Good - stream results
$users = $conn->query("SELECT * FROM users");
while ($user = $users->fetch_assoc()) {
    // Process one at a time
}
```

---

## 3. Frontend Optimization

### Asset Minification

**CSS & JavaScript Minification**
```bash
# Install minifiers
npm install --save-dev clean-css uglify-js

# Create build script
./node_modules/.bin/cleancss -o dist/style.min.css src/style.css
./node_modules/.bin/uglifyjs src/script.js -o dist/script.min.js
```

### Image Optimization

```html
<!-- Use responsive images -->
<img src="image-small.jpg" 
     srcset="image-medium.jpg 768w, image-large.jpg 1200w"
     sizes="(max-width: 600px) 100vw, 50vw"
     alt="Description">

<!-- Use WebP with fallback -->
<picture>
    <source srcset="image.webp" type="image/webp">
    <source srcset="image.jpg" type="image/jpeg">
    <img src="image.jpg" alt="Description">
</picture>
```

### Lazy Loading

```html
<!-- Lazy load images -->
<img src="placeholder.jpg" 
     data-src="actual-image.jpg"
     loading="lazy"
     alt="Description">

<script>
// Native lazy loading support in modern browsers
// Fallback with IntersectionObserver for older browsers
const images = document.querySelectorAll('img[loading="lazy"]');
const imageObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const img = entry.target;
            img.src = img.dataset.src;
            img.classList.add('loaded');
            imageObserver.unobserve(img);
        }
    });
});
images.forEach(img => imageObserver.observe(img));
</script>
```

---

## 4. Caching Strategies

### Browser Caching

```php
<?php
// Static assets - cache for 1 month
header("Cache-Control: public, max-age=2592000"); // 30 days
header("Expires: " . date("r", time() + 2592000));

// HTML pages - cache for 1 hour
header("Cache-Control: public, max-age=3600");
header("Pragma: cache");

// Don't cache API responses
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
?>
```

### Application Caching

```php
<?php
class PageCache {
    private $cache_dir = '/tmp/page_cache/';
    private $ttl = 3600;
    
    public function __construct($ttl = 3600) {
        $this->ttl = $ttl;
    }
    
    public function get($key) {
        $file = $this->cache_dir . md5($key) . '.cache';
        
        if (!file_exists($file)) {
            return null;
        }
        
        $data = json_decode(file_get_contents($file), true);
        
        if ($data['expires'] < time()) {
            unlink($file);
            return null;
        }
        
        return $data['content'];
    }
    
    public function set($key, $content) {
        $file = $this->cache_dir . md5($key) . '.cache';
        
        $data = [
            'content' => $content,
            'expires' => time() + $this->ttl
        ];
        
        file_put_contents($file, json_encode($data));
    }
    
    public function delete($key) {
        $file = $this->cache_dir . md5($key) . '.cache';
        if (file_exists($file)) {
            unlink($file);
        }
    }
}

// Usage: Cache dashboard data
$cache = new PageCache(3600);
$cache_key = 'admin_dashboard_' . date('Y-m-d-H'); // Hourly cache

$dashboard_data = $cache->get($cache_key);

if (!$dashboard_data) {
    $dashboard_data = [
        'total_users' => get_total_users(),
        'total_appointments' => get_total_appointments(),
        'pending_approvals' => get_pending_approvals()
    ];
    $cache->set($cache_key, json_encode($dashboard_data));
} else {
    $dashboard_data = json_decode($dashboard_data, true);
}
?>
```

---

## 5. API Optimization

### Response Pagination

```php
<?php
// Always paginate large result sets
public function getAppointments($page = 1, $limit = 20) {
    $page = max(1, (int)$page);
    $limit = min($limit, 100); // Max 100 per page
    $offset = ($page - 1) * $limit;
    
    $query = "SELECT *, 
                     ROW_NUMBER() OVER (ORDER BY appointment_date DESC) as row_num
              FROM appointments
              LIMIT ? OFFSET ?";
    
    // Also return meta info
    return [
        'data' => $results,
        'meta' => [
            'current_page' => $page,
            'per_page' => $limit,
            'total' => $total_count,
            'last_page' => ceil($total_count / $limit)
        ]
    ];
}
?>
```

### Field Selection

```php
<?php
// Allow client to select which fields to return
// /api/appointments?fields=id,patient_id,appointment_date

public function getAppointments($fields = null) {
    $allowed_fields = ['id', 'patient_id', 'doctor_id', 'appointment_date', 'status'];
    
    if ($fields) {
        $requested_fields = array_map('trim', explode(',', $fields));
        $fields = array_intersect($requested_fields, $allowed_fields);
    } else {
        $fields = $allowed_fields;
    }
    
    $field_list = implode(',', array_map(fn($f) => $this->conn->real_escape_string($f), $fields));
    
    $query = "SELECT " . $field_list . " FROM appointments";
    // ...
}
?>
```

---

## 6. Database Performance Tuning

### MySQL Configuration Optimization

```ini
# /etc/mysql/mysql.conf.d/mysqld.cnf

# Memory allocation
max_connections = 200
max_allowed_packet = 256M
thread_stack = 192K
thread_cache_size = 8

# InnoDB settings (default in MySQL 5.7+)
default-storage-engine = InnoDB
innodb_buffer_pool_size = 1G
innodb_log_file_size = 256M
innodb_flush_log_at_trx_commit = 2
innodb_flush_method = O_DIRECT

# Query cache (disabled in MySQL 8.0+)
query_cache_size = 16M
query_cache_type = 1

# Optimization
key_buffer_size = 256M
sort_buffer_size = 4M
bulk_insert_buffer_size = 16M
```

### Connection Management

```php
<?php
// Reuse connections, don't create new ones per request
class DatabasePool {
    private static $connections = [];
    private static $pool_size = 5;
    
    public static function getConnection() {
        // Return connection from pool or create new one
        if (empty(self::$connections)) {
            for ($i = 0; $i < self::$pool_size; $i++) {
                self::$connections[] = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            }
        }
        
        return array_shift(self::$connections);
    }
    
    public static function releaseConnection($conn) {
        array_push(self::$connections, $conn);
    }
}
?>
```

---

## 7. Monitoring & Profiling

### PHP Profiling

```php
<?php
// Use XDebug profiling
// Installation: pecl install xdebug
// Add to php.ini:
// xdebug.mode=profile
// xdebug.output_dir=/tmp/xdebug

// View results with kcachegrind
// kcachegrind /tmp/xdebug/cachegrind.out.*
?>
```

### Database Profiling

```sql
-- Find slow queries
SELECT * FROM mysql.slow_log 
ORDER BY event_time DESC 
LIMIT 10;

-- Analyze query execution
EXPLAIN EXTENDED SELECT * FROM appointments WHERE doctor_id = 2;

-- Get table statistics
SELECT object_schema, object_name, COUNT_STAR
FROM performance_schema.table_io_waits_summary_by_table
ORDER BY COUNT_STAR DESC
LIMIT 10;
```

---

## 8. Performance Checklist

### Before Going to Production

- [ ] **Query Analysis**
  - All queries use indexes
  - No N+1 queries
  - Average query time < 100ms

- [ ] **Caching Configured**
  - Opcache enabled
  - Browser caching headers set
  - Database result caching in place

- [ ] **Frontend Assets**
  - CSS/JS minified
  - Images optimized
  - Lazy loading implemented

- [ ] **API Optimization**
  - Pagination applied
  - Field selection supported
  - Response compression (gzip)

- [ ] **Database Tuning**
  - Indexes created and verified
  - Slow query log disabled
  - Connection pooling ready

- [ ] **Monitoring**
  - Error logging configured
  - Performance metrics tracked
  - Alerts set up

### Performance Targets

| Metric | Target | Current |
|--------|--------|---------|
| Page Load Time | < 2s | ? |
| API Response | < 500ms | ? |
| Database Query | < 100ms | ? |
| Image Load Time | < 1s | ? |
| Memory Usage | < 256MB | ? |
| CPU Usage | < 80% | ? |

---

## 9. Advanced Optimizations

### Database Sharding

For very large installations, shard users by ID:
```sql
-- Shard 1: Users 1-10000
-- Shard 2: Users 10001-20000
-- Map application determines shard based on user_id % num_shards
```

### Read Replicas

For high read volume:
```php
<?php
// Route reads to replicas, writes to primary
$primary = new mysqli ('master.db', ...);  // Writes
$replica = new mysqli('replica1.db', ...); // Reads

// Run read query against replica
$result = $replica->query("SELECT * FROM appointments");
?>
```

### Queue System

For heavy operations:
```php
<?php
// Instead of sending email immediately, queue it
Queue::push('SendAppointmentReminder', ['appointment_id' => 123]);

// Background worker processes queue
// Queue::process();
?>
```

---

## 10. Cost Optimization

### Server Resource Usage

| Component | Small | Medium | Large |
|-----------|-------|--------|-------|
| Memory | 2GB | 8GB | 32GB+ |
| CPU | 2 Core | 4 Core | 8+ Core |
| Storage | 50GB | 200GB | 1TB+ |
| Bandwidth | 1TB | 10TB | Unlimited |

### Cost Reduction Strategies

1. **Use CDN** for static assets (CloudFlare, Cloudfront)
2. **Enable Compression** (gzip reduces size by 70%)
3. **Optimize Database** (fewer queries = faster)
4. **Use Caching** (Redis reduces load by 60%+)
5. **Horizontal Scaling** (load balancer + multiple servers)

---

## Performance Improvement Timeline

**Week 1: Quick Wins**
- Enable Opcache
- Add missing indexes
- Implement browser caching
- Minify CSS/JS

**Week 2: Caching Layer**
- Setup Redis/Memcached
- Implement query result caching
- Add page-level caching

**Week 3: Database Optimization**
- Run EXPLAIN on all queries
- Optimize slow queries
- Setup monitoring

**Week 4: Monitoring & Fine-tuning**
- Monitor production metrics
- Implement performance alerts
- Continue optimization

**Expected Results:**
- 50-70% faster page loads
- 60-80% reduction in database queries
- 90% reduction in server load
- 10-50% cost reduction

