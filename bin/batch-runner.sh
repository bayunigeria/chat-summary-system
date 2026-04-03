#!/usr/bin/env bash
set -euo pipefail

BASE_DIR="/var/www"
INBOX_DIR="${BASE_DIR}/chat-exports/inbox"
PROCESSED_DIR="${BASE_DIR}/chat-exports/processed"
FAILED_DIR="${BASE_DIR}/chat-exports/failed"
OUT_DIR="${BASE_DIR}/chat-summaries"
SCRIPT_PATH="${BASE_DIR}/summarize-chat-export.php"
MAINTENANCE_SCRIPT="${BASE_DIR}/chat-summary-maintenance.php"

LANGUAGE="Bahasa Indonesia"
MAX_MESSAGES="300"
DRY_RUN="0"
NAME_TEMPLATE="{date}-{stem}-summary"

for arg in "$@"; do
  case "$arg" in
    --language=*) LANGUAGE="${arg#*=}" ;;
    --max-messages=*) MAX_MESSAGES="${arg#*=}" ;;
    --name-template=*) NAME_TEMPLATE="${arg#*=}" ;;
    --dry-run) DRY_RUN="1" ;;
    *)
      echo "Unknown argument: $arg" >&2
      echo "Usage: $0 [--language=Bahasa Indonesia] [--max-messages=300] [--name-template={date}-{stem}-summary] [--dry-run]" >&2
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
