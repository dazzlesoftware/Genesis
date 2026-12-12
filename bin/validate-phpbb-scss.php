<?php

declare(strict_types=1);

/**
 * Compile every phpBB theme SCSS entry point with modern scssphp.
 *
 * Usage: php bin/validate-phpbb-scss.php
 */

$platform = 'phpbb';
$vendorAutoload = 'platforms/phpbb/genesis/vendor/autoload.php';

require __DIR__ . '/validate-platform-scss.php';
