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

pattern = re.compile(r'(SQLSTATE|Exception|Error|FAIL|Failed|Caused by|PDOException|⨯|^\s*\d+\)\s+|Tests\\|tests/(Feature|Unit)/)', re.I)
lines = [l.rstrip('\r\n') for l in open(sys.argv[1], encoding='utf-8', errors='replace')]
# Exclure les lignes de progression de succès (« ✓ it throws exception... » contiennent « fail »/« exception »).
clean = [l for l in lines if l.strip() and not l.lstrip().startswith(('✓', '✔'))]
# Priorité au rapport détaillé des échecs PHPUnit (« 1) Tests\\... ») en fin de sortie.
start = next((i for i, l in enumerate(clean) if re.match(r'^\s*1\)\s+', l)), 0)
block = clean[start:]
selected = [l.strip() for l in block if pattern.search(l) and not l.startswith('::')]
if not selected:
    selected = [l.strip() for l in block if l.strip()][-10:]

for line in selected[:10]:
    escaped = line.replace('%', '%25').replace('\r', '%0D').replace('\n', '%0A')
    print(f'::error::{escaped[:1800]}')
PY
fi

exit "$STATUS"
