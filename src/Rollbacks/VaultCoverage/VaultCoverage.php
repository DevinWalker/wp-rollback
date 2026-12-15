<?php

/**
 * @package WpRollback\Free\Rollbacks\VaultCoverage
 */

declare(strict_types=1);

namespace WpRollback\Free\Rollbacks\VaultCoverage;

use WpRollback\Free\Core\Constants;

/**
 * Asks Plugin Vault whether it holds an approved version of a premium plugin
 * or theme older than the one installed, so the premium upsell can say so
 * plainly, or say Pro has nothing to restore yet.
 *
 * Calls the public vault-coverage edge function with the slug, the type and,
 * when it's known, the installed version. The function answers only booleans:
 * { "covered": true|false }, plus "earlier": true|false when the version was
 * sent. It never returns version numbers. Sends a generic User-Agent, since
 * WordPress's default one includes the site URL. Answers are cached per type,
 * slug and installed version, network-wide.
 *
 * @unreleased
 */
class VaultCoverage
{
    /**
     * The Vault has at least one approved version: one older than the
     * installed version, or any version when the installed one isn't known or
     * the Vault doesn't say (a deploy from before `earlier`).
     *
     * @unreleased
     */
    public const COVERED = 'covered';

    /**
     * The Vault has approved versions, but none older than the installed one:
     * only the version this site runs, or newer ones.
     *
     * @unreleased
     */
    public const COVERED_NO_EARLIER = 'covered_no_earlier';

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
     * Site transient prefix. The type and an md5 of the slug (and installed
     * version, when known) follow. uninstall.php deletes every key with it.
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
     * Installed versions the vault-coverage edge function accepts: letters,
     * digits, dots, plus signs, dashes and underscores, starting with a letter
     * or digit, up to 80 characters. Keep in sync with VERSION_PATTERN and
     * MAX_VERSION_LENGTH in packages/vault/supabase/functions/_shared/lookup-events.ts.
     * Any other version isn't sent, and the check runs as if it weren't known.
     *
     * @unreleased
     */
    public const VERSION_PATTERN = '/^[0-9A-Za-z][0-9A-Za-z.+_-]{0,79}$/D';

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
     * @param string $slug             Plugin or theme folder name.
     * @param string $type             'plugin' or 'theme'.
     * @param string $installedVersion The installed version, or '' when it isn't known.
     * @return string|null One of the four states, or null when nothing is forced.
     */
    public function preempted(string $slug, string $type, string $installedVersion = ''): ?string
    {
        /**
         * Short-circuits the Plugin Vault coverage check on WP Rollback's
         * premium upsell screen.
         *
         * Return 'covered', 'covered_no_earlier', 'not_covered' or 'unknown'
         * to use that answer without asking the Vault or touching the cache:
         * handy for testing each state of the screen. Return 'unknown' for
         * every asset to turn the check off; the screen then keeps its general
         * wording. Anything else (the default null) asks the Vault as usual.
         *
         * @unreleased
         *
         * @param string|null $coverage         Null, or 'covered', 'covered_no_earlier', 'not_covered' or 'unknown'.
         * @param string      $slug             Plugin or theme folder name.
         * @param string      $type             'plugin' or 'theme'.
         * @param string      $installedVersion The installed version, or '' when it isn't known.
         */
        $preempted = apply_filters('wp_rollback_pre_vault_coverage', null, $slug, $type, $installedVersion);

        return is_string($preempted) && self::isState($preempted) ? $preempted : null;
    }

