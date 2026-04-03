#!/usr/bin/env bash
set -euo pipefail

# Batch processor for chat exports
# Processes all .txt/.json files from inbox folder and generates summaries
#
# Usage:
# bash bin/batch-runner.sh                                     # Uses /var/www (integrated mode)
# bash bin/batch-runner.sh --base-dir=/path/to/data            # Custom base directory
# bash bin/batch-runner.sh --dry-run                           # Preview without processing

# Detect base directory
BASE_DIR="${1:-/var/www}"  # Default to /var/www, or use first arg
if [ "${1:-}" = "--base-dir="* ]; then
  BASE_DIR="${1#*=}"
fi

INBOX_DIR="${BASE_DIR}/chat-exports/inbox"
PROCESSED_DIR="${BASE_DIR}/chat-exports/processed"
FAILED_DIR="${BASE_DIR}/chat-exports/failed"
OUT_DIR="${BASE_DIR}/chat-summaries"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SCRIPT_PATH="${SCRIPT_DIR}/bin/cli-summarizer.php"
MAINTENANCE_SCRIPT="${SCRIPT_DIR}/bin/maintenance.php"

LANGUAGE="Bahasa Indonesia"
MAX_MESSAGES="300"
DRY_RUN="0"
NAME_TEMPLATE="{date}-{stem}-summary"

for arg in "$@"; do
  case "$arg" in
    --language=*) LANGUAGE="${arg#*=}" ;;
    --max-messages=*) MAX_MESSAGES="${arg#*=}" ;;
    --name-template=*) NAME_TEMPLATE="${arg#*=}" ;;
    --base-dir=*) BASE_DIR="${arg#*=}"; INBOX_DIR="${BASE_DIR}/chat-exports/inbox"; PROCESSED_DIR="${BASE_DIR}/chat-exports/processed"; FAILED_DIR="${BASE_DIR}/chat-exports/failed"; OUT_DIR="${BASE_DIR}/chat-summaries" ;;
    --dry-run) DRY_RUN="1" ;;
    *)
      echo "Unknown argument: $arg" >&2
      echo "Usage: $0 [--base-dir=/var/www] [--language=Bahasa Indonesia] [--max-messages=300] [--name-template={date}-{stem}-summary] [--dry-run]" >&2
      exit 1
      ;;
  esac
done

mkdir -p "$INBOX_DIR" "$PROCESSED_DIR" "$FAILED_DIR" "$OUT_DIR"

shopt -s nullglob
files=("$INBOX_DIR"/*.txt "$INBOX_DIR"/*.json)

if [[ ${#files[@]} -eq 0 ]]; then
  echo "No export files found in $INBOX_DIR"
  exit 0
fi

echo "Found ${#files[@]} file(s) in inbox"

for input in "${files[@]}"; do
  filename="$(basename "$input")"
  stem="${filename%.*}"
  echo "Processing: $filename"

  if [[ "$DRY_RUN" == "1" ]]; then
    echo "DRY RUN -> php $SCRIPT_PATH --input=$input --output-dir=$OUT_DIR --name-template=$NAME_TEMPLATE --language=$LANGUAGE --max-messages=$MAX_MESSAGES --title=$stem"
    continue
  fi

  if php "$SCRIPT_PATH" \
    --input="$input" \
    --output-dir="$OUT_DIR" \
    --name-template="$NAME_TEMPLATE" \
    --language="$LANGUAGE" \
    --max-messages="$MAX_MESSAGES" \
    --title="$stem"; then
    mv "$input" "$PROCESSED_DIR/$filename"
    echo "OK: $filename"
  else
    mv "$input" "$FAILED_DIR/$filename"
    echo "FAILED: $filename moved to failed"
  fi

done

if [[ "$DRY_RUN" == "0" ]]; then
  php "$MAINTENANCE_SCRIPT" >/tmp/chat-summary-maintenance.log 2>&1 || true
fi

echo "Batch run completed"
