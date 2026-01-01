# Phase 3 — Provisioning & Service Activation (Weeks 6–12)

## Purpose
Implement service provisioning workflows, network integrations, and reliable job orchestration system.

## Milestones
- **[M3.1 Provisioning workflows implemented]**
- **[M3.2 Network integrations connected]**
- **[M3.3 Reliable job system + runbooks]**

## Deliverables

### Provisioning Workflows

#### Service State Machine
```sql
-- Service states and transitions
service_states:
- pending_provisioning
- provisioning
- active
- suspended
- cancelled
- failed

-- Provisioning jobs table
provisioning_jobs:
- id (primary key)
- service_id (foreign key)
- job_type (activate, suspend, resume, cancel, plan_change)
- status (pending, running, completed, failed, cancelled)
- idempotency_key (unique)
- started_at, completed_at
- retry_count
- error_message
- job_data (JSON)
```

#### Core Workflows

##### New Install Workflow
```
1. Service created → pending_provisioning
2. Generate provisioning job (activate)
3. Assign device/ONT if needed
4. Configure network access (RADIUS/DHCP)
5. Activate service in billing system
6. Send activation confirmation
7. Update service status → active
```

##### Suspension Workflow
```
1. Suspension requested → generate job (suspend)
2. Disable network access (RADIUS/DHCP)
3. Update billing status (no further charges)
4. Send suspension notification
5. Update service status → suspended
```

##### Resume/Reactivation Workflow
```
1. Resume requested → generate job (resume)
2. Verify payment status
3. Re-enable network access
4. Update billing status (resume charges)
5. Send reactivation confirmation
6. Update service status → active
```

##### Cancellation Workflow
```
1. Cancellation requested → generate job (cancel)
2. Disable network access immediately
3. Schedule device recovery
4. Final billing calculation
5. Send cancellation confirmation
6. Update service status → cancelled
```

##### Plan Change Workflow
```
1. Plan change requested → generate job (plan_change)
2. Calculate proration/fees
3. Update billing plan
4. Configure new service parameters
5. Send confirmation
6. Update service plan
```

### Network Integrations

#### RADIUS/PPPoE Integration
```php
// RADIUS integration example
class RadiusIntegration {
    public function createUser($username, $password, $servicePlan) {
        // Create RADIUS user record
        // Set bandwidth limits based on plan
        // Set session timeout
    }
    
    public function suspendUser($username) {
        // Disable RADIUS authentication
        // Set session limit to 0
    }
    
    public function resumeUser($username) {
        // Re-enable RADIUS authentication
        // Restore original limits
    }
}
```

#### DHCP Integration
```php
// DHCP integration for IP assignment
class DhcpIntegration {
    public function assignStaticIP($macAddress, $ipAddress) {
        // Add DHCP reservation
        // Configure VLAN assignment
    }
    
    public function removeReservation($macAddress) {
        // Remove DHCP reservation
        // Free up IP address
    }
}
```

#### OLT/ACS Integration (Fiber)
```php
// OLT integration for fiber services
class OltIntegration {
    public function provisionOnt($serialNumber, $port, $profile) {
        // Configure ONT on specified port
        // Apply service profile
        // Enable optical port
    }
    
    public function disableOnt($serialNumber) {
        // Disable ONT port
        // Remove service profile
    }
}
```

#### Integration Architecture
```
Provisioning Engine → Network Adapters → Network Equipment
                        ↓
                    Job Queue → Workers → External APIs
                        ↓
                    Status Updates → Database → Notifications
```

### Operational Tooling

#### Job Queue System
```sql
-- Jobs table (generic queue system)
jobs:
- id (primary key)
- queue_name (provisioning, billing, notifications)
- job_class (ActivateService, SuspendService, etc.)
- payload (JSON)
- attempts
- reserved_at, available_at
- created_at
```

#### Retry and Backoff Logic
```php
class ProvisioningJob {
    public function execute() {
        try {
            $this->performProvisioning();
            $this->markCompleted();
        } catch (Exception $e) {
            $this->handleFailure($e);
        }
    }
    
    private function handleFailure($exception) {
        $this->retryCount++;
        if ($this->retryCount < $this->maxRetries) {
            $delay = $this->calculateBackoff();
            $this->retry($delay);
        } else {
            $this->markFailed();
            $this->escalateToHuman();
        }
    }
}
```

#### Dead Letter Queue
```sql
-- Failed jobs requiring manual intervention
failed_jobs:
- id (primary key)
- job_id (foreign key)
- queue_name
- exception_message
- exception_trace
- failed_at
```

#### Idempotency Keys
```php
// Ensure operations are safe to retry
class ProvisioningService {
    public function activateService($serviceId, $idempotencyKey) {
        if ($this->alreadyProcessed($idempotencyKey)) {
            return $this->getResult($idempotencyKey);
        }
        
        $result = $this->performActivation($serviceId);
        $this->recordResult($idempotencyKey, $result);
        return $result;
    }
}
```

