#!/usr/bin/env bash
#
# Exécute une étape CI en streaming et, en cas d'échec, publie les lignes
# d'erreur (SQLSTATE, Exception, FAIL, Error) comme annotations GitHub Actions.
# Usage : ./scripts/ci-step.sh <commande> [args...]
#
set -uo pipefail

LOG_FILE="$(mktemp)"
trap 'rm -f "$LOG_FILE"' EXIT

"$@" 2>&1 | tee "$LOG_FILE"
STATUS=${PIPESTATUS[0]}

if [ "$STATUS" -ne 0 ] && [ -n "${GITHUB_ACTIONS:-}" ]; then
    # Échappement du protocole workflow-command de GitHub Actions.
    python3 - "$LOG_FILE" <<'PY'
import re, sys

pattern = re.compile(r'(SQLSTATE|Exception|Error|FAIL|Failed|Caused by|PDOException)', re.I)
lines = [l.rstrip('\r\n') for l in open(sys.argv[1], encoding='utf-8', errors='replace')]
selected = [l.strip() for l in lines if pattern.search(l) and not l.startswith('::')]
if not selected:
    selected = [l.strip() for l in lines if l.strip()][-10:]

for line in selected[:8]:
    escaped = line.replace('%', '%25').replace('\r', '%0D').replace('\n', '%0A')
    print(f'::error::{escaped[:1800]}')
PY
fi

exit "$STATUS"
