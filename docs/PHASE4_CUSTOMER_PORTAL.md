# Phase 4 — Customer Portal (Weeks 10–16)

## Purpose
Build customer-facing self-service portal for billing, payments, and support.

## Milestones
- **[M4.1 Customer auth + account view]**
- **[M4.2 Payments + autopay enabled]**
- **[M4.3 Support entry points live]**

## Deliverables

### Customer Authentication
```sql
-- Customer portal users
portal_users:
- id (primary key)
- customer_id (foreign key)
- email (unique)
- password_hash
- last_login_at
- is_active
- created_at, updated_at

-- Password resets
password_resets:
- id (primary key)
- portal_user_id (foreign key)
- token (unique)
- expires_at
- used_at
- created_at
```

### Account Management
- **Profile View**: Name, contact info, service addresses
- **Password Management**: Change password, reset flow
- **Multi-factor**: Optional 2FA for security
- **Session Management**: Login history, active sessions

### Billing and Payment Features
- **Invoice History**: View and download past invoices
- **Payment Methods**: Add/remove cards and bank accounts
- **One-time Payments**: Pay individual invoices
- **Autopay Setup**: Automatic monthly payments
- **Payment History**: Transaction records and receipts

### Service Management
- **Service Status**: Current services and connection status
- **Usage Information**: Data usage (if applicable)
- **Service Changes**: Request plan changes (pending approval)
- **Device Information**: View assigned equipment details

### Support Features
- **Ticket Submission**: Create support requests
- **Ticket History**: View past and current tickets
- **Knowledge Base**: Self-help articles and FAQs
- **Outage Information**: Current service status and maintenance notices

## Definition of Done
- [ ] Customer can log in and view account information
- [ ] Bills can be viewed and paid online
- [ ] Autopay can be set up and managed
- [ ] Support tickets can be submitted and tracked
- [ ] Profile information can be updated
- [ ] Mobile-responsive design works on all devices

## Success Metrics
- **[M4.1]** ≥ 80% of customers successfully log in within first week
- **[M4.2]** ≥ 60% of payments made through portal
- **[M4.3]** ≥ 40% reduction in phone/email support tickets

## Dependencies & Risks

### Dependencies
- Payment gateway client-side integration
- Email delivery for notifications
- SSL certificates for secure portal
- Mobile device testing capabilities

### Risks
- **UX Complexity**: Portal may be confusing for non-technical users
- **Payment Security**: Client-side payment handling requires careful security
- **Mobile Compatibility**: Responsive design challenges
- **Performance**: Portal must load quickly on all devices

## Technical Implementation Notes

### Frontend Architecture
- **Progressive Enhancement**: Works without JavaScript
- **Responsive Design**: Mobile-first approach
- **Accessibility**: WCAG 2.1 AA compliance
- **Performance**: Optimized for slow connections

### Security Considerations
- **CSRF Protection**: All forms protected
- **XSS Prevention**: Input sanitization and output encoding
- **Rate Limiting**: Login and payment attempts
- **Secure Headers**: HSTS, CSP, and other security headers

### Integration Points
- **Billing API**: Invoice and payment data
- **Support API**: Ticket creation and status
- **Authentication**: Single sign-on with admin system
- **Notifications**: Email and SMS delivery

## Testing Strategy
- **User Acceptance Testing**: Real customer feedback
- **Security Testing**: Penetration testing
- **Performance Testing**: Load testing with concurrent users
- **Accessibility Testing**: Screen reader and keyboard navigation
- **Cross-browser Testing**: Multiple browser compatibility

## Next Phase Preparation
- Document portal API for mobile app development
- Prepare customer analytics and reporting
- Set up portal-specific monitoring
- Create customer support procedures for portal issues
