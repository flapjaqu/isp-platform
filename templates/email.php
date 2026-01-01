<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - Email Management</title>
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
                <li class="nav-item">
                    <a href="index.php?page=dns" class="nav-link">
                        <span class="nav-icon">🔍</span>
                        DNS
                    </a>
                </li>
                <li class="nav-item active">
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
                <h2>Email Management</h2>
                <p>Manage Postfix/Dovecot email services</p>
            </div>

            <!-- Service Status -->
            <div class="section">
                <h3>Email Service Status</h3>
                <div class="status-grid">
                    <div class="status-card">
                        <div class="status-header">
                            <h4>Postfix (SMTP)</h4>
                            <span class="status-indicator" id="postfixStatus">Loading...</span>
                        </div>
                    </div>
                    <div class="status-card">
                        <div class="status-header">
                            <h4>Dovecot (IMAP/POP3)</h4>
                            <span class="status-indicator" id="dovecotStatus">Loading...</span>
                        </div>
                    </div>
                    <div class="status-card">
                        <div class="status-header">
                            <h4>Mail Queue</h4>
                            <span class="status-value" id="mailQueue">Loading...</span>
                        </div>
                    </div>
                </div>
                <div class="actions-bar">
                    <button class="btn btn-warning" onclick="restartEmailServices()">
                        <span class="btn-icon">🔄</span>
                        Restart Services
                    </button>
                </div>
            </div>

            <!-- Actions Bar -->
            <div class="actions-bar">
                <button class="btn btn-primary" onclick="showCreateDomainModal()">
                    <span class="btn-icon">➕</span>
                    Add Domain
                </button>
                <button class="btn btn-secondary" onclick="showCreateAccountModal()">
                    <span class="btn-icon">👤</span>
                    Add Account
                </button>
                <button class="btn btn-secondary" onclick="refreshEmailList()">
                    <span class="btn-icon">🔄</span>
                    Refresh
                </button>
            </div>

            <!-- Email Domains -->
            <div class="section">
                <h3>Email Domains</h3>
                <div class="table-container">
                    <table class="data-table" id="domainTable">
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Quota (GB)</th>
                                <th>Max Accounts</th>
                                <th>Status</th>
                                <th>Owner</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6" class="loading-row">Loading email domains...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Email Accounts -->
            <div class="section">
                <h3>Email Accounts</h3>
                <div class="table-container">
                    <table class="data-table" id="accountTable">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th>Quota (MB)</th>
                                <th>Forward To</th>
                                <th>Auto Responder</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="6" class="loading-row">Loading email accounts...</td>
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
                <h3>Add Email Domain</h3>
                <span class="close" onclick="hideCreateDomainModal()">&times;</span>
            </div>
            <form id="createDomainForm" class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="emailDomain">Domain</label>
                        <input type="text" id="emailDomain" name="domain" required>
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
                        <label for="domainQuota">Quota (GB)</label>
                        <input type="number" id="domainQuota" name="quota_gb" value="10" min="1" required>
                    </div>
                    <div class="form-group">
                        <label for="domainMaxAccounts">Max Accounts</label>
                        <input type="number" id="domainMaxAccounts" name="max_accounts" value="50" min="1" required>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideCreateDomainModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Domain</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Create Account Modal -->
    <div id="createAccountModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add Email Account</h3>
                <span class="close" onclick="hideCreateAccountModal()">&times;</span>
            </div>
            <form id="createAccountForm" class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label for="accountDomain">Domain</label>
                        <select id="accountDomain" name="domain_id" required>
                            <option value="">Select Domain...</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="accountEmail">Email Address</label>
                        <input type="email" id="accountEmail" name="email" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="accountPassword">Password</label>
                        <input type="password" id="accountPassword" name="password" required>
                    </div>
                    <div class="form-group">
                        <label for="accountQuota">Quota (MB)</label>
                        <input type="number" id="accountQuota" name="quota_mb" value="1024" min="1" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="accountForward">Forward To</label>
                    <input type="email" id="accountForward" name="forward_to" placeholder="Optional">
                </div>
                
                <div class="form-group">
                    <label for="accountAutoResponder">Auto Responder Message</label>
                    <textarea id="accountAutoResponder" name="auto_responder" rows="3" placeholder="Optional auto-responder message"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideCreateAccountModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Account</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Account Modal -->
    <div id="editAccountModal" class="modal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Email Account</h3>
                <span class="close" onclick="hideEditAccountModal()">&times;</span>
            </div>
            <form id="editAccountForm" class="modal-body">
                <input type="hidden" id="editAccountId" name="id">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="editAccountQuota">Quota (MB)</label>
                        <input type="number" id="editAccountQuota" name="quota_mb" min="1" required>
                    </div>
                    <div class="form-group">
                        <label for="editAccountStatus">Status</label>
                        <select id="editAccountStatus" name="status" required>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="disabled">Disabled</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="editAccountForward">Forward To</label>
                    <input type="email" id="editAccountForward" name="forward_to" placeholder="Optional">
                </div>
                
                <div class="form-group">
                    <label for="editAccountAutoResponder">Auto Responder Message</label>
                    <textarea id="editAccountAutoResponder" name="auto_responder" rows="3" placeholder="Optional auto-responder message"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideEditAccountModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Account</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        /* Additional styles for email management */
        .email-quota {
            background: #fff3e0;
            color: #e65100;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .forward-badge {
            background: #e8f5e8;
            color: #2e7d32;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .auto-responder-badge {
            background: #f3e5f5;
            color: #7b1fa2;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }
    </style>

    <script>
        let domains = [];
        let accounts = [];

        // Load email data
        function loadEmailData() {
            loadEmailDomains();
            loadEmailAccounts();
            loadEmailServiceStatus();
        }

        // Load email domains
        function loadEmailDomains() {
            fetch('index.php?ajax=1&action=list_email_domains')
                .then(response => response.json())
                .then(data => {
                    domains = data.domains || [];
                    updateDomainTable(domains);
                })
                .catch(error => {
                    console.error('Error loading email domains:', error);
                });
        }

        // Load email accounts
        function loadEmailAccounts() {
            fetch('index.php?ajax=1&action=list_email_accounts')
                .then(response => response.json())
                .then(data => {
                    accounts = data.accounts || [];
                    updateAccountTable(accounts);
                })
                .catch(error => {
                    console.error('Error loading email accounts:', error);
                });
        }

        // Load email service status
        function loadEmailServiceStatus() {
            fetch('index.php?ajax=1&action=email_service_status')
                .then(response => response.json())
                .then(data => {
                    updateServiceStatus(data);
                })
                .catch(error => {
                    console.error('Error loading service status:', error);
                });
        }

        // Update domain table
        function updateDomainTable(domainList) {
            const tbody = document.querySelector('#domainTable tbody');
            tbody.innerHTML = '';

            if (domainList.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="loading-row">No email domains found</td></tr>';
                return;
            }

            domainList.forEach(domain => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td><strong>${domain.domain}</strong></td>
                    <td><span class="email-quota">${domain.quota_gb} GB</span></td>
                    <td>${domain.max_accounts}</td>
                    <td><span class="status-badge status-${domain.status}">${domain.status}</span></td>
                    <td>${domain.first_name} ${domain.last_name} ${domain.company_name ? '(' + domain.company_name + ')' : ''}</td>
                    <td>
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="editDomain(${domain.id})" title="Edit">✏️</button>
                            <button class="btn btn-danger" onclick="deleteDomain(${domain.id})" title="Delete">🗑️</button>
                        </div>
                    </td>
                `;
            });
        }

        // Update account table
        function updateAccountTable(accountList) {
            const tbody = document.querySelector('#accountTable tbody');
            tbody.innerHTML = '';

            if (accountList.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="loading-row">No email accounts found</td></tr>';
                return;
            }

            accountList.forEach(account => {
                const row = tbody.insertRow();
                row.innerHTML = `
                    <td>${account.email}</td>
                    <td><span class="email-quota">${account.quota_mb} MB</span></td>
                    <td>${account.forward_to ? '<span class="forward-badge">Forward</span>' : '-'}</td>
                    <td>${account.auto_responder ? '<span class="auto-responder-badge">Auto</span>' : '-'}</td>
                    <td><span class="status-badge status-${account.status}">${account.status}</span></td>
                    <td>
                        <div class="action-buttons">
                            <button class="btn btn-primary" onclick="editAccount(${account.id})" title="Edit">✏️</button>
                            <button class="btn btn-danger" onclick="deleteAccount(${account.id})" title="Delete">🗑️</button>
                        </div>
                    </td>
                `;
            });
        }

        // Update service status
        function updateServiceStatus(status) {
            // Postfix status
            const postfixStatus = document.getElementById('postfixStatus');
            postfixStatus.textContent = status.postfix.status;
            postfixStatus.className = 'status-indicator ' + (status.postfix.active ? 'good' : 'critical');

            // Dovecot status
            const dovecotStatus = document.getElementById('dovecotStatus');
            dovecotStatus.textContent = status.dovecot.status;
            dovecotStatus.className = 'status-indicator ' + (status.dovecot.active ? 'good' : 'critical');

            // Mail queue
            document.getElementById('mailQueue').textContent = status.mail_queue ? status.mail_queue.status : 'Loading...';
        }

        // Domain management
        function editDomain(id) {
            const domain = domains.find(d => d.id === id);
            if (!domain) return;

            document.getElementById('emailDomain').value = domain.domain;
            document.getElementById('domainCustomer').value = domain.customer_id;
            document.getElementById('domainQuota').value = domain.quota_gb;
            document.getElementById('domainMaxAccounts').value = domain.max_accounts;

            document.getElementById('createDomainModal').style.display = 'flex';
        }

        function deleteDomain(id) {
            if (confirm('Are you sure you want to delete this email domain? This will also delete all email accounts.')) {
                fetch('index.php?ajax=1&action=delete_email_domain', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadEmailData();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        // Account management
        function editAccount(id) {
            const account = accounts.find(a => a.id === id);
            if (!account) return;

            document.getElementById('editAccountId').value = account.id;
            document.getElementById('editAccountQuota').value = account.quota_mb;
            document.getElementById('editAccountStatus').value = account.status;
            document.getElementById('editAccountForward').value = account.forward_to || '';
            document.getElementById('editAccountAutoResponder').value = account.auto_responder || '';

            document.getElementById('editAccountModal').style.display = 'flex';
        }

        function deleteAccount(id) {
            if (confirm('Are you sure you want to delete this email account? This action cannot be undone.')) {
                fetch('index.php?ajax=1&action=delete_email_account', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        loadEmailData();
                    } else {
                        alert('Error: ' + data.message);
                    }
                });
            }
        }

        // Service management
        function restartEmailServices() {
            if (confirm('Restart Postfix and Dovecot services? This will temporarily interrupt email service.')) {
                fetch('index.php?ajax=1&action=restart_email_services', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
                })
                .then(response => response.json())
                .then(data => {
                    if (data.postfix.success && data.dovecot.success) {
                        alert('Email services restarted successfully!');
                        loadEmailServiceStatus();
                    } else {
                        alert('Error restarting services: ' + 
                               (data.postfix.message || data.dovecot.message));
                    }
                });
            }
        }

        // Modal functions
        function showCreateDomainModal() {
            loadCustomers();
            document.getElementById('createDomainModal').style.display = 'flex';
        }

        function hideCreateDomainModal() {
            document.getElementById('createDomainModal').style.display = 'none';
            document.getElementById('createDomainForm').reset();
        }

        function showCreateAccountModal() {
            loadDomainsForAccount();
            document.getElementById('createAccountModal').style.display = 'flex';
        }

        function hideCreateAccountModal() {
            document.getElementById('createAccountModal').style.display = 'none';
            document.getElementById('createAccountForm').reset();
        }

        function hideEditAccountModal() {
            document.getElementById('editAccountModal').style.display = 'none';
            document.getElementById('editAccountForm').reset();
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

        function loadDomainsForAccount() {
            const select = document.getElementById('accountDomain');
            select.innerHTML = '<option value="">Select Domain...</option>';
            
            domains.forEach(domain => {
                const option = document.createElement('option');
                option.value = domain.id;
                option.textContent = domain.domain;
                select.appendChild(option);
            });
        }

        function refreshEmailList() {
            loadEmailData();
        }

        // Form submissions
        document.getElementById('createDomainForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=create_email_domain', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideCreateDomainModal();
                    loadEmailData();
                    alert('Email domain created successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Network error. Please try again.');
            });
        });

        document.getElementById('createAccountForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=create_email_account', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideCreateAccountModal();
                    loadEmailData();
                    alert('Email account created successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Network error. Please try again.');
            });
        });

        document.getElementById('editAccountForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const data = Object.fromEntries(formData);
            
            fetch('index.php?ajax=1&action=update_email_account', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideEditAccountModal();
                    loadEmailData();
                    alert('Email account updated successfully!');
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
            loadEmailData();
            
            // Refresh data every 60 seconds
            setInterval(loadEmailData, 60000);
        });
    </script>
</body>
</html>