    /**
     * Whether Plugin Vault covers this plugin or theme, and has a version
     * older than the installed one.
     *
     * Without an installed version (or with one the Vault wouldn't accept),
     * the answer is COVERED, NOT_COVERED or UNKNOWN, as in 3.4.0.
     *
     * @unreleased
     *
     * @param string $slug             Plugin or theme folder name.
     * @param string $type             'plugin' or 'theme'.
     * @param string $installedVersion The installed version, or '' when it isn't known.
     * @return string One of the four states.
     */
    public function getCoverage(string $slug, string $type, string $installedVersion = ''): string
    {
        $preempted = $this->preempted($slug, $type, $installedVersion);
        if (null !== $preempted) {
            return $preempted;
        }

        // The Vault would answer 400, so don't ask. Checking is cheaper than
        // a cached answer, so nothing is cached either.
        if (1 !== preg_match(self::SLUG_PATTERN, $slug) || !in_array($type, ['plugin', 'theme'], true)) {
            return self::UNKNOWN;
        }

        $version = self::sendableVersion($installedVersion);

        $cached = $this->cached($slug, $type, $version);
        if (null !== $cached) {
            return $cached;
        }

        $coverage = $this->fetchCoverage($slug, $type, $version);
        set_site_transient(self::transientKey($slug, $type, $version), $coverage, self::cacheSeconds($coverage));

        return $coverage;
    }

    /**
     * The answer getCoverage() cached, if it hasn't expired. Never asks the Vault.
     *
     * @unreleased
     *
     * @param string $slug             Plugin or theme folder name.
     * @param string $type             'plugin' or 'theme'.
     * @param string $installedVersion The installed version, or '' when it isn't known.
     * @return string|null One of the four states, or null when nothing is cached.
     */
    public function cached(string $slug, string $type, string $installedVersion = ''): ?string
    {
        $cached = get_site_transient(self::transientKey($slug, $type, self::sendableVersion($installedVersion)));

        return is_string($cached) && self::isState($cached) ? $cached : null;
    }

    /**
     * How long to cache an answer: a known answer for hours, an error briefly
     * so a Vault outage doesn't stick. The two answers that say the Vault
     * lacks something are kept shorter, since a contribution can change them.
     *
     * @unreleased
     */
    public static function cacheSeconds(string $coverage): int
    {
        switch ($coverage) {
            case self::COVERED:
                return 12 * HOUR_IN_SECONDS;
            case self::COVERED_NO_EARLIER:
            case self::NOT_COVERED:
                return 6 * HOUR_IN_SECONDS;
            default:
                return 15 * MINUTE_IN_SECONDS;
        }
    }

    /**
     * The site transient that caches one answer.
     *
     * Without a version the key is 3.4.0's, so its cached answers still count.
     * With one, the md5 covers the slug and version: an update or rollback
     * changes the version and so asks again. Slugs can't contain '@'.
     *
     * @unreleased
     *
     * @param string $slug    Plugin or theme folder name.
     * @param string $type    'plugin' or 'theme'.
     * @param string $version The installed version as sent to the Vault, or ''.
     */
    public static function transientKey(string $slug, string $type, string $version = ''): string
    {
        return self::TRANSIENT_PREFIX . $type . '_' . md5('' === $version ? $slug : $slug . '@' . $version);
    }

    /**
     * The installed version to send, or '' when it's unknown or the Vault
     * would reject it (the check then runs as if it weren't known).
     */
    private static function sendableVersion(string $installedVersion): string
    {
        $version = trim($installedVersion);

        return 1 === preg_match(self::VERSION_PATTERN, $version) ? $version : '';
    }

    /**
     * Ask the Vault. Any failure is UNKNOWN.
     *
     * @param string $version The installed version, already checked, or '' to leave it out.
     */
    private function fetchCoverage(string $slug, string $type, string $version): string
    {
        $query = ['slug' => $slug, 'type' => $type];
        if ('' !== $version) {
            $query['version'] = $version;
        }

        $url = $this->_constants->getVaultApiUrl() . '/functions/v1/vault-coverage?' . http_build_query(
            $query,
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

        if (!$body['covered']) {
            return self::NOT_COVERED;
        }

        // A Vault deployed before `earlier` leaves it out: covered, as in 3.4.0.
        if ('' !== $version && false === ($body['earlier'] ?? null)) {
            return self::COVERED_NO_EARLIER;
        }

        return self::COVERED;
    }

    /**
     * Whether a value is one of the four states.
     */
    private static function isState(string $value): bool
    {
        return in_array($value, [self::COVERED, self::COVERED_NO_EARLIER, self::NOT_COVERED, self::UNKNOWN], true);
    }
}
