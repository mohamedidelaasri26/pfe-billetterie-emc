#!/usr/bin/env bash
set -e

cd /var/www/html

if [ ! -d "vendor" ] || [ ! -f "vendor/autoload.php" ]; then
    echo "[entrypoint] Installation des dependances Composer..."
    composer install --no-interaction --optimize-autoloader
fi

echo "[entrypoint] Attente de MySQL..."
until php bin/console dbal:run-sql "SELECT 1" >/dev/null 2>&1; do
    sleep 2
done

echo "[entrypoint] Execution des migrations Doctrine..."
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

SALLE_COUNT=$(php -r '
require "vendor/autoload.php";
$pdo = new PDO(
    sprintf("mysql:host=%s;port=%s;dbname=%s", getenv("MYSQL_HOST") ?: "mysql", "3306", getenv("MYSQL_DATABASE") ?: "billetterie"),
    getenv("MYSQL_USER") ?: "billetterie",
    getenv("MYSQL_PASSWORD") ?: "billetterie_dev"
);
echo (int) $pdo->query("SELECT COUNT(*) FROM salle")->fetchColumn();
' 2>/dev/null || echo "0")

if [ "$SALLE_COUNT" = "0" ]; then
    echo "[entrypoint] Base vide detectee : chargement des fixtures de demonstration..."
    php bin/console doctrine:fixtures:load --no-interaction
fi

mkdir -p var/cache var/log
chmod -R 777 var || true

echo "[entrypoint] Application prete sur http://localhost:8080"
exec "$@"
