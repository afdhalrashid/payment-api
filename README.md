# Payment System API

A robust, production-ready payments-enabled order system built with Laravel, MySQL, Redis, and Docker. Features comprehensive payment processing with idempotency, background job processing, structured logging, and comprehensive test coverage.

## Architecture

```
┌─────────────┐
│  API Layer  │ → Controllers (REST endpoints)
└──────┬──────┘
       │
┌──────▼──────┐
│  Service    │ → Business logic, idempotency, transactions
│   Layer     │
└──────┬──────┘
       │
┌──────▼──────┐
│ Repository  │ → Data access, query optimization
│   Layer     │
└──────┬──────┘
       │
┌──────▼──────┐
│   Models    │ → Eloquent ORM, relationships
└─────────────┘
```

## Features

### Core Functionality
- **Order Management**: Create and track orders with multiple items
- **Payment Processing**: Authorize, capture, void payments with idempotency
- **Refund Handling**: Full and partial refunds with background processing
- **Daily Reconciliation**: Settlement reports by date and payment status

### Technical Features
- **Secure Token-Based Idempotency**: Server validates client-provided hash against user's secret token in database ([details](docs/SECURE_TOKEN_IDEMPOTENCY.md))
- **Background Jobs**: Async processing for capture/void/refund operations
- **Structured Logging**: JSON logs with correlation IDs (X-Request-ID)
- **Rate Limiting**: Configurable throttling on payment endpoints
- **Database Optimization**: Indexed queries, eager loading, N+1 prevention
- **Clean Architecture**: Controllers → Services → Repositories → Models
- **Comprehensive Tests**: PEST tests with 70%+ coverage

## Quick Start

### Prerequisites
- Docker & Docker Compose
- Git

### Installation

```bash
# Clone the repository
git clone <repository-url>
cd LP_MVP_Payment

# Copy environment file
cp .env.example .env

# Start all services
docker-compose up -d

# Install dependencies
docker-compose exec app composer install

# Generate application key
docker-compose exec app php artisan key:generate

# Run migrations
docker-compose exec app php artisan migrate

# Seed database
docker-compose exec app php artisan db:seed

# Start queue worker (if not already running via docker-compose)
docker-compose exec app php artisan queue:work
```

The API will be available at `http://localhost:8000`

## API Endpoints

### Orders

#### Create Order
```bash
curl -X POST http://localhost:8000/api/v1/orders \
  -H "Content-Type: application/json" \
  -H "X-Request-ID: $(uuidgen)" \
  -d '{
    "user_id": 1,
    "items": [
      {"product_id": 1, "quantity": 2},
      {"product_id": 2, "quantity": 1}
    ]
  }'
```

**Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "order_number": "ORD-ABC123",
    "status": "PENDING",
    "total_amount": 29700,
    "currency": "MYR",
    "items": [...]
  }
}
```

#### Get Order by ID
```bash
curl http://localhost:8000/api/v1/orders/1 \
  -H "X-Request-ID: $(uuidgen)"
```

#### Get Orders by User
```bash
curl http://localhost:8000/api/v1/orders?userId=1 \
  -H "X-Request-ID: $(uuidgen)"
```

### Payments

#### Authorize Payment (Secure Token-Based Idempotency)
```bash
# Client generates hash using their secret token
# Server validates hash against database

USER_ID=1
SECRET_TOKEN="test-secret-token-12345"  # From database, stored securely
BODY='{"items":[{"product_id":1,"quantity":2}],"order_id":1,"user_id":1}'

# Generate hash: SHA-256(secretToken + method + path + body)
PAYLOAD='{"token":"'$SECRET_TOKEN'","request":{"method":"POST","path":"api/v1/payments","body":'$BODY'}}'
HASH=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hex | awk '{print $2}')

curl -X POST http://localhost:8000/api/v1/payments \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $HASH" \
  -H "X-Request-ID: $(uuidgen)" \
  -d "$BODY"
```

> **Security**: Server fetches user's `secret_token` from database and re-computes hash to validate. See [Secure Token Idempotency Guide](docs/SECURE_TOKEN_IDEMPOTENCY.md)

**Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "payment_number": "PAY-XYZ789",
    "status": "AUTHORIZED",
    "amount": 29700,
    "currency": "MYR",
    "order": {...},
    "authorized_at": "2025-11-08T10:30:00.000000Z"
  }
}
```

#### Capture Payment (Async)
```bash
curl -X POST http://localhost:8000/api/v1/payments/1/capture \
  -H "X-Request-ID: $(uuidgen)"
```

**Response:** `202 Accepted` - Processing in background

