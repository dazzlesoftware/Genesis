<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Every theme ships three Joomla overrides: html/modules.php (modChrome_genesis), the layout chrome
 * html/layouts/chromes/genesis.php and html/layouts/joomla/system/message.php. A theme update
 * replaces them, so a site keeps its own versions in custom/html/<same path> (custom/ is not in the
 * template manifest: Joomla's update never touches it) and the theme's files hand over to them.
 *
 * Each case runs in its own PHP process: the module chrome is a function, which stays declared.
 */
final class JoomlaThemeSiteOverridesTest extends TestCase
{
    private const FILES = ['modules.php', 'layouts/chromes/genesis.php', 'layouts/joomla/system/message.php'];

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/genesis-site-overrides-' . getmypid() . '-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/joomla-root/layouts/joomla/system', 0777, true);
        file_put_contents($this->tmp . '/joomla-root/layouts/joomla/system/message.php', "<?php echo 'CORE-MESSAGE';");
        file_put_contents($this->tmp . '/case.php', self::CASE);
    }

    protected function tearDown(): void
    {
        $this->remove($this->tmp);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function themes(): array
    {
        $themes = [];
        foreach (glob(dirname(__DIR__, 2) . '/themes/*/joomla/html', GLOB_ONLYDIR) ?: [] as $html) {
            $theme = basename(dirname($html, 2));
            $themes[$theme] = [$theme];
        }

        return $themes;
    }

    /**
     * @dataProvider themes
     */
    public function testTheThemesOverridesHandOverToTheSitesCopies(string $theme): void
    {
        $source = dirname(__DIR__, 2) . "/themes/{$theme}/joomla/html";
        foreach (self::FILES as $file) {
            self::assertStringContainsString('genesis:site-override custom/html', (string) file_get_contents("{$source}/{$file}"), "{$theme}: {$file}");
        }

        $template = "{$this->tmp}/templates/{$theme}";
        $this->copy($source, "{$template}/html");

        // Without site copies: the theme's own output.
        $out = $this->runCase($template);
        self::assertStringContainsString('moduletable', $out['modules'] ?? '', "{$theme}: " . json_encode($out));
        self::assertStringContainsString('BODY', $out['modules']);
        self::assertSame('CORE-MESSAGE', $out['message'], "{$theme}: Joomla's message layout");
        self::assertSame('', $out['chrome_empty'], "{$theme}: an empty module renders nothing");

        // With site copies; the site's modules.php declares modChrome_genesis itself (no redeclare error).
        mkdir("{$template}/custom/html/layouts/chromes", 0777, true);
        mkdir("{$template}/custom/html/layouts/joomla/system", 0777, true);
        file_put_contents("{$template}/custom/html/modules.php", "<?php defined('_JEXEC') or die;\nfunction modChrome_genesis(\$m, &\$p, &\$a) { echo 'SITE-CHROME:' . \$m->content; }\n");
        file_put_contents("{$template}/custom/html/layouts/chromes/genesis.php", "<?php defined('_JEXEC') or die;\necho 'SITE-LAYOUT-CHROME:' . (\$displayData['module']->content === '' ? 'empty' : 'x');\n");
        file_put_contents("{$template}/custom/html/layouts/joomla/system/message.php", "<?php defined('_JEXEC') or die;\necho 'SITE-MESSAGE:' . count(\$displayData['msgList']);\n");

        $out = $this->runCase($template);
        self::assertSame('SITE-CHROME:BODY', $out['modules'] ?? null, "{$theme}: " . json_encode($out));
        self::assertSame('SITE-MESSAGE:0', $out['message']);
        self::assertSame('SITE-LAYOUT-CHROME:empty', $out['chrome_empty']);
    }

    /**
     * @return array<string, string>
     */
    private function runCase(string $template): array
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->tmp . '/case.php') . ' '
            . escapeshellarg($template) . ' ' . escapeshellarg($this->tmp . '/joomla-root') . ' 2>&1';
        $json = (string) shell_exec($command);
        $out = json_decode($json, true);
        self::assertIsArray($out, $json);

        return $out;
    }

    private function copy(string $from, string $to): void
    {
        if (is_dir($from)) {
            @mkdir($to, 0777, true);
            foreach (scandir($from) ?: [] as $name) {
                if ($name !== '.' && $name !== '..') {
                    $this->copy("{$from}/{$name}", "{$to}/{$name}");
                }
            }
        } else {
            copy($from, $to);
        }
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $name) {
                if ($name !== '.' && $name !== '..') {
                    $this->remove("{$path}/{$name}");
                }
            }
            rmdir($path);
        } elseif (file_exists($path)) {
            unlink($path);
        }
    }

    /** Runs the overrides as Joomla does: ModuleHelper includes html/modules.php, LayoutHelper includes a layout with $displayData. */
    private const CASE = <<<'PHP'
<?php
namespace Joomla\Utilities {
    if (!class_exists(ArrayHelper::class)) {
        class ArrayHelper
        {
            public static function toString(array $array): string
            {
                $parts = [];
                foreach ($array as $key => $value) {
                    $parts[] = $key . '="' . $value . '"';
                }

                return implode(' ', $parts);
            }
        }
    }
}

namespace {
    [, $template, $root] = $argv;
    define('_JEXEC', 1);
    define('JPATH_ROOT', $root);

    $params = new class {
        public function get($key, $default = null)
        {
            return $default;
        }
    };
    $module = (object) ['content' => 'BODY', 'showtitle' => 1, 'title' => 'T', 'id' => 1, 'position' => 'sidebar'];
    $attribs = [];
    $out = [];

    include_once "{$template}/html/modules.php";
    ob_start();
    modChrome_genesis($module, $params, $attribs);
    $out['modules'] = trim((string) ob_get_clean());

    $render = static function (string $file, array $displayData): string {
        ob_start();
        include $file;

        return trim((string) ob_get_clean());
    };
    $out['message'] = $render("{$template}/html/layouts/joomla/system/message.php", ['msgList' => []]);
    $out['chrome_empty'] = $render("{$template}/html/layouts/chromes/genesis.php", [
        'module' => (object) ['content' => '', 'position' => 'sidebar'], 'params' => $params, 'attribs' => [],
    ]);

    echo json_encode($out);
}
PHP;
}
