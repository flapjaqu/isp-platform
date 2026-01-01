<?php
/**
 * Email Manager Class
 * Handles Postfix/Dovecot email server management
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class EmailManager {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Get all email domains
     */
    public function getEmailDomains() {
        $sql = "SELECT ed.*, cp.first_name, cp.last_name, cp.company_name 
                FROM email_domains ed 
                LEFT JOIN customer_profiles cp ON ed.customer_id = cp.id 
                ORDER BY ed.domain";
        return $this->db->fetchAll($sql);
    }
    
    /**
     * Get email domain by ID
     */
    public function getEmailDomain($id) {
        $sql = "SELECT ed.*, cp.first_name, cp.last_name, cp.company_name 
                FROM email_domains ed 
                LEFT JOIN customer_profiles cp ON ed.customer_id = cp.id 
                WHERE ed.id = ?";
        return $this->db->fetch($sql, [$id]);
    }
    
    /**
     * Get email accounts for a domain
     */
    public function getEmailAccounts($domainId = null) {
        $sql = "SELECT ea.*, ed.domain 
                FROM email_accounts ea 
                JOIN email_domains ed ON ea.domain_id = ed.id";
        $params = [];
        
        if ($domainId) {
            $sql .= " WHERE ea.domain_id = ?";
            $params[] = $domainId;
        }
        
        $sql .= " ORDER BY ea.email";
        return $this->db->fetchAll($sql, $params);
    }
    
    /**
     * Create new email domain
     */
    public function createEmailDomain($data) {
        $domainData = [
            'domain' => $data['domain'],
            'customer_id' => $data['customer_id'],
            'server_id' => $data['server_id'] ?? 1,
            'quota_gb' => $data['quota_gb'] ?? 10,
            'max_accounts' => $data['max_accounts'] ?? 50,
            'status' => 'active'
        ];
        
        $this->db->beginTransaction();
        try {
            $domainId = $this->db->insert('email_domains', $domainData);
            
            // Create Postfix configuration
            $this->addDomainToPostfix($domainData['domain']);
            
            // Create Dovecot configuration
            $this->addDomainToDovecot($domainData['domain']);
            
            // Create mail directory
            $this->createMailDirectory($domainData['domain']);
            
            // Reload services
            $this->reloadEmailServices();
            
            $this->db->commit();
            
            return $domainId;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Update email domain
     */
    public function updateEmailDomain($id, $data) {
        $domain = $this->getEmailDomain($id);
        if (!$domain) {
            throw new Exception('Email domain not found');
        }
        
        $updateData = [];
        
        if (isset($data['quota_gb'])) {
            $updateData['quota_gb'] = $data['quota_gb'];
        }
        
        if (isset($data['max_accounts'])) {
            $updateData['max_accounts'] = $data['max_accounts'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        $this->db->update('email_domains', $updateData, 'id = ?', [$id]);
        
        return true;
    }
    
    /**
     * Delete email domain
     */
    public function deleteEmailDomain($id) {
        $domain = $this->getEmailDomain($id);
        if (!$domain) {
            throw new Exception('Email domain not found');
        }
        
        $this->db->beginTransaction();
        try {
            // Remove from Postfix
            $this->removeDomainFromPostfix($domain['domain']);
            
            // Remove from Dovecot
            $this->removeDomainFromDovecot($domain['domain']);
            
            // Remove mail directory
            $this->removeMailDirectory($domain['domain']);
            
            // Delete from database (cascades to accounts)
            $this->db->delete('email_domains', 'id = ?', [$id]);
            
            // Reload services
            $this->reloadEmailServices();
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Create email account
     */
    public function createEmailAccount($data) {
        // Check if account already exists
        $existing = $this->db->fetch(
            'SELECT id FROM email_accounts WHERE email = ? AND domain_id = ?',
            [$data['email'], $data['domain_id']]
        );
        
        if ($existing) {
            throw new Exception('Email account already exists');
        }
        
        $accountData = [
            'domain_id' => $data['domain_id'],
            'email' => $data['email'],
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            'quota_mb' => $data['quota_mb'] ?? 1024,
            'forward_to' => $data['forward_to'] ?? null,
            'auto_responder' => $data['auto_responder'] ?? null,
            'status' => 'active'
        ];
        
        $this->db->beginTransaction();
        try {
            $accountId = $this->db->insert('email_accounts', $accountData);
            
            // Create system mail account
            $domain = $this->getEmailDomain($data['domain_id']);
            $this->createSystemMailAccount($domain['domain'], $data['email'], $data['password']);
            
            // Reload services
            $this->reloadEmailServices();
            
            $this->db->commit();
            
            return $accountId;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Update email account
     */
    public function updateEmailAccount($id, $data) {
        $account = $this->db->fetch('SELECT * FROM email_accounts WHERE id = ?', [$id]);
        if (!$account) {
            throw new Exception('Email account not found');
        }
        
        $updateData = [];
        
        if (isset($data['password'])) {
            $updateData['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        if (isset($data['quota_mb'])) {
            $updateData['quota_mb'] = $data['quota_mb'];
        }
        
        if (isset($data['forward_to'])) {
            $updateData['forward_to'] = $data['forward_to'];
        }
        
        if (isset($data['auto_responder'])) {
            $updateData['auto_responder'] = $data['auto_responder'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        $this->db->update('email_accounts', $updateData, 'id = ?', [$id]);
        
        // Update system account if password changed
        if (isset($data['password'])) {
            $domain = $this->getEmailDomain($account['domain_id']);
            $this->updateSystemMailAccount($domain['domain'], $account['email'], $data['password']);
        }
        
        return true;
    }
    
    /**
     * Delete email account
     */
    public function deleteEmailAccount($id) {
        $account = $this->db->fetch(
            'SELECT ea.*, ed.domain FROM email_accounts ea 
             JOIN email_domains ed ON ea.domain_id = ed.id 
             WHERE ea.id = ?', 
            [$id]
        );
        
        if (!$account) {
            throw new Exception('Email account not found');
        }
        
        $this->db->beginTransaction();
        try {
            // Remove system mail account
            $this->removeSystemMailAccount($account['domain'], $account['email']);
            
            // Delete from database
            $this->db->delete('email_accounts', 'id = ?', [$id]);
            
            // Reload services
            $this->reloadEmailServices();
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Get email service status
     */
    public function getEmailServiceStatus() {
        $postfix = shell_exec('systemctl is-active postfix 2>/dev/null');
        $dovecot = shell_exec('systemctl is-active dovecot 2>/dev/null');
        
        return [
            'postfix' => [
                'status' => trim($postfix),
                'active' => trim($postfix) === 'active'
            ],
            'dovecot' => [
                'status' => trim($dovecot),
                'active' => trim($dovecot) === 'active'
            ]
        ];
    }
    
    /**
     * Restart email services
     */
    public function restartEmailServices() {
        $postfix = shell_exec('systemctl restart postfix 2>&1');
        $dovecot = shell_exec('systemctl restart dovecot 2>&1');
        
        return [
            'postfix' => [
                'success' => strpos($postfix, 'error') === false,
                'message' => $postfix ?: 'Postfix restarted successfully'
            ],
            'dovecot' => [
                'success' => strpos($dovecot, 'error') === false,
                'message' => $dovecot ?: 'Dovecot restarted successfully'
            ]
        ];
    }
    
    /**
     * Get mail queue status
     */
    public function getMailQueueStatus() {
        $output = shell_exec('postqueue -p');
        $lines = explode("\n", $output);
        $count = 0;
        
        foreach ($lines as $line) {
            if (preg_match('/^[A-F0-9]+\*\s+/', $line)) {
                $count++;
            }
        }
        
        return [
            'count' => $count,
            'status' => $count > 0 ? 'Messages in queue' : 'Queue empty'
        ];
    }
    
    /**
     * Private helper methods
     */
    private function addDomainToPostfix($domain) {
        $virtualFile = '/etc/postfix/virtual';
        $entry = "@{$domain}\t{$domain}\n";
        file_put_contents($virtualFile, $entry, FILE_APPEND | LOCK_EX);
        shell_exec('postmap /etc/postfix/virtual');
    }
    
    private function removeDomainFromPostfix($domain) {
        $virtualFile = '/etc/postfix/virtual';
        if (file_exists($virtualFile)) {
            $content = file_get_contents($virtualFile);
            $content = preg_replace("/^@{$domain}\s+.*$/m", '', $content);
            file_put_contents($virtualFile, $content);
            shell_exec('postmap /etc/postfix/virtual');
        }
    }
    
    private function addDomainToDovecot($domain) {
        $configFile = '/etc/dovecot/conf.d/10-mail.conf';
        $mailLocation = "mail_location = maildir:/var/mail/vhosts/{$domain}/%n";
        
        // Append to configuration if not already present
        $currentContent = file_exists($configFile) ? file_get_contents($configFile) : '';
        if (strpos($currentContent, $domain) === false) {
            file_put_contents($configFile, "\n# {$domain}\n{$mailLocation}\n", FILE_APPEND);
        }
    }
    
    private function removeDomainFromDovecot($domain) {
        $configFile = '/etc/dovecot/conf.d/10-mail.conf';
        if (file_exists($configFile)) {
            $content = file_get_contents($configFile);
            $content = preg_replace("/# {$domain}\nmail_location = maildir:\/var\/mail\/vhosts\/{$domain}\/%n\n/", '', $content);
            file_put_contents($configFile, $content);
        }
    }
    
    private function createMailDirectory($domain) {
        $mailDir = "/var/mail/vhosts/{$domain}";
        if (!is_dir($mailDir)) {
            mkdir($mailDir, 0755, true);
            chown($mailDir, 'vmail');
            chgrp($mailDir, 'vmail');
        }
    }
    
    private function removeMailDirectory($domain) {
        $mailDir = "/var/mail/vhosts/{$domain}";
        if (is_dir($mailDir)) {
            shell_exec("rm -rf {$mailDir}");
        }
    }
    
    private function createSystemMailAccount($domain, $email, $password) {
        $username = explode('@', $email)[0];
        $user = "{$username}@{$domain}";
        
        // Create system user
        $homeDir = "/var/mail/vhosts/{$domain}/{$username}";
        shell_exec("useradd -m -d {$homeDir} -s /bin/bash {$user}");
        
        // Set password
        shell_exec("echo '{$user}:{$password}' | chpasswd");
        
        // Set ownership
        chown($homeDir, $user);
        chgrp($homeDir, $user);
        chmod($homeDir, 0755);
    }
    
    private function updateSystemMailAccount($domain, $email, $password) {
        $username = explode('@', $email)[0];
        $user = "{$username}@{$domain}";
        
        // Update password
        shell_exec("echo '{$user}:{$password}' | chpasswd");
    }
    
    private function removeSystemMailAccount($domain, $email) {
        $username = explode('@', $email)[0];
        $user = "{$username}@{$domain}";
        
        // Remove system user
        shell_exec("userdel -r {$user}");
    }
    
    private function reloadEmailServices() {
        shell_exec('systemctl reload postfix');
        shell_exec('systemctl reload dovecot');
    }
}
?>
