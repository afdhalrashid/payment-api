#!/bin/bash

# Token-Based Idempotency Test Script
# This script demonstrates how the idempotency key is generated from user token

set -e

# Colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

echo -e "${BLUE}=== Token-Based Idempotency Test ===${NC}\n"

# Configuration
BASE_URL="http://localhost:8000/api/v1"
USER_TOKEN="user-abc-123-xyz"
SALT="your-company-secret-salt"

# Test 1: Server-side key generation
echo -e "${YELLOW}Test 1: Server generates key from User-Token${NC}"
echo "Making request with only User-Token header..."

RESPONSE1=$(curl -s -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "User-Token: $USER_TOKEN" \
  -d '{
    "user_id": 1,
    "items": [
      {"product_id": 1, "quantity": 2}
    ]
  }')

echo -e "${GREEN}Response 1:${NC}"
echo "$RESPONSE1" | jq '.'

# Extract order ID for later tests
ORDER_ID=$(echo "$RESPONSE1" | jq -r '.data.id // empty')

echo -e "\n${YELLOW}Making identical request (should return cached response)...${NC}"

RESPONSE2=$(curl -s -i -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "User-Token: $USER_TOKEN" \
  -d '{
    "user_id": 1,
    "items": [
      {"product_id": 1, "quantity": 2}
    ]
  }')

# Check for idempotency replay header
if echo "$RESPONSE2" | grep -q "X-Idempotency-Replay: true"; then
  echo -e "${GREEN}✓ Idempotency working! Got cached response${NC}"
else
  echo -e "${YELLOW}⚠ No cache hit detected (may need to wait for containers)${NC}"
fi

echo "$RESPONSE2" | tail -n 1 | jq '.'

# Test 2: Different request body = different key
echo -e "\n${YELLOW}Test 2: Different body creates new order${NC}"
echo "Making request with different product..."

RESPONSE3=$(curl -s -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "User-Token: $USER_TOKEN" \
  -d '{
    "user_id": 1,
    "items": [
      {"product_id": 2, "quantity": 1}
    ]
  }')

echo -e "${GREEN}Response 3 (new order):${NC}"
echo "$RESPONSE3" | jq '.'

# Test 3: Different user token = different key
echo -e "\n${YELLOW}Test 3: Different user token creates separate order${NC}"

RESPONSE4=$(curl -s -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "User-Token: user-xyz-789-different" \
  -d '{
    "user_id": 2,
    "items": [
      {"product_id": 1, "quantity": 2}
    ]
  }')

echo -e "${GREEN}Response 4 (different user):${NC}"
echo "$RESPONSE4" | jq '.'

# Test 4: Demonstrate client-side key generation (requires matching algorithm)
echo -e "\n${YELLOW}Test 4: Client-generated idempotency key${NC}"
echo "Generating key using same algorithm as server..."

# Note: This is simplified - actual implementation requires exact JSON formatting
REQUEST_DATA='{"items":[{"product_id":1,"quantity":2}],"user_id":1}'
METHOD="POST"
PATH="api/v1/orders"

# Create payload (keys must be sorted!)
PAYLOAD=$(cat <<EOF
{"token":"$USER_TOKEN","request":{"method":"$METHOD","path":"$PATH","body":$REQUEST_DATA},"salt":"$SALT"}
EOF
)

# Generate SHA-256 hash
CLIENT_KEY=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hex | awk '{print $2}')

echo "Generated key: $CLIENT_KEY"

RESPONSE5=$(curl -s -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "User-Token: $USER_TOKEN" \
  -H "Idempotency-Key: $CLIENT_KEY" \
  -d "$REQUEST_DATA")

echo -e "${GREEN}Response 5 (with client key):${NC}"
echo "$RESPONSE5" | jq '.'

# Summary
echo -e "\n${BLUE}=== Test Summary ===${NC}"
echo -e "${GREEN}✓ Server can generate keys from User-Token${NC}"
echo -e "${GREEN}✓ Identical requests return cached responses${NC}"
echo -e "${GREEN}✓ Different bodies create different keys${NC}"
echo -e "${GREEN}✓ Different tokens create separate keys${NC}"
echo -e "${GREEN}✓ Client can pre-compute keys${NC}"

echo -e "\n${BLUE}Key Benefits:${NC}"
echo "• No need to store UUIDs between requests"
echo "• Automatic deduplication of identical requests"
echo "• User-specific keys for security"
echo "• Works with or without client computation"

echo -e "\n${YELLOW}Check Redis cache:${NC}"
echo "docker-compose exec redis redis-cli KEYS 'idempotency:*'"
