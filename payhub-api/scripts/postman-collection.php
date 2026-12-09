<?php

declare(strict_types=1);

/**
 * Écrit (ou vérifie) le kit Postman PayHub depuis la spécification OpenAPI publiée.
 *
 * Usage :
 *   php artisan l5-swagger:generate
 *   php scripts/postman-collection.php          # écrit docs/postman/*.json
 *   php scripts/postman-collection.php --check  # échoue si le kit versionné est désynchronisé
 *
 * La logique de génération vit dans `App\Application\Http\OpenApi\PostmanCollection`,
 * testée en processus par `OpenApiContractTest`.
 */
require __DIR__.'/../vendor/autoload.php';

use App\Application\Http\OpenApi\PostmanCollection;

$root = dirname(__DIR__);
$specPath = $root.'/storage/api-docs/api-docs.json';
$check = in_array('--check', $argv, true);

if (! is_file($specPath)) {
    fwrite(STDERR, "Spécification absente : exécuter `php artisan l5-swagger:generate` d'abord.\n");
    exit(1);
}

/** @var array<string, mixed> $spec */
$spec = json_decode((string) file_get_contents($specPath), true, 512, JSON_THROW_ON_ERROR);

$files = PostmanCollection::build($spec);
$outputDir = $root.'/../docs/postman';

if (! is_dir($outputDir) && ! $check) {
    mkdir($outputDir, 0o755, true);
}

$stale = [];
foreach ($files as $file => $content) {
    $target = $outputDir.'/'.$file;

    if ($check) {
        if (! is_file($target) || file_get_contents($target) !== $content) {
            $stale[] = $file;
        }

        continue;
    }

    file_put_contents($target, $content);
    echo "écrit : docs/postman/{$file}\n";
}

if ($check) {
    if ($stale !== []) {
        fwrite(STDERR, 'Kit Postman désynchronisé : '.implode(', ', $stale)."\nExécuter `php scripts/postman-collection.php`.\n");
        exit(1);
    }

    echo 'Kit Postman à jour ('.count($files)." fichiers).\n";
    exit(0);
}
