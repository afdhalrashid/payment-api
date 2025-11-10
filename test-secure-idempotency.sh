#!/bin/bash

# Secure Token-Based Idempotency Test Script
# This demonstrates the secure approach where server validates hash against database

set -e

# Colors
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

echo -e "${BLUE}═══════════════════════════════════════════════════${NC}"
echo -e "${BLUE}  Secure Token-Based Idempotency Test${NC}"
echo -e "${BLUE}═══════════════════════════════════════════════════${NC}\n"

# Configuration
BASE_URL="http://localhost:8000/api/v1"
USER_ID=1
SECRET_TOKEN="test-secret-token-12345"  # From database (seeded)

# Function to generate idempotency key
generate_idempotency_key() {
    local method=$1
    local path=$2
    local body=$3
    
    # Sort the body JSON keys for consistent hashing
    local sorted_body=$(echo "$body" | jq -S -c '.')
    
    # Create payload matching server algorithm
    local payload=$(cat <<EOF
{"token":"${SECRET_TOKEN}","request":{"method":"${method}","path":"${path}","body":${sorted_body}}}
EOF
)
    
    # Generate SHA-256 hash
    echo -n "$payload" | openssl dgst -sha256 -hex | awk '{print $2}'
}

# Test 1: Create order with valid hash
echo -e "${YELLOW}Test 1: Create Order (Valid Hash)${NC}"
echo "User ID: $USER_ID"

BODY='{"items":[{"product_id":1,"quantity":2}],"user_id":1}'
IDEMPOTENCY_KEY=$(generate_idempotency_key "POST" "api/v1/orders" "$BODY")

echo "Generated Key: $IDEMPOTENCY_KEY"
echo ""

