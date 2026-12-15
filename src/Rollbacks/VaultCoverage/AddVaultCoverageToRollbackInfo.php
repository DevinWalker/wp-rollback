<?php

/**
 * @package WpRollback\Free\Rollbacks\VaultCoverage
 */

declare(strict_types=1);

namespace WpRollback\Free\Rollbacks\VaultCoverage;

use WP_REST_Request;
use WP_REST_Response;
use WpRollback\SharedCore\Core\SharedCore;
use WpRollback\SharedCore\RestAPI\FetchInfoApiRoute;
use WpRollback\SharedCore\Rollbacks\Traits\PluginHelpers;

/**
 * Adds a `vaultCoverage` field to the fetch-info response for premium plugins
 * and themes, which the free plugin's premium upsell screen reads.
 *
 * Runs only when that screen asks for a premium asset's info, so the Vault is
 * never called on Plugins screen loads or in cron. WordPress.org assets and
 * sites with Pro active are left alone, and the shared fetch-info route
 * doesn't change, so Pro behaves as before.
 *
 * The fetch-info route treats an item as premium both when WordPress.org says
 * it doesn't have it and when the WordPress.org lookup fails (no connection,
 * timeout, server error). Only the first should reach the Vault, since the
 * second may be a WordPress.org plugin, so a failed lookup answers unknown
 * unless an earlier answer is still cached.
 *
 * @unreleased
 */
class AddVaultCoverageToRollbackInfo
{
    use PluginHelpers;

    /**
     * Resolved on first use, so registering the hook costs nothing.
     *
     * @var VaultCoverage|null
     */
    private ?VaultCoverage $_vaultCoverage;

    /**
     * WordPress.org lookups that failed during this request, keyed "type:slug".
     *
     * @var array<string, true>
     */
    private array $_failedWpOrgLookups = [];

    /**
     * @unreleased
     */
    public function __construct(?VaultCoverage $vaultCoverage = null)
    {
        $this->_vaultCoverage = $vaultCoverage;
    }

    /**
     * Filter callback for rest_request_after_callbacks.
     *
     * @unreleased
     *
     * @param mixed $response The route's response.
     * @param mixed $handler  The matched route handler (an array).
     * @param mixed $request  The request (a WP_REST_Request).
     * @return mixed The response, with `data.vaultCoverage` added for a premium asset.
     */
    public function __invoke($response, $handler, $request)
    {
        if (!$response instanceof WP_REST_Response || !$request instanceof WP_REST_Request) {
            return $response;
        }

        $callback = is_array($handler) ? ($handler['callback'] ?? null) : null;
        if (!is_array($callback) || !($callback[0] ?? null) instanceof FetchInfoApiRoute) {
            return $response;
        }

        $data = $response->get_data();
        if (
            200 !== $response->get_status()
            || !is_array($data)
            || empty($data['success'])
            || !isset($data['data']) || !is_array($data['data'])
            || empty($data['data']['isPro'])
        ) {
            return $response;
        }

        if ($this->isProPluginActive()) {
            return $response;
        }

        $slug = $request->get_param('slug');
        $slug = is_string($slug) ? $slug : '';
        $type = $request->get_param('type');
        $type = is_string($type) ? $type : '';
        // The installed version, so the Vault can say whether it has an older one.
        $installedVersion = $data['data']['currentVersion'] ?? '';
        $installedVersion = is_string($installedVersion) ? $installedVersion : '';

        // WordPress.org couldn't be asked, so this may be a WordPress.org item: don't send it to the
        // Vault. A wp_rollback_pre_vault_coverage filter still wins, so testing works offline. A
        // cached answer is safe to use: it was only cached after WordPress.org said it lacks the item.
        $data['data']['vaultCoverage'] = isset($this->_failedWpOrgLookups[$type . ':' . $slug])
            ? ($this->vaultCoverage()->preempted($slug, $type, $installedVersion)
                ?? $this->vaultCoverage()->cached($slug, $type, $installedVersion)
                ?? VaultCoverage::UNKNOWN)
            : $this->vaultCoverage()->getCoverage($slug, $type, $installedVersion);
        $response->set_data($data);

        return $response;
    }

