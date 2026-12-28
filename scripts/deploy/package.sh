#!/usr/bin/env bash
# Build dist/release.tar.gz from the committed files plus vendor/ and public/build.
# Run `composer install --no-dev` and `npm run build` first.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

[ -f vendor/autoload.php ] && [ -f public/build/manifest.json ] || { echo "vendor/ atau public/build belum ada" >&2; exit 1; }
[ ! -d vendor/phpunit ] || { echo "vendor/ berisi paket dev; jalankan composer install --no-dev" >&2; exit 1; }

commit="$(git rev-parse HEAD)"
version="$(date -u +%Y%m%d%H%M%S)-${commit:0:7}"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT

git archive "$commit" | tar -x -C "$stage"
rm -rf "$stage/public/build"
cp -R public/build "$stage/public/build"
cp -R vendor "$stage/vendor"
# Data and secrets belong to the server; the rest is not needed to run the application.
(cd "$stage" && rm -rf storage tests docs scripts .github .claude .env .env.example .editorconfig .gitattributes .nvmrc \
    AGENTS.md phpunit.xml package.json package-lock.json vite.config.js && rm -f bootstrap/cache/*.php)

mkdir -p dist
COPYFILE_DISABLE=1 tar -czf dist/release.tar.gz -C "$stage" .
sha="$( (sha256sum dist/release.tar.gz 2>/dev/null || shasum -a 256 dist/release.tar.gz) | cut -d' ' -f1)"
printf 'version=%s\nsha256=%s\n' "$version" "$sha" | tee -a "${GITHUB_OUTPUT:-/dev/null}"
