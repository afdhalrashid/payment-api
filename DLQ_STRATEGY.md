# DLQ (Dead Letter Queue) Strategy

## Overview
Failed background jobs are automatically moved to the `failed_jobs` table, which acts as our Dead Letter Queue (DLQ). This provides visibility into failures and enables manual recovery.

## Job Failure Handling

### Automatic Retry Logic
All jobs are configured with:
- **Max attempts**: 3 tries
- **Backoff strategy**: Exponential (10s, 30s, 60s)
- **Timeout**: 60-120 seconds depending on job type

### Failure Scenarios

#### CapturePaymentJob Failures
- Network timeout to payment gateway
- Invalid payment state
- Database constraint violations

#### VoidPaymentJob Failures
- Payment already captured
- Invalid state transition
- Gateway API errors

#### ProcessRefundJob Failures
- Insufficient refund balance
- Payment gateway rejection
- Network connectivity issues

## Monitoring & Alerting

### View Failed Jobs
```bash
php artisan queue:failed
```

### Critical Metrics to Monitor
1. **Failed job count**: Alert if > 10 failures/hour
2. **Job age**: Alert if failed jobs > 1 hour old
3. **Failure rate**: Alert if > 5% of jobs fail
4. **Specific job failures**: Track by job class

### Recommended Alerts
```bash
# Count failed jobs
php artisan queue:failed | wc -l

# Check for old failures (customize query)
SELECT * FROM failed_jobs 
WHERE failed_at < NOW() - INTERVAL 1 HOUR;
```

## Recovery Procedures

### Automatic Recovery
Jobs automatically retry 3 times before entering DLQ. No manual intervention needed for transient failures.

### Manual Recovery

#### 1. Investigate Failure
```bash
# View specific failure details
php artisan queue:failed

# Check logs for correlation ID
tail -f storage/logs/laravel-json.log | grep correlation_id
```

#### 2. Fix Underlying Issue
- Resolve payment gateway connectivity
- Fix database constraints
- Update invalid state

#### 3. Retry Failed Job
```bash
# Retry specific job
php artisan queue:retry {job-id}

# Retry all failed jobs
php artisan queue:retry all

# Retry jobs from last hour
php artisan queue:retry --hours=1
```

### Permanent Failure Handling

#### When to Delete vs Retry
**Delete if:**
- Data corruption (invalid payment ID)
- Business rule violation (cancelled order)
- Duplicate processing detected

**Retry if:**
- Transient gateway error
- Temporary network issue
- Database lock timeout

```bash
# Delete specific failed job
php artisan queue:forget {job-id}

# Clear all failed jobs (careful!)
php artisan queue:flush
```

## Escalation Procedures

### Level 1: Automated Monitoring
- Monitoring system detects anomaly
- Creates ticket in issue tracker
- Sends Slack/email notification

### Level 2: Engineering Investigation
- Engineer reviews failed jobs table
- Checks logs for patterns
- Identifies root cause

### Level 3: Manual Intervention
- Fix underlying system issue
- Retry or delete failed jobs
- Document incident

### Level 4: Business Escalation
For critical payment failures:
- Notify finance team
- Create refund/reversal tickets
- Customer support notification

## Best Practices

### 1. Idempotency
All jobs must be idempotent. Safe to retry multiple times without side effects.

### 2. Logging
Every job logs:
- Start of processing (with attempt count)
- Success/failure outcome
- Correlation ID for tracing

### 3. Job Design
- Keep jobs focused (single responsibility)
- Set appropriate timeouts
- Handle expected exceptions
- Log detailed error context

### 4. Monitoring Dashboard
Create dashboard showing:
- Failed jobs count (last 24h)
- Failure rate by job type
- Average retry count
- Queue depth and lag

## Implementation Details

### Failed Jobs Table Schema
```sql
CREATE TABLE failed_jobs (
    id BIGINT UNSIGNED PRIMARY KEY,
    uuid VARCHAR(255) UNIQUE,
    connection TEXT,
    queue TEXT,
    payload LONGTEXT,
    exception LONGTEXT,
    failed_at TIMESTAMP
);
```

### Job Class Example
```php
class CapturePaymentJob implements ShouldQueue
{
    public $tries = 3;
    public $timeout = 60;
    public $backoff = [10, 30, 60];
    
    public function failed(Throwable $exception): void
    {
        // Log critical failure
        // Alert monitoring system
        // Create support ticket
    }
}
```

## Operational Runbook

### Daily Tasks
- [ ] Check failed jobs count
- [ ] Review failure patterns
- [ ] Retry recoverable failures

### Weekly Tasks
- [ ] Analyze failure trends
- [ ] Update retry strategies
- [ ] Archive old failed jobs

### Monthly Tasks
- [ ] Review DLQ metrics
- [ ] Optimize job configurations
- [ ] Update alerting thresholds

## Testing DLQ

### Simulate Failures
```php
// In test environment
Queue::failing(function ($event) {
    // Capture failure event
    // Verify DLQ entry created
});
```

### Verify Recovery
```bash
# Create test failure
php artisan queue:fail-job {job-id}

# Verify in failed_jobs table
php artisan queue:failed

# Test retry
php artisan queue:retry {job-id}
```

## References
- Laravel Queue Documentation
- Monitoring playbooks
- Incident response procedures
