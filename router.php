<?php

declare(strict_types=1);

/**
 * Applies the rewrite rules WordPress needs on Symfony Local Server, which serves existing files
 * and sends every other request to the front controller.
 *
 * Mirrors the rules WordPress gives for a subdirectory multisite:
 *
 *   RewriteRule ^([_0-9a-zA-Z-]+/)?wp-admin$ $1wp-admin/ [R=301,L]
 *   RewriteCond %{REQUEST_FILENAME} -f [OR]
 *   RewriteCond %{REQUEST_FILENAME} -d
 *   RewriteRule ^ - [L]
 *   RewriteRule ^([_0-9a-zA-Z-]+/)?(wp-(content|admin|includes).*) $2 [L]
 *   RewriteRule ^([_0-9a-zA-Z-]+/)?(.*\.php)$ $2 [L]
 *   RewriteRule . index.php [L]
 *
 * When WordPress lives in its own directory (WP Starter, Bedrock), the rules WordPress generates
 * prefix $2 with that directory. The router finds it (the directory holding wp-settings.php) and
 * looks for the target there first, then at the document root, where wp-content may stay.
 *
 * It must run before WordPress loads and at global scope, so that the script it hands the request
 * to (wp-admin/edit.php, wp-login.php...) runs as if it had been requested directly. Use it as the
 * Symfony Local Server passthru, or require it at the top of the document root index.php.
 *
 * Not autoloaded: Composer autoload files run from wp-config.php, too late for this.
 *
 * @see https://developer.wordpress.org/advanced-administration/server/web-server/httpd/#multisite
 * @see https://github.com/symfony-cli/symfony-cli/issues/237
 */

namespace n5s\WpSymfonyLocalServer\Router;

