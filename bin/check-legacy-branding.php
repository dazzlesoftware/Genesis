#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

/**
 * Fails when legacy upstream branding appears in the repository: in file contents (text and
 * binary files) or in file and folder names. Run by tests/php83/LegacyBrandingTest.php and CI.
 *
 * Usage: php bin/check-legacy-branding.php [repository root]
 *
 * The patterns are listed in this file, so this file and its test are excluded. The AI agent
 * instructions are excluded too (see EXEMPT_PATHS): they name the upstream project so agents can
 * review its changes. The only other exceptions are genuine third-party names (see ALLOWED); add one
 * only with a reason.
 */

const PATTERNS = [
    'gantry' => '/gantry/i',
    'rockettheme' => '/rocket[\s_-]?theme/i',
    'upstream site' => '/\bgenesis\.org\b/i',
    'upstream chat' => '/gitter\.im\/genesis/i',
];

/**
 * Exceptions: path pattern => line pattern. A matching line of a matching file is allowed.
 */
const ALLOWED = [
    // Grav's own library (composer package rockettheme/toolbox, namespace RocketTheme\Toolbox):
    // Grav plugins receive its event classes, so the name cannot change.
    '#^(?:platforms/grav/|src/platforms/grav/)#' => '#RocketTheme\\\\Toolbox\\\\|rockettheme/toolbox#',
];

const SELF_FILES = ['bin/check-legacy-branding.php', 'tests/php83/LegacyBrandingTest.php'];

/**
 * Files skipped entirely: the AI agent instructions (canonical skills in .ai/, the generated copies
 * for Claude Code and Codex, AGENTS.md and CLAUDE.md). They are not shipped and must name the
 * upstream project to map its code to Genesis (skill genesis-upstream-review).
 */
const EXEMPT_PATHS = '#^(?:\.ai/|\.claude/skills/|\.agents/skills/|AGENTS\.md$|CLAUDE\.md$)#';

/**
 * @return list<string> Repository files (tracked and untracked, without ignored files).
 */
function genesis_branding_files(string $root): array
{
    if (is_dir($root . '/.git')) {
        $output = [];
        $code = 1;
        exec('git -C ' . escapeshellarg($root) . ' ls-files -z --cached --others --exclude-standard', $output, $code);
        if ($code === 0) {
            $files = array_filter(explode("\0", implode("\n", $output)), static fn (string $file): bool => $file !== '');

            return array_values(array_filter(array_unique($files), static fn (string $file): bool => is_file($root . '/' . $file)));
        }
    }

    // No Git: walk the tree without dependency, build and test output folders.
    $skip = '#(^|/)(\.git|node_modules|vendor|dist|build|coverage|\.showcase|\.sites|local-notes)(/|$)#';
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        if ($file->isFile() && !preg_match($skip, $path)) {
            $files[] = $path;
        }
    }

    return $files;
}

/**
 * @return list<string> "path:line: text" for every legacy reference.
 */
function genesis_branding_findings(string $root): array
{
    $findings = [];
    foreach (genesis_branding_files($root) as $file) {
        if (in_array($file, SELF_FILES, true) || preg_match('#(^|/)vendor/#', $file) || preg_match(EXEMPT_PATHS, $file)) {
            continue;
        }

        foreach (PATTERNS as $name => $pattern) {
            if (preg_match($pattern, $file)) {
                $findings[] = "{$file}: file name ({$name})";
            }
        }

        $content = (string) file_get_contents($root . '/' . $file);
        foreach (PATTERNS as $name => $pattern) {
            if (!preg_match($pattern, $content)) {
                continue;
            }
            foreach (preg_split('/\R/', $content) ?: [] as $index => $line) {
                if (!preg_match($pattern, $line) || genesis_branding_allowed($file, $line)) {
                    continue;
                }
                $text = trim(mb_strimwidth($line, 0, 160, '...'));
                $findings[] = sprintf('%s:%d: %s (%s)', $file, $index + 1, $text, $name);
            }
        }
    }

    return array_values(array_unique($findings));
}

function genesis_branding_allowed(string $file, string $line): bool
{
    foreach (ALLOWED as $pathPattern => $linePattern) {
        if (preg_match($pathPattern, $file) && preg_match($linePattern, $line)) {
            // The line is allowed only if nothing else on it matches.
            $rest = preg_replace($linePattern, '', $line);
            foreach (PATTERNS as $pattern) {
                if (preg_match($pattern, (string) $rest)) {
                    return false;
                }
            }

            return true;
        }
    }

    return false;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = rtrim(str_replace('\\', '/', $argv[1] ?? dirname(__DIR__)), '/');
    $findings = genesis_branding_findings($root);
    if ($findings === []) {
        echo "No legacy branding found.\n";
        exit(0);
    }
    echo implode("\n", $findings), "\n\n", count($findings), " legacy reference(s) found.\n";
    exit(1);
}
