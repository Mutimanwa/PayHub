# PayHub API — raccourcis de développement (M4)
#
#   make setup     installation complète (dépendances, .env, clé, migrations, seeders)
#   make test      suite PHPUnit (SQLite en mémoire, aucun service externe)
#   make check     contrôle qualité identique à la CI (style + analyse + tests)
#   make demo      démonstration sandbox de bout en bout (paiement → webhook → wallet)
#
# Variables surchargeables : PHP=php8.3 COMPOSER=composer ARGS="..."

SHELL := /usr/bin/env bash
PHP ?= php
COMPOSER ?= composer

.DEFAULT_GOAL := help
.PHONY: help setup install-env key sqlite serve test test-filter lint stan check migrate seed demo openapi up down logs assets

help: ## Affiche cette aide
	@awk 'BEGIN {FS = ":.*##"; printf "\nTargets disponibles :\n\n"} /^[a-zA-Z_-]+:.*?##/ { printf "  \033[36m%-14s\033[0m %s\n", $$1, $$2 }' $(MAKEFILE_LIST)
	@echo ""

setup: install-env key sqlite migrate ## Installation reproductible (dépendances + .env + migrations)
	@echo "✓ PayHub prêt : make serve"

install-env: ## Installe les dépendances Composer
	$(COMPOSER) install --no-interaction --prefer-dist

key: ## Crée .env et génère APP_KEY si nécessaire (jamais d'écrasement)
	@test -f .env || cp .env.example .env
	@grep -Eq '^APP_KEY=base64:.+' .env || $(PHP) artisan key:generate --ansi

sqlite: ## Crée le fichier SQLite si la configuration l'utilise
	@if grep -Eq '^DB_CONNECTION=sqlite' .env; then \
		DB_PATH=$$(grep -E '^DB_DATABASE=' .env | cut -d= -f2- | tr -d "\"'"); \
		DB_PATH=$${DB_PATH:-database/database.sqlite}; \
		mkdir -p "$$(dirname "$$DB_PATH")"; touch "$$DB_PATH"; \
		echo "  SQLite : $$DB_PATH"; \
	fi

migrate: ## Applique les migrations puis les seeders
	$(PHP) artisan migrate --seed --ansi

seed: ## Recharge uniquement les seeders
	$(PHP) artisan db:seed --ansi

serve: ## Serveur de développement sur http://localhost:8000
	$(PHP) artisan serve --host=0.0.0.0 --port=8000

test: ## Suite PHPUnit complète (SQLite :memory:, hors-ligne)
	$(PHP) artisan test --without-tty

test-filter: ## Sous-ensemble : make test-filter ARGS="--filter=PaymentEndToEndTest"
	$(PHP) artisan test --without-tty $(ARGS)

lint: ## Vérifie le style de code (Pint, sans modification)
	vendor/bin/pint --test

stan: ## Analyse statique (Larastan niveau 5)
	vendor/bin/phpstan analyse --no-progress --memory-limit=1G

check: lint stan test ## Contrôle qualité complet (identique à la CI)

openapi: ## Régénère storage/api-docs/api-docs.json
	$(PHP) artisan l5-swagger:generate

demo: ## Démonstration sandbox : paiement → webhook signé → crédit du wallet
	$(PHP) artisan payhub:demo

assets: ## Compile les assets front (aucun asset requis pour l'API)
	@echo "Aucun asset front à compiler : PayHub expose une API JSON."

up: ## Démarre la stack Docker (API + worker + scheduler + MySQL 8 + Redis)
	docker compose up -d --build

down: ## Arrête la stack Docker
	docker compose down

logs: ## Suit les journaux de la stack Docker
	docker compose logs -f app queue scheduler
