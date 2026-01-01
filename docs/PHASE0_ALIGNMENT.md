# Phase 0 — Alignment (Week 0–1)

## Purpose
Lock MVP scope, define personas/workflows, choose integrations, and agree on delivery plan.

## Milestones
- **[M0.1 MVP scope locked]**
- **[M0.2 Personas + top workflows defined]**
- **[M0.3 Systems of record + integrations chosen]**
- **[M0.4 Delivery plan + acceptance criteria agreed]**

## Deliverables

### MVP Scope Document
- In-scope vs out-of-scope features
- MVP launch checklist
- Success criteria definition

### Personas + Workflows
- **Support Agent**: Customer lookup, service changes, billing inquiries
- **Customer**: Self-service portal usage
- **Installer/Field Tech**: Service activation, device management
- **Admin**: System configuration, user management

**Top 10 Workflows** (document happy path + failure path):
1. Create customer → create service → activate → bill → take payment → support ticket
2. Customer registration and onboarding
3. Service plan change
4. Payment processing (success/failure/retry)
5. Service suspension and reactivation
6. Device provisioning and replacement
7. Invoice generation and delivery
8. Support ticket lifecycle
9. Address and service location management
10. Audit trail review

### Source of Truth Map
- **Customer Identity**: Primary system for customer data
- **Service Status**: Network systems vs billing systems
- **Billing Status**: Invoicing system truth
- **Payments**: Payment processor truth
- **Inventory**: Device tracking system
- **Network State**: Provisioning systems

### Decision Log Template
Record and finalize these decisions:

#### Billing Model
- [ ] Prepaid vs postpaid (or hybrid)
- [ ] Billing cycle (monthly, quarterly, annual)
- [ ] Late payment policies
- [ ] Credit limits and thresholds

#### Proration Rules
- [ ] None vs daily vs minute-level
- [ ] Plan-change rules (immediate vs cycle boundary)
- [ ] Mid-cycle adjustments handling
- [ ] Refund calculation method

#### Service Types
- [ ] Fiber deployment
- [ ] Fixed wireless
- [ ] Reseller services
- [ ] Voice/phone services
- [ ] How each differs in provisioning + billing

#### Taxes and Fees
- [ ] Flat fees vs jurisdictional tax engine
- [ ] Tax calculation timing
- [ ] Fee structures (installation, equipment, etc.)
- [ ] Regulatory compliance requirements

#### Integration Choices
- [ ] **Payments**: Stripe, Adyen, PayPal, or other
- [ ] **Email**: SES, SendGrid, Mailgun, or self-hosted
- [ ] **Accounting**: QuickBooks, Xero, CSV export
- [ ] **Network Stack**: RADIUS/PPPoE, DHCP, OLT/ACS specifics
- [ ] **Monitoring**: Observability platform choice
- [ ] **Storage**: File storage for invoices/receipts

## Definition of Done
- [ ] All stakeholders agree on MVP workflows
- [ ] Non-goals explicitly documented
- [ ] Data ownership and source of truth assigned
- [ ] Integration targets selected and documented
- [ ] Launch success criteria defined and measurable
- [ ] Risk assessment completed for each integration
- [ ] Technical feasibility confirmed for all chosen integrations

## Success Metrics
- **[M0.1]** 100% agreement on MVP acceptance tests (written and reviewable)
- **[M0.2]** Top 10 workflows documented with clear happy path + failure path
- **[M0.3]** All integration decisions made with implementation timeline
- **[M0.4]** Delivery plan with milestones, owners, and dependencies approved

## Blocking Issues
Document any decisions that could block Phase 1:
- Integration vendor selection delays
- Stakeholder misalignment on scope
- Technical feasibility concerns
- Regulatory or compliance requirements

## Next Steps
Once Phase 0 is complete:
1. Begin Phase 1 data modeling
2. Set up development environments
3. Create initial repository structure
4. Start core schema development
