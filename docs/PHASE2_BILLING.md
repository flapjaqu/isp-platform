# Phase 2 — Billing + Payments (Weeks 4–8)

## Purpose
Implement invoicing engine, payment processing, dunning workflows, and accounting exports.

## Milestones
- **[M2.1 Invoicing engine produces correct invoices]**
- **[M2.2 Payments integration live (card/ACH)]**
- **[M2.3 Dunning + receipts + exports operational]**

## Deliverables

### Invoicing Engine

#### Invoice Generation System
```sql
-- Invoices table
invoices:
- id (primary key)
- account_id (foreign key)
- invoice_number (unique)
- issue_date, due_date
- status (draft, sent, paid, overdue, void)
- subtotal, tax_amount, total_amount
- paid_amount
- created_at, updated_at

-- Invoice line items
invoice_line_items:
- id (primary key)
- invoice_id (foreign key)
- description
- quantity
- unit_price
- amount
- service_id (foreign key, nullable)
- created_at, updated_at

-- Payments table
payments:
- id (primary key)
- invoice_id (foreign key)
- amount
- payment_method (card, ach, check, cash)
- payment_status (pending, completed, failed, refunded)
- transaction_id (external payment processor)
- created_at, updated_at
```

#### Monthly Invoice Generation
- **Scheduled Job**: Runs on billing cycle (e.g., 1st of each month)
- **Service Billing**: Generate line items for all active services
- **Proration Handling**: Based on Phase 0 decisions
- **Tax Calculation**: Apply taxes/fees per configuration
- **Invoice Assembly**: Combine line items, calculate totals
- **Draft Review**: Allow manual review before sending

#### Tax and Fee Management
```sql
-- Tax rules table
tax_rules:
- id (primary key)
- jurisdiction (state, city, county)
- tax_rate
- tax_type (sales, utility, regulatory)
- is_active
- effective_date, expiry_date

-- Fee configurations
fees:
- id (primary key)
- name, description
- amount_type (fixed, percentage)
- amount
- applies_to (all_services, specific_types)
- is_active
```

#### Credits and Adjustments
```sql
-- Credits table
credits:
- id (primary key)
- account_id (foreign key)
- amount
- reason
- status (available, applied, expired)
- expires_at
- created_at, applied_at

-- Adjustments table
adjustments:
- id (primary key)
- invoice_id (foreign key)
- amount
- reason
- adjustment_type (discount, fee, correction)
- created_by (user_id)
- created_at
```

#### Invoice Delivery
- **PDF Generation**: Professional invoice templates
- **Email Delivery**: Automated sending with attachments
- **Customer Portal**: Web access to invoice history
- **Print Options**: Mail delivery for customers without email

### Payment Processing

#### Payment Integration Architecture
```
Customer Portal → Payment Gateway → Bank/Processor
                    ↓
               Webhook Handler → Database Update
                    ↓
               Receipt Generation → Email Delivery
```

#### Supported Payment Methods
- **Credit/Debit Cards**: Visa, Mastercard, Discover, Amex
- **ACH Bank Transfer**: Direct bank account payments
- **Manual Payments**: Checks, cash (admin entry)
- **Future**: Digital wallets, crypto (post-MVP)

#### Payment Gateway Integration
- **Provider Selection**: Stripe, Adyen, or per Phase 0 decision
- **Tokenization**: Secure storage of payment methods
- **PCI Compliance**: Never store raw card numbers
- **Webhook Handling**: Idempotent processing of payment events

#### Payment Workflows
1. **Initiation**: Customer initiates payment from portal
2. **Authorization**: Payment gateway processes transaction
3. **Confirmation**: Success/failure response to system
4. **Recording**: Update payment status in database
5. **Notification**: Send receipt to customer
6. **Reconciliation**: Match with bank statements

#### Dunning Management
```sql
-- Dunning campaigns
dunning_campaigns:
- id (primary key)
- name
- days_overdue_1, days_overdue_2, days_overdue_3
- action_1, action_2, action_3 (email, letter, suspension)
- is_active

-- Dunning events
dunning_events:
- id (primary key)
- account_id (foreign key)
- invoice_id (foreign key)
- campaign_step
- action_taken
- sent_at
```

