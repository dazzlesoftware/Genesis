<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * The scripts in bin/ that start with a #! line are run directly (bin/e2e in the End-to-end Tests workflow,
 * bin/test, bin/build, the bin/tools/unix scripts), so git records them as executable. Regression: they were
 * committed from Windows as 100644 and the workflow stopped with "Permission denied" (exit code 126).
 */
final class ExecutableScriptsTest extends TestCase
{
    public function testScriptsWithAnInterpreterLineAreExecutableInGit(): void
    {
        $root = \dirname(__DIR__, 2);
        if (!\is_dir($root . '/.git')) {
            self::markTestSkipped('Not a git checkout.');
        }

        $output = [];
        $status = 1;
        \exec('git -C ' . \escapeshellarg($root) . ' ls-files -s -- bin 2>&1', $output, $status);
        if ($status !== 0) {
            self::markTestSkipped('git is not available: ' . \implode(' ', $output));
        }

        $checked = 0;
        $notExecutable = [];
        foreach ($output as $line) {
            if (!\preg_match('/^(\d{6}) \S+ \d+\t(.+)$/', $line, $match)) {
                continue;
            }
            $handle = @\fopen($root . '/' . $match[2], 'rb');
            if ($handle === false) {
                continue;
            }
            $start = (string) \fread($handle, 2);
            \fclose($handle);
            if ($start !== '#!') {
                continue;
            }
            $checked++;
            if ($match[1] !== '100755') {
                $notExecutable[] = $match[2];
            }
        }

        self::assertGreaterThan(0, $checked, 'bin/ has scripts with a #! line.');
        self::assertSame([], $notExecutable, 'Run: git update-index --chmod=+x <file>');
    }
}
