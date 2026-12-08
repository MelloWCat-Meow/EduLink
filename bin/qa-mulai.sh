#!/usr/bin/env bash
# Menyiapkan lingkungan QA EduLink Tutor sekali jalan:
#   bin/qa-mulai.sh                      siapkan, lalu jalankan php artisan serve
#   bin/qa-mulai.sh https://xxx.ngrok-free.app   sama, dan isi APP_URL dengan alamat ngrok
#   bin/qa-mulai.sh --tanpa-serve [URL]  siapkan saja, tanpa menjalankan server
#
# Memakai .env.qa (bukan .env) dan database di dalamnya, yang SELURUH isinya
# dihapus dan diisi ulang data contoh + data QA. Panduan: docs/qa/menjalankan-untuk-qa.md
set -euo pipefail

cd "$(dirname "$0")/.."
export APP_ENV=qa

SERVE=1
URL=""
for arg in "$@"; do
    case "$arg" in
        --tanpa-serve) SERVE=0 ;;
        https://*|http://*) URL="${arg%/}" ;;
        *) echo "Argumen tidak dikenal: $arg" >&2; exit 2 ;;
    esac
done

nilai() { grep -E "^$1=" "$2" 2>/dev/null | tail -1 | cut -d= -f2- | tr -d '"' ; }

if [[ ! -f .env.qa ]]; then
    cp .env.qa.example .env.qa
    echo "Dibuat .env.qa dari .env.qa.example."
    echo "Periksa DB_DATABASE, DB_USERNAME, dan DB_PASSWORD di .env.qa, buat databasenya, lalu jalankan skrip ini lagi."
    exit 1
fi

if [[ "$(nilai APP_ENV .env.qa)" == "production" ]]; then
    echo "Berhenti: APP_ENV di .env.qa tidak boleh production." >&2
    exit 1
fi

if [[ "$(nilai EDULINK_QA .env.qa)" != "true" ]]; then
    echo "Berhenti: isi EDULINK_QA=true di .env.qa." >&2
    exit 1
fi

DB_QA="$(nilai DB_DATABASE .env.qa)"
DB_DEV="$(nilai DB_DATABASE .env)"
if [[ -z "$DB_QA" || "$DB_QA" == "$DB_DEV" || "$DB_QA" == "edulink" ]]; then
    echo "Berhenti: DB_DATABASE di .env.qa ('$DB_QA') harus database khusus QA, bukan database pengembangan ('$DB_DEV')." >&2
    exit 1
fi

if [[ -n "$URL" ]]; then
    sed -i.bak "s#^APP_URL=.*#APP_URL=$URL#" .env.qa && rm -f .env.qa.bak
    echo "APP_URL diisi $URL."
fi

if [[ -z "$(nilai APP_KEY .env.qa)" ]]; then
    php artisan key:generate --force
fi

[[ -d vendor ]] || composer install --no-interaction
[[ -d node_modules ]] || npm install

# Aset Vite dari build, bukan dev server: file public/hot membuat halaman
# memuat CSS/JS dari localhost:5173, yang tidak terjangkau penguji lewat ngrok.
rm -f public/hot
npm run build

php artisan storage:link >/dev/null 2>&1 || true

# Database QA dikosongkan lalu diisi data contoh + data QA (migrate:fresh --seed --drop-views).
php artisan edulink:atur-ulang-data --force

echo
echo "Kata sandi akun contoh: admin admin12345, orang tua orangtua123, tutor tutor12345."
echo "Panel QA: $(nilai APP_URL .env.qa)/qa (ganti akun tanpa kata sandi, mesin waktu, atur ulang data)."
echo "PERINGATAN: siapa pun yang memegang alamat ini bisa masuk sebagai akun mana pun. Bagikan hanya ke penguji, matikan ngrok setelah selesai."
echo

if [[ "$SERVE" == "1" ]]; then
    echo "Menjalankan server di http://127.0.0.1:8000. Di terminal lain: ngrok http 8000"
    echo "Kalau alamat ngrok berbeda dari APP_URL: ubah APP_URL di .env.qa, lalu APP_ENV=qa php artisan optimize:clear (data tidak dihapus)."
    exec php artisan serve --host=127.0.0.1 --port=8000
fi
