<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use PHPUnit\Framework\TestCase;

/**
 * Altairis' Popup Grid printed <script src="popup-grid.js"> inside the particle block: every instance on a page
 * loaded the script again and set up every grid again (particle showcase, performance: duplicate asset). Theme
 * particles load their scripts in the javascript_footer block, with genesis.document.addScript() where a page can
 * hold several instances.
 */
final class ThemeScriptOncePerPageTest extends TestCase
{
    /** A third-party embed whose script URL is the poll's own (one script per poll, by design). */
    private const EMBEDS = ['cognita/polldaddy.html.twig'];

    public function testNoParticleBlockLoadsAScript(): void
    {
        $offenders = [];
        $checked = 0;
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/*.twig') ?: [] as $file) {
            $name = basename(\dirname($file, 3)) . '/' . basename($file);
            $twig = (string) file_get_contents($file);
            $start = strpos($twig, '{% block particle %}');
            if ($start === false || \in_array($name, self::EMBEDS, true)) {
                continue;
            }
            $checked++;
            $end = strpos($twig, '{% endblock %}', $start);
            if (preg_match('#<script[^>]+src=#', substr($twig, $start, ($end === false ? \strlen($twig) : $end) - $start))) {
                $offenders[] = $name;
            }
        }

        self::assertGreaterThan(500, $checked);
        self::assertSame([], $offenders, 'Scripts belong in the javascript_footer block (addScript: once per page).');
    }

    public function testPopupGridLoadsItsScriptOncePerPage(): void
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/popupgrid.html.twig') ?: [] as $file) {
            $twig = (string) file_get_contents($file);
            self::assertStringNotContainsString("<script src=\"{{ url('genesis-assets://js/popup-grid.js') }}\"></script>", $twig, $file);
            self::assertStringContainsString("genesis.document.addScript(url('genesis-assets://js/popup-grid.js')", $twig, $file);
        }
    }
}
