#!/usr/bin/env bash
# Собирает zip для загрузки на обычный хостинг: с зависимостями и ресурсами админки,
# без .env, базы, тестов и файлов разработки. Запуск: scripts/build-release.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="$(grep -oP "'version' => '\K[^']+" "$ROOT/config/cms.php")"
BUILD="$ROOT/build/universal-cms"
ZIP="$ROOT/build/universal-cms-$VERSION.zip"

rm -rf "$BUILD" "$ZIP"
mkdir -p "$BUILD"

tar -C "$ROOT" -cf - \
    --exclude='./.git' --exclude='./build' --exclude='./node_modules' --exclude='./vendor' \
    --exclude='./tests' --exclude='./.env' --exclude='./database/database.sqlite' \
    --exclude='./storage/app/installed' --exclude='./storage/logs/*.log' \
    --exclude='./storage/framework/sessions/*' --exclude='./storage/framework/views/*' \
    --exclude='./storage/framework/cache/data/*' --exclude='./storage/app/private/*' \
    --exclude='./storage/app/tmp' --exclude='./public/uploads' \
    --exclude='./bootstrap/cache/*.php' --exclude='./phpunit.xml' --exclude='./scripts' --exclude='./docs' \
    --exclude='./.phpunit.result.cache' \
    --exclude='./docker' --exclude='./docker-compose*.yml' --exclude='./.dockerignore' \
    . | tar -C "$BUILD" -xf -

mkdir -p "$BUILD/public/uploads"
cp "$ROOT/public/uploads/.htaccess" "$BUILD/public/uploads/.htaccess"

cd "$BUILD"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet
php artisan filament:assets --quiet

# Пакеты, скачанные из git, тянут за собой историю: на хостинге она не нужна.
find vendor -name .git -type d -prune -exec rm -rf {} +
# .env создаётся автоматически при первом запуске artisan, в архив он попасть не должен.
rm -f .env bootstrap/cache/*.php

# По этим суммам обновление находит файлы CMS, которые владелец сайта правил сам. vendor и storage не нужны.
php -r '
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(".", FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr($file->getPathname(), 2);
        preg_match("#^(vendor|storage|bootstrap/cache|public/uploads)/#", $path) || $files[$path] = md5_file($path);
    }
    ksort($files);
    file_put_contents("release.json", json_encode(["version" => $argv[1], "files" => $files], JSON_UNESCAPED_SLASHES));
' "$VERSION"

cd "$ROOT/build"
zip -qr "$ZIP" universal-cms
echo "Готово: $ZIP ($(du -h "$ZIP" | cut -f1))"
