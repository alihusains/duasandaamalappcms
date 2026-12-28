#!/usr/bin/env bash
# Run the CMS locally with a chosen environment.
# Usage: ./run.sh [dev|production] [port]
# Example: ./run.sh dev 8000

set -euo pipefail
cd "$(dirname "$0")"

TARGET="${1:-dev}"
PORT="${2:-8000}"

case "$TARGET" in
  dev)                  ENV_FILE=".env.dev" ;;
  production|prod)      ENV_FILE=".env.production" ;;
  *)
    echo "Usage: ./run.sh [dev|production] [port]"
    exit 1
    ;;
esac

if [ ! -f "$ENV_FILE" ]; then
  echo "Missing $ENV_FILE"
  exit 1
fi

cp "$ENV_FILE" .env
echo "Environment: $TARGET"
echo "Copied $ENV_FILE to .env"
php artisan config:clear >/dev/null

echo "Starting server at http://127.0.0.1:$PORT"
echo "Login: http://127.0.0.1:$PORT/admin/login"
echo "Press Ctrl+C to stop."
exec php artisan serve --host=127.0.0.1 --port="$PORT"
