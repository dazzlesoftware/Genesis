<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Genesis reads YAML with the PECL yaml extension when a site has it (the toolbox's YamlFile), and
 * with Symfony YAML otherwise. The extension follows YAML 1.1, where an unquoted yes, no, on, off,
 * y or n is a boolean: an option key "yes" becomes 1 and a label "No" becomes "" there, so the
 * settings saved by the form no longer match the options (Pelagia's Topic List rejected its own
 * "Featured ?" values on such hosts). Those words are quoted wherever they are a key or a value.
 */
final class YamlBooleanLiteralsTest extends TestCase
{
    private const LITERAL = '(?:yes|no|on|off|y|n|Yes|No|On|Off|YES|NO|ON|OFF|Y|N)';

    public function testNoUnquotedYaml11BooleansInBlueprintsAndConfiguration(): void
    {
        $root = dirname(__DIR__, 2);
        $pattern = '/^\s*(?:-\s+)?' . self::LITERAL . '\s*:(?:\s|$)|:\s+' . self::LITERAL . '\s*(?:#.*)?$/';
        $findings = [];
        foreach (['themes', 'engines', 'platforms', 'src', 'assets'] as $top) {
            $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator("{$root}/{$top}", \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['vendor', 'node_modules'], true)
            ));
            foreach ($files as $file) {
                if (!preg_match('/\.ya?ml$/', $file->getFilename())) {
                    continue;
                }
                foreach (file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
                    if (preg_match($pattern, $line)) {
                        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                        $findings[] = $path . ':' . ($number + 1) . ': ' . trim($line);
                    }
                }
            }
        }

        self::assertSame([], $findings, "Quote these YAML 1.1 booleans ('yes': 'Yes'):\n" . implode("\n", $findings));
    }
}