#### Void Payment (Async)
```bash
curl -X POST http://localhost:8000/api/v1/payments/1/void \
  -H "X-Request-ID: $(uuidgen)"
```

**Response:** `202 Accepted` - Processing in background

### Refunds

#### Create Refund
```bash
curl -X POST http://localhost:8000/api/v1/refunds \
  -H "Content-Type: application/json" \
  -H "X-Request-ID: $(uuidgen)" \
  -d '{
    "payment_id": 1,
    "amount": 10000,
    "reason": "Customer request"
  }'
```

**Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "refund_number": "REF-DEF456",
    "status": "PENDING",
    "amount": 10000,
    "currency": "MYR",
    "payment": {...}
  }
}
```

### Reports

#### Daily Settlement Report
```bash
curl "http://localhost:8000/api/v1/reports/daily-settlement?date=2025-11-08" \
  -H "X-Request-ID: $(uuidgen)"
```

**Response:**
```json
{
  "success": true,
  "data": {
    "date": "2025-11-08",
    "settlements": [
      {
        "status": "AUTHORIZED",
        "count": 5,
        "total_amount": 100000,
        "currency": "MYR"
      },
      {
        "status": "CAPTURED",
        "count": 12,
        "total_amount": 350000,
        "currency": "MYR"
      }
    ]
  }
}
```

## Database Schema

### Tables
- `users`: User accounts
- `products`: Available products with prices in minor units
- `orders`: Order records with state machine (PENDING → CONFIRMED → FULFILLED/CANCELLED)
- `order_items`: Line items for each order
- `payments`: Payment records with state machine (AUTHORIZED → CAPTURED/VOIDED/REFUNDED)
- `refunds`: Refund records (PENDING → COMPLETED/FAILED)
- `failed_jobs`: Dead letter queue for failed background jobs

### Indexes
- User email, order number, payment idempotency key (unique)
- Foreign keys (user_id, order_id, product_id, payment_id)
- Composite indexes on (status, created_at) for efficient filtering

## Idempotency Implementation

### How It Works
1. Client sends `Idempotency-Key` header with POST /payments request
2. System checks Redis cache and database for existing payment with that key
3. If found, returns existing payment (prevents duplicate charges)
4. If not found, acquires distributed lock via Redis
5. Creates payment and stores idempotency key
6. Keys expire after 24 hours (configurable via IDEMPOTENCY_TTL)

### Best Practices
- Use UUID or timestamp-based keys: `payment-{orderId}-{timestamp}`
- Store keys client-side for retries
- Keys are valid for 24 hours
- Same key with different data returns original payment

## Background Jobs & DLQ Strategy

### Job Processing
- **CapturePaymentJob**: Processes payment captures
- **VoidPaymentJob**: Processes payment voids  
- **ProcessRefundJob**: Processes refunds (simulates gateway interaction)

### Retry Strategy
- 3 attempts with exponential backoff: 10s, 30s, 60s
- Failed jobs move to `failed_jobs` table (Dead Letter Queue)
- Monitor via: `php artisan queue:failed`
- Retry manually: `php artisan queue:retry {id}`

### DLQ Monitoring
```bash
# View failed jobs
docker-compose exec app php artisan queue:failed

# Retry specific job
docker-compose exec app php artisan queue:retry 1

# Retry all failed jobs
docker-compose exec app php artisan queue:retry all

# Flush failed jobs
docker-compose exec app php artisan queue:flush
```

## Testing

### Postman Collection
Import `postman_collection.json` for ready-to-use API tests with auto-generated idempotency keys.

### Test Idempotency
```bash
# Run the idempotency test script
./test-idempotency.sh

# Or test with Node.js
node generate-idempotency-key.js
```

### Run All Tests
```bash
docker-compose exec app php artisan test
```

### Run Specific Test Suite
```bash
# Feature tests
docker-compose exec app php artisan test --testsuite=Feature

# Unit tests
docker-compose exec app php artisan test --testsuite=Unit
```

### With Coverage
```bash
docker-compose exec app php artisan test --coverage --min=70
```

## Secure Token-Based Idempotency

This system uses **database-validated idempotency** where each user has a unique secret token:

```
Client: hash = SHA-256(secretToken + method + path + body)
Server: Fetches user's secret_token from DB → Re-computes hash → Validates match
```

### Quick Start

**1. User Setup (one-time):**
```sql
-- Each user gets unique secret token
UPDATE users SET secret_token = SHA2(UUID(), 256) WHERE id = 1;
```

**2. Client generates hash:**
```javascript
const crypto = require('crypto');
const payload = JSON.stringify({
  token: userSecretToken,
  request: { method: 'POST', path: 'api/v1/orders', body: sortedBody }
});
const hash = crypto.createHash('sha256').update(payload).digest('hex');
```

**3. Make request:**
```bash
curl -X POST http://localhost:8000/api/v1/orders \
  -H "X-User-Id: 1" \
  -H "Idempotency-Key: <computed-hash>" \
  -d '{"user_id": 1, "items": [...]}'
