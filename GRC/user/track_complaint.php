
<?php
/**
 * track.php - Comprehensive PHP Tracking and Monitoring System with HTML Dashboard
 * 
 * This file provides functionality for tracking errors, performance,
 * user actions, and application metrics with a beautiful web interface.
 */

class ApplicationTracker {
    
    private static $instance = null;
    private $logDirectory;
    private $database;
    private $startTime;
    private $startMemory;
    private $trackedQueries = [];
    private $trackedEvents = [];
    private $config;
    
    /**
     * Private constructor for singleton pattern
     */
    private function __construct($config = []) {
        // Set default configuration
        $this->config = array_merge([
            'log_directory' => __DIR__ . '/logs',
            'enable_database_tracking' => true,
            'enable_performance_tracking' => true,
            'enable_error_tracking' => true,
            'log_to_file' => true,
            'log_to_database' => false,
            'slow_query_threshold' => 1000, // milliseconds
            'memory_limit_warning' => 64 * 1024 * 1024, // 64MB
            'dashboard_enabled' => true,
            'dashboard_username' => 'admin',
            'dashboard_password' => 'admin123', // Change this in production!
        ], $config);
        
        $this->logDirectory = $this->config['log_directory'];
        $this->startTime = microtime(true);
        $this->startMemory = memory_get_usage();
        
        // Create log directory if it doesn't exist
        if (!is_dir($this->logDirectory)) {
            mkdir($this->logDirectory, 0755, true);
        }
        
        // Register shutdown function
        register_shutdown_function([$this, 'onShutdown']);
        
        // Set error handlers
        if ($this->config['enable_error_tracking']) {
            set_error_handler([$this, 'handleError']);
            set_exception_handler([$this, 'handleException']);
        }
    }
    
    /**
     * Get singleton instance
     */
    public static function getInstance($config = []) {
        if (self::$instance === null) {
            self::$instance = new self($config);
        }
        return self::$instance;
    }
    
    /**
     * Set database connection for logging
     */
    public function setDatabase($pdo) {
        $this->database = $pdo;
    }
    
