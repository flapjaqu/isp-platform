# ISP Platform Integration Decisions

## Overview
This document outlines the integration choices for the ISP Platform MVP, including payment processing, email services, accounting exports, and network systems.

---

## Payment Processing Integration

### Chosen Provider: Stripe
**Decision**: Stripe for all payment processing in MVP

**Rationale**:
- Market leader with proven reliability
- Excellent PHP SDK and documentation
- Comprehensive webhook support
- Built-in fraud detection and security
- Strong compliance (PCI DSS)
- Reasonable transaction fees (2.9% + $0.30)

**Implementation Details**:
- **Payment Methods**: Credit/Debit cards (MVP), ACH (Phase 2)
- **Webhooks**: Payment success/failure, subscription updates
- **Security**: Stripe Elements for secure card handling
- **Idempotency**: Stripe idempotency keys for duplicate prevention

**Technical Requirements**:
```php
// Required Stripe API endpoints
- /v1/charges (one-time payments)
- /v1/customers (customer management)
- /v1/invoices (recurring billing)
- /v1/webhooks (event processing)
```

**Fallback Plan**:
- Manual payment processing via admin dashboard
- Check/money order support
- Phone payment processing

---

## Email Service Integration

### Chosen Provider: Amazon SES (Simple Email Service)
**Decision**: Amazon SES for all email communications

**Rationale**:
- Cost-effective ($0.10 per 1,000 emails)
- High deliverability rates
- Simple SMTP and API integration
- Good PHP support
- Scalable for growth
- Built-in bounce/complaint handling

**Implementation Details**:
- **Protocol**: SMTP integration with PHPMailer
- **Templates**: HTML email templates for all communications
- **Tracking**: Open/click tracking (optional)
- **Bounce Handling**: Automated bounce processing

**Email Types**:
```php
// Critical email templates
- Customer welcome/registration
- Invoice notifications
- Payment receipts
- Payment reminders/dunning
- Service activation notices
- Support ticket updates
- Password resets
```

**Configuration**:
```php
// SMTP Settings
Host: email-smtp.us-east-1.amazonaws.com
Port: 587 (TLS) or 465 (SSL)
Authentication: SMTP IAM credentials
```

**Fallback Plan**:
- Local Postfix relay for critical emails
- Manual email sending for non-critical communications

---

## Accounting Export Integration

### Chosen Approach: CSV Export (MVP)
**Decision**: CSV export format with QuickBooks compatibility

**Rationale**:
- Universal compatibility
- No ongoing subscription costs
- Simple implementation
- Easy to test and validate
- Can be automated via scheduled jobs

**Export Types**:
```csv
// Daily revenue export
Date,CustomerID,InvoiceID,Amount,Tax,Total,PaymentMethod
2024-01-15,CUST001,INV001,100.00,8.00,108.00,stripe

// Monthly customer export
CustomerID,Name,Email,ServiceType,MonthlyFee,Status
CUST001,John Doe,john@email.com,fiber,99.99,active
```

**Future Integration Path**:
- **Phase 2**: Direct QuickBooks Online API integration
- **Phase 3**: Xero integration option
- **Phase 4**: Multi-platform support

**Validation Requirements**:
- CSV format validation
- Data completeness checks
- Import testing with target systems

---

## Network Systems Integration

### Chosen Approach: Manual Integration (MVP)
**Decision**: Manual provisioning with basic automation hooks

**Rationale**:
- Reduces complexity for MVP
- Allows focus on core business logic
- Can be automated incrementally
- Most ISPs have custom network setups

**Integration Points**:
```bash
# Manual hooks for automation
- RADIUS user management scripts
- DHCP configuration templates
- OLT/ACS command templates
- Network monitoring hooks
```

**Supported Technologies**:
- **RADIUS**: FreeRADIUS for authentication
- **PPPoE**: rp-pppoe server support
- **DHCP**: ISC DHCP server
- **OLT**: Generic shell command support

**Automation Path**:
```php
// Example automation hooks
function activateService($customerId, $serviceType) {
    // Generate RADIUS configuration
    // Update DHCP leases
    // Trigger OLT commands
    // Log all actions
}
```

