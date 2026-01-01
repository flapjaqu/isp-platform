# ISP Platform Roadmap (Execution-Ready)

## Guiding assumptions (edit as needed)
- **[Primary users]** Support agent, customer, installer/field tech, admin
- **[Core domains]** Customer/account, service/subscription, billing/payments, provisioning, support/tickets
- **[Operating mode]** Ship "thin vertical slices" (data model → UI → workflow → audit/observability) per capability

---

# Phase 0 — Alignment (Week 0–1)

## Milestones
- **[M0.1 MVP scope locked]**
- **[M0.2 Personas + top workflows defined]**
- **[M0.3 Systems of record + integrations chosen]**
- **[M0.4 Delivery plan + acceptance criteria agreed]**

## Deliverables
- **[MVP scope doc]** In-scope vs out-of-scope, MVP launch checklist
- **[Personas + workflows]** e.g. "create customer → create service → activate → bill → take payment → support ticket"
- **[Source of truth map]** For customer identity, service status, billing status, payments, inventory, network state
- **[Decision log]** Billing model, proration rules, service types, required integrations

## Decisions checklist (explicit)
- **[Billing model]** Prepaid vs postpaid (or hybrid)
- **[Proration]** None vs daily vs minute-level; plan-change rules; mid-cycle adjustments
- **[Service types]** Fiber / fixed wireless / reseller / voice; how they differ in provisioning + billing
- **[Taxes/fees]** Flat fees vs jurisdictional tax engine (now or later)
- **[Integrations]**
  - Payments (Stripe/Adyen/etc.)
  - Email (SES/SendGrid)
  - Accounting export target (QuickBooks/Xero/CSV)
  - Network stack (RADIUS/PPPoE, DHCP, OLT/ACS)

## Definition of Done
- **[DoD]** Everyone agrees on: MVP workflows, non-goals, data ownership, integration targets, and "launch success" criteria.

## Suggested success metrics
- **[Metric]** 100% agreement on MVP acceptance tests (written and reviewable)
- **[Metric]** Top 10 workflows documented with clear "happy path" + "failure path"

---

# Phase 1 — MVP Foundation (Weeks 1–4)

## Milestones
- **[M1.1 Core schema + migrations complete]**
- **[M1.2 Auth/RBAC + audit logging working]**
- **[M1.3 Admin UI CRUD + search + timeline]**

## Deliverables
- **[Core data model]**
  - Customers, accounts
  - Services/subscriptions
  - Plans/pricing
  - Addresses (service vs billing)
  - Devices (ONT/CPE), assignments
  - Tickets (basic)
- **[Auth & roles]** Admin, support, installer, read-only
- **[Audit logging]** Who changed what, when; store before/after (at least diffs)
- **[Internal admin UI]**
  - CRUD: customers/services/plans
  - Search (by name, email, address, service ID)
  - Activity timeline (customer-centric)

## Definition of Done
- **[DoD]** A support agent can create a customer + service, assign a plan, attach an address/device, and see a full audit trail.

## Suggested success metrics
- **[Metric]** < 1 minute median time to find a customer from any identifier
- **[Metric]** 100% of admin mutations generate audit events

## Key dependencies/risks
- **[Risk]** Data model changes later can ripple; mitigate via migration discipline + fixtures + contract tests.

---

# Phase 2 — Billing + Payments (Weeks 4–8)

## Milestones
- **[M2.1 Invoicing engine produces correct invoices]**
- **[M2.2 Payments integration live (card/ACH)]**
- **[M2.3 Dunning + receipts + exports operational]**

## Deliverables
- **[Invoicing]**
  - Monthly invoice generation (scheduled job)
  - Taxes/fees (simple first)
  - Credits/adjustments
  - PDF generation + email delivery
- **[Payments]**
  - Card and/or ACH
  - Webhooks handling (idempotent)
  - Payment retries, dunning states, receipts
- **[Exports]**
  - CSV baseline
  - QuickBooks/Xero-style mapping (if needed)

## Definition of Done
- **[DoD]** For a test cohort: invoices generate automatically, can be paid, receipts sent, and billing states remain consistent after retries/webhook duplication.

## Suggested success metrics
- **[Metric]** 0 invoice-generation failures in a full month simulation run
- **[Metric]** Webhook processing is idempotent (duplicate events do not duplicate payments)

## Key dependencies/risks
- **[Risk]** Proration edge cases explode complexity; consider "no proration in MVP" or "daily proration only."

---

# Phase 3 — Provisioning & Service Activation (Weeks 6–12)

## Milestones
- **[M3.1 Provisioning workflows implemented]**
- **[M3.2 Network integrations connected]**
- **[M3.3 Reliable job system + runbooks]**

