#!/bin/sh
# Runs the site on your own computer at http://localhost:8000
cd "$(dirname "$0")/.." || exit 1
exec php -d upload_max_filesize=12M -d post_max_size=64M -S "${1:-localhost:8000}" -t public public/index.php
