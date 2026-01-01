<?php
/**
 * RADIUS Integration
 * Handles RADIUS authentication and accounting for PPPoE connections
 */

class RadiusIntegration {
    private $config;
    private $auditLog;
    
    // RADIUS server configurations
    private $authServers = [];
    private $acctServers = [];
    
    public function __construct() {
        $this->config = $this->loadConfig();
        $this->auditLog = new AuditLog();
        $this->initializeServers();
    }
    
    /**
     * Load RADIUS configuration
     */
    private function loadConfig(): array {
        return [
            'auth_servers' => [
                [
                    'host' => $_ENV['RADIUS_AUTH_HOST'] ?? '127.0.0.1',
                    'port' => $_ENV['RADIUS_AUTH_PORT'] ?? 1812,
                    'secret' => $_ENV['RADIUS_AUTH_SECRET'] ?? 'shared_secret',
                    'timeout' => 5,
                    'retries' => 3
                ]
            ],
            'acct_servers' => [
                [
                    'host' => $_ENV['RADIUS_ACCT_HOST'] ?? '127.0.0.1',
                    'port' => $_ENV['RADIUS_ACCT_PORT'] ?? 1813,
                    'secret' => $_ENV['RADIUS_ACCT_SECRET'] ?? 'shared_secret',
                    'timeout' => 5,
                    'retries' => 3
                ]
            ],
            'nas_identifier' => $_ENV['RADIUS_NAS_ID'] ?? 'isp-platform',
            'nas_ip_address' => $_ENV['RADIUS_NAS_IP'] ?? '127.0.0.1',
            'default_attributes' => [
                'Session-Timeout' => 86400, // 24 hours
                'Idle-Timeout' => 600, // 10 minutes
                'Framed-Protocol' => 'PPP',
                'Service-Type' => 'Framed-User'
            ]
        ];
    }
    
    /**
     * Initialize RADIUS server connections
     */
    private function initializeServers(): void {
        foreach ($this->config['auth_servers'] as $server) {
            $this->authServers[] = $server;
        }
        
        foreach ($this->config['acct_servers'] as $server) {
            $this->acctServers[] = $server;
        }
    }
    