#### Dunning Workflow
- **Day 1-3**: Friendly payment reminder email
- **Day 7-10**: Second notice with late fee warning
- **Day 14-21**: Final notice before suspension
- **Day 30**: Service suspension notification
- **Day 45**: Account escalation to collections

#### Receipt Generation
- **Automatic**: Sent immediately after successful payment
- **Templates**: Professional receipt with company branding
- **Delivery**: Email + portal access
- **Archival**: Long-term storage for tax purposes

### Accounting Exports

#### Export Formats
- **CSV**: Universal format for import into any system
- **QuickBooks**: Direct import format
- **Xero**: Direct import format
- **Custom**: Configurable for specific accounting systems

#### Export Data Structure
```csv
Date,Invoice Number,Customer Name,Description,Amount,Tax,Total,Payment Method,Status
2024-01-01,INV-001,John Doe,Monthly Fiber Service,50.00,4.25,54.25,CARD,Paid
```

#### Export Scheduling
- **Daily**: Payment and refund exports
- **Monthly**: Complete invoice and payment summary
- **On-demand**: Manual export for specific date ranges

#### Reconciliation Support
- **Transaction Matching**: Match payments to invoices
- **Discrepancy Reports**: Flag unmatched transactions
- **Audit Trail**: Track all export activities

## Definition of Done
- [ ] Monthly invoices generate automatically for all active services
- [ ] Invoices can be paid via card/ACH with proper error handling
- [ ] Payment webhooks are processed idempotently
- [ ] Dunning emails are sent at appropriate intervals
- [ ] Receipts are generated and delivered automatically
- [ ] Accounting exports match payment processor statements
- [ ] All billing states remain consistent after failures/retries
- [ ] Tax calculations are accurate for configured jurisdictions

## Success Metrics
- **[M2.1]** 0 invoice-generation failures in a full month simulation run
- **[M2.2]** Webhook processing is idempotent (duplicate events do not duplicate payments)
- **[M2.3]** ≥ 95% of payments processed without manual intervention

## Dependencies & Risks

### Dependencies
- Payment gateway account and API keys
- Email delivery service (SES/SendGrid)
- Tax rate data for jurisdictions
- Accounting system requirements

### Risks
- **Proration Complexity**: Edge cases can cause billing errors
- **Payment Failures**: Gateway downtime or processing errors
- **Tax Compliance**: Incorrect tax rates can cause legal issues
- **Data Consistency**: Race conditions between invoicing and payments

## Technical Implementation Notes

### Idempotency Patterns
```php
// Webhook processing example
function processPaymentWebhook($webhookId, $paymentData) {
    if (webhookAlreadyProcessed($webhookId)) {
        return; // Skip duplicate
    }
    
    $payment = createPaymentRecord($paymentData);
    updateInvoiceStatus($payment);
    sendReceipt($payment);
    markWebhookProcessed($webhookId);
}
```

### Error Handling
- **Retry Logic**: Exponential backoff for failed operations
- **Dead Letter Queue**: Manual review for persistent failures
- **Circuit Breaker**: Prevent cascade failures
- **Monitoring**: Alert on high error rates

### Security Considerations
- **PCI Compliance**: Never store raw payment data
- **Encryption**: Encrypt sensitive billing data at rest
- **Access Control**: Limit billing system access
- **Audit Trail**: Log all billing-related actions

## Testing Strategy
- **Unit Tests**: Invoice calculation logic
- **Integration Tests**: Payment gateway webhook handling
- **End-to-End Tests**: Complete billing cycle
- **Load Tests**: Monthly billing run performance
- **Security Tests**: PCI compliance validation

## Performance Considerations
- **Batch Processing**: Generate invoices in batches
- **Database Indexing**: Optimize billing queries
- **Caching**: Cache tax rates and fee calculations
- **Async Processing**: Handle webhooks asynchronously

## Next Phase Preparation
- Document billing API for customer portal integration
- Prepare provisioning integration hooks
- Set up billing-specific monitoring and alerting
- Create billing data backup and recovery procedures
