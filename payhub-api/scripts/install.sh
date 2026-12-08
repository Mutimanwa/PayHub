#!/usr/bin/env bash
#
# Installation locale de PayHub API (PHP >= 8.2, Composer 2).
# Aucune dépendance Node.js n'est requise : PayHub expose une API JSON.
#
# Usage :
#   ./scripts/install.sh              # installe + migre + référentiels (+ démo en local)
#   ./scripts/install.sh --no-seed    # installe + migre sans exécuter les seeders
#
set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

cd "$(dirname "${BASH_SOURCE[0]}")/.."

RUN_SEED=1
for arg in "$@"; do
    case "$arg" in
        --no-seed) RUN_SEED=0 ;;
        -h|--help)
            sed -n '2,9p' "$0" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *)
            echo -e "${RED}Option inconnue : $arg${NC}" >&2
            exit 1
            ;;
    esac
done

info() { echo -e "${YELLOW}➜ $*${NC}"; }
ok()   { echo -e "${GREEN}✓ $*${NC}"; }
fail() { echo -e "${RED}✗ $*${NC}" >&2; exit 1; }

echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}    PAYHUB API - Installation${NC}"
echo -e "${GREEN}========================================${NC}"

command -v php >/dev/null 2>&1 || fail "PHP >= 8.2 est requis (https://www.php.net/)."
command -v composer >/dev/null 2>&1 || fail "Composer 2 est requis (https://getcomposer.org/)."

PHP_VERSION="$(php -r 'echo PHP_VERSION_ID;')"
if [ "$PHP_VERSION" -lt 80200 ]; then
    fail "PHP 8.2 ou supérieur est requis (version détectée : $(php -r 'echo PHP_VERSION;'))."
fi
ok "PHP $(php -r 'echo PHP_VERSION;') et $(composer --version --no-ansi 2>/dev/null | awk '{print $1, $3}') détectés"

for ext in ctype curl dom fileinfo filter hash mbstring openssl pcre pdo session tokenizer xml; do
    php -m | grep -qi "^${ext}$" || fail "Extension PHP manquante : ${ext}"
done
ok "Extensions PHP requises présentes"

info "Installation des dépendances Composer..."
composer install --no-interaction --prefer-dist
ok "Dépendances PHP installées"

if [ ! -f .env ]; then
    info "Création du fichier .env depuis .env.example..."
    cp .env.example .env
    ok ".env créé"
else
    ok ".env déjà présent (conservé)"
fi

# Ne jamais régénérer une APP_KEY existante (invaliderait tokens et données chiffrées).
if ! grep -Eq '^APP_KEY=base64:.+' .env; then
    info "Génération de la clé d'application..."
    php artisan key:generate --ansi
    ok "Clé APP_KEY générée"
else
    ok "APP_KEY déjà configurée (conservée)"
fi

# Si SQLite est choisi dans .env, s'assurer que le fichier existe.
DB_CONN="$(grep -E '^DB_CONNECTION=' .env | cut -d= -f2- | tr -d "\"'" || true)"
if [ "$DB_CONN" = "sqlite" ]; then
    DB_PATH="$(grep -E '^DB_DATABASE=' .env | cut -d= -f2- | tr -d "\"'" || true)"
    if [ -z "$DB_PATH" ]; then
        DB_PATH="database/database.sqlite"
    fi
    if [ ! -f "$DB_PATH" ]; then
        mkdir -p "$(dirname "$DB_PATH")"
        touch "$DB_PATH"
        ok "Fichier SQLite créé : $DB_PATH"
    fi
fi

info "Exécution des migrations..."
if [ "$RUN_SEED" -eq 1 ]; then
    php artisan migrate --seed --ansi
    ok "Base migrée et initialisée (référentiels + démo si APP_ENV=local)"
else
    php artisan migrate --ansi
    ok "Base migrée (sans seeders)"
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}    ✓ INSTALLATION TERMINÉE${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo "  Démarrer l'API     : php artisan serve"
echo "  Worker de queue    : php artisan queue:work --tries=3"
echo "  Planificateur      : php artisan schedule:work"
echo "  Tests              : php artisan test"
echo "  Qualité (lint+AN)  : composer lint && composer analyse"
echo ""
echo "  URL de base        : http://localhost:8000/api/v1"