**Future Integration**:
- **Phase 2**: Automated RADIUS integration
- **Phase 3**: Network monitoring integration
- **Phase 4**: Multi-vendor support

---

## Third-Party Dependencies

### Required PHP Libraries
```json
{
    "stripe/stripe-php": "^13.0",
    "phpmailer/phpmailer": "^6.8",
    "mikehaertl/php-shellcommand": "^1.6"
}
```

### System Dependencies
```bash
# Required system packages
php8.2-curl      # HTTP requests (Stripe, email)
php8.2-mbstring  # String processing
php8.2-xml       # CSV export
php8.2-json      # API communication
```

### External API Rate Limits
- **Stripe**: 100 requests/second (sufficient for MVP)
- **Amazon SES**: 14 messages/second (sandbox), increased on production

---

## Security Considerations

### Payment Security
- **PCI Compliance**: Use Stripe Elements, never store card data
- **Webhook Security**: Verify Stripe signatures
- **API Keys**: Secure storage, rotation procedures

### Email Security
- **SPF/DKIM**: Configure for deliverability
- **TLS**: Enforce encrypted email transmission
- **Unsubscribe**: Include opt-out links

### Data Security
- **Encryption**: Encrypt sensitive data at rest
- **Access Control**: Role-based API access
- **Audit Logs**: Log all external API calls

---

## Monitoring and Observability

### Integration Health Checks
```php
// Health check endpoints
/stripe/health     - Test Stripe API connection
/ses/health        - Test SES SMTP connection
/network/health    - Test network system connectivity
```

### Metrics to Track
- **Payment Success Rate**: Stripe transaction success
- **Email Deliverability**: SES bounce/complaint rates
- **API Response Times**: All external service calls
- **Error Rates**: Failed integration attempts

### Alerting Rules
- **Payment Failures**: Alert on >5% failure rate
- **Email Bounces**: Alert on >10% bounce rate
- **API Timeouts**: Alert on >5 second response times

---

## Testing Strategy

### Integration Testing
- **Stripe Test Mode**: Use test keys for development
- **SES Sandbox**: Use SES sandbox for email testing
- **Mock Network**: Simulate network responses

### End-to-End Testing
- **Payment Flow**: Test complete payment lifecycle
- **Email Flow**: Test all email templates and delivery
- **Export Flow**: Test CSV generation and formatting

### Performance Testing
- **Load Testing**: Test with concurrent users
- **Stress Testing**: Test failure scenarios
- **Recovery Testing**: Test service restoration

---

## Rollout Plan

### Phase 1 (MVP)
- Stripe integration for payments
- SES for email delivery
- CSV export for accounting
- Manual network provisioning

### Phase 2 (Post-MVP)
- ACH payment support
- Enhanced email templates
- QuickBooks API integration
- Basic network automation

### Phase 3 (Growth)
- Multiple payment processors
- Advanced email analytics
- Multi-platform accounting
- Full network automation

---

## Cost Analysis

### Monthly Costs (MVP)
- **Stripe**: 2.9% + $0.30 per transaction
- **SES**: ~$10-50/month (depending on volume)
- **Development**: One-time setup costs

### Cost Optimization
- **Email**: Use SES dedicated IP for high volume
- **Payments**: Negotiate volume pricing with Stripe
- **Monitoring**: Use AWS CloudWatch for integration health

---

## Risk Assessment

### High Risk
- **Stripe Dependency**: Single point of failure for payments
- **Email Deliverability**: Could affect customer communications

### Medium Risk
- **API Rate Limits**: Could limit scaling
- **Cost Increases**: Transaction fees grow with revenue

### Low Risk
- **CSV Export**: Simple, reliable format
- **Manual Network**: Controlled, predictable process

---

## Decision Summary

| Integration | Provider | Cost | Complexity | Risk |
|-------------|----------|------|-------------|------|
| Payments | Stripe | 2.9% + $0.30 | Medium | Medium |
| Email | Amazon SES | $0.10/1K emails | Low | Low |
| Accounting | CSV Export | $0 | Low | Low |
| Network | Manual | $0 | Low | Low |

---

*This document should be reviewed quarterly and updated as integration needs evolve.*
