<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - Virtual Machines</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="icon" type="image/x-icon" href="assets/favicon.ico">
</head>
<body>
    <div class="app-container">
        <!-- Header -->
        <header class="app-header">
            <div class="header-left">
                <h1 class="app-title"><?php echo APP_NAME; ?></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    Welcome, <?php echo htmlspecialchars($currentUser['first_name']); ?>
                </span>
                <a href="index.php?page=logout" class="logout-btn">Logout</a>
            </div>
        </header>

        <!-- Sidebar -->
        <nav class="sidebar">
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="index.php?page=dashboard" class="nav-link">
                        <span class="nav-icon">📊</span>
                        Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=servers" class="nav-link">
                        <span class="nav-icon">🖥️</span>
                        Servers
                    </a>
                </li>
                <li class="nav-item active">
                    <a href="index.php?page=vms" class="nav-link">
                        <span class="nav-icon">📦</span>
                        Virtual Machines
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=domains" class="nav-link">
                        <span class="nav-icon">🌐</span>
                        Domains
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=dns" class="nav-link">
                        <span class="nav-icon">🔍</span>
                        DNS
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=email" class="nav-link">
                        <span class="nav-icon">📧</span>
                        Email
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=databases" class="nav-link">
                        <span class="nav-icon">🗄️</span>
                        Databases
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=backups" class="nav-link">
                        <span class="nav-icon">💾</span>
                        Backups
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=security" class="nav-link">
                        <span class="nav-icon">🔒</span>
                        Security
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=logs" class="nav-link">
                        <span class="nav-icon">📋</span>
                        Logs
                    </a>
                </li>
                <li class="nav-item">
                    <a href="index.php?page=settings" class="nav-link">
                        <span class="nav-icon">⚙️</span>
                        Settings
                    </a>
                </li>
            </ul>
        </nav>

        <!-- Main Content -->
        <main class="main-content">
            <div class="content-header">
                <h2>Virtual Machines</h2>
                <p>Manage KVM virtual machines and LXC containers</p>
            </div>

            <!-- Actions Bar -->
            <div class="actions-bar">
                <button class="btn btn-primary" onclick="showCreateVMModal()">
                    <span class="btn-icon">➕</span>
                    Create VM
                </button>
                <button class="btn btn-secondary" onclick="refreshVMList()">
                    <span class="btn-icon">🔄</span>
                    Refresh
                </button>
            </div>

            <!-- VM List -->
            <div class="section">
                <div class="table-container">
                    <table class="data-table" id="vmTable">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>CPU</th>
                                <th>Memory</th>
                                <th>Disk</th>
                                <th>IP Address</th>
                                <th>Owner</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="9" class="loading-row">Loading virtual machines...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Create VM Modal -->
    <div id="createVMModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Create Virtual Machine</h3>
                <span class="close" onclick="hideCreateVMModal()">&times;</span>
            </div>
            <form id="createVMForm" class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="vmName">Name</label>
                        <input type="text" id="vmName" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="vmHostname">Hostname</label>
                        <input type="text" id="vmHostname" name="hostname" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="vmType">Type</label>
                        <select id="vmType" name="type" required>
                            <option value="kvm">KVM Virtual Machine</option>
                            <option value="lxc">LXC Container</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="vmOSTemplate">OS Template</label>
                        <select id="vmOSTemplate" name="os_template" required>
                            <option value="">Select OS...</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="vmCPU">CPU Cores</label>
                        <input type="number" id="vmCPU" name="cpu_cores" min="1" max="16" value="1" required>
                    </div>
                    <div class="form-group">
                        <label for="vmMemory">Memory (MB)</label>
                        <input type="number" id="vmMemory" name="memory_mb" min="512" max="32768" step="512" value="1024" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="vmDisk">Disk Size (GB)</label>
                    <input type="number" id="vmDisk" name="disk_gb" min="10" max="1000" value="20" required>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideCreateVMModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create VM</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Console Modal -->
    <div id="consoleModal" class="modal" style="display: none;">
        <div class="modal-content modal-large">
            <div class="modal-header">
                <h3>VM Console</h3>
                <span class="close" onclick="hideConsoleModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div id="consoleInfo" class="console-info"></div>
                <div id="vncContainer" class="vnc-container">
                    <p>Loading console...</p>
                </div>
            </div>
        </div>
    </div>

    <style>
        /* Additional styles for VM management */
        .actions-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background 0.3s ease;
        }

        .btn-primary {
            background: #3498db;
            color: white;
        }

        .btn-primary:hover {
            background: #2980b9;
        }

        .btn-secondary {
            background: #95a5a6;
            color: white;
        }

        .btn-secondary:hover {
            background: #7f8c8d;
        }

        .btn-success {
            background: #27ae60;
            color: white;
        }

        .btn-warning {
            background: #f39c12;
            color: white;
        }

        .btn-danger {
            background: #e74c3c;
            color: white;
        }

        .btn-icon {
            font-size: 12px;
        }

        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-running {
            background: #d4edda;
            color: #155724;
        }

        .status-stopped {
            background: #f8d7da;
            color: #721c24;
        }

        .status-installing {
            background: #fff3cd;
            color: #856404;
        }

        .action-buttons {
            display: flex;
            gap: 5px;
        }

        .action-buttons button {
            padding: 4px 8px;
            font-size: 12px;
        }

        /* Modal styles */
        .modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }

        .modal-content {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-large {
            max-width: 900px;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            border-bottom: 1px solid #e9ecef;
        }

        .modal-header h3 {
            margin: 0;
            color: #2c3e50;
        }

        .close {
            font-size: 24px;
            cursor: pointer;
            color: #6c757d;
        }

        .close:hover {
            color: #495057;
        }

        .modal-body {
            padding: 20px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            margin-bottom: 5px;
            font-weight: 500;
            color: #495057;
        }

        .form-group input,
        .form-group select {
            padding: 8px 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-size: 14px;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }

        .console-info {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .vnc-container {
            width: 100%;
            height: 400px;
            background: #000;
            border: 1px solid #ced4da;
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>

    <script>
        let vms = [];

        // Load VM list
        function loadVMList() {
            fetch('index.php?ajax=1&action=list_vms')
                .then(response => response.json())
                .then(data => {
                    vms = data.vms || [];
                    updateVMTable(vms);
                })
                .catch(error => {
                    console.error('Error loading VMs:', error);
                    document.querySelector('#vmTable tbody').innerHTML = 
                        '<tr><td colspan="9" class="loading-row">Error loading VMs</td></tr>';
                });
        }

        // Update VM table
        function updateVMTable(vmList) {
            const tbody = document.querySelector('#vmTable tbody');
            tbody.innerHTML = '';

            if (vmList.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="loading-row">No virtual machines found</td></tr>';
                return;
            }

            vmList.forEach(vm => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td>${vm.name}</td>
                    <td>${vm.vm_id.startsWith('vm-') ? 'KVM' : 'LXC'}</td>
                    <td><span class="status-badge status-${vm.status}">${vm.status}</span></td>
                    <td>${vm.cpu_cores}</td>
                    <td>${vm.memory_mb} MB</td>
                    <td>${vm.disk_gb} GB</td>
                    <td>${vm.ip_address || 'N/A'}</td>
                    <td>${vm.owner_username || 'N/A'}</td>
                    <td>
                        <div class="action-buttons">
                            <button class="btn btn-success" onclick="startVM(${vm.id})" title="Start">▶️</button>
                            <button class="btn btn-warning" onclick="stopVM(${vm.id})" title="Stop">⏹️</button>
                            <button class="btn btn-secondary" onclick="restartVM(${vm.id})" title="Restart">🔄</button>
                            <button class="btn btn-primary" onclick="openConsole(${vm.id})" title="Console">💻</button>
                            <button class="btn btn-danger" onclick="deleteVM(${vm.id})" title="Delete">🗑️</button>
                        </div>
                    </td>
                `;
            });
        }

        // VM control functions
        function startVM(id) {
            if (confirm('Are you sure you want to start this VM?')) {
                fetch('index.php?ajax=1&action=start_vm', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadVMList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function stopVM(id) {
            if (confirm('Are you sure you want to stop this VM?')) {
                fetch('index.php?ajax=1&action=stop_vm', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadVMList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function restartVM(id) {
            if (confirm('Are you sure you want to restart this VM?')) {
                fetch('index.php?ajax=1&action=restart_vm', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadVMList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function deleteVM(id) {
            if (confirm('Are you sure you want to delete this VM? This action cannot be undone.')) {
                fetch('index.php?ajax=1&action=delete_vm', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadVMList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function openConsole(id) {
            fetch('index.php?ajax=1&action=vm_console&id=' + id)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('consoleInfo').innerHTML = 
                            `Connect to: ${data.url}<br>Password: ${data.password}`;
                        document.getElementById('vncContainer').innerHTML = 
                            `<a href="${data.url}" target="_blank" class="btn btn-primary">Open VNC Client</a>`;
                        document.getElementById('consoleModal').style.display = 'flex';
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
        }

        // Modal functions
        function showCreateVMModal() {
            loadOSTemplates();
            document.getElementById('createVMModal').style.display = 'flex';
        }

        function hideCreateVMModal() {
            document.getElementById('createVMModal').style.display = 'none';
            document.getElementById('createVMForm').reset();
        }

        function hideConsoleModal() {
            document.getElementById('consoleModal').style.display = 'none';
        }

        function loadOSTemplates() {
            fetch('index.php?ajax=1&action=os_templates')
                .then(response => response.json())
                .then(data => {
                    const select = document.getElementById('vmOSTemplate');
                    select.innerHTML = '<option value="">Select OS...</option>';
                    
                    Object.entries(data.templates).forEach(([key, value]) => {
                        const option = document.createElement('option');
                        option.value = key;
                        option.textContent = value;
                        select.appendChild(option);
                    });
                });
        }

        function refreshVMList() {
            loadVMList();
        }

        // Create VM form submission
        document.getElementById('createVMForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=create_vm', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideCreateVMModal();
                    loadVMList();
                    alert('VM created successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Network error. Please try again.');
            });
        });

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            loadVMList();
            
            // Refresh VM list every 30 seconds
            setInterval(loadVMList, 30000);
        });
    </script>
</body>
</html>
