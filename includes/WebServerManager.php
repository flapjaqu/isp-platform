<?php
/**
 * Web Server Manager Class
 * Handles Apache and Nginx virtual host management
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class WebServerManager {
    private $db;
    private $apacheConfigPath;
    private $nginxConfigPath;
    private $webRoot;
    
    public function __construct() {
        $this->db = Database::getInstance();
        $this->apacheConfigPath = '/etc/apache2/sites-available';
        $this->nginxConfigPath = '/etc/nginx/sites-available';
        $this->webRoot = WEB_ROOT;
    }
    
    /**
     * Get all web domains
     */
    public function getWebDomains() {
        $sql = "SELECT wd.*, cp.first_name, cp.last_name, cp.company_name 
                FROM web_domains wd 
                LEFT JOIN customer_profiles cp ON wd.customer_id = cp.id 
                ORDER BY wd.domain";
        return $this->db->fetchAll($sql);
    }
    
    /**
     * Get web domain by ID
     */
    public function getWebDomain($id) {
        $sql = "SELECT wd.*, cp.first_name, cp.last_name, cp.company_name 
                FROM web_domains wd 
                LEFT JOIN customer_profiles cp ON wd.customer_id = cp.id 
                WHERE wd.id = ?";
        return $this->db->fetch($sql, [$id]);
    }
    
    /**
     * Create new web domain
     */
    public function createWebDomain($data) {
        $domainData = [
            'domain' => $data['domain'],
            'customer_id' => $data['customer_id'],
            'server_id' => $data['server_id'] ?? 1,
            'document_root' => $this->generateDocumentRoot($data['domain']),
            'web_server' => $data['web_server'] ?? 'apache',
            'php_version' => $data['php_version'] ?? '8.1',
            'ssl_enabled' => $data['ssl_enabled'] ?? false,
            'status' => 'active'
        ];
        
        $this->db->beginTransaction();
        try {
            $domainId = $this->db->insert('web_domains', $domainData);
            
            // Create document root directory
            $this->createDocumentRoot($domainData['document_root']);
            
            // Create virtual host configuration
            if ($domainData['web_server'] === 'apache') {
                $this->createApacheVHost($domainData);
            } else {
                $this->createNginxVHost($domainData);
            }
            
            // Enable site
            $this->enableSite($domainData['domain'], $domainData['web_server']);
            
            // Reload web server
            $this->reloadWebServer($domainData['web_server']);
            
            $this->db->commit();
            
            return $domainId;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Update web domain
     */
    public function updateWebDomain($id, $data) {
        $domain = $this->getWebDomain($id);
        if (!$domain) {
            throw new Exception('Domain not found');
        }
        
        $updateData = [];
        
        if (isset($data['php_version'])) {
            $updateData['php_version'] = $data['php_version'];
        }
        
        if (isset($data['ssl_enabled'])) {
            $updateData['ssl_enabled'] = $data['ssl_enabled'];
        }
        
        if (isset($data['status'])) {
            $updateData['status'] = $data['status'];
        }
        
        if (empty($updateData)) {
            return true;
        }
        
        $this->db->beginTransaction();
        try {
            $this->db->update('web_domains', $updateData, 'id = ?', [$id]);
            
            // Update virtual host configuration
            if (isset($data['php_version']) || isset($data['ssl_enabled'])) {
                $updatedDomain = array_merge($domain, $updateData);
                
                if ($domain['web_server'] === 'apache') {
                    $this->createApacheVHost($updatedDomain);
                } else {
                    $this->createNginxVHost($updatedDomain);
                }
                
                $this->reloadWebServer($domain['web_server']);
            }
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Delete web domain
     */
    public function deleteWebDomain($id) {
        $domain = $this->getWebDomain($id);
        if (!$domain) {
            throw new Exception('Domain not found');
        }
        
        $this->db->beginTransaction();
        try {
            // Disable site
            $this->disableSite($domain['domain'], $domain['web_server']);
            
            // Delete virtual host configuration
            if ($domain['web_server'] === 'apache') {
                $configFile = "{$this->apacheConfigPath}/{$domain['domain']}.conf";
                if (file_exists($configFile)) {
                    unlink($configFile);
                }
            } else {
                $configFile = "{$this->nginxConfigPath}/{$domain['domain']}";
                if (file_exists($configFile)) {
                    unlink($configFile);
                }
            }
            
            // Remove document root (optional - commented for safety)
            // $this->removeDocumentRoot($domain['document_root']);
            
            // Delete from database
            $this->db->delete('web_domains', 'id = ?', [$id]);
            
            // Reload web server
            $this->reloadWebServer($domain['web_server']);
            
            $this->db->commit();
            
            return true;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Enable SSL for domain
     */
    public function enableSSL($id) {
        $domain = $this->getWebDomain($id);
        if (!$domain) {
            throw new Exception('Domain not found');
        }
        
        // Generate SSL certificate using Let's Encrypt
        $this->generateSSLCertificate($domain['domain']);
        
        // Update domain record
        $this->updateWebDomain($id, ['ssl_enabled' => true]);
        
        return true;
    }
    
    /**
     * Get available PHP versions
     */
    public function getPHPVersions() {
        $versions = [];
        $phpFpmPath = '/etc/php';
        
        if (is_dir($phpFpmPath)) {
            $dirs = scandir($phpFpmPath);
            foreach ($dirs as $dir) {
                if (preg_match('/^\d+\.\d+$/', $dir)) {
                    $versions[] = $dir;
                }
            }
        }
        
        sort($versions);
        return $versions;
    }
    
    /**
     * Get web server status
     */
    public function getWebServerStatus($serverType) {
        $serviceName = $serverType === 'apache' ? 'apache2' : 'nginx';
        $status = shell_exec("systemctl is-active {$serviceName} 2>/dev/null");
        
        return [
            'type' => $serverType,
            'status' => trim($status),
            'active' => trim($status) === 'active'
        ];
    }
    
    /**
     * Restart web server
     */
    public function restartWebServer($serverType) {
        $serviceName = $serverType === 'apache' ? 'apache2' : 'nginx';
        $result = shell_exec("systemctl restart {$serviceName} 2>&1");
        
        return [
            'success' => strpos($result, 'error') === false,
            'message' => $result ?: 'Service restarted successfully'
        ];
    }
    
    /**
     * Private helper methods
     */
    private function generateDocumentRoot($domain) {
        return "{$this->webRoot}/{$domain}";
    }
    
    private function createDocumentRoot($path) {
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
        
        // Create default index.html
        $indexPath = "{$path}/index.html";
        if (!file_exists($indexPath)) {
            $content = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to {$domain}</title>
    <style>
        body { font-family: Arial, sans-serif; text-align: center; margin-top: 50px; }
        h1 { color: #333; }
        p { color: #666; }
    </style>
</head>
<body>
    <h1>Welcome to {$domain}</h1>
    <p>This website is hosted on our control panel.</p>
</body>
</html>
HTML;
            file_put_contents($indexPath, $content);
        }
        
        // Set ownership
        chown($path, 'www-data');
        chgrp($path, 'www-data');
        chmod($path, 0755);
    }
    
    private function createApacheVHost($domain) {
        $config = <<<APACHE
<VirtualHost *:80>
    ServerName {$domain['domain']}
    ServerAdmin admin@{$domain['domain']}
    DocumentRoot {$domain['document_root']}
    
    <Directory {$domain['document_root']}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    
    ErrorLog \${APACHE_LOG_DIR}/{$domain['domain']}_error.log
    CustomLog \${APACHE_LOG_DIR}/{$domain['domain']}_access.log combined
    
APACHE;

        if ($domain['ssl_enabled']) {
            $config .= <<<APACHE

</VirtualHost>

<VirtualHost *:443>
    ServerName {$domain['domain']}
    ServerAdmin admin@{$domain['domain']}
    DocumentRoot {$domain['document_root']}
    
    <Directory {$domain['document_root']}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    
    ErrorLog \${APACHE_LOG_DIR}/{$domain['domain']}_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/{$domain['domain']}_ssl_access.log combined
    
    SSLEngine on
    SSLCertificateFile /etc/ssl/certs/{$domain['domain']}.pem
    SSLCertificateKeyFile /etc/ssl/private/{$domain['domain']}.key
APACHE;
        }
        
        $config .= "\n</VirtualHost>\n";
        
        $configFile = "{$this->apacheConfigPath}/{$domain['domain']}.conf";
        file_put_contents($configFile, $config);
    }
    
    private function createNginxVHost($domain) {
        $config = <<<NGINX
server {
    listen 80;
    server_name {$domain['domain']};
    root {$domain['document_root']};
    index index.php index.html index.htm;
    
    access_log /var/log/nginx/{$domain['domain']}_access.log;
    error_log /var/log/nginx/{$domain['domain']}_error.log;
    
    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php{$domain['php_version']}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        include fastcgi_params;
    }
    
    location ~ /\.ht {
        deny all;
    }
}
NGINX;

        if ($domain['ssl_enabled']) {
            $config .= <<<NGINX

server {
    listen 443 ssl http2;
    server_name {$domain['domain']};
    root {$domain['document_root']};
    index index.php index.html index.htm;
    
    access_log /var/log/nginx/{$domain['domain']}_ssl_access.log;
    error_log /var/log/nginx/{$domain['domain']}_ssl_error.log;
    
    ssl_certificate /etc/ssl/certs/{$domain['domain']}.pem;
    ssl_certificate_key /etc/ssl/private/{$domain['domain']}.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers ECDHE-RSA-AES128-GCM-SHA256:ECDHE-RSA-AES256-GCM-SHA384;
    ssl_prefer_server_ciphers off;
    
    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php{$domain['php_version']}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        include fastcgi_params;
    }
    
    location ~ /\.ht {
        deny all;
    }
}
NGINX;
        }
        
        $configFile = "{$this->nginxConfigPath}/{$domain['domain']}";
        file_put_contents($configFile, $config);
    }
    
    private function enableSite($domain, $serverType) {
        if ($serverType === 'apache') {
            shell_exec("a2ensite {$domain}.conf");
        } else {
            shell_exec("ln -sf {$this->nginxConfigPath}/{$domain} /etc/nginx/sites-enabled/");
        }
    }
    
    private function disableSite($domain, $serverType) {
        if ($serverType === 'apache') {
            shell_exec("a2dissite {$domain}.conf");
        } else {
            $enabledFile = "/etc/nginx/sites-enabled/{$domain}";
            if (file_exists($enabledFile)) {
                unlink($enabledFile);
            }
        }
    }
    
    private function reloadWebServer($serverType) {
        $serviceName = $serverType === 'apache' ? 'apache2' : 'nginx';
        shell_exec("systemctl reload {$serviceName}");
    }
    
    private function generateSSLCertificate($domain) {
        // Use Let's Encrypt to generate SSL certificate
        $command = "certbot --apache -d {$domain} --non-interactive " .
                   "--agree-tos --email admin@{$domain} --redirect";
        shell_exec($command);
    }
    
    private function removeDocumentRoot($path) {
        if (is_dir($path)) {
            // Safety check - only remove if it's a web directory
            if (strpos($path, $this->webRoot) === 0) {
                shell_exec("rm -rf {$path}");
            }
        }
    }
}
?>
