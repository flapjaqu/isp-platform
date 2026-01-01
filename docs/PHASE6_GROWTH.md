# Phase 6 — Growth Features (Post-MVP)

## Purpose
Add advanced features for business growth, scalability, and competitive advantage.

## Milestones / Themes
- **[Promotions]** Discounts, referral codes, bundles
- **[Inventory]** Stock, assignments, RMAs
- **[Multi-location]** Multiple brands/regions support

## Deliverables

### Promotions and Marketing System

#### Discount Management
```sql
-- Discount codes table
discount_codes:
- id (primary key)
- code (unique)
- description
- discount_type (percentage, fixed_amount)
- discount_value
- minimum_amount
- usage_limit (total, per_customer)
- starts_at, expires_at
- is_active
- created_at, updated_at

-- Discount usage tracking
discount_usage:
- id (primary key)
- discount_id (foreign key)
- customer_id (foreign key)
- invoice_id (foreign key)
- discount_amount
- used_at
```

#### Referral Program
```sql
-- Referral program
referral_programs:
- id (primary key)
- name, description
- reward_type (credit, discount, cash)
- reward_amount
- referrer_reward
- referee_reward
- is_active

-- Referral tracking
referrals:
- id (primary key)
- program_id (foreign key)
- referrer_id (foreign key)
- referee_id (foreign key)
- status (pending, completed, expired)
- reward_given_at
- created_at
```

#### Service Bundles
```sql
-- Service bundles
bundles:
- id (primary key)
- name, description
- bundle_price
- is_active
- created_at, updated_at

-- Bundle components
bundle_components:
- id (primary key)
- bundle_id (foreign key)
- plan_id (foreign key)
- included_quantity
- created_at
```

#### Campaign Management
- **Campaign Creation**: Marketing campaigns with budgets and timelines
- **Targeting**: Customer segmentation for personalized offers
- **Analytics**: Campaign performance tracking and ROI calculation
- **Automation**: Automated campaign triggers based on customer behavior

### Inventory Management System

#### Equipment Tracking
```sql
-- Inventory items
inventory_items:
- id (primary key)
- sku (unique)
- name, description
- manufacturer, model
- cost_price, retail_price
- current_stock
- reorder_level
- location_id (foreign key)
- created_at, updated_at

-- Stock movements
stock_movements:
- id (primary key)
- item_id (foreign key)
- movement_type (in, out, adjustment)
- quantity
- reference_type (purchase, assignment, rma)
- reference_id
- created_at
```

#### Device Assignment Management
```sql
-- Device assignments
device_assignments:
- id (primary key)
- device_id (foreign key)
- service_id (foreign key)
- assigned_at
- returned_at
- assignment_status (active, returned, lost, damaged)
- assigned_by (user_id)
- notes
```

#### RMA Processing
```sql
-- RMA requests
rma_requests:
- id (primary key)
- customer_id (foreign key)
- device_id (foreign key)
- issue_description
- issue_type (defective, damaged, wrong_item)
- status (requested, approved, received, processed, completed)
- tracking_number
- created_at, updated_at
```

#### Vendor Integration
- **Purchase Orders**: Automated ordering based on stock levels
- **Receiving**: Inventory receiving and verification
- **Vendor Catalog**: Product information synchronization
- **Cost Tracking**: Purchase cost analysis and reporting

### Multi-Location Support

#### Brand Management
```sql
-- Brands/organizations
brands:
- id (primary key)
- name, legal_name
- domain, logo_url
- contact_info
- settings (JSON)
- is_active
- created_at, updated_at

-- Brand users
brand_users:
- id (primary key)
- brand_id (foreign key)
- user_id (foreign key)
- role
- permissions (JSON)
- created_at
```

#### Regional Configuration
```sql
-- Regions/locations
regions:
- id (primary key)
- brand_id (foreign key)
- name, timezone
- currency
- tax_configuration (JSON)
- supported_services (JSON)
- created_at, updated_at

-- Regional pricing
regional_pricing:
- id (primary key)
- region_id (foreign key)
- plan_id (foreign key)
- price
- effective_date
- expires_date
```

