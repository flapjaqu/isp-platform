<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - DNS Management</title>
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
                <li class="nav-item">
                    <a href="index.php?page=domains" class="nav-link">
                        <span class="nav-icon">🌐</span>
                        Domains
                    </a>
                </li>
                <li class="nav-item active">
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
                <h2>DNS Management</h2>
                <p>Manage BIND DNS zones and records</p>
            </div>

            <!-- Actions Bar -->
            <div class="actions-bar">
                <button class="btn btn-primary" onclick="showCreateZoneModal()">
                    <span class="btn-icon">➕</span>
                    Create Zone
                </button>
                <button class="btn btn-secondary" onclick="restartBIND()">
                    <span class="btn-icon">🔄</span>
                    Restart BIND
                </button>
            </div>

            <!-- DNS Zones -->
            <div class="section">
                <h3>DNS Zones</h3>
                <div class="table-container">
                    <table class="data-table" id="zoneTable">
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Nameserver 1</th>
                                <th>Nameserver 2</th>
                                <th>Status</th>
                                <th>Owner</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6" class="loading-row">Loading DNS zones...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- DNS Records -->
            <div class="section" id="recordsSection" style="display: none;">
                <h3>DNS Records for <span id="currentZone"></span></h3>
                <div class="actions-bar">
                    <button class="btn btn-primary" onclick="showCreateRecordModal()">
                        <span class="btn-icon">➕</span>
                        Add Record
                    </button>
                </div>
                <div class="table-container">
                    <table class="data-table" id="recordTable">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Content</th>
                                <th>TTL</th>
                                <th>Priority</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6" class="loading-row">Loading DNS records...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Create Zone Modal -->
    <div id="createZoneModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Create DNS Zone</h3>
                <span class="close" onclick="hideCreateZoneModal()">&times;</span>
            </div>
            <form id="createZoneForm" class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="zoneDomain">Domain</label>
                        <input type="text" id="zoneDomain" name="domain" required>
                    </div>
                    <div class="form-group">
                        <label for="zoneCustomer">Customer</label>
                        <select id="zoneCustomer" name="customer_id" required>
                            <option value="">Select Customer...</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="nameserver1">Nameserver 1</label>
                        <input type="text" id="nameserver1" name="nameserver1" required>
                    </div>
                    <div class="form-group">
                        <label for="nameserver2">Nameserver 2</label>
                        <input type="text" id="nameserver2" name="nameserver2" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="zoneEmail">Admin Email</label>
                        <input type="email" id="zoneEmail" name="email_admin" required>
                    </div>
                    <div class="form-group">
                        <label for="zoneTTL">Default TTL</label>
                        <input type="number" id="zoneTTL" name="ttl" value="86400" required>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideCreateZoneModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Zone</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Create Record Modal -->
    <div id="createRecordModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add DNS Record</h3>
                <span class="close" onclick="hideCreateRecordModal()">&times;</span>
            </div>
            <form id="createRecordForm" class="modal-body">
                <input type="hidden" id="recordZoneId" name="zone_id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="recordName">Name</label>
                        <input type="text" id="recordName" name="name" placeholder="@ for domain" required>
                    </div>
                    <div class="form-group">
                        <label for="recordType">Type</label>
                        <select id="recordType" name="type" required>
                            <option value="A">A</option>
                            <option value="AAAA">AAAA</option>
                            <option value="CNAME">CNAME</option>
                            <option value="MX">MX</option>
                            <option value="TXT">TXT</option>
                            <option value="NS">NS</option>
                            <option value="SRV">SRV</option>
                            <option value="PTR">PTR</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="recordContent">Content</label>
                        <input type="text" id="recordContent" name="content" required>
                    </div>
                    <div class="form-group">
                        <label for="recordTTL">TTL</label>
                        <input type="number" id="recordTTL" name="ttl" value="3600" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="recordPriority">Priority (MX only)</label>
                    <input type="number" id="recordPriority" name="priority">
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideCreateRecordModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Record</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        /* Additional styles for DNS management */
        .record-type-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            background: #e3f2fd;
            color: #1565c0;
        }

        .dns-actions {
            display: flex;
            gap: 5px;
            align-items: center;
        }

        .zone-status {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .bind-status {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            background: #d4edda;
            color: #155724;
        }
    </style>

    <script>
        let zones = [];
        let records = [];
        let currentZoneId = null;
        let currentZoneDomain = null;

        // Load DNS zones
        function loadZoneList() {
            fetch('index.php?ajax=1&action=list_dns_zones')
                .then(response => response.json())
                .then(data => {
                    zones = data.zones || [];
                    updateZoneTable(zones);
                })
                .catch(error => {
                    console.error('Error loading zones:', error);
                    document.querySelector('#zoneTable tbody').innerHTML = 
                        '<tr><td colspan="6" class="loading-row">Error loading DNS zones</td></tr>';
                });
        }

        // Update zone table
        function updateZoneTable(zoneList) {
            const tbody = document.querySelector('#zoneTable tbody');
            tbody.innerHTML = '';

            if (zoneList.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="loading-row">No DNS zones found</td></tr>';
                return;
            }

            zoneList.forEach(zone => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td><strong>${zone.domain}</strong></td>
                    <td>${zone.nameserver1}</td>
                    <td>${zone.nameserver2}</td>
                    <td><span class="status-badge status-${zone.status}">${zone.status}</span></td>
                    <td>${zone.first_name} ${zone.last_name} ${zone.company_name ? '(' + zone.company_name + ')' : ''}</td>
                    <td>
                        <div class="dns-actions">
                            <button class="btn btn-primary" onclick="viewRecords(${zone.id}, '${zone.domain}')" title="View Records">📋</button>
                            <button class="btn btn-secondary" onclick="editZone(${zone.id})" title="Edit">✏️</button>
                            <button class="btn btn-danger" onclick="deleteZone(${zone.id})" title="Delete">🗑️</button>
                        </div>
                    </td>
                `;
            });
        }

        // View records for a zone
        function viewRecords(zoneId, domain) {
            currentZoneId = zoneId;
            currentZoneDomain = domain;
            
            document.getElementById('currentZone').textContent = domain;
            document.getElementById('recordsSection').style.display = 'block';
            
            loadRecordList(zoneId);
        }

        // Load DNS records
        function loadRecordList(zoneId) {
            fetch(`index.php?ajax=1&action=list_dns_records&zone_id=${zoneId}`)
                .then(response => response.json())
                .then(data => {
                    records = data.records || [];
                    updateRecordTable(records);
                })
                .catch(error => {
                    console.error('Error loading records:', error);
                    document.querySelector('#recordTable tbody').innerHTML = 
                        '<tr><td colspan="6" class="loading-row">Error loading DNS records</td></tr>';
                });
        }

        // Update record table
        function updateRecordTable(recordList) {
            const tbody = document.querySelector('#recordTable tbody');
            tbody.innerHTML = '';

            if (recordList.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="loading-row">No DNS records found</td></tr>';
                return;
            }

            recordList.forEach(record => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td>${record.name}</td>
                    <td><span class="record-type-badge">${record.type}</span></td>
                    <td>${record.content}</td>
                    <td>${record.ttl}</td>
                    <td>${record.priority || '-'}</td>
                    <td>
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="editRecord(${record.id})" title="Edit">✏️</button>
                            <button class="btn btn-danger" onclick="deleteRecord(${record.id})" title="Delete">🗑️</button>
                        </div>
                    </td>
                `;
            });
        }

        // Zone management functions
        function editZone(id) {
            const zone = zones.find(z => z.id === id);
            if (!zone) return;

            document.getElementById('zoneDomain').value = zone.domain;
            document.getElementById('nameserver1').value = zone.nameserver1;
            document.getElementById('nameserver2').value = zone.nameserver2;
            document.getElementById('zoneEmail').value = zone.email_admin;
            document.getElementById('zoneTTL').value = zone.ttl;

            document.getElementById('createZoneModal').style.display = 'flex';
        }

        function deleteZone(id) {
            if (confirm('Are you sure you want to delete this DNS zone? This action cannot be undone.')) {
                fetch('index.php?ajax=1&action=delete_dns_zone', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadZoneList();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        // Record management functions
        function editRecord(id) {
            const record = records.find(r => r.id === id);
            if (!record) return;

            document.getElementById('recordName').value = record.name;
            document.getElementById('recordType').value = record.type;
            document.getElementById('recordContent').value = record.content;
            document.getElementById('recordTTL').value = record.ttl;
            document.getElementById('recordPriority').value = record.priority || '';

            document.getElementById('createRecordModal').style.display = 'flex';
        }

        function deleteRecord(id) {
            if (confirm('Are you sure you want to delete this DNS record?')) {
                fetch('index.php?ajax=1&action=delete_dns_record', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadRecordList(currentZoneId);
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        // BIND management
        function restartBIND() {
            if (confirm('Restart BIND DNS server? This may temporarily disrupt DNS resolution.')) {
                fetch('index.php?ajax=1&action=restart_bind', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('BIND restarted successfully!');
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        // Modal functions
        function showCreateZoneModal() {
            loadCustomers();
            document.getElementById('createZoneModal').style.display = 'flex';
        }

        function hideCreateZoneModal() {
            document.getElementById('createZoneModal').style.display = 'none';
            document.getElementById('createZoneForm').reset();
        }

        function showCreateRecordModal() {
            document.getElementById('recordZoneId').value = currentZoneId;
            document.getElementById('createRecordModal').style.display = 'flex';
        }

        function hideCreateRecordModal() {
            document.getElementById('createRecordModal').style.display = 'none';
            document.getElementById('createRecordForm').reset();
        }

        function loadCustomers() {
            fetch('index.php?ajax=1&action=list_customers')
                .then(response => response.json())
                .then(data => {
                    const select = document.getElementById('zoneCustomer');
                    select.innerHTML = '<option value="">Select Customer...</option>';
                    
                    data.customers.forEach(customer => {
                        const option = document.createElement('option');
                        option.value = customer.id;
                        option.textContent = `${customer.first_name} ${customer.last_name} ${customer.company_name ? '(' + customer.company_name + ')' : ''}`;
                        select.appendChild(option);
                    });
                });
        }

        // Form submissions
        document.getElementById('createZoneForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=create_dns_zone', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideCreateZoneModal();
                    loadZoneList();
                    alert('DNS zone created successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Network error. Please try again.');
            });
        });

        document.getElementById('createRecordForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=create_dns_record', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideCreateRecordModal();
                    loadRecordList(currentZoneId);
                    alert('DNS record created successfully!');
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
            loadZoneList();
            
            // Refresh zone list every 60 seconds
            setInterval(loadZoneList, 60000);
        });
    </script>
</body>
</html>
