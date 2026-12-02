<?php

declare(strict_types=1);

namespace n5s\WpSymfonyLocalServer;

use n5s\WpHookKit\Hook;

/**
 * Read an environment variable from $_SERVER, $_ENV, then getenv() as a last resort.
 *
 * $_SERVER and $_ENV are populated at request start and don't require a syscall on each
 * read, and unlike getenv() they are thread-safe. getenv() stays as a fallback for setups
 * where variables_order omits 'E' and the web server doesn't expose the var via $_SERVER.
 *
 * @internal
 */
function readEnvVar(string $name): string
{
    foreach ([$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)] as $value) {
        if (is_string($value) && $value !== '') {
            return $value;
        }
    }

    return '';
}

/**
 * Get home directory.
 */
function getHomeDir(): string
{
    $home = readEnvVar('HOME');

    if ($home === '') {
        // home on windows
        $homeDrive = readEnvVar('HOMEDRIVE');
        $homePath = readEnvVar('HOMEPATH');
        if ($homeDrive !== '' && $homePath !== '') {
            $home = $homeDrive . $homePath;
        }
    }

    if ($home === '') {
        $home = (string) (posix_getpwuid(posix_geteuid())['dir'] ?? '');
    }

    return rtrim($home, '/');
}

/**
 * Get the OS-specific user config directory.
 *
 * Mirrors Go's os.UserConfigDir() used by symfony-cli.
 *
 * @see https://github.com/symfony-cli/symfony-cli/blob/16762b6fd4ec93770011e58ffa443bf9a6940007/util/util.go
 */
function getUserConfigDir(): string
{
    if (\PHP_OS_FAMILY === 'Darwin') {
        return getHomeDir() . '/Library/Application Support';
    }

    if (\PHP_OS_FAMILY === 'Windows') {
        $appData = readEnvVar('APPDATA');
        return $appData !== '' ? $appData : getHomeDir() . '/AppData/Roaming';
    }

    $xdg = readEnvVar('XDG_CONFIG_HOME');
    return $xdg !== '' ? $xdg : getHomeDir() . '/.config';
}

/**
 * Get Symfony CLI home directory.
 *
 * Since symfony-cli prefers OS-specific config dirs but keeps the legacy ~/.symfony5 path when present.
 *
 * Within the config dir, the directory itself was renamed from `symfony5` to `symfony-cli`, so probe
 * both and prefer the one that exists. Falls back to the current name when neither is there yet.
 *
 * @see https://github.com/symfony-cli/symfony-cli/commit/16762b6fd4ec93770011e58ffa443bf9a6940007
 */
function getSymfonyHomeDir(): string
{
    $legacy = getHomeDir() . '/.symfony5';
    if (is_dir($legacy)) {
        return $legacy;
    }

    $configDir = getUserConfigDir();

    foreach (['symfony-cli', 'symfony5'] as $dirName) {
        if (is_dir($configDir . '/' . $dirName)) {
            return $configDir . '/' . $dirName;
        }
    }

    return $configDir . '/symfony-cli';
}

/**
 * Get Symfony Local Server configuration.
 *
 * @return array{tld: string, host: string, port: int, domains: array<string, string>}|array{}
 */
function getSymfonyConfig(): array
{
    /** @var array{tld: string, host: string, port: int, domains: array<string, string>}|array{}|null $symfonyConfig */
    static $symfonyConfig;
    if (isset($symfonyConfig)) {
        return $symfonyConfig;
    }

    $symfonyconfigPath = sprintf('%s/proxy.json', getSymfonyHomeDir());
    if (! is_file($symfonyconfigPath) || ! is_readable($symfonyconfigPath)) {
        return $symfonyConfig = [];
    }

    $json = file_get_contents($symfonyconfigPath);
    if ($json === false) {
        return $symfonyConfig = [];
    }

    $config = json_decode(
        json: $json,
        associative: true,
        flags: JSON_THROW_ON_ERROR
    );

    if (! is_array($config)) {
        return $symfonyConfig = [];
    }

    return $symfonyConfig = $config;
}

/**
 * Get Symfony Local Server proxy port.
 */
function getSymfonyProxyPort(): int
{
    return (int) (getSymfonyConfig()['port'] ?? 7080);
}

/**
 * Get Symfony Local Server proxy TLD.
 */
function getSymfonyProxyTld(): string
{
    return getSymfonyConfig()['tld'] ?? 'wip';
}

/**
 * Get Symfony Local Server proxy domains.
 *
 * @return array<string, string>
 */
function getSymfonyProxyDomains(): array
{
    return getSymfonyConfig()['domains'] ?? [];
}

/**
 * Get Symfony Local Server proxy domain for current request.
 *
 * Since there is domain information on CLI, use the document root to identify the domain.
 */
function getCurrentSymfonyDomain(): ?string
{
    /** @var string|null */
    static $symfonyCurrentDomain;
    if (isset($symfonyCurrentDomain)) {
        return $symfonyCurrentDomain;
    }

    $tld = getSymfonyProxyTld();
    $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    if (! is_string($documentRoot)) {
        return $symfonyCurrentDomain = null;
    }

    foreach (getSymfonyProxyDomains() as $domain => $path) {
        if (str_starts_with($documentRoot, $path)) {
            return $symfonyCurrentDomain = sprintf('%s.%s', $domain, $tld);
        }
    }

    return $symfonyCurrentDomain = null;
}

/**
 * Identify if running in Symfony Local Server.
 */
