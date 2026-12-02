#!/usr/bin/env bash
# Repeatable, non-destructive deployment of the built SPA and PHP APIs.
# Never touches private config, storage, or legacy posters.
set -euo pipefail

SRC="/var/www/RwandaFlix"
WEB="/var/www/html/RwandaFlix"

echo "== PHP syntax check =="
while IFS= read -r -d '' file; do
    php -l "$file" >/dev/null
done < <(find "$SRC/api" "$SRC/backend/src" -name '*.php' -print0)
echo "PHP syntax OK"

echo "== Deploy PHP APIs =="
mkdir -p "$WEB/api"
for file in "$SRC"/api/*.php; do
    name=$(basename "$file")
    case "$name" in
        *.original) continue ;;
    esac
    # Replace via rename so root-owned legacy files can be updated safely.
    tmp="$WEB/api/.${name}.$(date +%s%N)"
    cp "$file" "$tmp"
    chmod 0644 "$tmp"
    mv -f "$tmp" "$WEB/api/$name"
    echo "  $name"
done

echo "== Build frontend =="
(cd "$SRC" && npm run build)

echo "== Deploy built SPA =="
find "$WEB" -maxdepth 1 -name 'index.html' -o -name 'assets' | while read -r path; do
    rm -rf "$path"
done
cp -r "$SRC/dist/assets" "$WEB/assets"
cp "$SRC/dist/index.html" "$WEB/index.html"

echo "== Health check =="
curl -fsS "http://localhost/RwandaFlix/api/health.php"
echo
echo "Deployment complete."