## Deliverables
- **[Workflows]** New install, suspend, resume, cancel, plan change
- **[Integrations]** RADIUS/PPPoE, DHCP, OLT/ACS (whichever applies)
- **[Operational tooling]**
  - Job queue with retries/backoff
  - Idempotency keys per operation
  - Dead-letter queue + replay tooling
  - Runbooks (how to troubleshoot/rollback)

## Definition of Done
- **[DoD]** A service can be activated end-to-end with deterministic state transitions; failures are visible, recoverable, and do not double-provision.

## Suggested success metrics
- **[Metric]** ≥ 95% activations succeed without manual intervention (in staging pilot)
- **[Metric]** Mean time to recover a failed provisioning job < 30 minutes

## Key dependencies/risks
- **[Risk]** Network systems are often "eventually consistent" and error-prone; design around retries + reconciliation jobs.

---

# Phase 4 — Customer Portal (Weeks 10–16)

## Milestones
- **[M4.1 Customer auth + account view]**
- **[M4.2 Payments + autopay enabled]**
- **[M4.3 Support entry points live]**

## Deliverables
- **[Self-service]** View bills, pay invoice, autopay, profile updates, service status
- **[Support]** Ticket submission, outage banner, appointment requests (even if manual on backend)

## Definition of Done
- **[DoD]** A customer can log in, view/pay bills, enable autopay, and open a ticket—without staff intervention.

## Suggested success metrics
- **[Metric]** % of payments done via portal
- **[Metric]** Ticket deflection (portal vs phone/email)

---

# Phase 5 — Reliability, Security, Scale (Ongoing / Weeks 12–20)

## Milestones
- **[M5.1 Observability baseline]**
- **[M5.2 Security hardening]**
- **[M5.3 Performance tuning + load tests]**

## Deliverables
- **[Observability]** Structured logs, metrics, tracing, alerting; SLOs for billing + provisioning
- **[Security]** 2FA for staff, least privilege, secrets management, PII policy, backups/restore drills
- **[Performance]** DB indexing review, background processing tuning, load tests

## Definition of Done
- **[DoD]** You can detect and diagnose billing/provisioning failures quickly, restore from backup, and meet target latency/throughput.

## Suggested success metrics
- **[Metric]** SLO compliance for invoice generation + provisioning
- **[Metric]** Recovery time objective (RTO) proven via restore exercise

---

# Phase 6 — Hybrid Cloud Infrastructure (Weeks 18–24)

## Milestones
- **[M6.1 Multi-node clustering implemented]**
- **[M6.2 Virtualization management (KVM/LXC/Docker) live]**
- **[M6.3 Resource pooling and auto-scaling operational]**

## Deliverables
- **[Cluster Management]**
  - Multi-node orchestration (Proxmox-inspired)
  - Resource allocation across nodes
  - Live migration of VMs/containers
  - High availability with automatic failover
- **[Virtualization Platform]**
  - KVM/QEMU VM management
  - LXC/LXD container management
  - Docker container orchestration
  - Storage management (Ceph integration)
- **[Resource Management]**
  - CPU/Memory pooling and allocation
  - Storage provisioning and quotas
  - Network IP management
  - Load balancing and traffic distribution

## Definition of Done
- **[DoD]** A VM/container can be created on any node, migrated live between nodes, and automatically failover if a node goes down.

## Suggested success metrics
- **[Metric]** ≥ 99.9% uptime for hosted services
- **[Metric]** < 30 seconds average VM/container provisioning time
- **[Metric]** Zero-downtime migration success rate > 95%

---

# Phase 7 — Web Hosting Control Panel (Weeks 22–28)

## Milestones
- **[M7.1 Web hosting management interface live]**
- **[M7.2 Domain and email management operational]**
- **[M7.3 Application installer and SSL management working]**

## Deliverables
- **[Hosting Management]**
  - cPanel-inspired control panel
  - File manager with web-based editor
  - Domain registration and management
  - Subdomain and addon domain support
- **[Email Services]**
  - Email account management
  - Webmail interface (Roundcube-like)
  - Spam filtering and virus protection
  - Auto-responders and forwarding
- **[Developer Tools]**
  - Database management (MySQL/PostgreSQL)
  - FTP/SFTP account management
  - Git repository integration
  - SSH key management