    /**
     * Create or update RADIUS user
     */
    public function createOrUpdateUser(int $serviceId, string $username, string $password, array $attributes = []): array {
        try {
            // Validate inputs
            if (empty($username) || empty($password)) {
                throw new InvalidArgumentException('Username and password are required');
            }
            
            // Get service details
            $service = $this->getService($serviceId);
            if (!$service) {
                throw new InvalidArgumentException("Service not found: {$serviceId}");
            }
            
            // Get plan details for rate limiting
            $plan = $this->getPlan($service['plan_id']);
            
            // Prepare RADIUS attributes
            $radiusAttributes = array_merge(
                $this->config['default_attributes'],
                $attributes,
                $this->getPlanAttributes($plan)
            );
            
            // Create or update user in RADIUS database
            $result = $this->updateRadiusUser($username, $password, $radiusAttributes);
            
            if ($result['success']) {
                // Store configuration in service_configurations
                $this->storeServiceConfiguration($serviceId, 'radius', [
                    'username' => $username,
                    'attributes' => $radiusAttributes,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                
                // Log the action
                $this->auditLog->log(
                    'CREATE',
                    'radius_user',
                    $username,
                    "RADIUS user created/updated for service {$serviceId}",
                    [
                        'service_id' => $serviceId,
                        'plan_id' => $service['plan_id']
                    ]
                );
                
                log_message('INFO', 'RADIUS user created/updated', [
                    'service_id' => $serviceId,
                    'username' => $username,
                    'plan' => $plan['name'] ?? 'Unknown'
                ]);
            }
            
            return $result;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to create/update RADIUS user: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Suspend RADIUS user
     */
    public function suspendUser(int $serviceId, string $reason = 'Non-payment'): array {
        try {
            $config = $this->getServiceConfiguration($serviceId, 'radius');
            if (!$config) {
                throw new InvalidArgumentException("RADIUS configuration not found for service {$serviceId}");
            }
            
            $username = $config['username'];
            
            // Set password to random value to disable access
            $disabledPassword = bin2hex(random_bytes(32));
            
            // Update user with disabled attributes
            $result = $this->updateRadiusUser($username, $disabledPassword, [
                'Service-Type' => 'Reject-User',
                'Reply-Message' => "Account suspended: {$reason}"
            ]);
            
            if ($result['success']) {
                // Update configuration
                $this->storeServiceConfiguration($serviceId, 'radius', [
                    'username' => $username,
                    'status' => 'suspended',
                    'suspended_at' => date('Y-m-d H:i:s'),
                    'suspension_reason' => $reason
                ]);
                
                // Log the action
                $this->auditLog->log(
                    'UPDATE',
                    'radius_user',
                    $username,
                    "RADIUS user suspended: {$reason}",
                    ['service_id' => $serviceId]
                );
                
                log_message('INFO', 'RADIUS user suspended', [
                    'service_id' => $serviceId,
                    'username' => $username,
                    'reason' => $reason
                ]);
            }
            
            return $result;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to suspend RADIUS user: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Resume suspended RADIUS user
     */
    public function resumeUser(int $serviceId, string $newPassword = null): array {
        try {
            $config = $this->getServiceConfiguration($serviceId, 'radius');
            if (!$config) {
                throw new InvalidArgumentException("RADIUS configuration not found for service {$serviceId}");
            }
            
            $username = $config['username'];
            
            // Get service and plan details
            $service = $this->getService($serviceId);
            $plan = $this->getPlan($service['plan_id']);
            
            // Prepare attributes for reactivation
            $radiusAttributes = array_merge(
                $this->config['default_attributes'],
                $this->getPlanAttributes($plan)
            );
            
            // Use provided password or generate new one
            $password = $newPassword ?: $this->generatePassword();
            
            // Update user with restored attributes
            $result = $this->updateRadiusUser($username, $password, $radiusAttributes);
            
            if ($result['success']) {
                // Update configuration
                $this->storeServiceConfiguration($serviceId, 'radius', [
                    'username' => $username,
                    'status' => 'active',
                    'resumed_at' => date('Y-m-d H:i:s'),
                    'attributes' => $radiusAttributes
                ]);
                
                // Log the action
                $this->auditLog->log(
                    'UPDATE',
                    'radius_user',
                    $username,
                    "RADIUS user resumed",
                    ['service_id' => $serviceId]
                );
                
                log_message('INFO', 'RADIUS user resumed', [
                    'service_id' => $serviceId,
                    'username' => $username
                ]);
                
                $result['password'] = $password;
            }
            
            return $result;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to resume RADIUS user: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Delete RADIUS user
     */
    public function deleteUser(int $serviceId): array {
        try {
            $config = $this->getServiceConfiguration($serviceId, 'radius');
            if (!$config) {
                throw new InvalidArgumentException("RADIUS configuration not found for service {$serviceId}");
            }
            
            $username = $config['username'];
            
            // Delete user from RADIUS database
            $result = $this->deleteRadiusUser($username);
            
            if ($result['success']) {
                // Remove configuration
                $this->deleteServiceConfiguration($serviceId, 'radius');
                
                // Log the action
                $this->auditLog->log(
                    'DELETE',
                    'radius_user',
                    $username,
                    "RADIUS user deleted",
                    ['service_id' => $serviceId]
                );
                
                log_message('INFO', 'RADIUS user deleted', [
                    'service_id' => $serviceId,
                    'username' => $username
                ]);
            }
            
            return $result;
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to delete RADIUS user: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Send accounting start
     */
    public function sendAccountingStart(string $username, string $session_id, string $ip_address, array $additional_attrs = []): bool {
        try {
            $attributes = array_merge([
                'Acct-Status-Type' => 'Start',
                'Acct-Session-Id' => $session_id,
                'User-Name' => $username,
                'Framed-IP-Address' => $ip_address,
                'NAS-IP-Address' => $this->config['nas_ip_address'],
                'NAS-Identifier' => $this->config['nas_identifier'],
                'Acct-Authentic' => 'RADIUS',
                'Acct-Delay-Time' => 0,
                'Timestamp' => time()
            ], $additional_attrs);
            
            return $this->sendAccountingPacket($attributes);
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to send accounting start: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Send accounting stop
     */
    public function sendAccountingStop(string $username, string $session_id, string $ip_address, int $session_time, int $input_octets, int $output_octets, array $additional_attrs = []): bool {
        try {
            $attributes = array_merge([
                'Acct-Status-Type' => 'Stop',
                'Acct-Session-Id' => $session_id,
                'User-Name' => $username,
                'Framed-IP-Address' => $ip_address,
                'NAS-IP-Address' => $this->config['nas_ip_address'],
                'NAS-Identifier' => $this->config['nas_identifier'],
                'Acct-Authentic' => 'RADIUS',
                'Acct-Delay-Time' => 0,
                'Acct-Session-Time' => $session_time,
                'Acct-Input-Octets' => $input_octets,
                'Acct-Output-Octets' => $output_octets,
                'Acct-Terminate-Cause' => 'User-Request',
                'Timestamp' => time()
            ], $additional_attrs);
            
            return $this->sendAccountingPacket($attributes);
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to send accounting stop: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Send accounting update
     */
    public function sendAccountingUpdate(string $username, string $session_id, string $ip_address, int $session_time, int $input_octets, int $output_octets, array $additional_attrs = []): bool {
        try {
            $attributes = array_merge([
                'Acct-Status-Type' => 'Interim-Update',
                'Acct-Session-Id' => $session_id,
                'User-Name' => $username,
                'Framed-IP-Address' => $ip_address,
                'NAS-IP-Address' => $this->config['nas_ip_address'],
                'NAS-Identifier' => $this->config['nas_identifier'],
                'Acct-Authentic' => 'RADIUS',
                'Acct-Delay-Time' => 0,
                'Acct-Session-Time' => $session_time,
                'Acct-Input-Octets' => $input_octets,
                'Acct-Output-Octets' => $output_octets,
                'Timestamp' => time()
            ], $additional_attrs);
            
            return $this->sendAccountingPacket($attributes);
            
        } catch (Exception $e) {
            log_message('ERROR', 'Failed to send accounting update: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get plan-specific RADIUS attributes
     */
    private function getPlanAttributes(?array $plan): array {
        if (!$plan) {
            return [];
        }
        
        $attributes = [];
        
        // Rate limiting based on plan
        if (!empty($plan['speed_up']) && !empty($plan['speed_down'])) {
            $attributes['WISPr-Bandwidth-Max-Up'] = $plan['speed_up'] * 1000; // Convert to Kbps
            $attributes['WISPr-Bandwidth-Max-Down'] = $plan['speed_down'] * 1000;
        }
        
        // Data caps if applicable
        if (!empty($plan['data_cap'])) {
            $attributes['ChilliSpot-Max-Total-Octets'] = $plan['data_cap'] * 1024 * 1024; // Convert MB to bytes
        }
        
        // Session timeout based on plan
        if (!empty($plan['session_timeout'])) {
            $attributes['Session-Timeout'] = $plan['session_timeout'];
        }
        
        return $attributes;
    }
    
    /**
     * Update RADIUS user in database
     */
    private function updateRadiusUser(string $username, string $password, array $attributes): array {
        // This is a placeholder implementation
        // In a real implementation, you would:
        // 1. Connect to RADIUS database (e.g., FreeRADIUS with MySQL/PostgreSQL)
        // 2. Update the radcheck table with password
        // 3. Update the radreply table with attributes
        // 4. Update the radgroupcheck/radgroupreply tables if using groups
        
        try {
            $pdo = get_db_connection();
            
            // Update password in radcheck table
            $stmt = $pdo->prepare("
                INSERT INTO radcheck (username, attribute, op, value) 
                VALUES (?, 'Cleartext-Password', ':=', ?)
                ON DUPLICATE KEY UPDATE value = VALUES(value)
            ");
            $stmt->execute([$username, $password]);
            
            // Clear existing attributes
            $stmt = $pdo->prepare("
                DELETE FROM radreply WHERE username = ?
            ");
            $stmt->execute([$username]);
            
            // Insert new attributes
            foreach ($attributes as $attr => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO radreply (username, attribute, op, value) 
                    VALUES (?, ?, ':=', ?)
                ");
                $stmt->execute([$username, $attr, $value]);
            }
            
            return ['success' => true];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Delete RADIUS user from database
     */
    private function deleteRadiusUser(string $username): array {
        try {
            $pdo = get_db_connection();
            
            // Delete from radcheck
            $stmt = $pdo->prepare("
                DELETE FROM radcheck WHERE username = ?
            ");
            $stmt->execute([$username]);
            
            // Delete from radreply
            $stmt = $pdo->prepare("
                DELETE FROM radreply WHERE username = ?
            ");
            $stmt->execute([$username]);
            
            return ['success' => true];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Send accounting packet to RADIUS server
     */
    private function sendAccountingPacket(array $attributes): bool {
        // This is a placeholder implementation
        // In a real implementation, you would use a RADIUS client library
        // like the PHP PECL radius extension or an external tool
        
        log_message('INFO', 'Sending RADIUS accounting packet', [
            'attributes' => $attributes
        ]);
        
        // Simulate successful packet send
        return true;
    }
    
    /**
     * Generate secure password
     */
    private function generatePassword(int $length = 12): string {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        return substr(str_shuffle($chars), 0, $length);
    }
    
    /**
     * Get service details
     */
    private function getService(int $serviceId): ?array {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
        $stmt->execute([$serviceId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get plan details
     */
    private function getPlan(int $planId): ?array {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare("SELECT * FROM plans WHERE id = ?");
        $stmt->execute([$planId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Store service configuration
     */
    private function storeServiceConfiguration(int $serviceId, string $configType, array $data): void {
        $pdo = get_db_connection();
        
        foreach ($data as $key => $value) {
            $stmt = $pdo->prepare("
                INSERT INTO service_configurations (service_id, config_type, config_key, config_value)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = NOW()
            ");
            $stmt->execute([$serviceId, $configType, $key, json_encode($value)]);
        }
    }
    
    /**
     * Get service configuration
     */
    private function getServiceConfiguration(int $serviceId, string $configType): ?array {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare("
            SELECT config_key, config_value 
            FROM service_configurations 
            WHERE service_id = ? AND config_type = ?
        ");
        $stmt->execute([$serviceId, $configType]);
        
        $config = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $config[$row['config_key']] = json_decode($row['config_value'], true);
        }
        
        return empty($config) ? null : $config;
    }
    
    /**
     * Delete service configuration
     */
    private function deleteServiceConfiguration(int $serviceId, string $configType): void {
        $pdo = get_db_connection();
        $stmt = $pdo->prepare("
            DELETE FROM service_configurations 
            WHERE service_id = ? AND config_type = ?
        ");
        $stmt->execute([$serviceId, $configType]);
    }
}