    /**
     * Action callback for http_api_debug, which WordPress fires after every
     * HTTP request, failed or not. Notes whether fetch-info's WordPress.org
     * plugin or theme lookup got an answer.
     *
     * WordPress.org answers with JSON, status 200 or 404 (a JSON error when it
     * doesn't have the item). Anything else, such as a WP_Error, a 5xx or an
     * HTML error page, is a failed lookup.
     *
     * @unreleased
     *
     * @param mixed $response   The response array, or a WP_Error.
     * @param mixed $context    Always 'response'.
     * @param mixed $class      The HTTP transport class.
     * @param mixed $parsedArgs The request arguments.
     * @param mixed $url        The request URL.
     */
    public function recordWpOrgLookup($response, $context, $class, $parsedArgs, $url): void
    {
        if ('response' !== $context || !is_string($url)) {
            return;
        }

        $this->recordLookupResult($url, $response);
    }

    /**
     * Filter callback for pre_http_request, hooked last. When a plugin answers
     * a request itself (blocking or mirroring api.wordpress.org), WordPress
     * returns that answer without firing http_api_debug, so it's read here.
     * The answer is passed through unchanged.
     *
     * @unreleased
     *
     * @param mixed $pre        False, or the answer another plugin gave instead of making the request.
     * @param mixed $parsedArgs The request arguments.
     * @param mixed $url        The request URL.
     * @return mixed $pre, unchanged.
     */
    public function recordShortCircuitedWpOrgLookup($pre, $parsedArgs, $url)
    {
        if (false !== $pre && is_string($url)) {
            $this->recordLookupResult($url, $pre);
        }

        return $pre;
    }

    /**
     * Notes whether a WordPress.org lookup got an answer. Other URLs are ignored.
     *
     * @param mixed $response The response array, or a WP_Error.
     */
    private function recordLookupResult(string $url, $response): void
    {
        $lookup = self::wpOrgLookupKey($url);
        if (null === $lookup) {
            return;
        }

        if (self::wpOrgAnswered($response)) {
            unset($this->_failedWpOrgLookups[$lookup]);
        } else {
            $this->_failedWpOrgLookups[$lookup] = true;
        }
    }

    /**
     * "type:slug" for a WordPress.org plugin or theme info URL, as
     * FetchInfoApiRoute builds it, or null for any other URL.
     */
    private static function wpOrgLookupKey(string $url): ?string
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || 'api.wordpress.org' !== strtolower($parts['host'] ?? '')) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (0 === strpos($path, '/plugins/info/')) {
            $type = 'plugin';
        } elseif (0 === strpos($path, '/themes/info/')) {
            $type = 'theme';
        } else {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);
        $slug = $query['request']['slug'] ?? null;
        if (!is_string($slug) || '' === $slug) {
            return null;
        }

        return $type . ':' . $slug;
    }

    /**
     * Whether WordPress.org answered, found or not.
     *
     * @param mixed $response The response array, or a WP_Error.
     */
    private static function wpOrgAnswered($response): bool
    {
        if (!is_array($response)) {
            return false;
        }

        $code = (int) ($response['response']['code'] ?? 0);
        if (200 !== $code && 404 !== $code) {
            return false;
        }

        // A short-circuited answer from another plugin may not have a string body.
        $body = $response['body'] ?? '';
        if (!is_string($body)) {
            return false;
        }

        return null !== json_decode($body);
    }

    /**
     * The coverage service, from the container unless one was injected.
     */
    private function vaultCoverage(): VaultCoverage
    {
        if (null === $this->_vaultCoverage) {
            $this->_vaultCoverage = SharedCore::container()->make(VaultCoverage::class);
        }

        return $this->_vaultCoverage;
    }
}
