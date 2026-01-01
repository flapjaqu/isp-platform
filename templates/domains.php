<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - Web Domains</title>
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
                <li class="nav-item">
                    <a href="index.php?page=vms" class="nav-link">
                        <span class="nav-icon">📦</span>
                        Virtual Machines
                    </a>
                </li>
                <li class="nav-item active">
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
                <h2>Web Domains</h2>
                <p>Manage Apache and Nginx virtual hosts</p>
            </div>

            <!-- Actions Bar -->
            <div class="actions-bar">
                <button class="btn btn-primary" onclick="showCreateDomainModal()">
                    <span class="btn-icon">➕</span>
                    Add Domain
                </button>
                <button class="btn btn-secondary" onclick="refreshDomainList()">
                    <span class="btn-icon">🔄</span>
                    Refresh
                </button>
            </div>

            <!-- Domain List -->
            <div class="section">
                <div class="table-container">
                    <table class="data-table" id="domainTable">
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Web Server</th>
                                <th>PHP Version</th>
                                <th>SSL</th>
                                <th>Status</th>
                                <th>Owner</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="7" class="loading-row">Loading domains...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Create Domain Modal -->
    <div id="createDomainModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add Web Domain</h3>
                <span class="close" onclick="hideCreateDomainModal()">&times;</span>
            </div>
            <form id="createDomainForm" class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="domainName">Domain Name</label>
                        <input type="text" id="domainName" name="domain" required>
                    </div>
                    <div class="form-group">
                        <label for="domainCustomer">Customer</label>
                        <select id="domainCustomer" name="customer_id" required>
                            <option value="">Select Customer...</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="webServer">Web Server</label>
                        <select id="webServer" name="web_server" required>
                            <option value="apache">Apache</option>
                            <option value="nginx">Nginx</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="phpVersion">PHP Version</label>
                        <select id="phpVersion" name="php_version" required>
                            <option value="">Loading...</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="sslEnabled" name="ssl_enabled">
                        <span class="checkmark"></span>
                        Enable SSL (Let's Encrypt)
                    </label>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideCreateDomainModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Domain</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Domain Modal -->
    <div id="editDomainModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Web Domain</h3>
                <span class="close" onclick="hideEditDomainModal()">&times;</span>
            </div>
            <form id="editDomainForm" class="modal-body">
                <input type="hidden" id="editDomainId" name="id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="editPhpVersion">PHP Version</label>
                        <select id="editPhpVersion" name="php_version" required>
                            <option value="">Loading...</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="editStatus">Status</label>
                        <select id="editStatus" name="status" required>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="disabled">Disabled</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" id="editSslEnabled" name="ssl_enabled">
                        <span class="checkmark"></span>
                        Enable SSL
                    </label>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideEditDomainModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Domain</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        /* Additional styles for domain management */
        .ssl-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .ssl-enabled {
            background: #d4edda;
            color: #155724;
        }

        .ssl-disabled {
            background: #f8d7da;
            color: #721c24;
        }

        .server-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .server-apache {
            background: #e3f2fd;
            color: #1565c0;
        }

        .server-nginx {
            background: #f3e5f5;
            color: #7b1fa2;
        }

        .php-version {
            background: #fff3e0;
            color: #e65100;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }
    </style>

    <script>
        let domains = [];

        // Load domain list
        function loadDomainList() {
            fetch('index.php?ajax=1&action=list_domains')
                .then(response => response.json())
                .then(data => {
                    domains = data.domains || [];
                    updateDomainTable(domains);
                })
                .catch(error => {
                    console.error('Error loading domains:', error);
                    document.querySelector('#domainTable tbody').innerHTML = 
                        '<tr><td colspan="7" class="loading-row">Error loading domains</td></tr>';
                });
        }

        // Update domain table
        function updateDomainTable(domainList) {
            const tbody = document.querySelector('#domainTable tbody');
            tbody.innerHTML = '';

            if (domainList.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="loading-row">No domains found</td></tr>';
                return;
            }

            domainList.forEach(domain => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td>${domain.domain}</td>
                    <td><span class="server-badge server-${domain.web_server}">${domain.web_server.toUpperCase()}</span></td>
                    <td><span class="php-version">PHP ${domain.php_version}</span></td>
                    <td><span class="ssl-badge ${domain.ssl_enabled ? 'ssl-enabled' : 'ssl-disabled'}">${domain.ssl_enabled ? 'Enabled' : 'Disabled'}</span></td>
                    <td><span class="status-badge status-${domain.status}">${domain.status}</span></td>
                    <td>${domain.first_name} ${domain.last_name} ${domain.company_name ? '(' + domain.company_name + ')' : ''}</td>
                    <td>
                        <div class="action-buttons">
                            <button class="btn btn-primary" onclick="editDomain(${domain.id})" title="Edit">✏️</button>
                            <button class="btn btn-success" onclick="enableSSL(${domain.id})" title="Enable SSL">🔒</button>
                            <button class="btn btn-warning" onclick="restartWebServer('${domain.web_server}')" title="Restart">🔄</button>
                            <button class="btn btn-danger" onclick="deleteDomain(${domain.id})" title="Delete">🗑️</button>
                        </div>
                    </td>
                `;
            });
        }

        // Domain management functions
        function editDomain(id) {
            const domain = domains.find(d => d.id === id);
            if (!domain) return;

            document.getElementById('editDomainId').value = domain.id;
            document.getElementById('editPhpVersion').value = domain.php_version;
            document.getElementById('editStatus').value = domain.status;
            document.getElementById('editSslEnabled').checked = domain.ssl_enabled;

            document.getElementById('editDomainModal').style.display = 'flex';
        }

        function enableSSL(id) {
            if (confirm('Enable SSL certificate for this domain using Let\'s Encrypt?')) {
                fetch('index.php?ajax=1&action=enable_ssl', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('SSL certificate enabled successfully!');
                        loadDomainList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function deleteDomain(id) {
            if (confirm('Are you sure you want to delete this domain? This action cannot be undone.')) {
                fetch('index.php?ajax=1&action=delete_domain', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadDomainList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        function restartWebServer(serverType) {
            if (confirm(`Restart ${serverType.toUpperCase()} web server?`)) {
                fetch('index.php?ajax=1&action=restart_webserver', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'server_type=' + serverType
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Web server restarted successfully!');
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        // Modal functions
        function showCreateDomainModal() {
            loadCustomers();
            loadPHPVersions();
            document.getElementById('createDomainModal').style.display = 'flex';
        }

        function hideCreateDomainModal() {
            document.getElementById('createDomainModal').style.display = 'none';
            document.getElementById('createDomainForm').reset();
        }

        function hideEditDomainModal() {
            document.getElementById('editDomainModal').style.display = 'none';
            document.getElementById('editDomainForm').reset();
        }

        function loadCustomers() {
            fetch('index.php?ajax=1&action=list_customers')
                .then(response => response.json())
                .then(data => {
                    const select = document.getElementById('domainCustomer');
                    select.innerHTML = '<option value="">Select Customer...</option>';
                    
                    data.customers.forEach(customer => {
                        const option = document.createElement('option');
                        option.value = customer.id;
                        option.textContent = `${customer.first_name} ${customer.last_name} ${customer.company_name ? '(' + customer.company_name + ')' : ''}`;
                        select.appendChild(option);
                    });
                });
        }

        function loadPHPVersions() {
            fetch('index.php?ajax=1&action=php_versions')
                .then(response => response.json())
                .then(data => {
                    const selects = [document.getElementById('phpVersion'), document.getElementById('editPhpVersion')];
                    
                    selects.forEach(select => {
                        const currentValue = select.value;
                        select.innerHTML = '';
                        
                        data.versions.forEach(version => {
                            const option = document.createElement('option');
                            option.value = version;
                            option.textContent = 'PHP ' + version;
                            select.appendChild(option);
                        });
                        
                        if (currentValue) {
                            select.value = currentValue;
                        }
                    });
                });
        }

        function refreshDomainList() {
            loadDomainList();
        }

        // Form submissions
        document.getElementById('createDomainForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=create_domain', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideCreateDomainModal();
                    loadDomainList();
                    alert('Domain created successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Network error. Please try again.');
            });
        });

        document.getElementById('editDomainForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=update_domain', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideEditDomainModal();
                    loadDomainList();
                    alert('Domain updated successfully!');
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
            loadDomainList();
            
            // Refresh domain list every 60 seconds
            setInterval(loadDomainList, 60000);
        });
    </script>
</body>
</html>
