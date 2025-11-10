# Token-Based Idempotency Flow Diagrams

## Algorithm Visualization

```
┌─────────────────────────────────────────────────────────────────┐
│                   IDEMPOTENCY KEY GENERATION                     │
└─────────────────────────────────────────────────────────────────┘

Input Components:
┌──────────────┐   ┌──────────────┐   ┌──────────────┐   ┌──────────────┐
│  User Token  │   │    Method    │   │     Path     │   │     Body     │
│ abc-123-xyz  │ + │     POST     │ + │ api/v1/orders│ + │  {sorted}    │
└──────────────┘   └──────────────┘   └──────────────┘   └──────────────┘
                                 │
                                 ▼
                         ┌───────────────┐
                         │     Salt      │
                         │ (secret key)  │
                         └───────────────┘
                                 │
                                 ▼
                         ┌───────────────┐
                         │   SHA-256     │
                         │   Hashing     │
                         └───────────────┘
                                 │
                                 ▼
                    ┌─────────────────────────┐
                    │  Idempotency Key (hex)  │
                    │ a1b2c3d4e5f6789...      │
                    └─────────────────────────┘
```

## Request Flow

```
┌─────────────────────────────────────────────────────────────────┐
│                    IDEMPOTENT REQUEST FLOW                       │
└─────────────────────────────────────────────────────────────────┘

Client                    Middleware                Redis          Application
  │                          │                        │                 │
  │  POST /api/v1/orders     │                        │                 │
  │  User-Token: abc-123     │                        │                 │
  │  Body: {...}             │                        │                 │
  ├─────────────────────────>│                        │                 │
  │                          │                        │                 │
  │                          │ 1. Extract token       │                 │
  │                          │ 2. Normalize body      │                 │
  │                          │ 3. Generate hash       │                 │
  │                          │    = a1b2c3d4...       │                 │
  │                          │                        │                 │
  │                          │  GET idempotency:a1b2  │                 │
  │                          ├───────────────────────>│                 │
  │                          │                        │                 │
  │                          │  [Cache Hit/Miss]      │                 │
  │                          │<───────────────────────┤                 │
  │                          │                        │                 │
  │                   ┌──────┴──────┐                 │                 │
  │                   │             │                 │                 │
  │              Cache Hit    Cache Miss              │                 │
  │                   │             │                 │                 │
  │                   ▼             ▼                 │                 │
  │           ┌──────────┐   ┌─────────────┐         │                 │
  │           │ Return   │   │ Process     │         │                 │
  │           │ cached   │   │ request     │         │                 │
  │           │ response │   └─────────────┘         │                 │
  │           └──────────┘          │                 │                 │
  │                   │             │  Create Order   │                 │
  │                   │             ├─────────────────────────────────>│
  │                   │             │                 │                 │
  │                   │             │  Order Created  │                 │
  │                   │             │<─────────────────────────────────┤
  │                   │             │                 │                 │
  │                   │             │ SETEX a1b2c3... │                 │
  │                   │             │ TTL: 86400      │                 │
  │                   │             ├────────────────>│                 │
  │                   │             │                 │                 │
  │                   ▼             ▼                 │                 │
  │           ┌─────────────────────────┐             │                 │
  │<──────────┤ Response + Headers      │             │                 │
  │           │ X-Idempotency-Replay    │             │                 │
  │           └─────────────────────────┘             │                 │
```

## Key Uniqueness

```
┌─────────────────────────────────────────────────────────────────┐
│               KEY UNIQUENESS ACROSS SCENARIOS                    │
└─────────────────────────────────────────────────────────────────┘

Scenario 1: Same User, Same Request
┌────────────────────────────────────┐
│ User Token: user-a                 │
│ Request: POST /orders              │
│ Body: {product: 1, qty: 2}        │
├────────────────────────────────────┤
│ Key: abc123def...                  │  ◄── Same Key
└────────────────────────────────────┘
┌────────────────────────────────────┐
│ User Token: user-a                 │
│ Request: POST /orders              │
│ Body: {product: 1, qty: 2}        │
├────────────────────────────────────┤
│ Key: abc123def...                  │  ◄── Same Key = Cache Hit ✓
└────────────────────────────────────┘

Scenario 2: Same User, Different Request
┌────────────────────────────────────┐
│ User Token: user-a                 │
│ Request: POST /orders              │
│ Body: {product: 1, qty: 2}        │
├────────────────────────────────────┤
│ Key: abc123def...                  │
└────────────────────────────────────┘
┌────────────────────────────────────┐
│ User Token: user-a                 │
│ Request: POST /orders              │
│ Body: {product: 2, qty: 1}        │  ◄── Different Body
├────────────────────────────────────┤
│ Key: xyz789ghi...                  │  ◄── Different Key = New Request ✓
└────────────────────────────────────┘

Scenario 3: Different Users, Same Request
┌────────────────────────────────────┐
│ User Token: user-a                 │  ◄── User A
│ Request: POST /orders              │
│ Body: {product: 1, qty: 2}        │
├────────────────────────────────────┤
│ Key: abc123def...                  │
└────────────────────────────────────┘
┌────────────────────────────────────┐
│ User Token: user-b                 │  ◄── User B (Different Token)
│ Request: POST /orders              │
│ Body: {product: 1, qty: 2}        │
├────────────────────────────────────┤
│ Key: mno456pqr...                  │  ◄── Different Key = Separate Request ✓
└────────────────────────────────────┘
```

## Cache Lifecycle