#### Data Partitioning
```sql
-- Customer data partitioning
customers:
- id (primary key)
- region_id (foreign key)
- brand_id (foreign key)
- partition_key (generated from region_id)
- ... other fields
```

#### Cross-Location Reporting
- **Consolidated Analytics**: Combined reporting across all locations
- **Comparative Analysis**: Performance comparison between regions
- **Roll-up Reporting**: Executive dashboards with aggregated data
- **Custom Reports**: Location-specific and cross-location reports

## Definition of Done
- [ ] Features integrate without destabilizing core billing/provisioning systems
- [ ] Migration and permission models support multi-tenant expansion
- [ ] Performance remains acceptable with increased scale and complexity
- [ ] Documentation covers all new capabilities and procedures
- [ ] Security model properly isolates data between brands/regions
- [ ] Reporting provides accurate cross-location analytics

## Success Metrics
- **[Promotions]** ≥ 15% increase in new customer acquisition
- **[Inventory]** ≥ 95% accuracy in stock tracking and assignments
- **[Multi-location]** Seamless operation across 3+ brands/regions

## Dependencies & Risks

### Dependencies
- Marketing automation tools
- Inventory management systems
- Multi-tenant architecture patterns
- Cross-location reporting requirements

### Risks
- **Complexity Management**: Increased system complexity affecting reliability
- **Data Isolation**: Cross-brand data leakage or mixing
- **Performance Impact**: Additional features degrading core performance
- **Migration Challenges**: Data migration for multi-location setup

## Technical Implementation Notes

### Multi-Tenant Architecture
```php
// Multi-tenant data access
class TenantAwareService {
    public function getCustomers($tenantId) {
        return $this->repository->findByTenant($tenantId);
    }
    
    public function ensureTenantIsolation($query) {
        return $query->where('tenant_id', $this->getCurrentTenant());
    }
}
```

### Promotion Engine
```php
class PromotionEngine {
    public function applyPromotions($cart, $customer) {
        $applicablePromotions = $this->findApplicablePromotions($cart, $customer);
        $discounts = [];
        
        foreach ($applicablePromotions as $promotion) {
            if ($this->isValidForCart($promotion, $cart)) {
                $discounts[] = $this->calculateDiscount($promotion, $cart);
            }
        }
        
        return $this->applyBestDiscount($discounts);
    }
}
```

### Inventory Optimization
```php
class InventoryOptimizer {
    public function calculateReorderPoints($itemId, $historicalData) {
        $averageUsage = $this->calculateAverageUsage($historicalData);
        $leadTime = $this->getSupplierLeadTime($itemId);
        $safetyStock = $this->calculateSafetyStock($averageUsage);
        
        return ($averageUsage * $leadTime) + $safetyStock;
    }
}
```

## Testing Strategy
- **Multi-tenant Testing**: Data isolation and permission testing
- **Promotion Testing**: Discount calculation and edge cases
- **Inventory Testing**: Stock tracking and assignment accuracy
- **Performance Testing**: Scale testing with multiple tenants
- **Security Testing**: Cross-brand data access prevention

## Migration Planning

### Data Migration
- **Customer Data**: Partition existing customers by region
- **Service Data**: Migrate services to appropriate regions
- **Historical Data**: Preserve audit trails across migration
- **Testing**: Comprehensive migration testing in staging

### Feature Rollout
- **Phased Deployment**: Gradual feature enablement
- **Feature Flags**: Toggle new features per tenant
- **Rollback Planning**: Quick rollback procedures
- **Monitoring**: Enhanced monitoring during rollout

## Next Phase Preparation
- Document multi-tenant architecture patterns
- Prepare scalability planning documentation
- Create feature development guidelines
- Set up cross-location analytics infrastructure
