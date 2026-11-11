<?php

/**
 * @package WpRollback\Free\Core
 */

declare(strict_types=1);

namespace WpRollback\Free\Core;

use WpRollback\SharedCore\Core\BaseConstants;

/**
 * Free plugin constants implementation.
 *
 */
class Constants extends BaseConstants
{
    /**
     * Constants constructor.
     */
    public function __construct()
    {
        parent::__construct(
            'wp-rollback',    // Text domain
            '3.4.0',          // Version
            'wp-rollback',    // Slug
            'wp-rollback-nonce', // Nonce
            self::findPluginFile('wp-rollback', __FILE__) // Plugin file path
        );
    }

    /**
     * The production Plugin Vault Supabase project URL, the same one Pro uses.
     *
     * @unreleased
     */
    public const VAULT_API_URL = 'https://vkdqaijmfyemronywzkv.supabase.co';

    /**
     * Get the Plugin Vault base URL, without a trailing slash.
     *
     * Override with the WPR_VAULT_URL constant or environment variable to point
     * at a local or staging Supabase, exactly like Pro.
     *
     * @unreleased
     */
    public function getVaultApiUrl(): string
    {
        if (defined('WPR_VAULT_URL')) {
            return rtrim((string) constant('WPR_VAULT_URL'), '/');
        }

        $envUrl = getenv('WPR_VAULT_URL');
        if (is_string($envUrl) && '' !== $envUrl) {
            return rtrim($envUrl, '/');
        }

        return self::VAULT_API_URL;
    }
}
