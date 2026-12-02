<?php

declare(strict_types=1);

namespace n5s\WpSymfonyLocalServer\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use function n5s\WpSymfonyLocalServer\redirectWpAdmin;

class RedirectWpAdminTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function adminPathProvider(): iterable
    {
        $cases = [
            'wp-admin/' => true,
            'wp-admin/index.php' => true,
            'wp-admin/?foo=bar' => true,
            'wp-admin/plugins.php' => false,
            'wp-admin/fooindex.php' => false,
            'wp-admin/network/' => false,
        ];

        foreach ($cases as $path => $redirects) {
            // On Symfony Local Server rewriteAdminUrl() makes admin_url() end with index.php
            yield $path . ' with rewriteAdminUrl' => [$path, true, $redirects];
            yield $path . ' without rewriteAdminUrl' => [$path, false, $redirects];
        }
    }

    #[DataProvider('adminPathProvider')]
    public function testRedirectsWpAdminToIndexPhp(string $path, bool $rewriteAdminUrl, bool $redirects): void
    {
        if ($rewriteAdminUrl) {
            add_filter('admin_url', 'n5s\WpSymfonyLocalServer\rewriteAdminUrl', PHP_INT_MAX, 4);
        }
        $originalRedirect = home_url('/');

        $result = redirectWpAdmin($originalRedirect, site_url($path));

        $query = parse_url($path, PHP_URL_QUERY);
        $expected = admin_url('index.php') . (is_string($query) ? '?' . $query : '');
        $this->assertSame($redirects ? $expected : $originalRedirect, $result);
    }

    public function testDoesNotRedirectOtherAdminPages(): void
    {
        $requestedUrl = admin_url('plugins.php');
        $originalRedirect = 'https://example.com/redirect';

        $result = redirectWpAdmin($originalRedirect, $requestedUrl);

        $this->assertSame($originalRedirect, $result);
    }

    public function testDoesNotRedirectFrontendUrls(): void
    {
        $requestedUrl = home_url('/sample-page/');
        $originalRedirect = null;

        $result = redirectWpAdmin($originalRedirect, $requestedUrl);

        $this->assertNull($result);
    }

    public function testPreservesFalseRedirectForNonAdminUrls(): void
    {
        $requestedUrl = home_url('/blog/');

        $result = redirectWpAdmin(false, $requestedUrl);

        $this->assertFalse($result);
    }

    public function testDoesNotRedirectNestedAdminPaths(): void
    {
        $requestedUrl = admin_url('options-general.php?page=settings');
        $originalRedirect = false;

        $result = redirectWpAdmin($originalRedirect, $requestedUrl);

        $this->assertFalse($result);
    }
}
