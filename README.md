# ISP Platform

ISP business management platform with customer management, billing, provisioning, and support capabilities.

## Overview

This platform provides complete ISP business operations:
- **Customer Management**: Accounts, services, devices, addresses
- **Billing & Payments**: Invoicing, payment processing, dunning, exports
- **Provisioning**: Service activation, network integrations, job orchestration
- **Support**: Ticket system, customer portal, outage management
- **Operations**: Audit logging, observability, security hardening

## Roadmap

See [ROADMAP.md](./ROADMAP.md) for the complete execution plan with phases, milestones, and deliverables.

## Technology Stack

### Backend
- **PHP 8.2** with minimal dependencies
- **MariaDB 10.11** for database
- **Apache 2.4** with mod_php
- **Shell Scripts** for system operations
- **Systemd** services for automation

### Frontend
- **Vanilla JavaScript** with minimal libraries
- **HTML5** with semantic markup
- **CSS3** with custom styling
- **AJAX** for dynamic interactions

### Infrastructure
- **Debian 13** (Trixie) AMD64
- **KVM/QEMU** for virtualization
- **LXC/LXD** for containers
- **BIND9** for DNS
- **Postfix/Dovecot** for email

## Features

### Customer Portal
- User registration and authentication
- Service ordering and management
- Billing and payment history
- Support ticket system
- Resource usage monitoring

### Admin Dashboard
- Customer management
- Service provisioning
- Billing and invoicing
- System monitoring
- Analytics and reporting

### Service Management
- Automated service provisioning
- Resource monitoring
- Backup management
- SSL certificate management
- Domain management

## Project Structure

```
isp-platform/
├── backend/                 # Node.js API server
├── frontend/               # React frontend application
├── database/               # Database schemas and migrations
├── infrastructure/         # Docker and deployment configs
├── scripts/               # Automation scripts
└── docs/                  # Documentation
```

## Quick Start

### Prerequisites
- Debian 13 AMD64
- Node.js 18+
- PostgreSQL 15+
- Redis 7+
- Docker & Docker Compose

### Installation

1. Clone the repository
2. Run the setup script
3. Configure environment variables
4. Start the services

```bash
./scripts/setup.sh
./scripts/start.sh
```

## License

MIT License