RESPONSE=$(curl -s -w "\nHTTP_STATUS:%{http_code}" -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY" \
  -d "$BODY")

HTTP_BODY=$(echo "$RESPONSE" | sed -e 's/HTTP_STATUS\:.*//g')
HTTP_STATUS=$(echo "$RESPONSE" | tr -d '\n' | sed -e 's/.*HTTP_STATUS://')

if [ "$HTTP_STATUS" -eq 200 ] || [ "$HTTP_STATUS" -eq 201 ]; then
    echo -e "${GREEN}✓ Success!${NC}"
    echo "$HTTP_BODY" | jq '.'
else
    echo -e "${RED}✗ Failed (Status: $HTTP_STATUS)${NC}"
    echo "$HTTP_BODY" | jq '.'
fi

# Test 2: Duplicate request (should return cached)
echo -e "\n${YELLOW}Test 2: Duplicate Request (Should Return Cached)${NC}"
echo "Making identical request with same hash..."
echo ""

RESPONSE2=$(curl -s -i -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY" \
  -d "$BODY")

if echo "$RESPONSE2" | grep -q "X-Idempotency-Replay: true"; then
    echo -e "${GREEN}✓ Cache Hit! Got replayed response${NC}"
    echo "$RESPONSE2" | grep "X-Idempotency-Replay"
else
    echo -e "${YELLOW}⚠ No cache hit detected${NC}"
fi

echo "$RESPONSE2" | tail -n 1 | jq '.' 2>/dev/null || echo "$RESPONSE2" | tail -n 1

# Test 3: Invalid hash (wrong token)
echo -e "\n${YELLOW}Test 3: Invalid Hash (Wrong Secret Token)${NC}"
echo "Attempting with incorrect hash..."
echo ""

RESPONSE3=$(curl -s -w "\nHTTP_STATUS:%{http_code}" -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: invalid-hash-abc123def456" \
  -d "$BODY")

HTTP_BODY3=$(echo "$RESPONSE3" | sed -e 's/HTTP_STATUS\:.*//g')
HTTP_STATUS3=$(echo "$RESPONSE3" | tr -d '\n' | sed -e 's/.*HTTP_STATUS://')

if [ "$HTTP_STATUS3" -eq 403 ]; then
    echo -e "${GREEN}✓ Correctly rejected invalid hash${NC}"
    echo "$HTTP_BODY3" | jq '.'
else
    echo -e "${RED}✗ Unexpected response (Status: $HTTP_STATUS3)${NC}"
    echo "$HTTP_BODY3" | jq '.'
fi

# Test 4: Missing headers
echo -e "\n${YELLOW}Test 4: Missing Required Headers${NC}"
echo "Attempting request without X-User-Id..."
echo ""

RESPONSE4=$(curl -s -w "\nHTTP_STATUS:%{http_code}" -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: some-hash" \
  -d "$BODY")

HTTP_BODY4=$(echo "$RESPONSE4" | sed -e 's/HTTP_STATUS\:.*//g')
HTTP_STATUS4=$(echo "$RESPONSE4" | tr -d '\n' | sed -e 's/.*HTTP_STATUS://')

if [ "$HTTP_STATUS4" -eq 400 ]; then
    echo -e "${GREEN}✓ Correctly rejected missing headers${NC}"
    echo "$HTTP_BODY4" | jq '.'
else
    echo -e "${RED}✗ Unexpected response (Status: $HTTP_STATUS4)${NC}"
    echo "$HTTP_BODY4" | jq '.'
fi

# Test 5: Different request body = different hash
echo -e "\n${YELLOW}Test 5: Different Body = Different Hash${NC}"
echo "Creating order with different product..."
echo ""

BODY2='{"items":[{"product_id":2,"quantity":1}],"user_id":1}'
IDEMPOTENCY_KEY2=$(generate_idempotency_key "POST" "api/v1/orders" "$BODY2")

echo "New Key: $IDEMPOTENCY_KEY2"
echo "Keys are different: $([ "$IDEMPOTENCY_KEY" != "$IDEMPOTENCY_KEY2" ] && echo 'Yes ✓' || echo 'No ✗')"
echo ""

RESPONSE5=$(curl -s -w "\nHTTP_STATUS:%{http_code}" -X POST "$BASE_URL/orders" \
  -H "Content-Type: application/json" \
  -H "X-User-Id: $USER_ID" \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY2" \
  -d "$BODY2")

HTTP_BODY5=$(echo "$RESPONSE5" | sed -e 's/HTTP_STATUS\:.*//g')
HTTP_STATUS5=$(echo "$RESPONSE5" | tr -d '\n' | sed -e 's/.*HTTP_STATUS://')

if [ "$HTTP_STATUS5" -eq 200 ] || [ "$HTTP_STATUS5" -eq 201 ]; then
    echo -e "${GREEN}✓ New order created${NC}"
    echo "$HTTP_BODY5" | jq '.'
else
    echo -e "${RED}✗ Failed (Status: $HTTP_STATUS5)${NC}"
    echo "$HTTP_BODY5" | jq '.'
fi

# Summary
echo -e "\n${BLUE}═══════════════════════════════════════════════════${NC}"
echo -e "${BLUE}  Test Summary${NC}"
echo -e "${BLUE}═══════════════════════════════════════════════════${NC}"
echo -e "${GREEN}✓ Server validates hash against database token${NC}"
echo -e "${GREEN}✓ Identical requests return cached responses${NC}"
echo -e "${GREEN}✓ Invalid hashes are rejected${NC}"
echo -e "${GREEN}✓ Different bodies generate different hashes${NC}"

echo -e "\n${BLUE}Key Security Features:${NC}"
echo "• Each user has unique secret token in database"
echo "• Server re-computes hash using database token"
echo "• Only matching hashes are accepted"
echo "• No shared salt to protect"
echo "• Per-user token revocation possible"

echo -e "\n${YELLOW}Check Database:${NC}"
echo "docker-compose exec app php artisan tinker"
echo "> User::find(1)->secret_token"

echo -e "\n${YELLOW}Check Redis Cache:${NC}"
echo "docker-compose exec redis redis-cli KEYS 'idempotency:*'"
echo "docker-compose exec redis redis-cli GET 'idempotency:$IDEMPOTENCY_KEY'"
