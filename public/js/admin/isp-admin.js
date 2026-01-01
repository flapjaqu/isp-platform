/**
 * ISP Admin Interface
 * Custom extJS-based admin dashboard
 * K.I.S.S. Principle - Keep It Simple, Stupid
 */

// ISP Admin Namespace
window.ISP = window.ISP || {};

// Main Application
ISP.Admin = function() {
    this.stores = {};
    this.grids = {};
    this.forms = {};
    this.windows = {};
    this.charts = {};
};

ISP.Admin.prototype = {
    // Initialize application
    init: function() {
        this.setupStores();
        this.setupLayout();
        this.setupEventHandlers();
        this.loadInitialData();
    },
    
    // Setup data stores
    setupStores: function() {
        // Users Store
        this.stores.users = Ext.create('Ext.data.Store', {
            fields: ['id', 'name', 'email', 'role', 'status', 'created_at', 'last_login'],
            proxy: {
                type: 'ajax',
                url: '/api/users',
                reader: {
                    type: 'json',
                    rootProperty: 'data'
                }
            },
            autoLoad: true
        });
        
        // Services Store
        this.stores.services = Ext.create('Ext.data.Store', {
            fields: ['id', 'name', 'type', 'status', 'customer_id', 'created_at', 'renewal_date'],
            proxy: {
                type: 'ajax',
                url: '/api/services',
                reader: {
                    type: 'json',
                    rootProperty: 'data'
                }
            },
            autoLoad: true
        });
        
        // System Stats Store
        this.stores.stats = Ext.create('Ext.data.Store', {
            fields: ['metric', 'value', 'unit', 'timestamp'],
            proxy: {
                type: 'ajax',
                url: '/api/stats',
                reader: {
                    type: 'json',
                    rootProperty: 'data'
                }
            },
            autoLoad: true
        });
    },
    
    // Setup main layout
    setupLayout: function() {
        Ext.create('Ext.container.Viewport', {
            layout: 'border',
            items: [
                this.createHeader(),
                this.createSidebar(),
                this.createMainContent(),
                this.createFooter()
            ]
        });
    },
    
    // Create header
    createHeader: function() {
        return {
            region: 'north',
            height: 60,
            xtype: 'panel',
            bodyStyle: 'background: #2c3e50; color: white;',
            html: '<div style="padding: 15px; font-size: 18px; font-weight: bold;">ISP Admin Dashboard</div>',
            dockedItems: [{
                xtype: 'toolbar',
                dock: 'right',
                items: [
                    {
                        text: 'Profile',
                        iconCls: 'x-fa fa-user',
                        menu: {
                            items: [
                                {
                                    text: 'Edit Profile',
                                    handler: this.showProfileDialog,
                                    scope: this
                                },
                                {
                                    text: 'Settings',
                                    handler: this.showSettingsDialog,
                                    scope: this
                                },
                                '-',
                                {
                                    text: 'Logout',
                                    iconCls: 'x-fa fa-sign-out',
                                    handler: this.logout,
                                    scope: this
                                }
                            ]
                        }
                    }
                ]
            }]
        };
    },
    
    // Create sidebar navigation
    createSidebar: function() {
        return {
            region: 'west',
            width: 250,
            title: 'Navigation',
            collapsible: true,
            xtype: 'panel',
            layout: 'accordion',
            items: [
                {
                    title: 'Dashboard',
                    iconCls: 'x-fa fa-tachometer-alt',
                    items: [
                        {
                            xtype: 'treepanel',
                            rootVisible: false,
                            root: {
                                expanded: true,
                                children: [
                                    {
                                        text: 'Overview',
                                        iconCls: 'x-fa fa-home',
                                        leaf: true,
                                        handler: this.showDashboard,
                                        scope: this
                                    },
                                    {
                                        text: 'System Stats',
                                        iconCls: 'x-fa fa-chart-line',
                                        leaf: true,
                                        handler: this.showSystemStats,
                                        scope: this
                                    }
                                ]
                            }
                        }
                    ]
                },
                {
                    title: 'Customers',
                    iconCls: 'x-fa fa-users',
                    items: [
                        {
                            xtype: 'treepanel',
                            rootVisible: false,
                            root: {
                                expanded: true,
                                children: [
                                    {
                                        text: 'All Customers',
                                        iconCls: 'x-fa fa-list',
                                        leaf: true,
                                        handler: this.showCustomers,
                                        scope: this
                                    },
                                    {
                                        text: 'Add Customer',
                                        iconCls: 'x-fa fa-plus',
                                        leaf: true,
                                        handler: this.showAddCustomer,
                                        scope: this
                                    }
                                ]
                            }
                        }
                    ]
                },
                {
                    title: 'Services',
                    iconCls: 'x-fa fa-server',
                    items: [
                        {
                            xtype: 'treepanel',
                            rootVisible: false,
                            root: {
                                expanded: true,
                                children: [
                                    {
                                        text: 'All Services',
                                        iconCls: 'x-fa fa-list',
                                        leaf: true,
                                        handler: this.showServices,
                                        scope: this
                                    },
                                    {
                                        text: 'Add Service',
                                        iconCls: 'x-fa fa-plus',
                                        leaf: true,
                                        handler: this.showAddService,
                                        scope: this
                                    }
                                ]
                            }
                        }
                    ]
                },
                {
                    title: 'Virtualization',
                    iconCls: 'x-fa fa-desktop',
                    items: [
                        {
                            xtype: 'treepanel',
                            rootVisible: false,
                            root: {
                                expanded: true,
                                children: [
                                    {
                                        text: 'Virtual Machines',
                                        iconCls: 'x-fa fa-desktop',
                                        leaf: true,
                                        handler: this.showVirtualMachines,
                                        scope: this
                                    },
                                    {
                                        text: 'Containers',
                                        iconCls: 'x-fa fa-cube',
                                        leaf: true,
                                        handler: this.showContainers,
                                        scope: this
                                    }
                                ]
                            }
                        }
                    ]
                },
                {
                    title: 'Billing',
                    iconCls: 'x-fa fa-credit-card',
                    items: [
                        {
                            xtype: 'treepanel',
                            rootVisible: false,
                            root: {
                                expanded: true,
                                children: [
                                    {
                                        text: 'Invoices',
                                        iconCls: 'x-fa fa-file-invoice',
                                        leaf: true,
                                        handler: this.showInvoices,
                                        scope: this
                                    },
                                    {
                                        text: 'Payments',
                                        iconCls: 'x-fa fa-money-bill',
                                        leaf: true,
                                        handler: this.showPayments,
                                        scope: this
                                    }
                                ]
                            }
                        }
                    ]
                }
            ]
        };
    },
    
    // Create main content area
    createMainContent: function() {
        return {
            region: 'center',
            xtype: 'panel',
            id: 'main-content',
            layout: 'fit',
            items: []
        };
    },
    
    // Create footer
    createFooter: function() {
        return {
            region: 'south',
            height: 30,
            xtype: 'panel',
            bodyStyle: 'background: #34495e; color: white; text-align: center;',
            html: '<div style="padding: 5px;">© 2024 ISP Platform - K.I.S.S. Architecture</div>'
        };
    },
    
    // Show dashboard
    showDashboard: function() {
        var panel = Ext.getCmp('main-content');
        panel.removeAll();
        panel.add(this.createDashboardPanel());
    },
    
    // Create dashboard panel
    createDashboardPanel: function() {
        return {
            xtype: 'panel',
            title: 'Dashboard Overview',
            layout: 'column',
            items: [
                {
                    columnWidth: 0.25,
                    xtype: 'panel',
                    title: 'Total Customers',
                    bodyStyle: 'text-align: center; font-size: 24px; padding: 20px;',
                    html: '<div class="stat-number">0</div>',
                    listeners: {
                        afterrender: function() {
                            Ext.Ajax.request({
                                url: '/api/stats/customers/count',
                                success: function(response) {
                                    var data = Ext.decode(response.responseText);
                                    this.update('<div class="stat-number">' + data.count + '</div>');
                                },
                                scope: this
                            });
                        }
                    }
                },
                {
                    columnWidth: 0.25,
                    xtype: 'panel',
                    title: 'Active Services',
                    bodyStyle: 'text-align: center; font-size: 24px; padding: 20px;',
                    html: '<div class="stat-number">0</div>',
                    listeners: {
                        afterrender: function() {
                            Ext.Ajax.request({
                                url: '/api/stats/services/active',
                                success: function(response) {
                                    var data = Ext.decode(response.responseText);
                                    this.update('<div class="stat-number">' + data.count + '</div>');
                                },
                                scope: this
                            });
                        }
                    }
                },
                {
                    columnWidth: 0.25,
                    xtype: 'panel',
                    title: 'System Load',
                    bodyStyle: 'text-align: center; font-size: 24px; padding: 20px;',
                    html: '<div class="stat-number">0%</div>',
                    listeners: {
                        afterrender: function() {
                            Ext.Ajax.request({
                                url: '/api/stats/system/load',
                                success: function(response) {
                                    var data = Ext.decode(response.responseText);
                                    this.update('<div class="stat-number">' + data.load + '%</div>');
                                },
                                scope: this
                            });
                        }
                    }
                },
                {
                    columnWidth: 0.25,
                    xtype: 'panel',
                    title: 'Revenue (Month)',
                    bodyStyle: 'text-align: center; font-size: 24px; padding: 20px;',
                    html: '<div class="stat-number">$0</div>',
                    listeners: {
                        afterrender: function() {
                            Ext.Ajax.request({
                                url: '/api/stats/revenue/month',
                                success: function(response) {
                                    var data = Ext.decode(response.responseText);
                                    this.update('<div class="stat-number">$' + data.revenue + '</div>');
                                },
                                scope: this
                            });
                        }
                    }
                }
            ]
        };
    },
    
    // Show customers grid
    showCustomers: function() {
        var panel = Ext.getCmp('main-content');
        panel.removeAll();
        panel.add(this.createCustomersGrid());
    },
    
    // Create customers grid
    createCustomersGrid: function() {
        if (!this.grids.customers) {
            this.grids.customers = Ext.create('Ext.grid.Panel', {
                title: 'Customers',
                store: this.stores.users,
                columns: [
                    { text: 'ID', dataIndex: 'id', width: 50 },
                    { text: 'Name', dataIndex: 'name', flex: 1 },
                    { text: 'Email', dataIndex: 'email', flex: 1 },
                    { text: 'Role', dataIndex: 'role', width: 100 },
                    { text: 'Status', dataIndex: 'status', width: 100 },
                    { text: 'Created', dataIndex: 'created_at', width: 150 },
                    { text: 'Last Login', dataIndex: 'last_login', width: 150 },
                    {
                        text: 'Actions',
                        xtype: 'actioncolumn',
                        width: 100,
                        items: [
                            {
                                iconCls: 'x-fa fa-edit',
                                tooltip: 'Edit',
                                handler: this.editCustomer,
                                scope: this
                            },
                            {
                                iconCls: 'x-fa fa-trash',
                                tooltip: 'Delete',
                                handler: this.deleteCustomer,
                                scope: this
                            }
                        ]
                    }
                ],
                tbar: [
                    {
                        text: 'Add Customer',
                        iconCls: 'x-fa fa-plus',
                        handler: this.showAddCustomer,
                        scope: this
                    },
                    '-',
                    {
                        xtype: 'textfield',
                        emptyText: 'Search customers...',
                        listeners: {
                            change: this.filterCustomers,
                            scope: this
                        }
                    },
                    '->',
                    {
                        text: 'Refresh',
                        iconCls: 'x-fa fa-refresh',
                        handler: function() {
                            this.stores.users.load();
                        },
                        scope: this
                    }
                ],
                bbar: {
                    xtype: 'pagingtoolbar',
                    store: this.stores.users,
                    displayInfo: true
                }
            });
        }
        return this.grids.customers;
    },
    
    // Show add customer dialog
    showAddCustomer: function() {
        if (!this.windows.addCustomer) {
            this.windows.addCustomer = Ext.create('Ext.window.Window', {
                title: 'Add Customer',
                width: 400,
                height: 300,
                modal: true,
                items: [
                    {
                        xtype: 'form',
                        padding: 10,
                        items: [
                            {
                                xtype: 'textfield',
                                name: 'name',
                                fieldLabel: 'Name',
                                allowBlank: false
                            },
                            {
                                xtype: 'textfield',
                                name: 'email',
                                fieldLabel: 'Email',
                                allowBlank: false,
                                vtype: 'email'
                            },
                            {
                                xtype: 'textfield',
                                name: 'password',
                                fieldLabel: 'Password',
                                inputType: 'password',
                                allowBlank: false
                            },
                            {
                                xtype: 'combo',
                                name: 'role',
                                fieldLabel: 'Role',
                                store: ['admin', 'customer', 'reseller'],
                                allowBlank: false
                            }
                        ],
                        buttons: [
                            {
                                text: 'Save',
                                handler: this.saveCustomer,
                                scope: this
                            },
                            {
                                text: 'Cancel',
                                handler: function() {
                                    this.windows.addCustomer.hide();
                                },
                                scope: this
                            }
                        ]
                    }
                ]
            });
        }
        this.windows.addCustomer.show();
    },
    
    // Save customer
    saveCustomer: function() {
        var form = this.windows.addCustomer.down('form').getForm();
        if (form.isValid()) {
            form.submit({
                url: '/api/customers',
                success: function() {
                    this.windows.addCustomer.hide();
                    this.stores.users.load();
                    Ext.Msg.alert('Success', 'Customer saved successfully!');
                },
                failure: function() {
                    Ext.Msg.alert('Error', 'Failed to save customer!');
                },
                scope: this
            });
        }
    },
    
    // Setup event handlers
    setupEventHandlers: function() {
        // Global error handler
        Ext.Ajax.on('requestexception', function(conn, response, options) {
            Ext.Msg.alert('Error', 'Request failed: ' + response.statusText);
        });
        
        // Setup periodic refresh
        Ext.TaskManager.start({
            run: this.refreshStats,
            interval: 30000, // 30 seconds
            scope: this
        });
    },
    
    // Load initial data
    loadInitialData: function() {
        this.stores.users.load();
        this.stores.services.load();
        this.stores.stats.load();
    },
    
    // Refresh statistics
    refreshStats: function() {
        this.stores.stats.load();
    },
    
    // Logout
    logout: function() {
        Ext.Ajax.request({
            url: '/api/logout',
            success: function() {
                window.location.href = '/login';
            }
        });
    }
};

// Initialize application when DOM is ready
Ext.onReady(function() {
    var app = new ISP.Admin();
    app.init();
});
