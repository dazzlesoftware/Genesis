<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * No legacy upstream branding in the repository (bin/check-legacy-branding.php), and the checker
 * finds what it should.
 */
final class LegacyBrandingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 2) . '/bin/check-legacy-branding.php';
    }

    public function testTheRepositoryHasNoLegacyBranding(): void
    {
        $findings = genesis_branding_findings(dirname(__DIR__, 2));

        self::assertSame([], $findings, "Legacy branding found:\n" . implode("\n", $findings));
    }

    public function testTheCheckerFindsContentsAndFileNames(): void
    {
        $root = sys_get_temp_dir() . '/genesis-branding-' . bin2hex(random_bytes(4));
        mkdir($root . '/platforms/grav/genesis', 0777, true);
        mkdir($root . '/themes/x/images', 0777, true);
        mkdir($root . '/.ai/skills/x', 0777, true);
        mkdir($root . '/.claude/skills/x', 0777, true);
        mkdir($root . '/.agents/skills/x', 0777, true);
        try {
            // The AI agent instructions may name the upstream project; other .claude files may not.
            file_put_contents($root . '/.ai/skills/x/SKILL.md', "Forked from Gantry 5\n");
            file_put_contents($root . '/.claude/skills/x/SKILL.md', "Forked from Gantry 5\n");
            file_put_contents($root . '/.agents/skills/x/SKILL.md', "Forked from Gantry 5\n");
            file_put_contents($root . '/AGENTS.md', "Forked from Gantry 5\n");
            file_put_contents($root . '/CLAUDE.md', "Forked from Gantry 5\n");
            file_put_contents($root . '/.claude/notes.md', "gantry\n");
            file_put_contents($root . '/docs.md', "see AGENTS.md: gantry\n");
            file_put_contents($root . '/readme.md', "Built on Gantry 5\nok\n");
            file_put_contents($root . '/themes/x/a.yaml', "link: https://twitter.com/Rocket-Theme\n");
            file_put_contents($root . '/themes/x/images/rockettheme.png', 'PNG');
            file_put_contents($root . '/platforms/grav/genesis/genesis.php', "use RocketTheme\\Toolbox\\Event\\Event;\n// gantry\n");
            file_put_contents($root . '/vendor.php', "url: https://genesis.org\n");

            $findings = genesis_branding_findings($root);
            sort($findings);

            self::assertSame([
                '.claude/notes.md:1: gantry (gantry)',
                'docs.md:1: see AGENTS.md: gantry (gantry)',
                'platforms/grav/genesis/genesis.php:2: // gantry (gantry)',
                'readme.md:1: Built on Gantry 5 (gantry)',
                'themes/x/a.yaml:1: link: https://twitter.com/Rocket-Theme (rockettheme)',
                'themes/x/images/rockettheme.png: file name (rockettheme)',
                'vendor.php:1: url: https://genesis.org (upstream site)',
            ], $findings, 'Grav\'s RocketTheme\\Toolbox and the AI agent instructions are allowed; nothing else.');
        } finally {
            $remove = static function (string $path) use (&$remove): void {
                if (is_dir($path)) {
                    foreach (scandir($path) ?: [] as $name) {
                        if ($name !== '.' && $name !== '..') {
                            $remove("{$path}/{$name}");
                        }
                    }
                    rmdir($path);
                } else {
                    unlink($path);
                }
            };
            $remove($root);
        }
    }
}
