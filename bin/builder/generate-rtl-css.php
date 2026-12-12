<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

/**
 * Writes the right-to-left copies of the prebuilt engine stylesheets: engines/<platform>/genesis-core/
 * css-compiled/<name>.css becomes <name>-rtl.css next to it (Genesis\Component\Stylesheet\RtlCss). Right-to-
 * left pages load them instead (HtmlBlock::getStyles()); the theme stylesheets are mirrored when they compile.
 *
 * `gulp css` runs it after compiling. Usage: php bin/builder/generate-rtl-css.php [engines folder]
 */

require_once dirname(__DIR__, 2) . '/src/classes/Genesis/Component/Stylesheet/RtlCss.php';

use Genesis\Component\Stylesheet\RtlCss;

$engines = rtrim(str_replace('\\', '/', $argv[1] ?? dirname(__DIR__, 2) . '/engines'), '/');
$files = glob($engines . '/*/genesis-core/css-compiled/*.css') ?: [];
$written = 0;

foreach ($files as $file) {
    if (str_ends_with($file, '-rtl.css')) {
        continue;
    }
    $css = (string) file_get_contents($file);
    // The source map belongs to the left-to-right file.
    $css = (string) preg_replace('~\s*/\*# sourceMappingURL=[^*]*\*/\s*$~', "\n", $css);
    $rtl = rtrim(RtlCss::flip($css)) . "\n\n/* Generated from " . basename($file) . " by bin/builder/generate-rtl-css.php: do not edit. */\n";

    $target = substr($file, 0, -4) . '-rtl.css';
    if (!is_file($target) || file_get_contents($target) !== $rtl) {
        file_put_contents($target, $rtl);
        echo 'Wrote ' . substr($target, strlen($engines) + 1) . PHP_EOL;
        $written++;
    }
}

// Copies whose stylesheet is gone.
foreach (glob($engines . '/*/genesis-core/css-compiled/*-rtl.css') ?: [] as $target) {
    if (!is_file(substr($target, 0, -8) . '.css')) {
        unlink($target);
        echo 'Removed ' . substr($target, strlen($engines) + 1) . PHP_EOL;
    }
}

echo $written ? '' : 'The right-to-left stylesheets are up to date.' . PHP_EOL;
