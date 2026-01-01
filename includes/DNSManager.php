<?php
/**
 * DNS Manager Class
 * Handles BIND zone and record management
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class DNSManager {
    private $db;
    private $zonesPath;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->zonesPath = DNS_ZONE_PATH;
    }
    
    /**
     * Get all DNS zones
     */
    public function getDNSZones() {
        $sql = "SELECT dz.*, cp.first_name, cp.last_name, cp.company_name 
                FROM dns_zones dz 
                LEFT JOIN customer_profiles cp ON dz.customer_id = cp.id 
                ORDER BY dz.domain";
        return $this->db->fetchAll($sql);
    }
    
    /**
     * Get DNS zone by ID
     */
    public function getDNSZone($id) {
        $sql = "SELECT dz.*, cp.first_name, cp.last_name, cp.company_name 
                FROM dns_zones dz 
                LEFT JOIN customer_profiles cp ON dz.customer_id = cp.id 
                WHERE dz.id = ?";
        return $this->db->fetch($sql, [$id]);
    }
    
    /**
     * Get DNS records for a zone
     */
    public function getDNSRecords($zoneId) {
        $sql = "SELECT * FROM dns_records WHERE zone_id = ? ORDER BY name, type";
        return $this->db->fetchAll($sql, [$zoneId]);
    }
    
    /**
     * Create new DNS zone
     */
    public function createDNSZone($data) {
        $zoneData = [
            'domain' => $data['domain'],
            'customer_id' => $data['customer_id'],
            'server_id' => $data['server_id'] ?? 1,
            'nameserver1' => $data['nameserver1'] ?? 'ns1.' . $data['domain'],
            'nameserver2' => $data['nameserver2'] ?? 'ns2.' . $data['domain'],
            'email_admin' => $data['email_admin'] ?? 'admin@' . $data['domain'],
            'refresh' => $data['refresh'] ?? 3600,
            'retry' => $data['retry'] ?? 1800,
            'expire' => $data['expire'] ?? 604800,
            'ttl' => $data['ttl'] ?? 86400,
            'status' => 'active'
        ];
        
        $this->db->beginTransaction();
        try {
            $zoneId = $this->db->insert('dns_zones', $zoneData);
            
            // Create zone file
            $this->createZoneFile($zoneData);
            
            // Add zone to BIND configuration
            $this->addZoneToConfig($zoneData['domain']);
            
            // Create default records
            $this->createDefaultRecords($zoneId, $zoneData['domain']);
            
            // Reload BIND
            $this->reloadBIND();
            
            $this->db->commit();
            
            return $zoneId;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Update DNS zone
     */
    public function updateDNSZone($id, $data) {
        $zone = $this->getDNSZone($id);
        if (!$zone) {
            throw new Exception('DNS zone not found');
        }
        
        $updateData = [];
        
        if (isset($data['nameserver1'])) {
            $updateData['nameserver1'] = $data['nameserver1'];
        }
        
        if (isset($data['nameserver2'])) {
            $updateData['nameserver2'] = $data['nameserver2'];
        }
        
        if (isset($data['email_admin'])) {
            $updateData['email_admin'] = $data['email_admin'];
        }
        
        if (isset($data['refresh'])) {
            $updateData['refresh'] = $data['refresh'];
        }
        
        if (isset($data['retry'])) {
            $updateData['retry'] = $data['retry'];
        }
        
        if (isset($data['expire'])) {
            $updateData['expire'] = $data['expire'];
        }
        
        if (isset($data['ttl'])) {
            $updateData['ttl'] = $data['ttl'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        $this->db->beginTransaction();
        try {
            $this->db->update('dns_zones', $updateData, 'id = ?', [$id]);
            
            $updatedZone = array_merge($zone, $updateData);
            
            // Update zone file
            $this->createZoneFile($updatedZone);
            
            // Reload BIND
            $this->reloadBIND();
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Delete DNS zone
     */
    public function deleteDNSZone($id) {
        $zone = $this->getDNSZone($id);
        if (!$zone) {
            throw new Exception('DNS zone not found');
        }
        
        $this->db->beginTransaction();
        try {
            // Remove zone from BIND configuration
            $this->removeZoneFromConfig($zone['domain']);
            
            // Delete zone file
            $zoneFile = $this->zonesPath . '/' . $zone['domain'] . '.zone';
            if (file_exists($zoneFile)) {
                unlink($zoneFile);
            }
            
            // Delete from database (cascades to records)
            $this->db->delete('dns_zones', 'id = ?', [$id]);
            
            // Reload BIND
            $this->reloadBIND();
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Create DNS record
     */
    public function createDNSRecord($data) {
        $recordData = [
            'zone_id' => $data['zone_id'],
            'name' => $data['name'],
            'type' => $data['type'],
            'content' => $data['content'],
            'ttl' => $data['ttl'] ?? 3600,
            'priority' => $data['priority'] ?? null
        ];
        
        $recordId = $this->db->insert('dns_records', $recordData);
        
        // Update zone file
        $this->updateZoneFile($data['zone_id']);
        
        return $recordId;
    }
    
    /**
     * Update DNS record
     */
    public function updateDNSRecord($id, $data) {
        $updateData = [];
        
        if (isset($data['name'])) {
            $updateData['name'] = $data['name'];
        }
        
        if (isset($data['type'])) {
            $updateData['type'] = $data['type'];
        }
        
        if (isset($data['content'])) {
            $updateData['content'] = $data['content'];
        }
        
        if (isset($data['ttl'])) {
            $updateData['ttl'] = $data['ttl'];
        }
        
        if (isset($data['priority'])) {
            $updateData['priority'] = $data['priority'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        $this->db->update('dns_records', $updateData, 'id = ?', [$id]);
        
        // Get zone_id to update zone file
        $record = $this->db->fetch('SELECT zone_id FROM dns_records WHERE id = ?', [$id]);
        if ($record) {
            $this->updateZoneFile($record['zone_id']);
        }
        
        return true;
    }
    
    /**
     * Delete DNS record
     */
    public function deleteDNSRecord($id) {
        $record = $this->db->fetch('SELECT zone_id FROM dns_records WHERE id = ?', [$id]);
        if (!$record) {
            throw new Exception('DNS record not found');
        }
        
        $this->db->delete('dns_records', 'id = ?', [$id]);
        
        // Update zone file
        $this->updateZoneFile($record['zone_id']);
        
        return true;
    }
    
    /**
     * Get BIND status
     */
    public function getBINDStatus() {
        $status = shell_exec('systemctl is-active named 2>/dev/null');
        $version = shell_exec('named -v 2>/dev/null');
        
        return [
            'status' => trim($status),
            'active' => trim($status) === 'active',
            'version' => trim($version) ?: 'Unknown'
        ];
    }
    
    /**
     * Restart BIND
     */
    public function restartBIND() {
        $result = shell_exec('systemctl restart named 2>&1');
        
        return [
            'success' => strpos($result, 'error') === false,
            'message' => $result ?: 'BIND restarted successfully'
        ];
    }
    
    /**
     * Private helper methods
     */
    private function createZoneFile($zone) {
        $zoneFile = $this->zonesPath . '/' . $zone['domain'] . '.zone';
        $serial = date('Ymd') . '01'; // YYYYMMDDNN
        
        $content = <<<ZONE
\$TTL {$zone['ttl']}
@   IN  SOA {$zone['nameserver1']}. {$zone['email_admin']}. (
        {$serial}  ; Serial
        {$zone['refresh']}  ; Refresh
        {$zone['retry']}   ; Retry
        {$zone['expire']}  ; Expire
        {$zone['ttl']} ) ; Minimum TTL

; Name servers
@       IN  NS  {$zone['nameserver1']}.
@       IN  NS  {$zone['nameserver2']}.

; A records
@       IN  A   127.0.0.1
www     IN  A   127.0.0.1
mail    IN  A   127.0.0.1

; MX records
@       IN  MX  10  mail.{$zone['domain']}.

ZONE;
        
        file_put_contents($zoneFile, $content);
        chown($zoneFile, 'bind');
        chgrp($zoneFile, 'bind');
        chmod($zoneFile, 0644);
    }
    
    private function updateZoneFile($zoneId) {
        $zone = $this->getDNSZone($zoneId);
        $records = $this->getDNSRecords($zoneId);
        
        $zoneFile = $this->zonesPath . '/' . $zone['domain'] . '.zone';
        $serial = date('Ymd') . '01';
        
        $content = <<<ZONE
\$TTL {$zone['ttl']}
@   IN  SOA {$zone['nameserver1']}. {$zone['email_admin']}. (
        {$serial}  ; Serial
        {$zone['refresh']}  ; Refresh
        {$zone['retry']}   ; Retry
        {$zone['expire']}  ; Expire
        {$zone['ttl']} ) ; Minimum TTL

; Name servers
@       IN  NS  {$zone['nameserver1']}.
@       IN  NS  {$zone['nameserver2']}.

ZONE;
        
        // Add records
        foreach ($records as $record) {
            $name = $record['name'] === '@' ? '@' : $record['name'];
            $priority = $record['priority'] ? " {$record['priority']}" : '';
            
            $content .= "\n{$name}\tIN\t{$record['type']}\t{$priority}{$record['content']}";
        }
        
        file_put_contents($zoneFile, $content);
        chown($zoneFile, 'bind');
        chgrp($zoneFile, 'bind');
        chmod($zoneFile, 0644);
    }
    
    private function createDefaultRecords($zoneId, $domain) {
        $defaultRecords = [
            [
                'zone_id' => $zoneId,
                'name' => '@',
                'type' => 'A',
                'content' => '127.0.0.1',
                'ttl' => 3600
            ],
            [
                'zone_id' => $zoneId,
                'name' => 'www',
                'type' => 'A',
                'content' => '127.0.0.1',
                'ttl' => 3600
            ],
            [
                'zone_id' => $zoneId,
                'name' => '@',
                'type' => 'MX',
                'content' => 'mail.' . $domain . '.',
                'ttl' => 3600,
                'priority' => 10
            ]
        ];
        
        foreach ($defaultRecords as $record) {
            $this->db->insert('dns_records', $record);
        }
    }
    
    private function addZoneToConfig($domain) {
        $configFile = $this->zonesPath . '/control_panel_zones.conf';
        $zoneConfig = <<<CONFIG
zone "{$domain}" {
    type master;
    file "{$this->zonesPath}/{$domain}.zone";
    allow-update { none; };
};

CONFIG;
        
        // Check if zone already exists
        $currentContent = file_exists($configFile) ? file_get_contents($configFile) : '';
        
        if (strpos($currentContent, "zone \"{$domain}\"") === false) {
            file_put_contents($configFile, $zoneConfig, FILE_APPEND | LOCK_EX);
        }
    }
    
    private function removeZoneFromConfig($domain) {
        $configFile = $this->zonesPath . '/control_panel_zones.conf';
        
        if (file_exists($configFile)) {
            $content = file_get_contents($configFile);
            
            // Remove zone configuration
            $pattern = '/zone\s*"' . preg_quote($domain, '/') . '"\s*\{[^}]*\};\s*/';
            $content = preg_replace($pattern, '', $content);
            
            file_put_contents($configFile, $content);
        }
    }
    
    private function reloadBIND() {
        shell_exec('systemctl reload named');
    }
}
?>
