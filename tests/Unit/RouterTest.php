<?php

declare(strict_types=1);

namespace n5s\WpSymfonyLocalServer\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use function n5s\WpSymfonyLocalServer\Router\prepare;
use function n5s\WpSymfonyLocalServer\Router\resolve;
use function n5s\WpSymfonyLocalServer\Router\route;

// Defines the functions only: the routing itself is skipped on the CLI
require_once dirname(__DIR__, 2) . '/router.php';

class RouterTest extends TestCase
{
    private const FILES = [
        'index.php',
        'wp-login.php',
        'wp-settings.php',
        'wp-admin/index.php',
        'wp-admin/edit.php',
        'wp-admin/network/index.php',
        'wp-includes/css/dashicons.min.css',
    ];

    private string $documentRoot = '';

    protected function setUp(): void
    {
        // Glob metacharacters in the path must not matter
        $this->documentRoot = sys_get_temp_dir() . '/wp-symfony-router [' . uniqid('', true) . ']';
    }

    protected function tearDown(): void
    {
        if (! is_dir($this->documentRoot)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->documentRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->documentRoot);
    }

    /**
     * @return iterable<string, array{string, array{'redirect'|'script', string}|null}>
     */
    public static function coreInSubdirectoryProvider(): iterable
    {
        yield 'site wp-admin without trailing slash' => ['/en/wp-admin', ['redirect', '/en/wp-admin/']];
        yield 'site wp-admin without trailing slash keeps the query' => ['/en/wp-admin?lang=en', ['redirect', '/en/wp-admin/?lang=en']];
        yield 'site wp-admin' => ['/en/wp-admin/', ['script', '/wp/wp-admin/index.php']];
        yield 'site admin page' => ['/en/wp-admin/edit.php?post_type=page', ['script', '/wp/wp-admin/edit.php']];
        yield 'site login' => ['/en/wp-login.php', ['script', '/wp/wp-login.php']];
        yield 'site core asset' => ['/en/wp-includes/css/dashicons.min.css?ver=6.8', ['redirect', '/wp/wp-includes/css/dashicons.min.css?ver=6.8']];
        yield 'site content asset' => ['/en/wp-content/themes/theme/style.css?ver=1', ['redirect', '/wp-content/themes/theme/style.css?ver=1']];
        yield 'site content script' => ['/en/wp-content/plugins/plugin/endpoint.php', ['script', '/wp-content/plugins/plugin/endpoint.php']];
        yield 'main site wp-admin' => ['/wp/wp-admin/', ['script', '/wp/wp-admin/index.php']];
        yield 'main site network admin' => ['/wp/wp-admin/network/', ['script', '/wp/wp-admin/network/index.php']];
        yield 'main site wp-admin without trailing slash' => ['/wp/wp-admin', ['redirect', '/wp/wp-admin/']];
        yield 'site directory without trailing slash' => ['/en/wp-admin/network?x=1', ['redirect', '/en/wp-admin/network/?x=1']];
        yield 'directory without trailing slash' => ['/wp/wp-admin/network', ['redirect', '/wp/wp-admin/network/']];
        yield 'content directory' => ['/wp-content/plugins/plugin/', ['script', '/wp-content/plugins/plugin/index.php']];
        yield 'home' => ['/', null];
        yield 'site home' => ['/en/', null];
        yield 'site page' => ['/en/about/', null];
        yield 'site REST API' => ['/en/wp-json/wp/v2/posts', null];
        yield 'missing admin page' => ['/en/wp-admin/missing.php', null];
        yield 'nested site path' => ['/en/de/wp-admin/', null];
        yield 'parent directory' => ['/en/../wp-login.php', null];
        yield 'encoded parent directory' => ['/en/%2e%2e/wp-login.php', null];
        yield 'double encoded parent directory' => ['/en/%252e%252e/wp-login.php', null];
        yield 'trailing parent directory' => ['/en/wp-admin/..', null];
        yield 'backslash parent directory' => ['/..%5C..%5Cwp/wp-login.php', null];
        yield 'backslash' => ['/en/wp-admin%5Cedit.php', null];
        yield 'NUL byte' => ['/en/wp-login.php%00.css', null];
        yield 'protocol-relative path' => ['//example.com/wp-content/themes/theme/style.css', null];
    }

    /**
     * @param array{'redirect'|'script', string}|null $expected Script paths relative to the document root.
     */
    #[DataProvider('coreInSubdirectoryProvider')]
    public function testResolvesWithCoreInSubdirectory(string $requestUri, ?array $expected): void
    {
        $this->createFiles(array_map(static fn (string $file): string => 'wp/' . $file, self::FILES));
        $this->createFiles(['index.php', 'wp-content/themes/theme/style.css', 'wp-content/plugins/plugin/endpoint.php', 'wp-content/plugins/plugin/index.php']);

        $this->assertSame($this->expand($expected), resolve($requestUri, $this->documentRoot));
    }

