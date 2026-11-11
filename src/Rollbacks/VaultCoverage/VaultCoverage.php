<?php

/**
 * @package WpRollback\Free\Rollbacks\VaultCoverage
 */

declare(strict_types=1);

namespace WpRollback\Free\Rollbacks\VaultCoverage;

use WpRollback\Free\Core\Constants;

/**
 * Asks Plugin Vault whether it holds any approved version of a premium plugin
 * or theme, so the premium upsell can say so plainly, or say Pro has nothing
 * to restore yet.
 *
 * Calls the public vault-coverage edge function, which answers only
 * { "covered": true|false }. Sends the slug and type, nothing else: never the
 * installed version, since a yes or no per version would let anyone probe
 * version numbers, and a generic User-Agent, since WordPress's default one
 * includes the site URL. Answers are cached per type and slug, network-wide.
 *
 * @unreleased
 */
class VaultCoverage
{
    /**
     * The Vault has at least one approved version.
     *
     * @unreleased
     */
    public const COVERED = 'covered';

    /**
     * The Vault has no approved version.
     *
     * @unreleased
     */
    public const NOT_COVERED = 'not_covered';

    /**
     * The Vault couldn't be asked or gave an answer we can't read.
     *
     * @unreleased
     */
    public const UNKNOWN = 'unknown';

    /**
     * Site transient prefix. The type and an md5 of the slug follow.
     *
     * @unreleased
     */
    public const TRANSIENT_PREFIX = 'wpr_vault_coverage_';

    /**
     * Slugs the vault-coverage edge function accepts: letters, digits, dots,
     * dashes and underscores, starting with a letter or digit, up to 200
     * characters. Keep in sync with SLUG_PATTERN in
     * packages/vault/supabase/functions/vault-coverage/index.ts. The D
     * modifier stops `$` matching before a trailing newline, as in JS.
     *
     * @unreleased
     */
    public const SLUG_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,199}$/D';

    /**
     * Seconds to wait for the Vault before giving up.
     *
     * @unreleased
     */
    public const TIMEOUT = 3;

    /**
     * Constants for the plugin version and the Vault URL.
     *
     * @var Constants
     */
    private Constants $_constants;

    /**
     * @unreleased
     */
    public function __construct(Constants $constants)
    {
        $this->_constants = $constants;
    }

    /**
     * The answer a `wp_rollback_pre_vault_coverage` filter forces, if any.
     *
     * Checked before anything else, including a failed WordPress.org lookup,
     * so the filter can always force a state (for testing) or turn the check off.
     *
     * @unreleased
     *
     * @param string $slug Plugin or theme folder name.
     * @param string $type 'plugin' or 'theme'.
     * @return string|null One of COVERED, NOT_COVERED or UNKNOWN, or null when nothing is forced.
     */
    public function preempted(string $slug, string $type): ?string
    {
        /**
         * Short-circuits the Plugin Vault coverage check on WP Rollback's
         * premium upsell screen.
         *
         * Return 'covered', 'not_covered' or 'unknown' to use that answer
         * without asking the Vault or touching the cache: handy for testing
         * each state of the screen. Return 'unknown' for every asset to turn
         * the check off; the screen then keeps its general wording. Anything
         * else (the default null) asks the Vault as usual.
         *
         * @unreleased
         *
         * @param string|null $coverage Null, or 'covered', 'not_covered' or 'unknown'.
         * @param string      $slug     Plugin or theme folder name.
         * @param string      $type     'plugin' or 'theme'.
         */
        $preempted = apply_filters('wp_rollback_pre_vault_coverage', null, $slug, $type);

        return is_string($preempted) && self::isState($preempted) ? $preempted : null;
    }

    /**
     * Whether Plugin Vault covers this plugin or theme.
     *
     * @unreleased
     *
     * @param string $slug Plugin or theme folder name.
     * @param string $type 'plugin' or 'theme'.
     * @return string One of COVERED, NOT_COVERED or UNKNOWN.
     */
    public function getCoverage(string $slug, string $type): string
    {
        $preempted = $this->preempted($slug, $type);
        if (null !== $preempted) {
            return $preempted;
        }

        // The Vault would answer 400, so don't ask. Checking is cheaper than
        // a cached answer, so nothing is cached either.
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || !in_array($type, ['plugin', 'theme'], true)) {
            return self::UNKNOWN;
        }

        $cached = $this->cached($slug, $type);
        if (null !== $cached) {
            return $cached;
        }

        $coverage = $this->fetchCoverage($slug, $type);
        set_site_transient(self::transientKey($slug, $type), $coverage, self::cacheSeconds($coverage));

        return $coverage;
    }

    /**
     * The answer getCoverage() cached, if it hasn't expired. Never asks the Vault.
     *
     * @unreleased
     *
     * @param string $slug Plugin or theme folder name.
     * @param string $type 'plugin' or 'theme'.
     * @return string|null One of COVERED, NOT_COVERED or UNKNOWN, or null when nothing is cached.
     */
    public function cached(string $slug, string $type): ?string
    {
        $cached = get_site_transient(self::transientKey($slug, $type));

        return is_string($cached) && self::isState($cached) ? $cached : null;
    }

    /**
     * How long to cache an answer: a known answer for hours, an error briefly
     * so a Vault outage doesn't stick.
     *
     * @unreleased
     */
    public static function cacheSeconds(string $coverage): int
    {
        switch ($coverage) {
            case self::COVERED:
                return 12 * HOUR_IN_SECONDS;
            case self::NOT_COVERED:
                return 6 * HOUR_IN_SECONDS;
            default:
                return 15 * MINUTE_IN_SECONDS;
        }
    }

    /**
     * The site transient that caches one answer.
     *
     * @unreleased
     */
    public static function transientKey(string $slug, string $type): string
    {
        return self::TRANSIENT_PREFIX . $type . '_' . md5($slug);
    }

    /**
     * Ask the Vault. Any failure is UNKNOWN.
     */
    private function fetchCoverage(string $slug, string $type): string
    {
        $url = $this->_constants->getVaultApiUrl() . '/functions/v1/vault-coverage?' . http_build_query(
            ['slug' => $slug, 'type' => $type],
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        $response = wp_remote_get($url, [
            'timeout' => self::TIMEOUT,
            'redirection' => 0,
            'user-agent' => 'WP Rollback/' . $this->_constants->getVersion(),
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
            return self::UNKNOWN;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);

        if (!is_array($body) || !isset($body['covered']) || !is_bool($body['covered'])) {
            return self::UNKNOWN;
        }

        return $body['covered'] ? self::COVERED : self::NOT_COVERED;
    }

    /**
     * Whether a value is one of the three states.
     */
    private static function isState(string $value): bool
    {
        return in_array($value, [self::COVERED, self::NOT_COVERED, self::UNKNOWN], true);
    }
}
