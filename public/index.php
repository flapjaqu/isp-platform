<?php
/**
 * Main Entry Point
 * Web Hosting Control Panel Frontend
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/SystemMonitor.php';
require_once __DIR__ . '/../includes/VirtualizationManager.php';
require_once __DIR__ . '/../includes/WebServerManager.php';
require_once __DIR__ . '/../includes/DNSManager.php';
require_once __DIR__ . '/../includes/EmailManager.php';

// Initialize authentication
$auth = new Auth();

// Handle AJAX requests
if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    
    try {
        switch ($action) {
            case 'login':
                $username = $_POST['username'] ?? '';
                $password = $_POST['password'] ?? '';
                $result = $auth->login($username, $password);
                echo json_encode($result);
                break;
                
            case 'logout':
                $result = $auth->logout();
                echo json_encode($result);
                break;
                
            case 'system_info':
                $auth->requireAuth();
                $monitor = new SystemMonitor();
                $info = $monitor->getSystemInfo();
                echo json_encode($info);
                break;
                
            case 'service_status':
                $auth->requireAuth();
                $service = $_GET['service'] ?? '';
                if ($service) {
                    $monitor = new SystemMonitor();
                    $status = $monitor->getServiceStatus($service);
                    echo json_encode($status);
                }
                break;
                
            case 'processes':
                $auth->requireAuth();
                $monitor = new SystemMonitor();
                $processes = $monitor->getProcesses();
                echo json_encode($processes);
                break;
                
            case 'health_status':
                $auth->requireAuth();
                $monitor = new SystemMonitor();
                $health = $monitor->getHealthStatus();
                echo json_encode($health);
                break;
                
            case 'list_vms':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $vms = $vmManager->getVirtualMachines();
                echo json_encode(['vms' => $vms]);
                break;
                
            case 'create_vm':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $data = [
                    'name' => $_POST['name'],
                    'hostname' => $_POST['hostname'],
                    'type' => $_POST['type'],
                    'os_template' => $_POST['os_template'],
                    'cpu_cores' => intval($_POST['cpu_cores']),
                    'memory_mb' => intval($_POST['memory_mb']),
                    'disk_gb' => intval($_POST['disk_gb']),
                    'server_id' => 1,
                    'owner_id' => $_SESSION['user_id']
                ];
                
                if ($data['type'] === 'kvm') {
                    $result = $vmManager->createKVMVM($data);
                } else {
                    $result = $vmManager->createLXCContainer($data);
                }
                
                echo json_encode(['success' => true, 'vm_id' => $result]);
                break;
                
            case 'start_vm':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $result = $vmManager->startVM($_POST['id']);
                echo json_encode($result);
                break;
                
            case 'stop_vm':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $result = $vmManager->stopVM($_POST['id']);
                echo json_encode($result);
                break;
                
            case 'restart_vm':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $result = $vmManager->restartVM($_POST['id']);
                echo json_encode($result);
                break;
                
            case 'delete_vm':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $result = $vmManager->deleteVM($_POST['id']);
                echo json_encode($result);
                break;
                
            case 'vm_console':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $result = $vmManager->getConsoleURL($_GET['id']);
                echo json_encode($result);
                break;
                
            case 'list_domains':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $domains = $webManager->getWebDomains();
                echo json_encode(['domains' => $domains]);
                break;
                
            case 'create_domain':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $data = [
                    'domain' => $_POST['domain'],
                    'customer_id' => intval($_POST['customer_id']),
                    'web_server' => $_POST['web_server'],
                    'php_version' => $_POST['php_version'],
                    'ssl_enabled' => isset($_POST['ssl_enabled'])
                ];
                $result = $webManager->createWebDomain($data);
                echo json_encode(['success' => true, 'domain_id' => $result]);
                break;
                
            case 'update_domain':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $data = [
                    'php_version' => $_POST['php_version'],
                    'ssl_enabled' => isset($_POST['ssl_enabled']),
                    'status' => $_POST['status']
                ];
                $result = $webManager->updateWebDomain($_POST['id'], $data);
                echo json_encode(['success' => $result]);
                break;
                
            case 'delete_domain':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $result = $webManager->deleteWebDomain($_POST['id']);
                echo json_encode(['success' => $result]);
                break;
                
            case 'enable_ssl':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $result = $webManager->enableSSL($_POST['id']);
                echo json_encode(['success' => $result]);
                break;
                
            case 'php_versions':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $versions = $webManager->getPHPVersions();
                echo json_encode(['versions' => $versions]);
                break;
                
            case 'restart_webserver':
                $auth->requireAuth();
                $webManager = new WebServerManager();
                $result = $webManager->restartWebServer($_POST['server_type']);
                echo json_encode($result);
                break;
                
            case 'list_dns_zones':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $zones = $dnsManager->getDNSZones();
                echo json_encode(['zones' => $zones]);
                break;
                
            case 'create_dns_zone':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $data = [
                    'domain' => $_POST['domain'],
                    'customer_id' => intval($_POST['customer_id']),
                    'nameserver1' => $_POST['nameserver1'],
                    'nameserver2' => $_POST['nameserver2'],
                    'email_admin' => $_POST['email_admin'],
                    'ttl' => intval($_POST['ttl'])
                ];
                $result = $dnsManager->createDNSZone($data);
                echo json_encode(['success' => true, 'zone_id' => $result]);
                break;
                
            case 'delete_dns_zone':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $result = $dnsManager->deleteDNSZone($_POST['id']);
                echo json_encode(['success' => $result]);
                break;
                
            case 'list_dns_records':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $records = $dnsManager->getDNSRecords($_GET['zone_id']);
                echo json_encode(['records' => $records]);
                break;
                
            case 'create_dns_record':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $data = [
                    'zone_id' => intval($_POST['zone_id']),
                    'name' => $_POST['name'],
                    'type' => $_POST['type'],
                    'content' => $_POST['content'],
                    'ttl' => intval($_POST['ttl']),
                    'priority' => $_POST['priority'] ? intval($_POST['priority']) : null
                ];
                $result = $dnsManager->createDNSRecord($data);
                echo json_encode(['success' => true, 'record_id' => $result]);
                break;
                
            case 'delete_dns_record':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $result = $dnsManager->deleteDNSRecord($_POST['id']);
                echo json_encode(['success' => $result]);
                break;
                
            case 'restart_bind':
                $auth->requireAuth();
                $dnsManager = new DNSManager();
                $result = $dnsManager->restartBIND();
                echo json_encode($result);
                break;
                
            case 'list_email_domains':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $domains = $emailManager->getEmailDomains();
                echo json_encode(['domains' => $domains]);
                break;
                
            case 'create_email_domain':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $data = [
                    'domain' => $_POST['domain'],
                    'customer_id' => intval($_POST['customer_id']),
                    'quota_gb' => intval($_POST['quota_gb']),
                    'max_accounts' => intval($_POST['max_accounts'])
                ];
                $result = $emailManager->createEmailDomain($data);
                echo json_encode(['success' => true, 'domain_id' => $result]);
                break;
                
            case 'delete_email_domain':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $result = $emailManager->deleteEmailDomain($_POST['id']);
                echo json_encode(['success' => $result]);
                break;
                
            case 'list_email_accounts':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $accounts = $emailManager->getEmailAccounts();
                echo json_encode(['accounts' => $accounts]);
                break;
                
            case 'create_email_account':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $data = [
                    'domain_id' => intval($_POST['domain_id']),
                    'email' => $_POST['email'],
                    'password' => $_POST['password'],
                    'quota_mb' => intval($_POST['quota_mb']),
                    'forward_to' => $_POST['forward_to'] ?: null,
                    'auto_responder' => $_POST['auto_responder'] ?: null
                ];
                $result = $emailManager->createEmailAccount($data);
                echo json_encode(['success' => true, 'account_id' => $result]);
                break;
                
            case 'update_email_account':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $data = [
                    'quota_mb' => intval($_POST['quota_mb']),
                    'forward_to' => $_POST['forward_to'] ?: null,
                    'auto_responder' => $_POST['auto_responder'] ?: null,
                    'status' => $_POST['status']
                ];
                
                if (!empty($_POST['password'])) {
                    $data['password'] = $_POST['password'];
                }
                
                $result = $emailManager->updateEmailAccount($_POST['id'], $data);
                echo json_encode(['success' => $result]);
                break;
                
            case 'delete_email_account':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $result = $emailManager->deleteEmailAccount($_POST['id']);
                echo json_encode(['success' => $result]);
                break;
                
            case 'email_service_status':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $status = $emailManager->getEmailServiceStatus();
                $queue = $emailManager->getMailQueueStatus();
                echo json_encode(['postfix' => $status['postfix'], 'dovecot' => $status['dovecot'], 'mail_queue' => $queue]);
                break;
                
            case 'restart_email_services':
                $auth->requireAuth();
                $emailManager = new EmailManager();
                $result = $emailManager->restartEmailServices();
                echo json_encode($result);
                break;
                
            case 'os_templates':
                $auth->requireAuth();
                $vmManager = new VirtualizationManager();
                $templates = $vmManager->getOSTemplates();
                echo json_encode(['templates' => $templates]);
                break;
                
            default:
                echo json_encode(['error' => 'Unknown action']);
        }
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

// Determine if user is logged in
$loggedIn = $auth->isLoggedIn();
$currentUser = $auth->getCurrentUser();
$page = $_GET['page'] ?? 'dashboard';

// Handle logout
if ($page === 'logout') {
    $auth->logout();
    header('Location: index.php');
    exit;
}

// Require authentication for all pages except login
if ($page !== 'login' && !$loggedIn) {
    header('Location: index.php?page=login');
    exit;
}

// Serve appropriate page
switch ($page) {
    case 'login':
        include __DIR__ . '/../templates/login.php';
        break;
        
    case 'dashboard':
        include __DIR__ . '/../templates/dashboard.php';
        break;
        
    case 'servers':
        include __DIR__ . '/../templates/servers.php';
        break;
        
    case 'vms':
        include __DIR__ . '/../templates/vms.php';
        break;
        
    case 'domains':
        include __DIR__ . '/../templates/domains.php';
        break;
        
    case 'dns':
        include __DIR__ . '/../templates/dns.php';
        break;
        
    case 'email':
        include __DIR__ . '/../templates/email.php';
        break;
        
    case 'databases':
        include __DIR__ . '/../templates/databases.php';
        break;
        
    case 'backups':
        include __DIR__ . '/../templates/backups.php';
        break;
        
    case 'security':
        include __DIR__ . '/../templates/security.php';
        break;
        
    case 'logs':
        include __DIR__ . '/../templates/logs.php';
        break;
        
    case 'settings':
        include __DIR__ . '/../templates/settings.php';
        break;
        
    default:
        include __DIR__ . '/../templates/dashboard.php';
        break;
}
?>