    /**
     * @return iterable<string, array{string, array{'redirect'|'script', string}|null}>
     */
    public static function coreAtDocumentRootProvider(): iterable
    {
        yield 'site wp-admin' => ['/en/wp-admin/', ['script', '/wp-admin/index.php']];
        yield 'site admin page' => ['/en/wp-admin/edit.php', ['script', '/wp-admin/edit.php']];
        yield 'site core asset' => ['/en/wp-includes/css/dashicons.min.css', ['redirect', '/wp-includes/css/dashicons.min.css']];
        yield 'wp-admin' => ['/wp-admin/', ['script', '/wp-admin/index.php']];
        yield 'wp-admin without trailing slash' => ['/wp-admin', ['redirect', '/wp-admin/']];
        yield 'home' => ['/', null];
    }

    /**
     * @param array{'redirect'|'script', string}|null $expected Script paths relative to the document root.
     */
    #[DataProvider('coreAtDocumentRootProvider')]
    public function testResolvesWithCoreAtDocumentRoot(string $requestUri, ?array $expected): void
    {
        $this->createFiles(self::FILES);

        $this->assertSame($this->expand($expected), resolve($requestUri, $this->documentRoot . '/'));
    }

    public function testRefusesBackslashesEvenWhenTheFileExists(): void
    {
        // On POSIX a backslash is part of the file name; on Windows it would be a separator
        $this->createFiles(['index.php', 'wp-settings.php', 'wp-admin\\edit.php']);

        $this->assertNull(resolve('/en/wp-admin%5Cedit.php', $this->documentRoot));
    }

    public function testPrefersTheWpDirectoryWhenSeveralHoldWordPress(): void
    {
        $this->createFiles(['index.php', 'backup/wp-settings.php', 'backup/wp-login.php', 'wp/wp-settings.php', 'wp/wp-login.php']);

        $this->assertSame(['script', $this->documentRoot . '/wp/wp-login.php'], resolve('/en/wp-login.php', $this->documentRoot));
    }

    /**
     * @return iterable<string, array{array<string, string>, bool}>
     */
    public static function serverProvider(): iterable
    {
        yield 'Symfony Local Server' => [[
            'SERVER_SOFTWARE' => 'symfony-cli/5.22.0',
        ], true];
        yield 'another server' => [[
            'SERVER_SOFTWARE' => 'Apache/2.4',
        ], false];
        yield 'no server software' => [[], false];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('serverProvider')]
    public function testRoutesOnSymfonyLocalServerOnly(array $server, bool $routed): void
    {
        $this->createFiles(['index.php', 'wp/wp-settings.php', 'wp/wp-login.php']);
        $server += [
            'REQUEST_URI' => '/en/wp-login.php',
            'DOCUMENT_ROOT' => $this->documentRoot,
        ];

        $this->assertSame($routed ? ['script', $this->documentRoot . '/wp/wp-login.php'] : null, route($server));
    }

    public function testDoesNotRouteWithoutRequestUri(): void
    {
        $this->assertNull(route([
            'SERVER_SOFTWARE' => 'symfony-cli/5.22.0',
            'DOCUMENT_ROOT' => $this->documentRoot,
        ]));
    }

    public function testPreparePointsTheCgiVariablesAtTheScript(): void
    {
        $this->createFiles(['wp/wp-admin/edit.php']);
        $script = $this->documentRoot . '/wp/wp-admin/edit.php';
        $server = $_SERVER;
        $cwd = getcwd();
        $_SERVER['REQUEST_URI'] = '/en/wp-admin/edit.php';
        $_SERVER['PATH_INFO'] = '/en/wp-admin/edit.php';

        try {
            prepare($script, $this->documentRoot . '/');

            $this->assertSame($script, $_SERVER['SCRIPT_FILENAME']);
            $this->assertSame('/wp/wp-admin/edit.php', $_SERVER['SCRIPT_NAME']);
            $this->assertSame('/wp/wp-admin/edit.php', $_SERVER['PHP_SELF']);
            $this->assertSame('/wp/wp-admin/edit.php', $_SERVER['DOCUMENT_URI']);
            $this->assertArrayNotHasKey('PATH_INFO', $_SERVER);
            $this->assertSame('/en/wp-admin/edit.php', $_SERVER['REQUEST_URI']);
            $this->assertSame(realpath(dirname($script)), getcwd());
        } finally {
            $_SERVER = $server;
            if ($cwd !== false) {
                chdir($cwd);
            }
        }
    }

    /**
     * @param list<string> $files
     */
    private function createFiles(array $files): void
    {
        foreach ($files as $file) {
            $path = $this->documentRoot . '/' . $file;
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0700, true);
            }
            file_put_contents($path, "<?php\n");
        }
    }

    /**
     * @param array{'redirect'|'script', string}|null $expected
     * @return array{'redirect'|'script', string}|null
     */
    private function expand(?array $expected): ?array
    {
        if ($expected === null || $expected[0] === 'redirect') {
            return $expected;
        }

        return ['script', $this->documentRoot . $expected[1]];
    }
}
