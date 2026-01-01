<?php
/**
 * Virtualization Manager Class
 * Handles KVM/QEMU and LXC virtualization
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

class VirtualizationManager {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Get all virtual machines
     */
    public function getVirtualMachines() {
        $sql = "SELECT vm.*, u.username as owner_username 
                FROM virtual_machines vm 
                LEFT JOIN users u ON vm.owner_id = u.id 
                ORDER BY vm.name";
        return $this->db->fetchAll($sql);
    }
    
    /**
     * Get VM by ID
     */
    public function getVirtualMachine($id) {
        $sql = "SELECT vm.*, u.username as owner_username 
                FROM virtual_machines vm 
                LEFT JOIN users u ON vm.owner_id = u.id 
                WHERE vm.id = ?";
        return $this->db->fetch($sql, [$id]);
    }
    
    /**
     * Create new KVM virtual machine
     */
    public function createKVMVM($data) {
        $vmId = $this->generateVMId();
        
        $vmData = [
            'server_id' => $data['server_id'],
            'name' => $data['name'],
            'hostname' => $data['hostname'],
            'vm_id' => $vmId,
            'os_template' => $data['os_template'],
            'cpu_cores' => $data['cpu_cores'],
            'memory_mb' => $data['memory_mb'],
            'disk_gb' => $data['disk_gb'],
            'status' => 'installing',
            'owner_id' => $data['owner_id']
        ];
        
        $this->db->beginTransaction();
        try {
            $vmId_db = $this->db->insert('virtual_machines', $vmData);
            
            // Create VM disk image
            $diskPath = VM_STORAGE_PATH . "/{$vmId}.qcow2";
            $this->createDiskImage($diskPath, $data['disk_gb']);
            
            // Generate VNC password
            $vncPassword = $this->generateVNCPassword();
            
            // Create libvirt XML configuration
            $xmlConfig = $this->generateKVMXML($vmId, $data, $vncPassword, $diskPath);
            $xmlFile = "/tmp/{$vmId}.xml";
            file_put_contents($xmlFile, $xmlConfig);
            
            // Define and start VM
            shell_exec("virsh define {$xmlFile}");
            shell_exec("virsh start {$vmId}");
            
            // Update VM with VNC info
            $vncPort = $this->getVNCPort($vmId);
            $this->db->update('virtual_machines', [
                'vnc_port' => $vncPort,
                'vnc_password' => $vncPassword,
                'status' => 'running'
            ], 'id = ?', [$vmId_db]);
            
            $this->db->commit();
            
            return $vmId_db;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Create new LXC container
     */
    public function createLXCContainer($data) {
        $containerId = $this->generateContainerId();
        
        $containerData = [
            'server_id' => $data['server_id'],
            'name' => $data['name'],
            'hostname' => $data['hostname'],
            'vm_id' => $containerId,
            'os_template' => $data['os_template'],
            'cpu_cores' => $data['cpu_cores'],
            'memory_mb' => $data['memory_mb'],
            'disk_gb' => $data['disk_gb'],
            'status' => 'installing',
            'owner_id' => $data['owner_id']
        ];
        
        $this->db->beginTransaction();
        try {
            $containerId_db = $this->db->insert('virtual_machines', $containerData);
            
            // Create LXC container
            $templatePath = "/var/lib/lxc/templates/{$data['os_template']}";
            $command = "lxc-create -n {$containerId} -t {$data['os_template']} " .
                      "-- -c {$data['cpu_cores']} -m {$data['memory_mb']}M " .
                      "-- -d {$data['disk_gb']}G";
            
            shell_exec($command);
            
            // Start container
            shell_exec("lxc-start -n {$containerId}");
            
            // Get container IP
            sleep(5); // Wait for network
            $ipAddress = $this->getContainerIP($containerId);
            
            $this->db->update('virtual_machines', [
                'ip_address' => $ipAddress,
                'status' => 'running'
            ], 'id = ?', [$containerId_db]);
            
            $this->db->commit();
            
            return $containerId_db;
        } catch (Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    
    /**
     * Start VM/Container
     */
    public function startVM($id) {
        $vm = $this->getVirtualMachine($id);
        if (!$vm) {
            throw new Exception('Virtual machine not found');
        }
        
        if ($vm['status'] === 'running') {
            return ['success' => false, 'message' => 'VM is already running'];
        }
        
        $result = shell_exec("virsh start {$vm['vm_id']} 2>&1");
        
        if (strpos($result, 'error') === false) {
            $this->db->update('virtual_machines', 
                ['status' => 'running'], 
                'id = ?', 
                [$id]
            );
            return ['success' => true, 'message' => 'VM started successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to start VM: ' . $result];
        }
    }
    
    /**
     * Stop VM/Container
     */
    public function stopVM($id) {
        $vm = $this->getVirtualMachine($id);
        if (!$vm) {
            throw new Exception('Virtual machine not found');
        }
        
        if ($vm['status'] === 'stopped') {
            return ['success' => false, 'message' => 'VM is already stopped'];
        }
        
        $result = shell_exec("virsh shutdown {$vm['vm_id']} 2>&1");
        
        if (strpos($result, 'error') === false) {
            $this->db->update('virtual_machines', 
                ['status' => 'stopped'], 
                'id = ?', 
                [$id]
            );
            return ['success' => true, 'message' => 'VM stopped successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to stop VM: ' . $result];
        }
    }
    
    /**
     * Restart VM/Container
     */
    public function restartVM($id) {
        $vm = $this->getVirtualMachine($id);
        if (!$vm) {
            throw new Exception('Virtual machine not found');
        }
        
        $result = shell_exec("virsh reboot {$vm['vm_id']} 2>&1");
        
        if (strpos($result, 'error') === false) {
            return ['success' => true, 'message' => 'VM restarted successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to restart VM: ' . $result];
        }
    }
    
    /**
     * Delete VM/Container
     */
    public function deleteVM($id) {
        $vm = $this->getVirtualMachine($id);
        if (!$vm) {
            throw new Exception('Virtual machine not found');
        }
        
        // Stop VM first
        if ($vm['status'] === 'running') {
            shell_exec("virsh destroy {$vm['vm_id']}");
        }
        
        // Undefine VM
        shell_exec("virsh undefine {$vm['vm_id']}");
        
        // Remove disk image
        $diskPath = VM_STORAGE_PATH . "/{$vm['vm_id']}.qcow2";
        if (file_exists($diskPath)) {
            unlink($diskPath);
        }
        
        // Remove from database
        $this->db->delete('virtual_machines', 'id = ?', [$id]);
        
        return ['success' => true, 'message' => 'VM deleted successfully'];
    }
    
    /**
     * Get VM statistics
     */
    public function getVMStats($id) {
        $vm = $this->getVirtualMachine($id);
        if (!$vm) {
            throw new Exception('Virtual machine not found');
        }
        
        $stats = shell_exec("virsh domstats {$vm['vm_id']} --cpu-time --balloon");
        $lines = explode("\n", $stats);
        
        $result = [
            'status' => $vm['status'],
            'cpu_time' => 0,
            'memory_usage' => 0,
            'disk_usage' => 0
        ];
        
        foreach ($lines as $line) {
            if (strpos($line, 'cpu.time') !== false) {
                $parts = explode('=', $line);
                $result['cpu_time'] = intval($parts[1]);
            }
            if (strpos($line, 'balloon.current') !== false) {
                $parts = explode('=', $line);
                $result['memory_usage'] = intval($parts[1]) / 1024; // Convert to MB
            }
        }
        
        return $result;
    }
    
    /**
     * Get available OS templates
     */
    public function getOSTemplates() {
        return [
            'ubuntu-22.04' => 'Ubuntu 22.04 LTS',
            'ubuntu-20.04' => 'Ubuntu 20.04 LTS',
            'debian-12' => 'Debian 12 (Bookworm)',
            'debian-11' => 'Debian 11 (Bullseye)',
            'centos-9' => 'CentOS Stream 9',
            'almalinux-9' => 'AlmaLinux 9',
            'rocky-9' => 'Rocky Linux 9'
        ];
    }
    
    /**
     * Get VM console URL
     */
    public function getConsoleURL($id) {
        $vm = $this->getVirtualMachine($id);
        if (!$vm) {
            throw new Exception('Virtual machine not found');
        }
        
        if ($vm['status'] !== 'running') {
            return ['success' => false, 'message' => 'VM is not running'];
        }
        
        $serverIP = $this->getServerIP($vm['server_id']);
        $vncURL = "vnc://{$serverIP}:{$vm['vnc_port']}";
        
        return [
            'success' => true,
            'url' => $vncURL,
            'password' => $vm['vnc_password']
        ];
    }
    
    /**
     * Private helper methods
     */
    private function generateVMId() {
        return 'vm-' . uniqid();
    }
    
    private function generateContainerId() {
        return 'ct-' . uniqid();
    }
    
    private function generateVNCPassword() {
        return substr(md5(uniqid()), 0, 8);
    }
    
    private function createDiskImage($path, $sizeGB) {
        $command = "qemu-img create -f qcow2 {$path} {$sizeGB}G";
        shell_exec($command);
    }
    
    private function generateKVMXML($vmId, $data, $vncPassword, $diskPath) {
        return <<<XML
<domain type='kvm'>
  <name>{$vmId}</name>
  <memory unit='MiB'>{$data['memory_mb']}</memory>
  <currentMemory unit='MiB'>{$data['memory_mb']}</currentMemory>
  <vcpu placement='static'>{$data['cpu_cores']}</vcpu>
  <os>
    <type arch='x86_64' machine='pc'>hvm</type>
    <boot dev='hd'/>
  </os>
  <features>
    <acpi/>
    <apic/>
    <vmport state='off'/>
  </features>
  <cpu mode='host-passthrough' check='partial'/>
  <clock offset='utc'>
    <timer name='rtc' tickpolicy='catchup' track='guest'/>
    <timer name='pit' tickpolicy='delay'/>
    <timer name='hpet' present='no'/>
  </clock>
  <pm>
    <suspend-to-mem enabled='no'/>
    <suspend-to-disk enabled='no'/>
  </pm>
  <devices>
    <emulator>/usr/bin/qemu-system-x86_64</emulator>
    <disk type='file' device='disk'>
      <driver name='qemu' type='qcow2'/>
      <source file='{$diskPath}'/>
      <target dev='vda' bus='virtio'/>
      <address type='pci' domain='0x0000' bus='0x00' slot='0x04' function='0x0'/>
    </disk>
    <controller type='usb' index='0' model='ich9-ehci1'>
      <address type='pci' domain='0x0000' bus='0x00' slot='0x05' function='0x0'/>
    </controller>
    <controller type='pci' index='0' model='pcie-root'/>
    <controller type='pci' index='0' model='pcie-root-port'/>
    <interface type='network'>
      <mac address='52:54:00:00:00:01'/>
      <source network='default'/>
      <model type='virtio'/>
      <address type='pci' domain='0x0000' bus='0x00' slot='0x03' function='0x0'/>
    </interface>
    <serial type='pty'>
      <target port='0'/>
    </serial>
    <console type='pty'>
      <target type='serial' port='0'/>
    </console>
    <input type='mouse' bus='ps2'/>
    <input type='keyboard' bus='ps2'/>
    <graphics type='vnc' port='-1' autoport='yes' listen='0.0.0.0'>
      <listen type='address' address='0.0.0.0'/>
    </graphics>
    <video>
      <model type='cirrus' vram='16384' heads='1' primary='yes'/>
      <address type='pci' domain='0x0000' bus='0x00' slot='0x02' function='0x0'/>
    </video>
    <memballoon model='virtio'>
      <address type='pci' domain='0x0000' bus='0x00' slot='0x06' function='0x0'/>
    </memballoon>
  </devices>
</domain>
XML;
    }
    
    private function getVNCPort($vmId) {
        $output = shell_exec("virsh vncdisplay {$vmId}");
        if (preg_match('/:(\d+)/', $output, $matches)) {
            return 5900 + intval($matches[1]);
        }
        return 5900;
    }
    
    private function getContainerIP($containerId) {
        $output = shell_exec("lxc-info -n {$containerId} -iH");
        return trim($output) ?: '';
    }
    
    private function getServerIP($serverId) {
        $sql = "SELECT ip_address FROM servers WHERE id = ?";
        $server = $this->db->fetch($sql, [$serverId]);
        return $server ? $server['ip_address'] : '127.0.0.1';
    }
}
?>
