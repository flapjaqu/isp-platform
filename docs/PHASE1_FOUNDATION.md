# Phase 1 — MVP Foundation (Weeks 1–4)

## Purpose
Build core data model, authentication/authorization, and internal admin UI with basic CRUD operations.

## Milestones
- **[M1.1 Core schema + migrations complete]**
- **[M1.2 Auth/RBAC + audit logging working]**
- **[M1.3 Admin UI CRUD + search + timeline]**

## Deliverables

### Core Data Model

#### Customers & Accounts
```sql
-- Customers table
customers:
- id (primary key)
- first_name, last_name
- email (unique)
- phone
- created_at, updated_at
- status (active, inactive, suspended)

-- Accounts table (billing relationships)
accounts:
- id (primary key)
- customer_id (foreign key)
- billing_address_id (foreign key)
- service_address_id (foreign key)
- account_number (unique)
- created_at, updated_at
- billing_status (active, suspended, closed)
```

#### Services & Subscriptions
```sql
-- Services table
services:
- id (primary key)
- account_id (foreign key)
- plan_id (foreign key)
- service_address_id (foreign key)
- service_type (fiber, wireless, voice)
- status (pending, active, suspended, cancelled)
- started_at, ended_at
- created_at, updated_at

-- Plans table
plans:
- id (primary key)
- name, description
- price (monthly)
- service_type
- features (JSON)
- is_active
- created_at, updated_at
```

#### Addresses
```sql
-- Addresses table
addresses:
- id (primary key)
- street1, street2, city, state, zip
- latitude, longitude
- address_type (service, billing)
- created_at, updated_at
```

#### Devices & Equipment
```sql
-- Devices table
devices:
- id (primary key)
- serial_number (unique)
- device_type (ONT, CPE, router)
- model, manufacturer
- status (available, assigned, retired)
- service_id (foreign key, nullable)
- created_at, updated_at
```

#### Tickets (Basic)
```sql
-- Tickets table
tickets:
- id (primary key)
- customer_id (foreign key)
- subject, description
- status (open, in_progress, resolved, closed)
- priority (low, medium, high, urgent)
- created_at, updated_at, resolved_at
- assigned_to (user_id, nullable)
```

### Authentication & Authorization

#### Role-Based Access Control (RBAC)
```sql
-- Users table
users:
- id (primary key)
- email (unique)
- password_hash
- first_name, last_name
- role (admin, support, installer, readonly)
- is_active
- last_login_at
- created_at, updated_at

-- Permissions table
permissions:
- id (primary key)
- name, description
- resource (customers, services, billing, etc.)
- action (create, read, update, delete)

-- Role_permissions table
role_permissions:
- role_id
- permission_id
```

#### Audit Logging
```sql
-- Audit logs table
audit_logs:
- id (primary key)
- user_id (foreign key)
- action (create, update, delete)
- resource_type, resource_id
- old_values (JSON, nullable)
- new_values (JSON, nullable)
- ip_address
- user_agent
- created_at
```

### Internal Admin UI

#### Customer Management
- **Create Customer**: Form with personal info, contact details
- **View Customer**: Profile page with services, billing history, tickets
- **Edit Customer**: Update personal information, status changes
- **Search Customers**: By name, email, phone, account number, service ID

#### Service Management
- **Create Service**: Select plan, assign address, schedule installation
- **View Service**: Service details, device assignments, status history
- **Edit Service**: Plan changes, status updates, address changes
- **Service Timeline**: All changes, activations, suspensions

#### Plan Management
- **Create Plan**: Pricing, features, service type
- **Edit Plan**: Update pricing, features, availability
- **View Plans**: List with filtering by service type

#### Device Management
- **Device Inventory**: List all devices with status
- **Assign Device**: Link device to service
- **Device History**: Assignment timeline, status changes

#### Ticket Management
- **Create Ticket**: Customer selection, issue categorization
- **View Ticket**: Details, status updates, assignment
- **Ticket Queue**: List by status, priority, assignment

#### Activity Timeline
- **Customer Timeline**: All activities across all domains
- **Service Timeline**: Service-specific events
- **System Timeline**: Global audit log view

## Definition of Done
- [ ] Support agent can create a customer + service
- [ ] Plan assignment works correctly
- [ ] Address and device assignment functional
- [ ] Full audit trail visible for all changes
- [ ] Search functionality works across all major entities
- [ ] Role-based permissions enforced
- [ ] Data migrations are reversible
- [ ] Basic validation and error handling in place

## Success Metrics
- **[M1.1]** < 1 minute median time to find a customer from any identifier
- **[M1.2]** 100% of admin mutations generate audit events
- **[M1.3]** All CRUD operations accessible through UI with proper permissions

## Dependencies & Risks

### Dependencies
- Database server provisioned and accessible
- SSL certificates for admin UI
- Basic monitoring/logging infrastructure

### Risks
- **Data model changes**: Later changes can be costly; mitigate with migration discipline
- **Permission model**: Complex RBAC can become hard to maintain; keep it simple initially
- **Performance**: Large customer bases may require indexing optimization

## Technical Implementation Notes

### Database Considerations
- Use foreign key constraints for data integrity
- Add indexes on frequently searched columns (email, account_number, service_id)
- Consider soft deletes for audit trail preservation
- Plan for data partitioning if customer count grows large

### Security Considerations
- Password hashing with bcrypt/Argon2
- Session management with secure cookies
- CSRF protection on all forms
- Input validation and sanitization
- Rate limiting on login attempts

### UI/UX Considerations
- Responsive design for field use
- Keyboard navigation support
- Clear error messages and validation feedback
- Consistent design patterns across all sections

## Testing Strategy
- Unit tests for all business logic
- Integration tests for database operations
- UI tests for critical user flows
- Permission tests for all roles
- Performance tests for search operations

## Next Phase Preparation
- Document API endpoints for future use
- Prepare integration points for billing system
- Set up monitoring and alerting basics
- Create deployment and backup procedures