```

### Documentation
- **[Secure Token Idempotency Guide](docs/SECURE_TOKEN_IDEMPOTENCY.md)** - Complete implementation
- **Test Script**: `./test-secure-idempotency.sh`
- **Node.js Client SDK**: `node secure-idempotency-client.js`

### Security Benefits
✅ Server validates every hash against database  
✅ Each user has unique token (not shared)  
✅ Tokens can be revoked per-user  
✅ No shared secrets to protect  
✅ Complete audit trail of user actions

## Logging & Monitoring

### Structured Logging
All logs include:
- `correlation_id`: From X-Request-ID header
- `timestamp`: ISO 8601 format
- `level`: debug, info, warning, error, critical
- `context`: Relevant operation data

### Log Files
- `storage/logs/laravel.log`: Standard log
- `storage/logs/laravel-json.log`: JSON-formatted structured log

### Example Log Entry
```json
{
  "timestamp": "2025-11-08T10:30:00.000000Z",
  "level": "info",
  "message": "Payment authorized successfully",
  "context": {
    "correlation_id": "550e8400-e29b-41d4-a716-446655440000",
    "payment_id": 1,
    "payment_number": "PAY-XYZ789"
  }
}
```

## Security

### Rate Limiting
- API endpoints: 60 requests/minute
- Payment endpoints: Configurable via `PAYMENT_RATE_LIMIT` (default: 60/min)

### Input Validation
- All requests validated via Form Requests
- Sanitization of user inputs
- Foreign key constraints in database

### Secret Management
- Environment variables for sensitive data
- No secrets in code or version control
- Use Docker secrets in production

## Scaling Considerations

### Horizontal Scaling

#### Application Servers
- Stateless API design enables easy horizontal scaling
- Load balance across multiple app containers
- Session data in Redis for sticky-session-free scaling

#### Queue Workers
- Scale workers independently: `docker-compose up -d --scale queue_worker=5`
- Workers can run on separate machines
- Redis ensures distributed queue consistency

### Database Optimization

#### Partitioning Candidates
- **payments table**: Partition by `created_at` (monthly/quarterly)
- **orders table**: Partition by `created_at` (monthly)
- **refunds table**: Partition by `created_at` (monthly)

Benefits:
- Faster queries on recent data
- Efficient archival of old data
- Better index performance

#### Read Replicas
- Separate read/write connections
- Route reports and analytics to replicas
- Master handles writes, replicas handle reads

### Caching Strategy
- Redis for idempotency keys (24h TTL)
- Cache frequently accessed products
- Cache user sessions
- Cache daily settlement reports (1h TTL)

### Monitoring & Alerting
- Track payment authorization success rate
- Monitor queue depth and worker lag
- Alert on failed job threshold (e.g., >10 failures/hour)
- Track API response times (p50, p95, p99)
- Monitor database connection pool usage

## Development

### Project Structure
```
app/
├── DTO/              # Data Transfer Objects
├── Http/
│   ├── Controllers/  # API Controllers
│   ├── Middleware/   # Correlation ID, etc.
│   └── Requests/     # Form Request validators
├── Jobs/             # Background queue jobs
├── Models/           # Eloquent models
├── Repositories/     # Data access layer
└── Services/         # Business logic layer
```

### Running Locally
```bash
# Start services
docker-compose up -d

# Watch logs
docker-compose logs -f app

# Access MySQL
docker-compose exec mysql mysql -upayment_user -psecret payment_system

# Access Redis CLI
docker-compose exec redis redis-cli

# Run artisan commands
docker-compose exec app php artisan [command]
```

## Environment Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `DB_HOST` | mysql | Database host |
| `DB_DATABASE` | payment_system | Database name |
| `DB_USERNAME` | payment_user | Database user |
| `DB_PASSWORD` | secret | Database password |
| `REDIS_HOST` | redis | Redis host |
| `QUEUE_CONNECTION` | redis | Queue driver |
| `PAYMENT_RATE_LIMIT` | 60 | Payment endpoint rate limit |
| `IDEMPOTENCY_TTL` | 86400 | Idempotency key TTL (seconds) |
| `LOG_JSON` | true | Enable JSON logging |

## License

MIT

## Support

For issues and questions, please open an issue on GitHub.