```
┌─────────────────────────────────────────────────────────────────┐
│                      REDIS CACHE LIFECYCLE                       │
└─────────────────────────────────────────────────────────────────┘

Request 1 (T=0)
───────────────
Client → POST /orders → Generate Key: a1b2c3...
                              ↓
                        Redis: EMPTY
                              ↓
                     Process Request
                              ↓
                     Create Order #123
                              ↓
                     Cache Response:
                     ┌─────────────────────────┐
                     │ Key: idempotency:a1b2c3 │
                     │ TTL: 86400 seconds      │
                     │ Value: {                │
                     │   body: {...},          │
                     │   status: 200,          │
                     │   timestamp: T0         │
                     │ }                       │
                     └─────────────────────────┘

Request 2 (T=30s) - Duplicate
──────────────────────────────
Client → POST /orders → Generate Key: a1b2c3... (same!)
                              ↓
                        Redis: FOUND ✓
                              ↓
                     Return Cached:
                     - Same order #123
                     - X-Idempotency-Replay: true
                     - X-Original-Request-Time: T0

Request 3 (T=86400s+1) - After Expiry
──────────────────────────────────────
Client → POST /orders → Generate Key: a1b2c3... (same!)
                              ↓
                        Redis: EXPIRED (empty)
                              ↓
                     Process Request (new)
                              ↓
                     Create Order #456 (new order!)
                              ↓
                     Cache Response (refresh):
                     ┌─────────────────────────┐
                     │ Key: idempotency:a1b2c3 │
                     │ TTL: 86400 seconds      │
                     │ Value: {                │
                     │   body: {...},          │
                     │   status: 200,          │
                     │   timestamp: T1         │
                     │ }                       │
                     └─────────────────────────┘
```

## Security Model

```
┌─────────────────────────────────────────────────────────────────┐
│                     SECURITY LAYERS                              │
└─────────────────────────────────────────────────────────────────┘

Layer 1: Token Authentication
┌────────────────────────────────┐
│ Valid User Token Required      │
│ ✓ Issued by auth system        │
│ ✓ Unique per user              │
│ ✓ Revocable                    │
└────────────────────────────────┘
              ↓
Layer 2: Secret Salt
┌────────────────────────────────┐
│ Server-side Secret             │
│ ✓ Not exposed to clients       │
│ ✓ Different per environment    │
│ ✓ Rotatable                    │
└────────────────────────────────┘
              ↓
Layer 3: Request Integrity
┌────────────────────────────────┐
│ Hash includes full request     │
│ ✓ Method                       │
│ ✓ Path                         │
│ ✓ Body (sorted keys)           │
└────────────────────────────────┘
              ↓
Layer 4: Time-based Expiry
┌────────────────────────────────┐
│ Keys expire after 24 hours     │
│ ✓ Prevents long-term replays   │
│ ✓ Automatic cleanup            │
└────────────────────────────────┘

Attack Prevention:
┌────────────────────────────────┐
│ ❌ Replay Attack               │
│   → Keys expire after 24h      │
├────────────────────────────────┤
│ ❌ Key Forgery                 │
│   → Requires secret salt       │
├────────────────────────────────┤
│ ❌ Cross-User Attack           │
│   → Token embedded in hash     │
├────────────────────────────────┤
│ ❌ Man-in-the-Middle           │
│   → Use HTTPS in production    │
└────────────────────────────────┘
```

## Comparison: UUID vs Token-Based

```
┌─────────────────────────────────────────────────────────────────┐
│              APPROACH COMPARISON                                 │
└─────────────────────────────────────────────────────────────────┘

Random UUID Approach:
─────────────────────
┌─────────┐           ┌──────────┐           ┌──────────┐
│ Client  │           │  Server  │           │  Redis   │
└────┬────┘           └────┬─────┘           └────┬─────┘
     │ 1. Generate       │                      │
     │    uuid = xyz     │                      │
     │                   │                      │
     │ 2. POST /orders   │                      │
     │    uuid: xyz      │                      │
     ├──────────────────>│                      │
     │                   │ 3. Check cache       │
     │                   ├─────────────────────>│
     │                   │ 4. Process           │
     │                   │<─────────────────────┤
     │ 5. Store uuid     │                      │
     │    in localStorage│                      │
     │                   │                      │
     │ [Network Error]   │                      │
     │                   │                      │
     │ 6. Retry with     │                      │
     │    SAME uuid: xyz │                      │
     ├──────────────────>│                      │
     
✓ Works, but requires client state management

Token-Based Approach:
────────────────────
┌─────────┐           ┌──────────┐           ┌──────────┐
│ Client  │           │  Server  │           │  Redis   │
└────┬────┘           └────┬─────┘           └────┬─────┘
     │ 1. Has token      │                      │
     │    token = abc    │                      │
     │                   │                      │
     │ 2. POST /orders   │                      │
     │    token: abc     │                      │
     │    body: {...}    │                      │
     ├──────────────────>│                      │
     │                   │ 3. Hash(token+body)  │
     │                   │    = xyz             │
     │                   │ 4. Check cache: xyz  │
     │                   ├─────────────────────>│
     │                   │ 5. Process           │
     │                   │<─────────────────────┤
     │                   │                      │
     │ [Network Error]   │                      │
     │                   │                      │
     │ 6. Retry          │                      │
     │    token: abc     │                      │
     │    body: {...}    │                      │
     ├──────────────────>│                      │
     │                   │ 7. Hash(token+body)  │
     │                   │    = xyz (SAME!)     │
     │                   │ 8. Cache hit!        │
     
✓ No client state needed - hash is deterministic!
```
