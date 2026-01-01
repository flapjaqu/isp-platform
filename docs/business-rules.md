# ISP Platform Business Rules

## Overview
This document defines the core business rules that govern the ISP Platform operations, including billing models, service types, proration policies, and tax handling.

---

## Billing Model

### Chosen Model: Postpaid Monthly Billing
**Decision**: Postpaid billing with monthly invoice generation

**Rationale**:
- Industry standard for ISP services
- Simpler implementation than prepaid
- Better cash flow for business
- Familiar to most customers

**Billing Cycle Rules**:
- **Billing Date**: 1st of each month
- **Invoice Generation**: Automatic on 1st day
- **Due Date**: 15th of month (14 days to pay)
- **Late Fees**: $10 or 1.5% monthly (whichever is higher)
- **Service Suspension**: 45 days after due date
- **Service Termination**: 90 days after due date

**Payment Processing Rules**:
- **Auto-Pay**: Processed on due date (15th)
- **Manual Payments**: Accepted anytime
- **Payment Methods**: Credit/Debit cards (MVP), ACH (Phase 2)
- **Retries**: 3 attempts on days 16, 23, 30
- **Receipts**: Issued immediately upon successful payment

---

## Proration Policy

### Chosen Policy: No Proration (MVP)
**Decision**: No mid-cycle billing adjustments in MVP

**Rationale**:
- Simplifies billing calculations
- Reduces customer confusion
- Easier to implement and test
- Can be added in Phase 2

**Proration Rules**:
```php
// No proration examples
Service Change Date | Effective Date | Billing Impact
January 15        | February 1     | Full month at new rate
March 20          | April 1        | Full month at new rate
November 25       | December 1     | Full month at new rate
```

**Future Proration Options**:
- **Daily Proration**: Calculate based on days in month
- **Partial Month**: Charge for remaining days
- **Credit System**: Account credits for cancellations

---

## Service Types and Pricing

### Supported Service Types (MVP)

#### 1. Fiber Internet
**Speed Tiers**:
- **Basic**: 100 Mbps download / 20 Mbps upload - $49.99/month
- **Standard**: 500 Mbps download / 100 Mbps upload - $79.99/month
- **Premium**: 1 Gbps download / 500 Mbps upload - $129.99/month

**Service Characteristics**:
- **Installation Fee**: $199.00 (one-time)
- **Equipment Fee**: $10.00/month (ONT rental)
- **Contract Term**: Month-to-month (no contract)
- **Data Caps**: None (unlimited)

#### 2. Fixed Wireless
**Speed Tiers**:
- **Basic**: 25 Mbps download / 5 Mbps upload - $39.99/month
- **Standard**: 50 Mbps download / 10 Mbps upload - $59.99/month
- **Premium**: 100 Mbps download / 20 Mbps upload - $89.99/month

**Service Characteristics**:
- **Installation Fee**: $149.00 (one-time)
- **Equipment Fee**: $15.00/month (CPE rental)
- **Contract Term**: Month-to-month (no contract)
- **Data Caps**: None (unlimited)

### Service Availability Rules
```php
// Service availability by address type
Address Type | Fiber | Fixed Wireless
Single Family | Yes   | Yes
Multi-Family | Yes   | Yes
Business     | Yes   | Yes
Rural        | No    | Yes
```

### Service Change Rules
- **Upgrades**: Effective next billing cycle
- **Downgrades**: Effective next billing cycle
- **Cancellations**: 30 days notice required
- **Temporary Suspends**: Available for military deployment, travel

---

## Taxes and Fees

### Chosen Approach: Flat Fees (MVP)
**Decision**: Simple flat-rate tax and fee structure

**Rationale**:
- Simplifies tax calculations
- Reduces compliance complexity
- Easy to communicate to customers
- Can be enhanced in Phase 2

### Tax Structure
```php
// Flat tax rates by jurisdiction
Jurisdiction | Tax Rate | Regulatory Fees
State        | 6.0%    | $2.00/month
County       | 1.5%    | $1.00/month
City         | 2.0%    | $0.50/month
Federal      | 0.0%    | $0.00/month
```

### Fee Structure
```php
// Monthly recurring fees
Regulatory Fee: $3.50/month
Administrative Fee: $2.00/month
Equipment Rental: $10-15/month (varies by service)
```

### Billing Calculation Example
```php
// Example: Fiber Standard service
Base Price: $79.99
State Tax (6%): $4.80
County Tax (1.5%): $1.20
City Tax (2%): $1.60
Regulatory Fee: $3.50
Administrative Fee: $2.00
Equipment Rental: $10.00
Total Monthly: $103.09
```

---

## Customer Account Rules

### Account Creation Rules
- **Minimum Age**: 18 years or older
- **Identification**: Valid government ID required
- **Service Address**: Must be physical address (no PO boxes)
- **Billing Address**: Can be different from service address
- **Credit Check**: Not required for MVP (all customers approved)

### Account Management Rules
```php
// Account status transitions
Status      | Trigger                    | Actions Required
Pending     | Account created            | Complete verification
Active      | Service activated          | Normal billing
Suspended   | Non-payment                | Payment to reactivate
Cancelled   | Customer request/expired   | Final invoice generated
```

