#!/usr/bin/env bash
# EMD Tracker - put the newest version online (Mac)
# Double-click this file in Finder (or run:  bash deploy.command).
# It stops at the first problem, before anything online has changed.
#
# Needs, once: backend/.env.online filled in (see backend/.env.online.example),
# and Vercel's tool signed in and linked:
#   cd backend && npx vercel login && npx vercel link --project emd-tracker

set -euo pipefail
cd "$(dirname "$0")"
VERCEL="npx --yes vercel@latest"
step() { echo ""; echo " -- $1"; }
stop() { echo ""; echo " Stopped: $1"; echo " Nothing online was changed by this step."; exit 1; }

echo ""
echo " ============================================================"
echo "  EMD Tracker - Going online"
echo " ============================================================"

[ -f backend/.env.online ] || stop "backend/.env.online is missing. Copy backend/.env.online.example and fill it in."
grep -q '"projectName": *"emd-tracker"' backend/.vercel/project.json 2>/dev/null \
  || stop "this folder isn't linked to the emd-tracker project yet. Run: cd backend && npx vercel link --project emd-tracker"

step "1/6 Running the tests"
(cd backend && php artisan test --compact) || stop "a test failed."

step "2/6 Checking the online settings"
(cd backend && php artisan app:check-online --env=online) || stop "the safety check above found a problem."

step "3/6 Building the screens"
(cd frontend && npm run build >/dev/null) || stop "the screens couldn't be built."

step "4/6 Sending the settings to Vercel"
# The values go straight from the file to Vercel, never to the screen.
# Vercel keeps its certificates in another place than a Mac, and the sample
# inbox is only used when filling the database from this computer.
(cd backend && php -r '
  require "vendor/autoload.php";
  $env = Dotenv\Dotenv::createArrayBacked(".", ".env.online")->load();
  $env["MYSQL_ATTR_SSL_CA"] = "/etc/pki/tls/certs/ca-bundle.crt";
  unset($env["DEMO_INBOX"]);
  foreach ($env as $key => $value) { echo $key, "\0", $value, "\0"; }
' | while IFS= read -r -d '' key && IFS= read -r -d '' value; do
  printf '%s' "$value" | $VERCEL env add "$key" production --force >/dev/null 2>&1 \
    || { echo " Couldn't send $key."; exit 1; }
  echo "    $key"
done) || stop "Vercel didn't accept the settings. Is its tool signed in? Run: cd backend && npx vercel login"

step "5/6 Updating the online database (a backup is saved first)"
(cd backend && php artisan app:update-database --env=online) || stop "the online database couldn't be updated."

step "6/6 Uploading the new version"
(cd backend && $VERCEL deploy --prod --yes >/dev/null 2>&1) || stop "the upload failed."
SITE=$(cd backend && php -r 'require "vendor/autoload.php"; echo Dotenv\Dotenv::createArrayBacked(".", ".env.online")->load()["APP_URL"];')

echo ""
if curl -sf "$SITE/api/ping" >/dev/null; then
  echo "  Online: $SITE"
else
  echo "  Uploaded, but $SITE doesn't answer yet. Wait a minute, then open it."
fi
echo ""
