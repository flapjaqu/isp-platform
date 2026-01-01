<?php
/**
 * System Monitor Class
 * Handles system monitoring and metrics collection
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class SystemMonitor {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Get comprehensive system information
     */
    public function getSystemInfo() {
        return [
            'hostname' => $this->getHostname(),
            'uptime' => $this->getUptime(),
            'load_average' => $this->getLoadAverage(),
            'memory' => $this->getMemoryInfo(),
            'cpu' => $this->getCpuInfo(),
            'disk' => $this->getDiskInfo(),
            'network' => $this->getNetworkInfo(),
            'processes' => $this->getProcessCount(),
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * Get system hostname
     */
    private function getHostname() {
        return trim(shell_exec('hostname'));
    }
    
    /**
     * Get system uptime
     */
    private function getUptime() {
        $uptime = trim(shell_exec('cat /proc/uptime'));
        $seconds = floor(explode(' ', $uptime)[0]);
        
        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        
        return [
            'seconds' => $seconds,
            'formatted' => sprintf('%dd %dh %dm', $days, $hours, $minutes)
        ];
    }
    
    /**
     * Get load average
     */
    private function getLoadAverage() {
        $loadAvg = trim(shell_exec('cat /proc/loadavg'));
        $values = explode(' ', $loadAvg);
        
        return [
            '1min' => floatval($values[0]),
            '5min' => floatval($values[1]),
            '15min' => floatval($values[2])
        ];
    }
    
    /**
     * Get memory information
     */
    private function getMemoryInfo() {
        $memInfo = file_get_contents('/proc/meminfo');
        $lines = explode("\n", $memInfo);
        $memory = [];
        
        foreach ($lines as $line) {
            if (preg_match('/^(\w+):\s+(\d+)\s+kB/', $line, $matches)) {
                $memory[$matches[1]] = intval($matches[2]);
            }
        }
        
        $total = $memory['MemTotal'] ?? 0;
        $available = $memory['MemAvailable'] ?? 0;
        $used = $total - $available;
        
        return [
            'total_kb' => $total,
            'total_mb' => round($total / 1024, 2),
            'used_kb' => $used,
            'used_mb' => round($used / 1024, 2),
            'available_kb' => $available,
            'available_mb' => round($available / 1024, 2),
            'usage_percent' => $total > 0 ? round(($used / $total) * 100, 2) : 0
        ];
    }
    
    /**
     * Get CPU information
     */
    private function getCpuInfo() {
        $cpuInfo = file_get_contents('/proc/cpuinfo');
        $lines = explode("\n", $cpuInfo);
        $cores = 0;
        $model = '';
        
        foreach ($lines as $line) {
            if (preg_match('/^processor\s*:\s*(\d+)/', $line, $matches)) {
                $cores++;
            }
            if (preg_match('/^model name\s*:\s*(.+)$/', $line, $matches)) {
                $model = $matches[1];
            }
        }
        
        // Get current CPU usage
        $usage = $this->getCpuUsage();
        
        return [
            'cores' => $cores,
            'model' => $model,
            'usage_percent' => $usage
        ];
    }
    
    /**
     * Get CPU usage percentage
     */
    private function getCpuUsage() {
        $top = shell_exec("top -bn1 | grep 'Cpu(s)' | awk '{print $2}' | cut -d'%' -f1");
        return floatval(trim($top)) ?: 0;
    }
    
    /**
     * Get disk information
     */
    private function getDiskInfo() {
        $df = shell_exec('df -h / | tail -1');
        $parts = preg_split('/\s+/', trim($df));
        
        return [
            'filesystem' => $parts[0] ?? '',
            'size' => $parts[1] ?? '',
            'used' => $parts[2] ?? '',
            'available' => $parts[3] ?? '',
            'usage_percent' => intval($parts[4] ?? 0),
            'mountpoint' => $parts[5] ?? ''
        ];
    }
    
    /**
     * Get network information
     */
    private function getNetworkInfo() {
        $ip = shell_exec("ip -4 addr show | grep -oP '(?<=inet\\s)\\d+(\\.\\d+){3}' | grep -v '127.'");
        $ips = array_filter(explode("\n", trim($ip)));
        
        return [
            'interfaces' => count($ips),
            'ips' => $ips
        ];
    }
    
    /**
     * Get process count
     */
    private function getProcessCount() {
        $ps = shell_exec('ps aux | wc -l');
        return intval(trim($ps)) - 1; // Subtract header line
    }
    
    /**
     * Get service status
     */
    public function getServiceStatus($service) {
        $status = shell_exec("systemctl is-active {$service} 2>/dev/null");
        $active = trim($status) === 'active';
        
        return [
            'name' => $service,
            'status' => trim($status),
            'active' => $active,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * Get multiple service statuses
     */
    public function getMultipleServiceStatus($services) {
        $results = [];
        foreach ($services as $service) {
            $results[] = $this->getServiceStatus($service);
        }
        return $results;
    }
    
    /**
     * Get system processes
     */
    public function getProcesses($limit = 20) {
        $ps = shell_exec("ps aux --sort=-%cpu | head " . ($limit + 1));
        $lines = explode("\n", $ps);
        array_shift($lines); // Remove header
        
        $processes = [];
        foreach ($lines as $line) {
            if (trim($line)) {
                $parts = preg_split('/\s+/', trim($line));
                if (count($parts) >= 11) {
                    $processes[] = [
                        'user' => $parts[0],
                        'pid' => $parts[1],
                        'cpu' => $parts[2],
                        'mem' => $parts[3],
                        'vsz' => $parts[4],
                        'rss' => $parts[5],
                        'tty' => $parts[6],
                        'stat' => $parts[7],
                        'start' => $parts[8],
                        'time' => $parts[9],
                        'command' => implode(' ', array_slice($parts, 10))
                    ];
                }
            }
        }
        
        return $processes;
    }
    
    /**
     * Record system metrics to database
     */
    public function recordMetrics($serverId = 1) {
        $systemInfo = $this->getSystemInfo();
        
        $metrics = [
            [
                'server_id' => $serverId,
                'metric_type' => 'cpu_usage',
                'metric_value' => $systemInfo['cpu']['usage_percent'],
                'unit' => 'percent'
            ],
            [
                'server_id' => $serverId,
                'metric_type' => 'memory_usage',
                'metric_value' => $systemInfo['memory']['usage_percent'],
                'unit' => 'percent'
            ],
            [
                'server_id' => $serverId,
                'metric_type' => 'disk_usage',
                'metric_value' => $systemInfo['disk']['usage_percent'],
                'unit' => 'percent'
            ],
            [
                'server_id' => $serverId,
                'metric_type' => 'load_1min',
                'metric_value' => $systemInfo['load_average']['1min'],
                'unit' => 'load'
            ],
            [
                'server_id' => $serverId,
                'metric_type' => 'process_count',
                'metric_value' => $systemInfo['processes'],
                'unit' => 'count'
            ]
        ];
        
        foreach ($metrics as $metric) {
            $this->db->insert('system_metrics', $metric);
        }
        
        return $metrics;
    }
    
    /**
     * Get historical metrics
     */
    public function getHistoricalMetrics($serverId, $metricType, $hours = 24) {
        $sql = "SELECT metric_value, unit, timestamp 
                FROM system_metrics 
                WHERE server_id = ? AND metric_type = ? 
                AND timestamp >= DATE_SUB(NOW(), INTERVAL ? HOUR)
                ORDER BY timestamp ASC";
        
        return $this->db->fetchAll($sql, [$serverId, $metricType, $hours]);
    }
    
    /**
     * Get system logs
     */
    public function getSystemLogs($limit = 100, $level = null) {
        $sql = "SELECT log_level, component, message, timestamp 
                FROM system_logs";
        $params = [];
        
        if ($level) {
            $sql .= " WHERE log_level = ?";
            $params[] = $level;
        }
        
        $sql .= " ORDER BY timestamp DESC LIMIT ?";
        $params[] = $limit;
        
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Get failed login attempts
     */
    public function getFailedLogins($limit = 20) {
        $sql = "SELECT username, ip_address, user_agent, created_at 
                FROM login_attempts 
                ORDER BY created_at DESC 
                LIMIT ?";
        
        return $this->db->fetchAll($sql, [$limit]);
    }
    
    /**
     * Get network connections
     */
    public function getNetworkConnections() {
        $ss = shell_exec('ss -tuln | grep LISTEN');
        $lines = explode("\n", $ss);
        $connections = [];
        
        foreach ($lines as $line) {
            if (trim($line)) {
                $parts = preg_split('/\s+/', trim($line));
                if (count($parts) >= 5) {
                    $connections[] = [
                        'protocol' => $parts[0],
                        'state' => $parts[1],
                        'local_address' => $parts[4],
                        'process' => $parts[6] ?? ''
                    ];
                }
            }
        }
        
        return $connections;
    }
    
    /**
     * Check system health
     */
    public function getHealthStatus() {
        $systemInfo = $this->getSystemInfo();
        $services = ['apache2', 'mysql', 'named', 'postfix'];
        $serviceStatuses = $this->getMultipleServiceStatus($services);
        
        $issues = [];
        
        // Check CPU usage
        if ($systemInfo['cpu']['usage_percent'] > 90) {
            $issues[] = 'High CPU usage: ' . $systemInfo['cpu']['usage_percent'] . '%';
        }
        
        // Check memory usage
        if ($systemInfo['memory']['usage_percent'] > 90) {
            $issues[] = 'High memory usage: ' . $systemInfo['memory']['usage_percent'] . '%';
        }
        
        // Check disk usage
        if ($systemInfo['disk']['usage_percent'] > 90) {
            $issues[] = 'High disk usage: ' . $systemInfo['disk']['usage_percent'] . '%';
        }
        
        // Check load average
        if ($systemInfo['load_average']['1min'] > $systemInfo['cpu']['cores'] * 2) {
            $issues[] = 'High load average: ' . $systemInfo['load_average']['1min'];
        }
        
        // Check services
        foreach ($serviceStatuses as $service) {
            if (!$service['active']) {
                $issues[] = 'Service down: ' . $service['name'];
            }
        }
        
        return [
            'status' => empty($issues) ? 'healthy' : 'warning',
            'issues' => $issues,
            'system_info' => $systemInfo,
            'services' => $serviceStatuses,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
}
?>
