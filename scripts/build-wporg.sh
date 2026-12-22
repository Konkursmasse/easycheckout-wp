#!/usr/bin/env bash
# Baut die Fassung für WordPress.org nach $1 (Ordner checkando).
# Eine Stelle für Release-ZIP und SVN-Upload, damit beide dasselbe enthalten.
set -euo pipefail
ziel="$1"
mkdir -p "$ziel"
rsync -a --delete --exclude='.git' --exclude='.svn' --exclude='/svn' --exclude='.github' --exclude='build' \
      --exclude='node_modules' --exclude='*.zip' \
      --exclude='.wordpress-org' \
      --exclude='.gitignore' \
      --exclude='scripts' \
      --exclude='includes/class-updater.php' \
      --exclude='languages/*.po' \
      --exclude='HANDBUCH.md' \
      --exclude='API-REFERENCE.md' \
      --exclude='INSTALL-UND-NUTZUNG.md' \
      --exclude='PUBLISHING.md' \
      ./ "$ziel/"