if (! function_exists(__NAMESPACE__ . '\\resolve')) {
    /**
     * Resolve a request that did not match an existing file.
     *
     * Redirects use 302 rather than the 301 of the Apache rules, so browsers do not cache them.
     *
     * @return array{'redirect'|'script', string}|null A redirect location or the absolute path of the
     *                                                  script to run, null to leave the request to
     *                                                  the front controller.
     */
    function resolve(string $requestUri, string $documentRoot): ?array
    {
        $documentRoot = rtrim($documentRoot, '/');
        $parts = explode('?', $requestUri, 2);
        $rawPath = $parts[0];
        $query = isset($parts[1]) ? '?' . $parts[1] : '';
        $path = rawurldecode($rawPath);

        // A backslash is a path separator on Windows: refuse it rather than let it sneak past the .. check
        if (! str_starts_with($path, '/') || str_contains($path, "\0") || str_contains($path, '\\') || preg_match('#(^|/)\.\.(/|$)#', $path) === 1) {
            return null;
        }

        // ^([_0-9a-zA-Z-]+/)?wp-admin$
        if (preg_match('#^(/[_0-9a-zA-Z-]+)?/wp-admin$#', $rawPath) === 1) {
            return ['redirect', $rawPath . '/' . $query];
        }

        // -d: the directory index, which Symfony Local Server does not serve
        if (($script = directoryIndex($documentRoot, $path)) !== null) {
            return directoryAction($rawPath, $query, $script);
        }

        // ^([_0-9a-zA-Z-]+/)?(wp-(content|admin|includes).*) and ^([_0-9a-zA-Z-]+/)?(.*\.php)$
        if (preg_match('#^/(?:[_0-9a-zA-Z-]+/)?(wp-(?:content|admin|includes)(?:/.*)?|.*\.php)$#', $rawPath, $matches) !== 1) {
            return null;
        }

        // Core may live in a subdirectory (WP Starter, Bedrock) while wp-content stays at the document root
        foreach (array_unique([coreDir($documentRoot) . '/' . $matches[1], '/' . $matches[1]]) as $rawTarget) {
            $target = rawurldecode($rawTarget);
            if (($script = directoryIndex($documentRoot, $target)) !== null) {
                return directoryAction($rawPath, $query, $script);
            }
            if (! is_file($documentRoot . $target)) {
                continue;
            }
            if (str_ends_with($target, '.php')) {
                return ['script', $documentRoot . $target];
            }

            // A static file: Symfony Local Server serves it from its real URL
            return ['redirect', $rawTarget . $query];
        }

        return null;
    }

    /**
     * Run a directory index, after adding the trailing slash relative URLs need (as mod_dir does).
     *
     * @return array{'redirect'|'script', string}
     */
    function directoryAction(string $rawPath, string $query, string $script): array
    {
        return str_ends_with($rawPath, '/') ? ['script', $script] : ['redirect', $rawPath . '/' . $query];
    }

    /**
     * The index.php of a directory under the document root, other than the document root itself.
     */
    function directoryIndex(string $documentRoot, string $path): ?string
    {
        $dir = rtrim($documentRoot . $path, '/');
        if ($dir === $documentRoot || ! is_dir($dir) || ! is_file($dir . '/index.php')) {
            return null;
        }

        return $dir . '/index.php';
    }

    /**
     * The WordPress core directory relative to the document root, '' when core is the document root.
     *
     * Looks one level down for wp-settings.php, preferring a directory named wp when there are several.
     */
    function coreDir(string $documentRoot): string
    {
        if (is_file($documentRoot . '/wp-settings.php')) {
            return '';
        }

        $found = [];
        foreach (scandir($documentRoot) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_file($documentRoot . '/' . $entry . '/wp-settings.php')) {
                $found[] = $entry;
            }
        }
        if ($found === []) {
            return '';
        }

        return '/' . (in_array('wp', $found, true) ? 'wp' : $found[0]);
    }

    /**
     * Point the CGI variables at the script about to run, as a web server does after a rewrite.
     *
     * REQUEST_URI is left untouched: WordPress resolves the current site from it.
     */
    function prepare(string $script, string $documentRoot): void
    {
        $scriptName = substr($script, strlen(rtrim($documentRoot, '/')));
        $_SERVER['SCRIPT_FILENAME'] = $script;
        $_SERVER['SCRIPT_NAME'] = $scriptName;
        $_SERVER['PHP_SELF'] = $scriptName;
        $_SERVER['DOCUMENT_URI'] = $scriptName;
        unset($_SERVER['PATH_INFO']);
        chdir(dirname($script));
    }

    /**
     * Resolve the current request, on Symfony Local Server only.
     *
     * Detection matches isSymfonyLocalServer() in src/bootstrap.php, which cannot be loaded this early.
     *
     * @param array<mixed> $server The $_SERVER array.
     * @return array{'redirect'|'script', string}|null
     */
    function route(array $server): ?array
    {
        $software = $server['SERVER_SOFTWARE'] ?? null;
        $requestUri = $server['REQUEST_URI'] ?? null;
        $documentRoot = $server['DOCUMENT_ROOT'] ?? null;
        if (! is_string($software) || ! str_starts_with($software, 'symfony-cli/') || ! is_string($requestUri) || ! is_string($documentRoot)) {
            return null;
        }

        return resolve($requestUri, $documentRoot);
    }
}

// Once per request: as the passthru, the router hands over to an index.php that may require it too
if (! in_array(\PHP_SAPI, ['cli', 'phpdbg', 'embed'], true) && ! defined('N5S_WP_SYMFONY_LOCAL_SERVER_ROUTER')) {
    define('N5S_WP_SYMFONY_LOCAL_SERVER_ROUTER', true);

    $n5sRouterAction = \n5s\WpSymfonyLocalServer\Router\route($_SERVER);
    if ($n5sRouterAction !== null && $n5sRouterAction[0] === 'redirect') {
        header('Location: ' . $n5sRouterAction[1], true, 302);
        exit;
    }
    if ($n5sRouterAction !== null && is_string($_SERVER['DOCUMENT_ROOT'])) {
        \n5s\WpSymfonyLocalServer\Router\prepare($n5sRouterAction[1], $_SERVER['DOCUMENT_ROOT']);
        unset($n5sRouterAction);
        require $_SERVER['SCRIPT_FILENAME'];
        exit;
    }
    unset($n5sRouterAction);

    // Used as the passthru: hand the request over to the front controller
    if (get_included_files()[0] === __FILE__ && is_string($_SERVER['DOCUMENT_ROOT'] ?? null)) {
        \n5s\WpSymfonyLocalServer\Router\prepare(rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/index.php', $_SERVER['DOCUMENT_ROOT']);
        require $_SERVER['SCRIPT_FILENAME'];
    }
}