function isSymfonyLocalServer(): bool
{
    /** @var bool|null */
    static $isSymfonyLocalServer;
    if (isset($isSymfonyLocalServer)) {
        return $isSymfonyLocalServer;
    }

    // Non CLI requests
    if (! in_array(\PHP_SAPI, ['cli', 'phpdbg', 'embed'], true) && isset($_SERVER['SERVER_SOFTWARE']) && is_string($_SERVER['SERVER_SOFTWARE'])) {
        return $isSymfonyLocalServer = explode('/', $_SERVER['SERVER_SOFTWARE'])[0] === 'symfony-cli';
    }

    return $isSymfonyLocalServer = getCurrentSymfonyDomain() !== null;
}

/**
 * Send through proxy if using Symfony Local Server.
 *
 * @param bool|null                $override Whether to send the request through the proxy. Default null.
 * @param string                   $uri      URL of the request.
 * @param array<string, int|string> $check    Associative array result of parsing the request URL with `parse_url()`.
 * @param array<string, int|string> $home     Associative array result of parsing the site URL with `parse_url()`.
 */
function shouldSendThroughProxy($override, $uri, $check, $home): ?bool
{
    return isset($check['host']) && isset($home['host']) && $check['host'] === $home['host'] ? true : $override;
}

/**
 * Provides SSL certificate for requests to the local server.
 *
 * @param bool|string $verify Boolean to control whether to verify the SSL connection or path to an SSL certificate.
 * @param string $url The request URL.
 */
function verifySsl($verify, $url): bool|string
{
    // May happen when WP_INSTALLING
    if (! function_exists('home_url')) {
        return $verify;
    }

    if (parse_url($url, PHP_URL_HOST) !== parse_url(home_url(), PHP_URL_HOST)) {
        return $verify;
    }

    $cert = sprintf('%s/certs/rootCA.pem', getSymfonyHomeDir());

    return is_readable($cert) ? $cert : $verify;
}

/**
 * Redirect wp-admin to wp-admin/index.php since Symfony Local Server doesn't support index.php in subdirectories (yet).
 *
 * @see https://github.com/symfony-cli/symfony-cli/issues/237
 *
 * @param string|false|null $redirect_url  The redirect URL.
 * @param string $requested_url The requested URL.
 * @return string|false|null
 */
function redirectWpAdmin($redirect_url, $requested_url)
{
    // May happen when WP_INSTALLING
    if (! function_exists('admin_url')) {
        return $redirect_url;
    }

    // Compare without index.php: rewriteAdminUrl() appends it to admin_url() itself
    $adminUrlPath = preg_replace('#/index\.php\z#', '/', (string) parse_url(admin_url(), PHP_URL_PATH));
    $requestedUrlPath = preg_replace('#/index\.php\z#', '/', (string) parse_url($requested_url, PHP_URL_PATH));
    if ($requestedUrlPath === $adminUrlPath) {
        $query = parse_url($requested_url, PHP_URL_QUERY);

        return admin_url('index.php') . (is_string($query) && $query !== '' ? '?' . $query : '');
    }

    return $redirect_url;
}

/**
 * Change redirect status so redirects to admin don't get cached.
 *
 * @param int    $status   The HTTP response status code to use.
 * @param string $location The path or URL to redirect to.
 */
function redirectWpAdminStatus($status, $location): int
{
    // May happen when WP_INSTALLING
    if (! function_exists('admin_url')) {
        return $status;
    }

    // redirectWpAdmin() keeps the query string of the requested URL
    return explode('?', $location, 2)[0] === admin_url('index.php') ? 302 : $status;
}

/**
 * Adds index.php to the admin URL if no path is specified.
 *
 * Registered on both `admin_url` and `network_admin_url`. These filters do not
 * share the same signature: `admin_url` passes ($url, $path, $blog_id, $scheme)
 * while `network_admin_url` passes ($url, $path, $scheme). Only $url and $path
 * are used, so the trailing arguments are optional to accommodate both.
 *
 * @param string                 $url  The complete admin area URL including scheme and path.
 * @param string                 $path Path relative to the admin area URL. Blank string if no path is specified.
 * @param int|string|null        $_arg Site ID (admin_url) or scheme (network_admin_url). Unused.
 * @param string|null            $_scheme The scheme to use (admin_url only). Unused.
 */
function rewriteAdminUrl($url, $path = '', $_arg = null, $_scheme = null): string
{
    $pathParts = parse_url($path);
    // It already has a path
    if (! empty($pathParts['path'])) {
        return $url;
    }

    return empty($path) ? sprintf('%s/index.php', rtrim($url, '/')) : str_replace($path, sprintf('index.php%s', $path), $url);
}

if (isSymfonyLocalServer()) {
    // Define proxy settings if running in Symfony Local Server
    defined('WP_PROXY_HOST') || define('WP_PROXY_HOST', 'http://127.0.0.1');
    defined('WP_PROXY_PORT') || define('WP_PROXY_PORT', (string) getSymfonyProxyPort());

    Hook::addFilter('pre_http_send_through_proxy', __NAMESPACE__ . '\\shouldSendThroughProxy', 10, 4);
    Hook::addFilter('https_ssl_verify', __NAMESPACE__ . '\\verifySsl', 10, 2);
    Hook::addFilter('redirect_canonical', __NAMESPACE__ . '\\redirectWpAdmin', PHP_INT_MAX, 2);
    Hook::addFilter('wp_redirect_status', __NAMESPACE__ . '\\redirectWpAdminStatus', 10, 2);
    Hook::addFilter('admin_url', __NAMESPACE__ . '\\rewriteAdminUrl', PHP_INT_MAX, 4);
    Hook::addFilter('network_admin_url', __NAMESPACE__ . '\\rewriteAdminUrl', PHP_INT_MAX, 4);
}
