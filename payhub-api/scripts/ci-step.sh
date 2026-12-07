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

lines = [l.rstrip('\r\n') for l in open(sys.argv[1], encoding='utf-8', errors='replace')]
# Exclure toute la progression de succès (✓, PASS, WARN) et les séparateurs visuels.
clean = [
    l.strip() for l in lines
    if l.strip()
    and not re.match(r'^\s*(?:✓|✔|PASS\b|WARN\b)', l)
    and not set(l.strip()) <= set('─-—= ')
]
# Le détail des échecs (Collision « FAILED ... » ou PHPUnit « 1) Tests\... ») est en fin de sortie :
# publier les dernières lignes significatives garantit de voir le message d'assertion et « Caused by ».
selected = [l for l in clean[-30:] if not l.startswith('::')]

for line in selected[:12]:
    escaped = line.replace('%', '%25').replace('\r', '%0D').replace('\n', '%0A')
    print(f'::error::{escaped[:1800]}')
PY
fi

exit "$STATUS"