### Contact Information Rules
- **Primary Email**: Required for billing notifications
- **Phone Number**: Required for service notifications
- **Emergency Contact**: Optional but recommended
- **Communication Preferences**: Email, SMS, Phone, Mail

---

## Service Provisioning Rules

### Installation Rules
- **Installation Window**: 4-hour window (8am-12pm, 12pm-4pm, 4pm-8pm)
- **Installation Time**: 2-4 hours typical
- **Rescheduling**: 24-hour notice required
- **Cancellation**: No fee if cancelled 24+ hours in advance

### Equipment Rules
```php
// Equipment assignment and tracking
Equipment Type | Monthly Fee | Replacement Cost | Lifespan
ONT (Fiber)    | $10.00     | $299.00         | 5 years
CPE (Wireless) | $15.00     | $199.00         | 3 years
Router         | $5.00      | $99.00          | 3 years
```

### Service Quality Standards
- **Uptime Guarantee**: 99.5% (excluding maintenance)
- **Speed Guarantee**: 80% of advertised speed
- **Latency**: <50ms for fiber, <100ms for wireless
- **Packet Loss**: <1%

---

## Support and Service Rules

### Support Ticket Rules
```php
// Ticket priority and response times
Priority | Response Time | Resolution Time
Critical | 2 hours       | 24 hours
High     | 8 hours       | 72 hours
Medium   | 24 hours      | 5 business days
Low      | 48 hours      | 10 business days
```

### Service Outage Rules
- **Planned Maintenance**: 48-hour advance notice
- **Emergency Maintenance**: No notice required
- **Service Credits**: $1/day for outages >4 hours
- **Communication**: Email, SMS, and website banner

### Troubleshooting Rules
- **First-Level Support**: Basic connectivity issues
- **Second-Level Support**: Advanced technical issues
- **Field Technician**: On-site service required
- **Escalation**: Management approval for complex issues

---

## Payment and Collections Rules

### Payment Processing Rules
```php
// Payment retry schedule
Attempt | Day of Month | Method
1        | 16           | Auto-pay retry
2        | 23           | Auto-pay retry
3        | 30           | Manual notification
```

### Collections Rules
- **Late Notices**: Sent on days 16, 23, 30
- **Suspension Notice**: Sent on day 35
- **Service Suspension**: Processed on day 45
- **Final Notice**: Sent on day 60
- **Service Termination**: Processed on day 90

### Credit and Refund Rules
- **Service Credits**: Issued for outages and service issues
- **Refunds**: Pro-rated for service cancellations
- **Dispute Resolution**: 30-day investigation period
- **Chargebacks**: Handled according to payment processor rules

---

## Data and Privacy Rules

### Data Collection Rules
- **Personal Information**: Name, address, contact details
- **Service Information**: Usage statistics, service history
- **Payment Information**: Billing history, payment methods
- **Support Information**: Ticket history, communication logs

### Data Retention Rules
```php
// Data retention periods
Data Type                | Retention Period
Customer Accounts        | 7 years after cancellation
Billing Records           | 7 years (IRS requirement)
Payment Information      | 3 years after last payment
Support Tickets           | 3 years after resolution
Service Usage Data        | 1 year
```

### Privacy and Security Rules
- **Data Encryption**: All sensitive data encrypted at rest
- **Access Control**: Role-based access to customer data
- **Audit Logging**: All data access logged
- **Data Breach**: 72-hour notification requirement

---

## Reporting and Compliance Rules

### Financial Reporting Rules
- **Daily Revenue**: Automatic daily revenue calculation
- **Monthly Financials**: Monthly P&L and balance sheet
- **Tax Reporting**: Quarterly and annual tax filings
- **Audit Trail**: Complete audit trail for all transactions

### Regulatory Compliance Rules
- **FCC Requirements**: Net neutrality, privacy disclosures
- **Tax Compliance**: Sales tax collection and remittance
- **Payment Compliance**: PCI DSS requirements
- **Data Privacy**: GDPR/CCPA compliance as applicable

---

## Business Logic Validation

### Validation Rules
```php
// Account validation examples
function validateAccount($account) {
    // Email format validation
    if (!filter_var($account['email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    
    // Phone number validation
    if (!preg_match('/^\d{10}$/', $account['phone'])) {
        return false;
    }
    
    // Address validation
    if (empty($account['service_address'])) {
        return false;
    }
    
    return true;
}
```

### Business Rule Enforcement
- **Database Constraints**: Enforce data integrity at database level
- **Application Validation**: Server-side validation of all inputs
- **Client-Side Validation**: User-friendly error messages
- **Audit Logging**: Log all business rule violations

---

## Rule Modification Process

### Rule Change Procedure
1. **Proposal**: Document proposed rule change
2. **Review**: Business and technical review
3. **Testing**: Impact assessment and testing
4. **Approval**: Management approval required
5. **Implementation**: Code changes and documentation updates
6. **Communication**: Notify affected customers and staff

### Rule Versioning
- **Documentation**: Version control for all rule documents
- **Effective Dates**: Clear effective dates for rule changes
- **Grandfathering**: Policy for existing customers
- **Communication Plan**: Customer notification strategy

---

*This document should be reviewed quarterly and updated as business requirements evolve.*
