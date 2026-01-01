#!/bin/bash

# ISP Platform Start Script
# This script starts the ISP platform services

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

print_status() {
    echo -e "${GREEN}[INFO]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# Check if .env file exists
if [ ! -f .env ]; then
    print_error "Environment file .env not found. Please run setup.sh first."
    exit 1
fi

# Check if Docker is running
if ! docker info > /dev/null 2>&1; then
    print_error "Docker is not running. Please start Docker first."
    exit 1
fi

print_status "Starting ISP Platform services..."

# Start services with Docker Compose
docker-compose up -d

# Wait for services to be ready
print_status "Waiting for services to be ready..."
sleep 10

# Check if services are running
print_status "Checking service status..."

# Check PostgreSQL
if docker-compose exec -T postgres pg_isready -U postgres > /dev/null 2>&1; then
    print_status "✓ PostgreSQL is running"
else
    print_error "✗ PostgreSQL is not ready"
fi

# Check Redis
if docker-compose exec -T redis redis-cli ping > /dev/null 2>&1; then
    print_status "✓ Redis is running"
else
    print_error "✗ Redis is not ready"
fi

# Check Backend
if curl -f http://localhost:3000/health > /dev/null 2>&1; then
    print_status "✓ Backend API is running"
else
    print_warning "✗ Backend API is not ready yet (this may be normal)"
fi

# Check Frontend
if curl -f http://localhost:3001 > /dev/null 2>&1; then
    print_status "✓ Frontend is running"
else
    print_warning "✗ Frontend is not ready yet (this may be normal)"
fi

print_status "Services started successfully!"
print_status "Platform URLs:"
echo "  Frontend: http://localhost:3001"
echo "  Backend API: http://localhost:3000"
echo "  API Health: http://localhost:3000/health"
echo ""
print_status "To view logs: docker-compose logs -f"
print_status "To stop services: docker-compose down"
print_status "To restart services: docker-compose restart"