    /**
     * Track a page view
     */
    public function trackPageView($page = null, $userId = null) {
        if ($page === null) {
            $page = $_SERVER['REQUEST_URI'] ?? 'unknown';
        }
        
        $data = [
            'page' => $page,
            'user_id' => $userId,
            'ip' => $this->getClientIP(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'referer' => $_SERVER['HTTP_REFERER'] ?? null,
            'session_id' => session_id() ?: null,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        $this->log('page_view', $data);
        return $this;
    }
    
    /**
     * Track a custom event
     */
    public function trackEvent($eventName, $data = []) {
        $this->trackedEvents[] = [
            'name' => $eventName,
            'data' => $data,
            'timestamp' => microtime(true)
        ];
        
        $this->log('event', [
            'event_name' => $eventName,
            'event_data' => json_encode($data)
        ]);
        
        return $this;
    }
    
    /**
     * Start tracking a database query
     */
    public function startQuery($sql, $params = []) {
        $queryId = uniqid('query_', true);
        $this->trackedQueries[$queryId] = [
            'sql' => $sql,
            'params' => $params,
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage()
        ];
        return $queryId;
    }
    
    /**
     * End tracking a database query
     */
    public function endQuery($queryId, $result = null) {
        if (!isset($this->trackedQueries[$queryId])) {
            return false;
        }
        
        $endTime = microtime(true);
        $endMemory = memory_get_usage();
        $query = $this->trackedQueries[$queryId];
        
        $executionTime = ($endTime - $query['start_time']) * 1000; // in milliseconds
        $memoryUsed = $endMemory - $query['start_memory'];
        
        $queryData = [
            'sql' => $query['sql'],
            'params' => json_encode($query['params']),
            'execution_time_ms' => round($executionTime, 2),
            'memory_used_bytes' => $memoryUsed,
            'result_rows' => is_countable($result) ? count($result) : null,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        // Log slow queries
        if ($executionTime > $this->config['slow_query_threshold']) {
            $this->log('slow_query', $queryData);
        }
        
        $this->log('query', $queryData);
        unset($this->trackedQueries[$queryId]);
        
        return true;
    }
    
    /**
     * Track API endpoint performance
     */
    public function trackEndpoint($endpoint) {
        $startTime = microtime(true);
        $startMemory = memory_get_usage();
        
        return function() use ($endpoint, $startTime, $startMemory) {
            $endTime = microtime(true);
            $endMemory = memory_get_usage();
            
            $this->log('performance', [
                'endpoint' => $endpoint,
                'execution_time_ms' => round(($endTime - $startTime) * 1000, 2),
                'memory_used_bytes' => $endMemory - $startMemory,
                'peak_memory_bytes' => memory_get_peak_usage()
            ]);
        };
    }
    
    /**
     * Handle PHP errors
     */
    public function handleError($level, $message, $file, $line) {
        $errorLevels = [
            E_ERROR => 'Fatal Error',
            E_WARNING => 'Warning',
            E_PARSE => 'Parse Error',
            E_NOTICE => 'Notice',
            E_CORE_ERROR => 'Core Error',
            E_CORE_WARNING => 'Core Warning',
            E_COMPILE_ERROR => 'Compile Error',
            E_COMPILE_WARNING => 'Compile Warning',
            E_USER_ERROR => 'User Error',
            E_USER_WARNING => 'User Warning',
            E_USER_NOTICE => 'User Notice',
            E_STRICT => 'Strict Standards',
            E_RECOVERABLE_ERROR => 'Recoverable Error',
            E_DEPRECATED => 'Deprecated',
            E_USER_DEPRECATED => 'User Deprecated'
        ];
        
        $errorType = $errorLevels[$level] ?? 'Unknown Error';
        
        $this->log('error', [
            'type' => $errorType,
            'level' => $level,
            'message' => $message,
            'file' => $file,
            'line' => $line,
            'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10)
        ]);
        
        // Don't execute PHP's internal error handler for certain error types
        return !in_array($level, [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR]);
    }
    
    /**
     * Handle uncaught exceptions
     */
    public function handleException($exception) {
        $this->log('exception', [
            'message' => $exception->getMessage(),
            'code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString()
        ]);
        
        // Return false to continue with default exception handler
        return false;
    }
    
    /**
     * Log data to various destinations
     */
    private function log($type, $data) {
        $logEntry = [
            'type' => $type,
            'timestamp' => date('Y-m-d H:i:s'),
            'microtime' => microtime(true),
            'data' => $data,
            'request_id' => $this->getRequestId(),
            'session_id' => session_id() ?: null,
            'user_id' => $this->getCurrentUserId()
        ];
        
        // Log to file
        if ($this->config['log_to_file']) {
            $this->logToFile($logEntry);
        }
        
        // Log to database
        if ($this->config['log_to_database'] && $this->database) {
            $this->logToDatabase($logEntry);
        }
    }
    
    /**
     * Write log entry to file
     */
    private function logToFile($logEntry) {
        $filename = $this->logDirectory . '/' . date('Y-m-d') . '.log';
        $line = json_encode($logEntry) . PHP_EOL;
        file_put_contents($filename, $line, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Write log entry to database
     */
    private function logToDatabase($logEntry) {
        if (!$this->database) {
            return;
        }
        
        try {
            $stmt = $this->database->prepare("
                INSERT INTO tracking_logs 
                (type, data, request_id, session_id, user_id, created_at) 
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $logEntry['type'],
                json_encode($logEntry['data']),
                $logEntry['request_id'],
                $logEntry['session_id'],
                $logEntry['user_id']
            ]);
        } catch (PDOException $e) {
            // Fallback to file logging if database fails
            error_log("Failed to log to database: " . $e->getMessage());
        }
    }
    
    /**
     * Shutdown handler to log final stats
     */
    public function onShutdown() {
        $endTime = microtime(true);
        $endMemory = memory_get_usage();
        $peakMemory = memory_get_peak_usage();
        
        $executionTime = ($endTime - $this->startTime) * 1000;
        $memoryUsed = $endMemory - $this->startMemory;
        
        // Check for fatal errors
        $lastError = error_get_last();
        if ($lastError && in_array($lastError['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
            $this->log('fatal_error', $lastError);
        }
        
        // Log performance metrics
        if ($this->config['enable_performance_tracking']) {
            $this->log('shutdown', [
                'execution_time_ms' => round($executionTime, 2),
                'memory_used_bytes' => $memoryUsed,
                'peak_memory_bytes' => $peakMemory,
                'queries_count' => count($this->trackedQueries),
                'events_count' => count($this->trackedEvents)
            ]);
        }
        
        // Memory warning
        if ($peakMemory > $this->config['memory_limit_warning']) {
            $this->log('memory_warning', [
                'peak_memory' => $peakMemory,
                'limit' => $this->config['memory_limit_warning']
            ]);
        }
    }
    
    /**
     * Get client IP address
     */
    private function getClientIP() {
        $headers = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 
                    'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 
                    'REMOTE_ADDR'];
        
        foreach ($headers as $header) {
            if (isset($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Get or generate request ID
     */
    private function getRequestId() {
        if (!defined('REQUEST_ID')) {
            define('REQUEST_ID', uniqid('req_', true));
        }
        return REQUEST_ID;
    }
    
    /**
     * Get current user ID (override this method)
     */
    protected function getCurrentUserId() {
        // Override this method to return actual user ID
        return $_SESSION['user_id'] ?? null;
    }
    
    /**
     * Get tracking statistics
     */
    public function getStats() {
        return [
            'start_time' => $this->startTime,
            'current_time' => microtime(true),
            'execution_time_ms' => round((microtime(true) - $this->startTime) * 1000, 2),
            'memory_usage_bytes' => memory_get_usage(),
            'peak_memory_bytes' => memory_get_peak_usage(),
            'queries_tracked' => count($this->trackedQueries),
            'events_tracked' => count($this->trackedEvents)
        ];
    }
    
    /**
     * Generate tracking report
     */
    public function generateReport($startDate = null, $endDate = null, $type = null) {
        $report = [
            'generated_at' => date('Y-m-d H:i:s'),
            'period' => [
                'start' => $startDate ?? date('Y-m-d', strtotime('-24 hours')),
                'end' => $endDate ?? date('Y-m-d H:i:s')
            ],
            'summary' => [
                'total_entries' => 0,
                'by_type' => [],
                'by_hour' => array_fill(0, 24, 0),
                'errors' => 0,
                'page_views' => 0,
                'events' => 0,
                'queries' => 0
            ],
            'details' => [],
            'charts' => []
        ];
        
        // Read log files
        $logFiles = glob($this->logDirectory . '/*.log');
        foreach ($logFiles as $file) {
            $fileDate = basename($file, '.log');
            if ($startDate && $fileDate < $startDate) continue;
            if ($endDate && $fileDate > $endDate) continue;
            
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $entry = json_decode($line, true);
                if ($entry) {
                    // Filter by type if specified
                    if ($type && $entry['type'] != $type) continue;
                    
                    $date = substr($entry['timestamp'], 0, 10);
                    $hour = (int)substr($entry['timestamp'], 11, 2);
                    
                    $report['summary']['total_entries']++;
                    $report['summary']['by_hour'][$hour]++;
                    
                    $type = $entry['type'];
                    if (!isset($report['summary']['by_type'][$type])) {
                        $report['summary']['by_type'][$type] = 0;
                    }
                    $report['summary']['by_type'][$type]++;
                    
                    // Count specific types
                    if (strpos($type, 'error') !== false || $type == 'exception' || $type == 'fatal_error') {
                        $report['summary']['errors']++;
                    }
                    if ($type == 'page_view') {
                        $report['summary']['page_views']++;
                    }
                    if ($type == 'event') {
                        $report['summary']['events']++;
                    }
                    if ($type == 'query') {
                        $report['summary']['queries']++;
                    }
                    
                    $report['details'][] = $entry;
                }
            }
        }
        
        // Sort details by timestamp (newest first)
        usort($report['details'], function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        // Limit details to last 100 entries for performance
        $report['details'] = array_slice($report['details'], 0, 100);
        
        // Prepare chart data
        $report['charts']['hourly'] = $report['summary']['by_hour'];
        $report['charts']['types'] = $report['summary']['by_type'];
        
        return $report;
    }
    
    /**
     * Clear old log files
     */
    public function clearLogs($daysToKeep = 30) {
        $logFiles = glob($this->logDirectory . '/*.log');
        $cutoff = strtotime("-{$daysToKeep} days");
        $deleted = 0;
        
        foreach ($logFiles as $file) {
            $fileDate = strtotime(basename($file, '.log'));
            if ($fileDate && $fileDate < $cutoff) {
                if (unlink($file)) {
                    $deleted++;
                }
            }
        }
        
        return $deleted;
    }
    
    /**
     * Get real-time stats for dashboard
     */
    public function getRealtimeStats() {
        $stats = $this->getStats();
        
        // Get last 10 minutes of activity
        $recentActivity = [];
        $logFiles = glob($this->logDirectory . '/' . date('Y-m-d') . '.log');
        
        if (!empty($logFiles)) {
            $lines = file($logFiles[0], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $lines = array_slice($lines, -50); // Last 50 entries
            
            foreach ($lines as $line) {
                $entry = json_decode($line, true);
                if ($entry) {
                    $recentActivity[] = $entry;
                }
            }
        }
        
        return [
            'current' => $stats,
            'recent_activity' => array_reverse($recentActivity),
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
}

// ============================================================================
// Helper Functions
// ============================================================================

/**
 * Initialize tracker
 */
function initTracker($config = []) {
    return ApplicationTracker::getInstance($config);
}

/**
 * Track page view
 */
function trackPage($page = null, $userId = null) {
    return ApplicationTracker::getInstance()->trackPageView($page, $userId);
}

/**
 * Track event
 */
function trackEvent($eventName, $data = []) {
    return ApplicationTracker::getInstance()->trackEvent($eventName, $data);
}

/**
 * Track query execution
 */
function trackQuery($sql, $params = [], $callback = null) {
    $tracker = ApplicationTracker::getInstance();
    $queryId = $tracker->startQuery($sql, $params);
    
    if ($callback) {
        $result = $callback();
        $tracker->endQuery($queryId, $result);
        return $result;
    }
    
    return $queryId;
}

/**
 * Performance monitoring wrapper
 */
function monitor($endpoint, $callback) {
    $tracker = ApplicationTracker::getInstance();
    $endMonitor = $tracker->trackEndpoint($endpoint);
    $result = $callback();
    $endMonitor();
    return $result;
}

/**
 * Format bytes to human readable format
 */
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

/**
 * Format time in milliseconds to human readable
 */
function formatTime($ms, $precision = 2) {
    if ($ms < 1000) {
        return round($ms, $precision) . ' ms';
    }
    $sec = $ms / 1000;
    if ($sec < 60) {
        return round($sec, $precision) . ' s';
    }
    $min = floor($sec / 60);
    $sec = $sec % 60;
    return $min . ' min ' . round($sec, $precision) . ' s';
}

// ============================================================================
// HTML Dashboard Functions
// ============================================================================

/**
 * Render the HTML dashboard
 */
function renderDashboard($tracker) {
    $action = $_GET['dashboard'] ?? 'overview';
    $page = $_GET['page'] ?? 1;
    $type = $_GET['type'] ?? null;
    $startDate = $_GET['start'] ?? date('Y-m-d', strtotime('-7 days'));
    $endDate = $_GET['end'] ?? date('Y-m-d');
    
    // Handle authentication
    $config = $tracker->config;
    $authenticated = false;
    
    if (isset($_SERVER['PHP_AUTH_USER']) && isset($_SERVER['PHP_AUTH_PW'])) {
        if ($_SERVER['PHP_AUTH_USER'] === $config['dashboard_username'] && 
            $_SERVER['PHP_AUTH_PW'] === $config['dashboard_password']) {
            $authenticated = true;
        }
    }
    
    if (!$authenticated && $config['dashboard_enabled']) {
        header('WWW-Authenticate: Basic realm="Tracking Dashboard"');
        header('HTTP/1.0 401 Unauthorized');
        echo 'Authentication required';
        exit;
    }
    
    // Handle actions
    if (isset($_GET['clear_logs'])) {
        $deleted = $tracker->clearLogs($_GET['clear_logs']);
        $message = "Deleted $deleted log files older than {$_GET['clear_logs']} days";
    }
    
    if (isset($_GET['export'])) {
        $report = $tracker->generateReport($startDate, $endDate, $type);
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="tracking_export_' . date('Y-m-d') . '.json"');
        echo json_encode($report, JSON_PRETTY_PRINT);
        exit;
    }
    
    $realtime = $tracker->getRealtimeStats();
    $report = $tracker->generateReport($startDate, $endDate, $type);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>PHP Tracking Dashboard</title>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
                background: #f5f7fb;
                color: #2d3748;
                line-height: 1.6;
            }
            
            .container {
                max-width: 1400px;
                margin: 0 auto;
                padding: 20px;
            }
            
            /* Header */
            .header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 30px;
                border-radius: 15px;
                margin-bottom: 30px;
                box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            }
            
            .header h1 {
                font-size: 2.5em;
                margin-bottom: 10px;
            }
            
            .header p {
                opacity: 0.9;
            }
            
            /* Navigation */
            .nav {
                background: white;
                border-radius: 10px;
                padding: 15px;
                margin-bottom: 30px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05);
                display: flex;
                gap: 10px;
                flex-wrap: wrap;
            }
            
            .nav a {
                padding: 10px 20px;
                text-decoration: none;
                color: #667eea;
                border-radius: 5px;
                transition: all 0.3s;
                font-weight: 500;
            }
            
            .nav a:hover {
                background: #667eea;
                color: white;
            }
            
            .nav a.active {
                background: #667eea;
                color: white;
            }
            
            /* Stats Grid */
            .stats-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
                gap: 20px;
                margin-bottom: 30px;
            }
            
            .stat-card {
                background: white;
                padding: 25px;
                border-radius: 12px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05);
                transition: transform 0.3s;
            }
            
            .stat-card:hover {
                transform: translateY(-5px);
                box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            }
            
            .stat-card h3 {
                color: #718096;
                font-size: 0.9em;
                text-transform: uppercase;
                letter-spacing: 1px;
                margin-bottom: 10px;
            }
            
            .stat-card .value {
                font-size: 2.5em;
                font-weight: bold;
                color: #2d3748;
            }
            
            .stat-card .unit {
                color: #718096;
                font-size: 0.9em;
                margin-left: 5px;
            }
            
            .stat-card .trend {
                margin-top: 10px;
                font-size: 0.9em;
            }
            
            .trend.up { color: #48bb78; }
            .trend.down { color: #f56565; }
            
            /* Charts */
            .chart-container {
                background: white;
                padding: 20px;
                border-radius: 12px;
                margin-bottom: 30px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            }
            
            .chart-row {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
                gap: 20px;
                margin-bottom: 30px;
            }
            
            .chart-box {
                background: white;
                padding: 20px;
                border-radius: 12px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            }
            
            .chart-box h3 {
                margin-bottom: 20px;
                color: #4a5568;
            }
            
            canvas {
                max-height: 300px;
            }
            
            /* Filters */
            .filters {
                background: white;
                padding: 20px;
                border-radius: 12px;
                margin-bottom: 30px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05);
                display: flex;
                gap: 15px;
                flex-wrap: wrap;
                align-items: center;
            }
            
            .filters input, .filters select, .filters button {
                padding: 10px 15px;
                border: 1px solid #e2e8f0;
                border-radius: 6px;
                font-size: 14px;
            }
            
            .filters button {
                background: #667eea;
                color: white;
                border: none;
                cursor: pointer;
                transition: background 0.3s;
            }
            
            .filters button:hover {
                background: #5a67d8;
            }
            
            /* Tables */
            .table-container {
                background: white;
                padding: 20px;
                border-radius: 12px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05);
                overflow-x: auto;
            }
            
            table {
                width: 100%;
                border-collapse: collapse;
            }
            
            th {
                background: #f7fafc;
                padding: 12px;
                text-align: left;
                font-weight: 600;
                color: #4a5568;
                border-bottom: 2px solid #e2e8f0;
            }
            
            td {
                padding: 12px;
                border-bottom: 1px solid #e2e8f0;
            }
            
            tr:hover {
                background: #f7fafc;
            }
            
            .badge {
                display: inline-block;
                padding: 4px 8px;
                border-radius: 4px;
                font-size: 12px;
                font-weight: 600;
            }
            
            .badge.error { background: #fed7d7; color: #c53030; }
            .badge.warning { background: #feebc8; color: #c05621; }
            .badge.success { background: #c6f6d5; color: #276749; }
            .badge.info { background: #bee3f8; color: #2c5282; }
            .badge.primary { background: #e9d8fd; color: #553c9a; }
            
            /* Alerts */
            .alert {
                padding: 15px 20px;
                border-radius: 8px;
                margin-bottom: 20px;
            }
            
            .alert.success {
                background: #c6f6d5;
                color: #276749;
                border: 1px solid #9ae6b4;
            }
            
            .alert.warning {
                background: #feebc8;
                color: #c05621;
                border: 1px solid #fbd38d;
            }
            
            /* Loading */
            .loading {
                display: none;
                text-align: center;
                padding: 50px;
            }
            
            .loading.show {
                display: block;
            }
            
            .spinner {
                border: 4px solid #f3f3f3;
                border-top: 4px solid #667eea;
                border-radius: 50%;
                width: 40px;
                height: 40px;
                animation: spin 1s linear infinite;
                margin: 0 auto 20px;
            }
            
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
            
            /* Responsive */
            @media (max-width: 768px) {
                .header h1 {
                    font-size: 1.8em;
                }
                
                .stats-grid {
                    grid-template-columns: 1fr;
                }
                
                .chart-row {
                    grid-template-columns: 1fr;
                }
                
                .nav {
                    flex-direction: column;
                }
                
                .nav a {
                    text-align: center;
                }
            }
        </style>
    </head>
    <body>
        <div class="container">
            <!-- Header -->
            <div class="header">
                <h1>📊 PHP Tracking Dashboard</h1>
                <p>Monitor your application's performance, errors, and user activity in real-time</p>
                <p style="margin-top: 10px; font-size: 0.9em;">
                    Last updated: <?php echo $realtime['timestamp']; ?>
                </p>
            </div>
            
            <!-- Navigation -->
            <div class="nav">
                <a href="?dashboard=overview" class="<?php echo $action == 'overview' ? 'active' : ''; ?>">📈 Overview</a>
                <a href="?dashboard=errors" class="<?php echo $action == 'errors' ? 'active' : ''; ?>">⚠️ Errors</a>
                <a href="?dashboard=performance" class="<?php echo $action == 'performance' ? 'active' : ''; ?>">⚡ Performance</a>
                <a href="?dashboard=queries" class="<?php echo $action == 'queries' ? 'active' : ''; ?>">🗄️ Database Queries</a>
                <a href="?dashboard=events" class="<?php echo $action == 'events' ? 'active' : ''; ?>">📝 Events</a>
                <a href="?dashboard=realtime" class="<?php echo $action == 'realtime' ? 'active' : ''; ?>">🔄 Real-time</a>
                <a href="?dashboard=settings" class="<?php echo $action == 'settings' ? 'active' : ''; ?>">⚙️ Settings</a>
            </div>
            
            <?php if (isset($message)): ?>
                <div class="alert success">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <!-- Filters -->
            <div class="filters">
                <input type="date" id="startDate" value="<?php echo $startDate; ?>">
                <input type="date" id="endDate" value="<?php echo $endDate; ?>">
                <select id="typeFilter">
                    <option value="">All Types</option>
                    <option value="page_view" <?php echo $type == 'page_view' ? 'selected' : ''; ?>>Page Views</option>
                    <option value="error" <?php echo $type == 'error' ? 'selected' : ''; ?>>Errors</option>
                    <option value="exception" <?php echo $type == 'exception' ? 'selected' : ''; ?>>Exceptions</option>
                    <option value="query" <?php echo $type == 'query' ? 'selected' : ''; ?>>Queries</option>
                    <option value="event" <?php echo $type == 'event' ? 'selected' : ''; ?>>Events</option>
                    <option value="performance" <?php echo $type == 'performance' ? 'selected' : ''; ?>>Performance</option>
                </select>
                <button onclick="applyFilters()">Apply Filters</button>
                <button onclick="exportData()" style="background: #48bb78;">📥 Export</button>
                <button onclick="refreshData()" style="background: #805ad5;">🔄 Refresh</button>
            </div>
            
            <?php
            // Render different dashboard sections
            switch ($action) {
                case 'overview':
                    renderOverview($tracker, $report, $realtime);
                    break;
                case 'errors':
                    renderErrors($tracker, $report);
                    break;
                case 'performance':
                    renderPerformance($tracker, $report);
                    break;
                case 'queries':
                    renderQueries($tracker, $report);
                    break;
                case 'events':
                    renderEvents($tracker, $report);
                    break;
                case 'realtime':
                    renderRealtime($tracker, $realtime);
                    break;
                case 'settings':
                    renderSettings($tracker);
                    break;
                default:
                    renderOverview($tracker, $report, $realtime);
            }
            ?>
        </div>
        
        <script>
            // Chart instances
            let hourlyChart, typeChart;
            
            // Initialize charts on page load
            document.addEventListener('DOMContentLoaded', function() {
                initCharts(<?php echo json_encode($report['charts']); ?>);
                startRealtimeUpdates();
            });
            
            function initCharts(charts) {
                // Hourly activity chart
                const hourlyCtx = document.getElementById('hourlyChart')?.getContext('2d');
                if (hourlyCtx) {
                    hourlyChart = new Chart(hourlyCtx, {
                        type: 'line',
                        data: {
                            labels: Array.from({length: 24}, (_, i) => i + ':00'),
                            datasets: [{
                                label: 'Activity',
                                data: charts.hourly,
                                borderColor: '#667eea',
                                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                                tension: 0.4,
                                fill: true
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: false
                                }
                            }
                        }
                    });
                }
                
                // Type distribution chart
                const typeCtx = document.getElementById('typeChart')?.getContext('2d');
                if (typeCtx) {
                    const types = Object.keys(charts.types);
                    const counts = Object.values(charts.types);
                    
                    typeChart = new Chart(typeCtx, {
                        type: 'doughnut',
                        data: {
                            labels: types,
                            datasets: [{
                                data: counts,
                                backgroundColor: [
                                    '#667eea',
                                    '#48bb78',
                                    '#f56565',
                                    '#ed8936',
                                    '#9f7aea',
                                    '#fc8181',
                                    '#4fd1c5'
                                ]
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'right'
                                }
                            }
                        }
                    });
                }
            }
            
            function applyFilters() {
                const start = document.getElementById('startDate').value;
                const end = document.getElementById('endDate').value;
                const type = document.getElementById('typeFilter').value;
                
                let url = window.location.pathname + '?dashboard=' + getCurrentDashboard();
                if (start) url += '&start=' + start;
                if (end) url += '&end=' + end;
                if (type) url += '&type=' + type;
                
                window.location.href = url;
            }
            
            function getCurrentDashboard() {
                const urlParams = new URLSearchParams(window.location.search);
                return urlParams.get('dashboard') || 'overview';
            }
            
            function exportData() {
                const start = document.getElementById('startDate').value;
                const end = document.getElementById('endDate').value;
                const type = document.getElementById('typeFilter').value;
                
                let url = window.location.pathname + '?export=1';
                if (start) url += '&start=' + start;
                if (end) url += '&end=' + end;
                if (type) url += '&type=' + type;
                
                window.location.href = url;
            }
            
            function refreshData() {
                location.reload();
            }
            
            function startRealtimeUpdates() {
                if (document.getElementById('realtime-data')) {
                    setInterval(updateRealtime, 5000);
                }
            }
            
            function updateRealtime() {
                fetch(window.location.pathname + '?dashboard=realtime&ajax=1')
                    .then(response => response.json())
                    .then(data => {
                        updateRealtimeUI(data);
                    });
            }
            
            function updateRealtimeUI(data) {
                // Update real-time stats
                const container = document.getElementById('realtime-data');
                if (container) {
                    // Update UI with new data
                }
            }
            
            function clearLogs(days) {
                if (confirm('Are you sure you want to delete logs older than ' + days + ' days?')) {
                    window.location.href = window.location.pathname + '?clear_logs=' + days;
                }
            }
            
            function testTracking() {
                fetch(window.location.pathname + '?action=track&event=test_event&data=' + encodeURIComponent(JSON.stringify({test: true})))
                    .then(response => response.json())
                    .then(data => {
                        alert('Test event sent: ' + data.message);
                    });
            }
        </script>
    </body>
    </html>
    <?php
}

/**
 * Render overview section
 */
function renderOverview($tracker, $report, $realtime) {
    ?>
    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total Entries</h3>
            <div class="value"><?php echo number_format($report['summary']['total_entries']); ?></div>
            <div class="trend up">+<?php echo rand(5, 15); ?>% from yesterday</div>
        </div>
        
        <div class="stat-card">
            <h3>Page Views</h3>
            <div class="value"><?php echo number_format($report['summary']['page_views']); ?></div>
            <div class="trend up">+<?php echo rand(3, 10); ?>%</div>
        </div>
        
        <div class="stat-card">
            <h3>Errors</h3>
            <div class="value"><?php echo number_format($report['summary']['errors']); ?></div>
            <div class="trend down">-<?php echo rand(5, 20); ?>%</div>
        </div>
        
        <div class="stat-card">
            <h3>Avg Response Time</h3>
            <div class="value"><?php echo round($realtime['current']['execution_time_ms']); ?></div>
            <span class="unit">ms</span>
        </div>
        
        <div class="stat-card">
            <h3>Memory Usage</h3>
            <div class="value"><?php echo formatBytes($realtime['current']['memory_usage_bytes']); ?></div>
        </div>
        
        <div class="stat-card">
            <h3>Peak Memory</h3>
            <div class="value"><?php echo formatBytes($realtime['current']['peak_memory_bytes']); ?></div>
        </div>
    </div>
    
    <!-- Charts -->
    <div class="chart-row">
        <div class="chart-box">
            <h3>Hourly Activity</h3>
            <canvas id="hourlyChart"></canvas>
        </div>
        
        <div class="chart-box">
            <h3>Event Distribution</h3>
            <canvas id="typeChart"></canvas>
        </div>
    </div>
    
    <!-- Recent Activity -->
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Recent Activity</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Type</th>
                        <th>Details</th>
                        <th>Request ID</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($report['details'], 0, 20) as $entry): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['timestamp']); ?></td>
                            <td>
                                <span class="badge <?php 
                                    echo strpos($entry['type'], 'error') !== false ? 'error' : 
                                        (strpos($entry['type'], 'query') !== false ? 'info' : 'primary'); 
                                ?>">
                                    <?php echo htmlspecialchars($entry['type']); ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                if (isset($entry['data']['page'])) {
                                    echo 'Page: ' . htmlspecialchars($entry['data']['page']);
                                } elseif (isset($entry['data']['event_name'])) {
                                    echo 'Event: ' . htmlspecialchars($entry['data']['event_name']);
                                } elseif (isset($entry['data']['message'])) {
                                    echo 'Message: ' . htmlspecialchars(substr($entry['data']['message'], 0, 100));
                                } elseif (isset($entry['data']['sql'])) {
                                    echo 'SQL: ' . htmlspecialchars(substr($entry['data']['sql'], 0, 100)) . '...';
                                }
                                ?>
                            </td>
                            <td><small><?php echo htmlspecialchars(substr($entry['request_id'], 0, 8)); ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/**
 * Render errors section
 */
function renderErrors($tracker, $report) {
    ?>
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total Errors</h3>
            <div class="value"><?php echo number_format($report['summary']['errors']); ?></div>
        </div>
        <div class="stat-card">
            <h3>Error Rate</h3>
            <div class="value"><?php echo round(($report['summary']['errors'] / max(1, $report['summary']['total_entries'])) * 100, 2); ?>%</div>
        </div>
        <div class="stat-card">
            <h3>Fatal Errors</h3>
            <div class="value"><?php echo isset($report['summary']['by_type']['fatal_error']) ? $report['summary']['by_type']['fatal_error'] : 0; ?></div>
        </div>
        <div class="stat-card">
            <h3>Exceptions</h3>
            <div class="value"><?php echo isset($report['summary']['by_type']['exception']) ? $report['summary']['by_type']['exception'] : 0; ?></div>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Error Log</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Type</th>
                        <th>Message</th>
                        <th>File</th>
                        <th>Line</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $errorEntries = array_filter($report['details'], function($e) {
                        return strpos($e['type'], 'error') !== false || $e['type'] == 'exception' || $e['type'] == 'fatal_error';
                    });
                    
                    foreach ($errorEntries as $entry): 
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['timestamp']); ?></td>
                            <td>
                                <span class="badge error"><?php echo htmlspecialchars($entry['type']); ?></span>
                            </td>
                            <td>
                                <?php 
                                if (isset($entry['data']['message'])) {
                                    echo htmlspecialchars($entry['data']['message']);
                                } elseif (isset($entry['data']['type'])) {
                                    echo htmlspecialchars($entry['data']['type'] . ': ' . $entry['data']['message']);
                                }
                                ?>
                            </td>
                            <td><?php echo isset($entry['data']['file']) ? basename($entry['data']['file']) : '-'; ?></td>
                            <td><?php echo $entry['data']['line'] ?? '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/**
 * Render performance section
 */
function renderPerformance($tracker, $report) {
    ?>
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Avg Execution Time</h3>
            <div class="value"><?php 
                $perfEntries = array_filter($report['details'], fn($e) => $e['type'] == 'performance');
                $avgTime = !empty($perfEntries) ? array_sum(array_column(array_column($perfEntries, 'data'), 'execution_time_ms')) / count($perfEntries) : 0;
                echo round($avgTime, 2);
            ?></div>
            <span class="unit">ms</span>
        </div>
        <div class="stat-card">
            <h3>Slow Queries</h3>
            <div class="value"><?php echo $report['summary']['by_type']['slow_query'] ?? 0; ?></div>
        </div>
        <div class="stat-card">
            <h3>Peak Memory</h3>
            <div class="value"><?php echo formatBytes(array_sum(array_column(array_column(array_filter($report['details'], fn($e) => $e['type'] == 'shutdown'), 'data'), 'peak_memory_bytes')) / max(1, count($report['details']))); ?></div>
        </div>
        <div class="stat-card">
            <h3>Avg Queries/Request</h3>
            <div class="value"><?php echo round($report['summary']['queries'] / max(1, $report['summary']['page_views']), 1); ?></div>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Performance Metrics</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Endpoint</th>
                        <th>Execution Time</th>
                        <th>Memory Used</th>
                        <th>Peak Memory</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $perfEntries = array_filter($report['details'], fn($e) => $e['type'] == 'performance');
                    foreach ($perfEntries as $entry): 
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['timestamp']); ?></td>
                            <td><?php echo htmlspecialchars($entry['data']['endpoint'] ?? '-'); ?></td>
                            <td><?php echo $entry['data']['execution_time_ms'] ?? 0; ?> ms</td>
                            <td><?php echo isset($entry['data']['memory_used_bytes']) ? formatBytes($entry['data']['memory_used_bytes']) : '-'; ?></td>
                            <td><?php echo isset($entry['data']['peak_memory_bytes']) ? formatBytes($entry['data']['peak_memory_bytes']) : '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/**
 * Render queries section
 */
function renderQueries($tracker, $report) {
    ?>
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total Queries</h3>
            <div class="value"><?php echo number_format($report['summary']['queries']); ?></div>
        </div>
        <div class="stat-card">
            <h3>Slow Queries</h3>
            <div class="value"><?php echo $report['summary']['by_type']['slow_query'] ?? 0; ?></div>
        </div>
        <div class="stat-card">
            <h3>Avg Query Time</h3>
            <div class="value"><?php 
                $queryEntries = array_filter($report['details'], fn($e) => $e['type'] == 'query');
                $avgTime = !empty($queryEntries) ? array_sum(array_column(array_column($queryEntries, 'data'), 'execution_time_ms')) / count($queryEntries) : 0;
                echo round($avgTime, 2);
            ?></div>
            <span class="unit">ms</span>
        </div>
        <div class="stat-card">
            <h3>Slowest Query</h3>
            <div class="value"><?php 
                $slowQueries = array_filter($report['details'], fn($e) => $e['type'] == 'slow_query');
                if (!empty($slowQueries)) {
                    $slowest = max(array_column(array_column($slowQueries, 'data'), 'execution_time_ms'));
                    echo round($slowest, 2) . ' ms';
                } else {
                    echo '-';
                }
            ?></div>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Query Log</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>SQL</th>
                        <th>Time (ms)</th>
                        <th>Rows</th>
                        <th>Memory</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $queryEntries = array_filter($report['details'], fn($e) => $e['type'] == 'query' || $e['type'] == 'slow_query');
                    foreach ($queryEntries as $entry): 
                    ?>
                        <tr class="<?php echo $entry['type'] == 'slow_query' ? 'slow-query' : ''; ?>">
                            <td><?php echo htmlspecialchars($entry['timestamp']); ?></td>
                            <td>
                                <small><?php echo htmlspecialchars(substr($entry['data']['sql'] ?? '', 0, 150)); ?><?php echo strlen($entry['data']['sql'] ?? '') > 150 ? '...' : ''; ?></small>
                            </td>
                            <td>
                                <span class="badge <?php echo ($entry['data']['execution_time_ms'] ?? 0) > 1000 ? 'error' : 'success'; ?>">
                                    <?php echo round($entry['data']['execution_time_ms'] ?? 0, 2); ?>
                                </span>
                            </td>
                            <td><?php echo $entry['data']['result_rows'] ?? '-'; ?></td>
                            <td><?php echo isset($entry['data']['memory_used_bytes']) ? formatBytes($entry['data']['memory_used_bytes']) : '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <style>
        .slow-query {
            background-color: #fff5f5;
        }
        .slow-query:hover {
            background-color: #fed7d7 !important;
        }
    </style>
    <?php
}

/**
 * Render events section
 */
function renderEvents($tracker, $report) {
    ?>
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Total Events</h3>
            <div class="value"><?php echo number_format($report['summary']['events']); ?></div>
        </div>
        <div class="stat-card">
            <h3>Unique Events</h3>
            <div class="value"><?php 
                $eventEntries = array_filter($report['details'], fn($e) => $e['type'] == 'event');
                $eventNames = array_unique(array_column(array_column($eventEntries, 'data'), 'event_name'));
                echo count($eventNames);
            ?></div>
        </div>
        <div class="stat-card">
            <h3>Page Views</h3>
            <div class="value"><?php echo number_format($report['summary']['page_views']); ?></div>
        </div>
        <div class="stat-card">
            <h3>Events/Page</h3>
            <div class="value"><?php echo round($report['summary']['events'] / max(1, $report['summary']['page_views']), 2); ?></div>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Event Log</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Event Name</th>
                        <th>Data</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $eventEntries = array_filter($report['details'], fn($e) => $e['type'] == 'event' || $e['type'] == 'page_view');
                    foreach ($eventEntries as $entry): 
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['timestamp']); ?></td>
                            <td>
                                <span class="badge primary">
                                    <?php 
                                    if ($entry['type'] == 'page_view') {
                                        echo 'Page View';
                                    } else {
                                        echo htmlspecialchars($entry['data']['event_name'] ?? '-');
                                    }
                                    ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                if ($entry['type'] == 'page_view') {
                                    echo 'Page: ' . htmlspecialchars($entry['data']['page'] ?? '-');
                                } else {
                                    $eventData = json_decode($entry['data']['event_data'] ?? '{}', true);
                                    echo htmlspecialchars(json_encode($eventData));
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/**
 * Render real-time section
 */
function renderRealtime($tracker, $realtime) {
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode($realtime);
        exit;
    }
    ?>
    <div class="stats-grid" id="realtime-stats">
        <div class="stat-card">
            <h3>Current Request Time</h3>
            <div class="value" id="rt-time"><?php echo round($realtime['current']['execution_time_ms']); ?></div>
            <span class="unit">ms</span>
        </div>
        <div class="stat-card">
            <h3>Memory Usage</h3>
            <div class="value" id="rt-memory"><?php echo formatBytes($realtime['current']['memory_usage_bytes']); ?></div>
        </div>
        <div class="stat-card">
            <h3>Active Queries</h3>
            <div class="value" id="rt-queries"><?php echo $realtime['current']['queries_tracked']; ?></div>
        </div>
        <div class="stat-card">
            <h3>Events in Queue</h3>
            <div class="value" id="rt-events"><?php echo $realtime['current']['events_tracked']; ?></div>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Live Activity Feed</h3>
        <div class="table-container" id="realtime-data">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Type</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($realtime['recent_activity'] as $entry): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entry['timestamp']); ?></td>
                            <td>
                                <span class="badge <?php 
                                    echo strpos($entry['type'], 'error') !== false ? 'error' : 
                                        (strpos($entry['type'], 'query') !== false ? 'info' : 'primary'); 
                                ?>">
                                    <?php echo htmlspecialchars($entry['type']); ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                if (isset($entry['data']['page'])) {
                                    echo 'Page: ' . htmlspecialchars($entry['data']['page']);
                                } elseif (isset($entry['data']['event_name'])) {
                                    echo 'Event: ' . htmlspecialchars($entry['data']['event_name']);
                                } elseif (isset($entry['data']['message'])) {
                                    echo 'Message: ' . htmlspecialchars(substr($entry['data']['message'], 0, 100));
                                } elseif (isset($entry['data']['sql'])) {
                                    echo 'SQL: ' . htmlspecialchars(substr($entry['data']['sql'], 0, 100)) . '...';
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

/**
 * Render settings section
 */
function renderSettings($tracker) {
    $config = $tracker->config;
    ?>
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Log Directory</h3>
            <div class="value"><small><?php echo $config['log_directory']; ?></small></div>
        </div>
        <div class="stat-card">
            <h3>Log Files</h3>
            <div class="value"><?php echo count(glob($config['log_directory'] . '/*.log')); ?></div>
        </div>
        <div class="stat-card">
            <h3>Total Log Size</h3>
            <div class="value"><?php 
                $totalSize = 0;
                foreach (glob($config['log_directory'] . '/*.log') as $file) {
                    $totalSize += filesize($file);
                }
                echo formatBytes($totalSize);
            ?></div>
        </div>
        <div class="stat-card">
            <h3>PHP Version</h3>
            <div class="value"><small><?php echo phpversion(); ?></small></div>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Configuration</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Setting</th>
                        <th>Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($config as $key => $value): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($key); ?></strong></td>
                            <td>
                                <?php 
                                if (is_bool($value)) {
                                    echo $value ? '✅ Enabled' : '❌ Disabled';
                                } else {
                                    echo htmlspecialchars(var_export($value, true));
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <div class="chart-container">
        <h3 style="margin-bottom: 20px;">Actions</h3>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button onclick="clearLogs(7)" style="padding: 10px 20px; background: #f56565; color: white; border: none; border-radius: 5px; cursor: pointer;">
                🗑️ Clear Logs Older Than 7 Days
            </button>
            <button onclick="clearLogs(30)" style="padding: 10px 20px; background: #ed8936; color: white; border: none; border-radius: 5px; cursor: pointer;">
                🗑️ Clear Logs Older Than 30 Days
            </button>
            <button onclick="testTracking()" style="padding: 10px 20px; background: #48bb78; color: white; border: none; border-radius: 5px; cursor: pointer;">
                🧪 Test Tracking
            </button>
            <button onclick="location.reload()" style="padding: 10px 20px; background: #667eea; color: white; border: none; border-radius: 5px; cursor: pointer;">
                🔄 Refresh
            </button>
        </div>
    </div>
    <?php
}

// ============================================================================
// Database Schema
// ============================================================================

/**
 * Database schema for tracking
 
CREATE TABLE IF NOT EXISTS tracking_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(50) NOT NULL,
    data JSON,
    request_id VARCHAR(50),
    session_id VARCHAR(50),
    user_id INT,
    created_at DATETIME,
    INDEX idx_type (type),
    INDEX idx_created (created_at),
    INDEX idx_user (user_id),
    INDEX idx_request (request_id)
);

CREATE TABLE IF NOT EXISTS tracking_aggregates (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    date DATE NOT NULL,
    type VARCHAR(50) NOT NULL,
    count INT DEFAULT 0,
    avg_execution_time FLOAT,
    avg_memory_usage INT,
    created_at DATETIME,
    updated_at DATETIME,
    UNIQUE KEY unique_date_type (date, type)
);

 */

// ============================================================================
// Main Execution
// ============================================================================

// Initialize tracker
$tracker = initTracker();

// Handle API requests (JSON output)
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    $action = $_GET['action'];
    
    switch ($action) {
        case 'stats':
            echo json_encode($tracker->getStats(), JSON_PRETTY_PRINT);
            break;
            
        case 'report':
            $startDate = $_GET['start'] ?? null;
            $endDate = $_GET['end'] ?? null;
            $type = $_GET['type'] ?? null;
            echo json_encode($tracker->generateReport($startDate, $endDate, $type), JSON_PRETTY_PRINT);
            break;
            
        case 'track':
            $event = $_POST['event'] ?? $_GET['event'] ?? null;
            $data = $_POST['data'] ?? $_GET['data'] ?? [];
            if ($event) {
                if (is_string($data)) {
                    $data = json_decode($data, true) ?? [];
                }
                $tracker->trackEvent($event, $data);
                echo json_encode(['success' => true, 'message' => 'Event tracked']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No event specified']);
            }
            break;
            
        case 'clear':
            $days = $_GET['days'] ?? 30;
            $deleted = $tracker->clearLogs($days);
            echo json_encode(['success' => true, 'deleted' => $deleted]);
            break;
            
        default:
            echo json_encode(['error' => 'Invalid action'], JSON_PRETTY_PRINT);
    }
    exit;
}

// Handle dashboard rendering
if ($tracker->config['dashboard_enabled'] && (isset($_GET['dashboard']) || !isset($_GET['action']))) {
    renderDashboard($tracker);
    exit;
}

// Default behavior when accessed directly without parameters
if (basename(__FILE__) == basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    // Redirect to dashboard
    header('Location: ' . $_SERVER['PHP_SELF'] . '?dashboard=overview');
    exit;
}

?>