- **[Security Features]**
  - SSL certificate automation (Let's Encrypt)
  - Password-protected directories
  - IP blocking and access control
  - Malware scanning

## Definition of Done
- **[DoD]** A customer can register a domain, create email accounts, install WordPress, and manage all aspects of their hosting through the control panel.

## Suggested success metrics
- **[Metric]** < 2 minutes average time for new domain setup
- **[Metric]** 90% of customers can manage hosting without support
- **[Metric]** SSL certificate provisioning成功率 > 99%

---

# Phase 8 — Business Tools Suite (Weeks 26–32)

## Milestones
- **[M8.1 WYSIWYG website builder launched]**
- **[M8.2 Design and business planning tools live]**
- **[M8.3 Marketing automation platform operational]**

## Deliverables
- **[Website Builder]**
  - Drag-and-drop WYSIWYG editor
  - Template library with industry themes
  - Mobile-responsive design
  - SEO optimization tools
- **[Design Tools]**
  - Logo designer with templates
  - Business card creator
  - Image editor with stock photos
  - Form builder with custom fields
- **[Business Planning]**
  - Business plan generator
  - Terms of service creator
  - Project collaboration tools
  - Document template library
- **[Marketing Suite]**
  - Email marketing system
  - Newsletter management
  - Social media integration
  - Analytics dashboard

## Definition of Done
- **[DoD]** A small business can create a complete online presence (website, branding, marketing) without technical expertise.

## Suggested success metrics
- **[Metric]** < 30 minutes average time to launch a basic website
- **[Metric]** 80% of business tool users are non-technical
- **[Metric]** Customer satisfaction score > 4.5/5

---

# Phase 9 — Advanced Services (Weeks 30–36)

## Milestones
- **[M9.1 Image hosting and pastebin services live]**
- **[M9.2 Encrypted email gateway operational]**
- **[M9.3 In-house Git platform launched]**

## Deliverables
- **[Content Services]**
  - Image hosting with expiration options
  - Pastebin-like text sharing
  - Password-protected sharing
  - CDN integration for fast delivery
- **[Communication Services]**
  - Encrypted email gateway (Hushmail-like)
  - Secure messaging platform
  - Video conferencing integration
  - VoIP services
- **[Development Platform]**
  - GitHub/GitLab alternative
  - CI/CD pipeline integration
  - Code review tools
  - Project management features
- **[Community Features]**
  - Customer support forum
  - Knowledge base system
  - AI chatbot assistant
  - Peer collaboration platform

## Definition of Done
- **[DoD]** All advanced services are integrated with the main platform and share unified authentication and billing.

## Suggested success metrics
- **[Metric]** < 5 seconds average image upload time
- **[Metric]** 99.9% email delivery success rate
- **[Metric]** Developer platform adoption by 20% of technical customers

---

# Phase 10 — Ecosystem & Growth (Post-MVP, Weeks 34+)

## Milestones / themes
- **[Marketplace]** Third-party app store and integrations
- **[API Platform]** Developer ecosystem and partnerships
- **[Global Expansion]** Multi-region deployment and localization
- **[AI Features]** Intelligent automation and predictive analytics
- **[Enterprise Features]** Advanced security, compliance, and SLAs

## Deliverables
- **[Marketplace]**
  - App store for third-party integrations
  - Developer monetization platform
  - API documentation and SDKs
  - Partner certification program
- **[Advanced Analytics]**
  - Predictive resource planning
  - Customer behavior analysis
  - Revenue forecasting
  - Performance optimization AI
- **[Enterprise Features]**
  - Advanced compliance (SOC2, ISO27001)
  - Custom SLA management
  - Dedicated account management
  - White-label options

## Definition of Done
- **[DoD]** Platform can support enterprise customers while maintaining simplicity for small businesses and individuals.

---

# Phase 11 — Growth Features (Legacy - Integrated into Phase 10)

## Milestones / themes
- **[Promotions]** Discounts, referral codes, bundles
- **[Inventory]** Stock, assignments, RMAs
- **[Multi-location / multi-tenant]** Multiple brands/regions; data partitioning + RBAC scopes

## Definition of Done
- **[DoD]** Features are additive without destabilizing billing/provisioning; strong migration + permission model supports expansion.

---

# Cross-phase "non-negotiables" (recommended)
- **[State machine for Service + Billing]** Explicit statuses and transitions (prevents "ghost active but unpaid" states)
- **[Idempotency everywhere]** Especially payments webhooks + provisioning jobs
- **[Auditability]** Support actions must be traceable

---

# Quick-start checklist for Week 0
- [ ] Confirm MVP scope and write acceptance tests
- [ ] Choose integrations (payments, email, accounting, network)
- [ ] Document personas + top 10 workflows
- [ ] Decide billing model + proration rules
- [ ] Agree on "source of truth" per domain
- [ ] Set up repo + CI/CD + staging environment
- [ ] Define data model sketch (ERD or similar)
- [ ] Choose tech stack (if not already decided)
