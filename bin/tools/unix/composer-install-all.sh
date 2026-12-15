#!/usr/bin/env bash
source "$(dirname -- "${BASH_SOURCE[0]}")/_common.sh"
cd "$REPOSITORY_ROOT"
require_php83
require_command composer

# The build tools and the platform packages, without dev packages (bin/build refuses to package dev
# dependencies); links each package's src/ to the shared src/.
printf '============================================================\nInstalling the build tools and platform packages\n============================================================\n'
php bin/composer-install || die "Composer install of the platform packages failed."

# The repository's own development tools (PHP_CodeSniffer, PHPStan).
printf '\n============================================================\nRunning composer install in the repository root\n============================================================\n'
composer install || die "Composer install failed in the repository root."
printf '\nAll Composer installs completed successfully.\n'
