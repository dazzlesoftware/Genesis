<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Security hardening in code that needs its CMS to run: these checks make sure the checks stay
 * in place. Their behaviour is tested in tests/integration/Security (shared code) and exercised in
 * the CMS by the end-to-end suite (tests/e2e).
 */
final class SecurityHardeningSourceTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    private function source(string $file): string
    {
        $source = file_get_contents($this->root . '/' . $file);
        self::assertIsString($source, $file);

        return $source;
    }

    /**
     * Body of a method (from its signature to the matching closing brace).
     */
    private function method(string $file, string $name): string
    {
        $source = $this->source($file);
        self::assertMatchesRegularExpression('/function\s+' . preg_quote($name, '/') . '\s*\(/', $source, "{$file} must define {$name}()");
        preg_match('/function\s+' . preg_quote($name, '/') . '\s*\(/', $source, $match, PREG_OFFSET_CAPTURE);
        $start = strpos($source, '{', $match[0][1]);
        self::assertNotFalse($start);

        $depth = 0;
        $length = strlen($source);
        for ($i = $start; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}' && --$depth === 0) {
                return substr($source, $match[0][1], $i - $match[0][1] + 1);
            }
        }

        self::fail("Unbalanced braces in {$name}() of {$file}");
    }

    public function testDetailedErrorPagesAreOnlyRegisteredForAdministrators(): void
    {
        $offenders = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $lines = file($file->getPathname()) ?: [];
            foreach ($lines as $number => $line) {
                if (preg_match('/register\(\s*new\s+ErrorServiceProvider\b/', $line)) {
                    $condition = $lines[$number - 1] ?? '';
                    if (!str_contains($condition, 'ErrorServiceProvider::allowed(')) {
                        $offenders[] = str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1)) . ':' . ($number + 1);
                    }
                }
            }
        }

        self::assertSame([], $offenders, 'Register the Whoops error page only when ErrorServiceProvider::allowed() (logged-in administrator).');

        $abstractTheme = $this->method('src/classes/Genesis/Component/Theme/AbstractTheme.php', 'init');
        self::assertStringNotContainsString("get('production'", $abstractTheme, 'Development mode must not show error details to visitors.');

        // The provider refuses by itself, too.
        $register = $this->method('src/classes/Genesis/Framework/Services/ErrorServiceProvider.php', 'register');
        self::assertMatchesRegularExpression('/if\s*\(\s*!static::allowed\(\$container\)\)\s*\{\s*return;/', $register);
        self::assertStringNotContainsString("setEditor('sublime')", $register);
        self::assertStringContainsString('addTraceToOutput(false)', $register);
        self::assertStringContainsString('static::hideSensitiveData($error_page)', $register);

        // The base platform shows no details; every CMS platform checks for an administrator.
        self::assertMatchesRegularExpression('/canViewErrorDetails\(\): bool\s*\{\s*return false;/', $this->source('src/classes/Genesis/Framework/Base/Platform.php'));
    }

    public function testEveryPlatformChecksForAnAdministrator(): void
    {
        $checks = [
            'wordpress' => ['is_user_logged_in()', "current_user_can('manage_options')"],
            'joomla' => ['->guest', "authorise('core.admin')"],
            'grav' => ['authenticated', "authorize('admin.super')"],
            'phpbb' => ["['is_registered']", "acl_get('a_')"],
        ];

        foreach ($checks as $platform => $needles) {
            $method = $this->method("src/platforms/{$platform}/classes/Genesis/Framework/Platform.php", 'canViewErrorDetails');
            foreach ($needles as $needle) {
                self::assertStringContainsString($needle, $method, "{$platform}: canViewErrorDetails()");
            }
        }

        // Grav replaces the shared provider: it needs allowed() too (a fatal error without it).
        $grav = $this->method('src/platforms/grav/classes/Genesis/Framework/Services/ErrorServiceProvider.php', 'allowed');
        self::assertStringContainsString('public static function allowed(Container $container): bool', $this->source('src/platforms/grav/classes/Genesis/Framework/Services/ErrorServiceProvider.php'));
        self::assertStringContainsString('canViewErrorDetails()', $grav);

        // is_admin() is also true for anonymous admin-ajax.php requests.
        $admin = $this->method('src/platforms/wordpress/classes/Genesis/Framework/Genesis.php', 'admin');
        self::assertStringContainsString("current_user_can('manage_options')", $admin);
    }

    public function testEveryPlatformGrantsTheAdminActionsToItsAdministrators(): void
    {
        // The base denies everything: a platform that falls through to it has an admin where nothing can be
        // created or saved (WordPress after the base became deny-by-default: no outline create, no saves).
        self::assertMatchesRegularExpression('/function authorize\([^)]*\): bool\s*\{\s*return false;/', $this->source('src/classes/Genesis/Framework/Base/Platform.php'));
        foreach (['joomla', 'wordpress', 'grav', 'phpbb'] as $platform) {
            $authorize = $this->method("src/platforms/{$platform}/classes/Genesis/Framework/Platform.php", 'authorize');
            self::assertStringNotContainsString('parent::authorize', $authorize, "{$platform}: authorize() must not fall through to the base");
        }

        // WordPress: the capability of the admin menu page (add_menu_page ... 'manage_options'), for every action.
        $wordpress = $this->method('src/platforms/wordpress/classes/Genesis/Framework/Platform.php', 'authorize');
        self::assertStringContainsString("current_user_can('manage_options')", $wordpress);
        self::assertStringNotContainsString("if (\$action ===", $wordpress, 'WordPress: no action may be left to a default.');
    }

    public function testOnlyJoomlaLetsUsersWithoutTheFileManagerPickImages(): void
    {
        // Base: nobody (a method of its own: platforms grant authorize() actions to their administrators).
        self::assertMatchesRegularExpression('/canPickImages\(\): bool\s*\{\s*return false;/', $this->source('src/classes/Genesis/Framework/Base/Platform.php'));
        foreach (['wordpress', 'grav', 'phpbb'] as $platform) {
            self::assertStringNotContainsString('function canPickImages', $this->source("src/platforms/{$platform}/classes/Genesis/Framework/Platform.php"), $platform);
        }

        // Joomla: logged-in managers of Genesis, templates or modules; the full file manager stays core.admin.
        $joomla = $this->method('src/platforms/joomla/classes/Genesis/Framework/Platform.php', 'canPickImages');
        foreach (['->guest', "authorise('core.manage', 'com_genesis')", "authorise('core.manage', 'com_templates')", "authorise('core.manage', 'com_modules')"] as $needle) {
            self::assertStringContainsString($needle, $joomla);
        }
        $authorize = $this->method('src/platforms/joomla/classes/Genesis/Framework/Platform.php', 'authorize');
        self::assertMatchesRegularExpression("/case 'filemanager.manage':.*?return \\\$user->authorise\('core.admin', 'com_templates'\) \|\| \\\$user->authorise\('core.admin', 'com_genesis'\);/s", $authorize);

        // The image picker: media folder only, images only, no deletes.
        $picker = $this->source('src/classes/Genesis/Admin/Controller/Json/Filepicker.php');
        self::assertStringContainsString("canPickImages()", $this->method('src/classes/Genesis/Admin/Controller/Json/Filepicker.php', 'accessLevel'));
        self::assertStringContainsString("return ['genesis-media'];", $this->method('src/classes/Genesis/Admin/Controller/Json/Filepicker.php', 'schemes'));
        self::assertStringContainsString("accessLevel() !== 'full'", $this->method('src/classes/Genesis/Admin/Controller/Json/Filepicker.php', 'delete'));
        self::assertStringNotContainsString('static::$readSchemes, true)', $picker, 'Every scheme check goes through schemes().');
    }

    public function testTheErrorHandlerNeverChangesTheErrorReportingLevel(): void
    {
        // WordPress Plugin Check: no run-time change of PHP's error configuration.
        // Reading the level (no argument) stays: it reflects the @ operator, ini_get() does not.
        $source = $this->source('src/classes/Genesis/Component/Whoops/SystemFacade.php');
        self::assertDoesNotMatchRegularExpression('/error_reporting\(\s*[^)\s]/', $source);
        self::assertStringNotContainsString('phpcs:disable', $source);
        self::assertStringContainsString('if (headers_sent()) {', $this->method('src/classes/Genesis/Component/Whoops/SystemFacade.php', 'setHttpResponseCode'));
    }

    public function testWordPressParticleAjaxAnswersBadRequestsWithA404(): void
    {
        $file = 'src/platforms/wordpress/classes/Genesis/Framework/Theme.php';

        $ajax = $this->method($file, 'ajax_particle');
        self::assertStringContainsString("\$genesis['outlines']", $ajax, 'Only outlines of the current theme are accepted.');
        self::assertMatchesRegularExpression('/!isset\(\$outlines\[\$outline\]\)\)\s*\{\s*\$this->ajax_not_found\(\$format\);/', $ajax);
        self::assertMatchesRegularExpression('/catch \(\\\\Throwable \$e\)\s*\{\s*\$this->ajax_not_found\(\$format\);/', $ajax, 'Errors while loading the outline or layout must not reach the error page.');
        self::assertLessThan(strpos($ajax, '$this->setLayout($outline, true)'), strpos($ajax, "\$genesis['outlines']"));

        $notFound = $this->method($file, 'ajax_not_found');
        self::assertStringContainsString('\status_header(404)', $notFound);
        self::assertStringContainsString("header('Content-Type: application/json; charset=utf-8')", $notFound);
        self::assertStringNotContainsString('Content-Type: "application/json', $notFound);
        self::assertStringContainsString("['response' => 404]", $notFound);
    }

    public function testJoomlaModuleManagersOnlyReachTheModuleEditorViews(): void
    {
        $entry = $this->source('platforms/joomla/com_genesis/admin/src/Dispatcher/Dispatcher.php');

        // The old check let module managers reach every JSON view (and every HTML page as JSON).
        self::assertStringNotContainsString("getCmd('format', 'html')) === 'json')", $entry);
        self::assertStringContainsString('ModuleEditorAccess::isAllowed(', $entry);
        self::assertStringContainsString("\$genesis['admin.restricted'] = true;", $entry);
        self::assertStringContainsString("\$genesis['request']->getMethod()", $entry, 'Use the method the admin router uses (overrides included).');
        self::assertMatchesRegularExpression('/new NotAllowed\([^;]+403\)/', $entry);
        self::assertMatchesRegularExpression('/if \(isset\(\$forbidden\)\) \{\s*throw \$forbidden;\s*\}\s*\/\/ Dispatch to the controller\./', $entry);
        // Joomla's own check (core.manage on com_genesis only) would refuse template and module managers.
        self::assertMatchesRegularExpression('/protected function checkAccess\(\): void\s*\{\s*\}/', $entry);

        $router = $this->method('src/classes/Genesis/Component/Router/Router.php', 'execute');
        self::assertStringContainsString("\$format === 'json' && empty(\$this->container['admin.restricted'])", $router);
    }

    public function testFilePickerAndImportGoThroughThePathGuard(): void
    {
        $file = 'src/classes/Genesis/Admin/Controller/Json/Filepicker.php';
        $source = $this->source($file);

        // No client path is joined to the site root without the guard.
        self::assertDoesNotMatchRegularExpression('/GENESIS_ROOT\s*\.\s*[\'"]\/[\'"]\s*\.\s*\$path/', $source);
        self::assertStringContainsString('$guard->resolveExisting(', $this->method($file, 'resolveRequestPath'));
        self::assertStringContainsString('$this->resolveRequestPath($path, false)', $this->method($file, 'prepareDownload'));
        self::assertStringContainsString('$this->resolveRequestPath($path, true)', $this->method($file, 'delete'));
        self::assertStringContainsString('PathGuard::assertUploadAllowed(', $this->method($file, 'upload'));
        self::assertStringContainsString('$guard->resolveNewFile(', $this->method($file, 'upload'));
        self::assertStringContainsString("header('X-Content-Type-Options: nosniff')", $this->method($file, 'doDownload'));

        $import = $this->method('src/classes/Genesis/Admin/Controller/Html/Import.php', 'import');
        self::assertStringContainsString("authorize('filemanager.manage')", $import);
        $check = strpos($import, 'PathGuard::assertSafeArchive($zip)');
        self::assertNotFalse($check, 'Archive entries must be checked.');
        self::assertLessThan(strpos($import, '->extractTo('), $check, 'Archive entries must be checked before extraction.');
    }
}
