#!/bin/bash

# Couleurs pour l'affichage
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}    PAYHUB API - Installation${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""

# Vérification de PHP
echo -e "${YELLOW}Vérification de PHP...${NC}"
if ! command -v php &> /dev/null; then
    echo -e "${RED}PHP n'est pas installé. Veuillez installer PHP 8.2 ou supérieur.${NC}"
    exit 1
fi
echo -e "${GREEN}✓ PHP trouvé${NC}"

# Vérification de Composer
echo -e "${YELLOW}Vérification de Composer...${NC}"
if ! command -v composer &> /dev/null; then
    echo -e "${RED}Composer n'est pas installé. Veuillez installer Composer.${NC}"
    exit 1
fi
echo -e "${GREEN}✓ Composer trouvé${NC}"

# Vérification de Node.js
echo -e "${YELLOW}Vérification de Node.js...${NC}"
if ! command -v node &> /dev/null; then
    echo -e "${RED}Node.js n'est pas installé. Veuillez installer Node.js.${NC}"
    exit 1
fi
echo -e "${GREEN}✓ Node.js trouvé${NC}"

echo ""

# Installation des dépendances PHP
echo -e "${YELLOW}Installation des dépendances PHP...${NC}"
composer install
echo -e "${GREEN}✓ Dépendances PHP installées${NC}"

# Installation des dépendances JavaScript
echo -e "${YELLOW}Installation des dépendances JavaScript...${NC}"
npm install
echo -e "${GREEN}✓ Dépendances JavaScript installées${NC}"

echo ""

# Configuration du fichier .env
echo -e "${YELLOW}Configuration du fichier .env...${NC}"
if [ ! -f .env ]; then
    cp .env.example .env
    echo -e "${GREEN}✓ Fichier .env créé${NC}"
else
    echo -e "${GREEN}✓ Fichier .env déjà existant${NC}"
fi

# Génération de la clé d'application
echo -e "${YELLOW}Génération de la clé d'application...${NC}"
php artisan key:generate
echo -e "${GREEN}✓ Clé d'application générée${NC}"

echo ""

# Migration de la base de données
echo -e "${YELLOW}Migration de la base de données...${NC}"
php artisan migrate --force
echo -e "${GREEN}✓ Base de données migrée${NC}"

# Seeders
echo -e "${YELLOW}Exécution des seeders...${NC}"
php artisan db:seed --force
echo -e "${GREEN}✓ Seeders exécutés${NC}"

echo ""

# Génération de la documentation Swagger
echo -e "${YELLOW}Génération de la documentation Swagger...${NC}"
php artisan l5-swagger:generate
echo -e "${GREEN}✓ Documentation Swagger générée${NC}"

echo ""

# Build des assets
echo -e "${YELLOW}Build des assets...${NC}"
npm run build
echo -e "${GREEN}✓ Assets buildés${NC}"

echo ""

echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}    ✅ INSTALLATION TERMINÉE${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${YELLOW}Pour lancer le serveur de développement:${NC}"
echo -e "  ${GREEN}php artisan serve${NC}"
echo ""
echo -e "${YELLOW}Pour lancer tous les services (serveur + queue + vite):${NC}"
echo -e "  ${GREEN}composer run dev${NC}"
echo ""
echo -e "${YELLOW}URL d'accès:${NC}"
echo -e "  API: ${GREEN}http://localhost:8000/api/v1${NC}"
echo -e "  Documentation: ${GREEN}http://localhost:8000/api/documentation${NC}"
echo ""