#### Monitoring and Alerting
```php
class ProvisioningMonitor {
    public function checkJobHealth() {
        $staleJobs = $this->findStaleJobs();
        $highFailureRate = $this->calculateFailureRate();
        
        if ($staleJobs > 10) {
            $this->alertTeam('High number of stale provisioning jobs');
        }
        
        if ($highFailureRate > 0.1) {
            $this->alertTeam('High provisioning failure rate');
        }
    }
}
```

### Runbooks and Documentation

#### Troubleshooting Runbooks

##### Service Activation Failure
1. **Check Job Status**: Look for failed provisioning jobs
2. **Verify Network Access**: Test RADIUS authentication
3. **Device Status**: Confirm ONT/CPE is online
4. **Configuration Review**: Verify service profile applied
5. **Manual Override**: Use admin tools to force activation

##### Payment Processing Failure
1. **Check Payment Gateway**: Verify API status
2. **Review Webhook Logs**: Check for webhook failures
3. **Customer Payment Method**: Validate card/bank details
4. **Retry Logic**: Manually retry failed payments
5. **Manual Payment**: Record offline payment if needed

##### Network Integration Failure
1. **API Connectivity**: Test network device connectivity
2. **Authentication**: Verify API credentials
3. **Rate Limiting**: Check for API rate limits
4. **Configuration**: Review device configuration
5. **Fallback**: Use manual configuration process

#### Operational Procedures

##### Daily Health Checks
- [ ] Check job queue backlog
- [ ] Review failed jobs count
- [ ] Verify network system connectivity
- [ ] Check payment gateway status
- [ ] Review customer service metrics

##### Weekly Maintenance
- [ ] Clear old completed jobs
- [ ] Review and update runbooks
- [ ] Test backup and recovery procedures
- [ ] Update documentation
- [ ] Performance review

##### Monthly Reviews
- [ ] Analyze provisioning success rates
- [ ] Review payment processing metrics
- [ ] Update capacity planning
- [ ] Security audit
- [ ] Disaster recovery testing

## Definition of Done
- [ ] Service can be activated end-to-end with deterministic state transitions
- [ ] All provisioning workflows handle failures gracefully
- [ ] Network integrations are tested and reliable
- [ ] Job queue system handles retries and backoff correctly
- [ ] Failed operations are visible and recoverable
- [ ] No double-provisioning occurs on retries
- [ ] Runbooks exist for all failure scenarios
- [ ] Monitoring alerts trigger for operational issues

## Success Metrics
- **[M3.1]** ≥ 95% activations succeed without manual intervention (in staging pilot)
- **[M3.2]** Network integrations maintain 99.9% uptime
- **[M3.3]** Mean time to recover a failed provisioning job < 30 minutes

## Dependencies & Risks

### Dependencies
- Network equipment API access
- RADIUS/DHCP server configuration
- Job queue infrastructure
- Monitoring and alerting systems

### Risks
- **Network Reliability**: External systems may be unavailable
- **Configuration Drift**: Network configs may become inconsistent
- **Performance**: High volume may overwhelm job queue
- **Security**: Network system credentials must be protected

## Technical Implementation Notes

### Error Recovery Patterns
```php
class ProvisioningOrchestrator {
    public function handleFailure($job, $exception) {
        switch ($exception->getCode()) {
            case self::NETWORK_TIMEOUT:
                return $this->retryWithBackoff($job);
            case self::AUTHENTICATION_ERROR:
                return $this->escalateToOps($job);
            case self::CONFIGURATION_ERROR:
                return $this->manualIntervention($job);
            default:
                return $this->retryWithBackoff($job);
        }
    }
}
```

### State Synchronization
- **Eventual Consistency**: Accept temporary inconsistencies
- **Reconciliation Jobs**: Periodic state verification
- **Conflict Resolution**: Manual review for conflicting states
- **Audit Trail**: Track all state changes

### Performance Optimization
- **Batch Operations**: Process multiple jobs together
- **Connection Pooling**: Reuse network connections
- **Caching**: Cache device configurations
- **Async Processing**: Non-blocking operations

## Testing Strategy
- **Unit Tests**: Individual workflow components
- **Integration Tests**: Network system connectivity
- **End-to-End Tests**: Complete provisioning flows
- **Failure Tests**: Error handling and recovery
- **Load Tests**: High-volume provisioning scenarios

## Security Considerations
- **API Credentials**: Secure storage and rotation
- **Network Access**: Least privilege access
- **Audit Logging**: All provisioning actions logged
- **Data Protection**: Encrypt sensitive configurations

## Next Phase Preparation
- Document provisioning API for customer portal
- Prepare customer portal integration hooks
- Set up provisioning-specific monitoring
- Create disaster recovery procedures for network systems
