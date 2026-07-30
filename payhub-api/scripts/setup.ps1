# Script d'installation pour Windows

Write-Host "========================================" -ForegroundColor Green
Write-Host "    PAYHUB API - Installation" -ForegroundColor Green
Write-Host "========================================" -ForegroundColor Green
Write-Host ""

# Vérification de PHP
Write-Host "Vérification de PHP..." -ForegroundColor Yellow
if (!(Get-Command php -ErrorAction SilentlyContinue)) {
    Write-Host "PHP n'est pas installé. Veuillez installer PHP 8.2 ou supérieur." -ForegroundColor Red
    exit 1
}
Write-Host "✓ PHP trouvé" -ForegroundColor Green

# Installation des dépendances
Write-Host "Installation des dépendances PHP..." -ForegroundColor Yellow
composer install
Write-Host "✓ Dépendances PHP installées" -ForegroundColor Green

# Configuration du fichier .env
Write-Host "Configuration du fichier .env..." -ForegroundColor Yellow
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    Write-Host "✓ Fichier .env créé" -ForegroundColor Green
} else {
    Write-Host "✓ Fichier .env déjà existant" -ForegroundColor Green
}

# Génération de la clé
Write-Host "Génération de la clé d'application..." -ForegroundColor Yellow
php artisan key:generate
Write-Host "✓ Clé d'application générée" -ForegroundColor Green

# Migration
Write-Host "Migration de la base de données..." -ForegroundColor Yellow
php artisan migrate --force
Write-Host "✓ Base de données migrée" -ForegroundColor Green

# Seeders
Write-Host "Exécution des seeders..." -ForegroundColor Yellow
php artisan db:seed --force
Write-Host "✓ Seeders exécutés" -ForegroundColor Green

Write-Host ""
Write-Host "========================================" -ForegroundColor Green
Write-Host "    ✅ INSTALLATION TERMINÉE" -ForegroundColor Green
Write-Host "========================================" -ForegroundColor Green
Write-Host ""
Write-Host "Pour lancer le serveur de développement:" -ForegroundColor Yellow
Write-Host "  php artisan serve" -ForegroundColor Green
Write-Host ""
Write-Host "URL d'accès:" -ForegroundColor Yellow
Write-Host "  API: http://localhost:8000/api/v1" -ForegroundColor Green
Write-Host "  Documentation: http://localhost:8000/api/documentation" -ForegroundColor Green
Write-Host ""