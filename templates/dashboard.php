<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - Dashboard</title>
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
                <li class="nav-item active">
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
                <li class="nav-item">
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
                <h2>System Dashboard</h2>
                <p>Overview of your hosting control panel</p>
            </div>

            <!-- System Status Cards -->
            <div class="status-grid">
                <div class="status-card">
                    <div class="status-header">
                        <h3>System Status</h3>
                        <span class="status-indicator" id="systemStatus">Loading...</span>
                    </div>
                    <div class="status-content">
                        <div class="status-item">
                            <span class="status-label">Uptime:</span>
                            <span class="status-value" id="uptime">Loading...</span>
                        </div>
                        <div class="status-item">
                            <span class="status-label">Load:</span>
                            <span class="status-value" id="loadAvg">Loading...</span>
                        </div>
                    </div>
                </div>

                <div class="status-card">
                    <div class="status-header">
                        <h3>CPU Usage</h3>
                        <span class="status-indicator" id="cpuStatus">Loading...</span>
                    </div>
                    <div class="status-content">
                        <div class="progress-bar">
                            <div class="progress-fill" id="cpuProgress" style="width: 0%"></div>
                        </div>
                        <div class="status-value" id="cpuUsage">0%</div>
                    </div>
                </div>

                <div class="status-card">
                    <div class="status-header">
                        <h3>Memory Usage</h3>
                        <span class="status-indicator" id="memoryStatus">Loading...</span>
                    </div>
                    <div class="status-content">
                        <div class="progress-bar">
                            <div class="progress-fill" id="memoryProgress" style="width: 0%"></div>
                        </div>
                        <div class="status-value" id="memoryUsage">0%</div>
                    </div>
                </div>

                <div class="status-card">
                    <div class="status-header">
                        <h3>Disk Usage</h3>
                        <span class="status-indicator" id="diskStatus">Loading...</span>
                    </div>
                    <div class="status-content">
                        <div class="progress-bar">
                            <div class="progress-fill" id="diskProgress" style="width: 0%"></div>
                        </div>
                        <div class="status-value" id="diskUsage">0%</div>
                    </div>
                </div>
            </div>

            <!-- Service Status -->
            <div class="section">
                <h3>Service Status</h3>
                <div class="service-grid" id="serviceGrid">
                    <div class="service-item">
                        <span class="service-name">Apache</span>
                        <span class="service-status loading">Loading...</span>
                    </div>
                    <div class="service-item">
                        <span class="service-name">MySQL</span>
                        <span class="service-status loading">Loading...</span>
                    </div>
                    <div class="service-item">
                        <span class="service-name">BIND</span>
                        <span class="service-status loading">Loading...</span>
                    </div>
                    <div class="service-item">
                        <span class="service-name">Postfix</span>
                        <span class="service-status loading">Loading...</span>
                    </div>
                </div>
            </div>

            <!-- Recent Processes -->
            <div class="section">
                <h3>Top Processes</h3>
                <div class="table-container">
                    <table class="data-table" id="processesTable">
                        <thead>
                            <tr>
                                <th>PID</th>
                                <th>User</th>
                                <th>CPU%</th>
                                <th>Memory%</th>
                                <th>Command</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="5" class="loading-row">Loading processes...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Load system information
        function loadSystemInfo() {
            fetch('index.php?ajax=1&action=system_info')
                .then(response => response.json())
                .then(data => {
                    updateSystemInfo(data);
                })
                .catch(error => {
                    console.error('Error loading system info:', error);
                });
        }

        // Load service status
        function loadServiceStatus() {
            const services = ['apache2', 'mysql', 'named', 'postfix'];
            const serviceGrid = document.getElementById('serviceGrid');
            
            services.forEach(service => {
                fetch(`index.php?ajax=1&action=service_status&service=${service}`)
                    .then(response => response.json())
                    .then(data => {
                        const serviceElement = serviceGrid.querySelector(`.service-item:has(.service-name:contains("${service}"))`);
                        if (serviceElement) {
                            const statusElement = serviceElement.querySelector('.service-status');
                            statusElement.textContent = data.status;
                            statusElement.className = `service-status ${data.active ? 'running' : 'stopped'}`;
                        }
                    })
                    .catch(error => {
                        console.error(`Error loading ${service} status:`, error);
                    });
            });
        }

        // Load processes
        function loadProcesses() {
            fetch('index.php?ajax=1&action=processes')
                .then(response => response.json())
                .then(data => {
                    updateProcessesTable(data);
                })
                .catch(error => {
                    console.error('Error loading processes:', error);
                });
        }

        // Update system information display
        function updateSystemInfo(data) {
            // Update basic info
            document.getElementById('uptime').textContent = data.uptime.formatted;
            document.getElementById('loadAvg').textContent = data.load_average['1min'].toFixed(2);
            
            // Update CPU
            const cpuUsage = data.cpu.usage_percent;
            document.getElementById('cpuUsage').textContent = cpuUsage.toFixed(1) + '%';
            document.getElementById('cpuProgress').style.width = cpuUsage + '%';
            document.getElementById('cpuStatus').className = 'status-indicator ' + getStatusClass(cpuUsage);
            
            // Update Memory
            const memoryUsage = data.memory.usage_percent;
            document.getElementById('memoryUsage').textContent = memoryUsage.toFixed(1) + '%';
            document.getElementById('memoryProgress').style.width = memoryUsage + '%';
            document.getElementById('memoryStatus').className = 'status-indicator ' + getStatusClass(memoryUsage);
            
            // Update Disk
            const diskUsage = data.disk.usage_percent;
            document.getElementById('diskUsage').textContent = diskUsage + '%';
            document.getElementById('diskProgress').style.width = diskUsage + '%';
            document.getElementById('diskStatus').className = 'status-indicator ' + getStatusClass(diskUsage);
            
            // Update system status
            const overallStatus = getOverallStatus(cpuUsage, memoryUsage, diskUsage);
            document.getElementById('systemStatus').textContent = overallStatus.text;
            document.getElementById('systemStatus').className = 'status-indicator ' + overallStatus.class;
        }

        // Update processes table
        function updateProcessesTable(processes) {
            const tbody = document.querySelector('#processesTable tbody');
            tbody.innerHTML = '';
            
            processes.slice(0, 10).forEach(process => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td>${process.pid}</td>
                    <td>${process.user}</td>
                    <td>${process.cpu}%</td>
                    <td>${process.mem}</td>
                    <td>${process.command}</td>
                `;
            });
        }

        // Get status class based on percentage
        function getStatusClass(percentage) {
            if (percentage < 50) return 'good';
            if (percentage < 80) return 'warning';
            return 'critical';
        }

        // Get overall system status
        function getOverallStatus(cpu, memory, disk) {
            const max = Math.max(cpu, memory, disk);
            if (max < 50) return { text: 'Good', class: 'good' };
            if (max < 80) return { text: 'Warning', class: 'warning' };
            return { text: 'Critical', class: 'critical' };
        }

        // Initialize dashboard
        document.addEventListener('DOMContentLoaded', function() {
            loadSystemInfo();
            loadServiceStatus();
            loadProcesses();
            
            // Refresh data every 30 seconds
            setInterval(function() {
                loadSystemInfo();
                loadServiceStatus();
                loadProcesses();
            }, 30000);
        });
    </script>
</body>
</html>
