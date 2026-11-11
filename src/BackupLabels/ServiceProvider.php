<?php

/**
 * Backup labels on the Plugins and Themes screens.
 *
 * @package WpRollback\Free\BackupLabels
 */

declare(strict_types=1);

namespace WpRollback\Free\BackupLabels;

use WpRollback\SharedCore\BackupLabels\PluginBackupLabel;
use WpRollback\SharedCore\BackupLabels\SavedBackupLabels;
use WpRollback\SharedCore\BackupLabels\ThemeBackupLabels;
use WpRollback\SharedCore\Core\Contracts\ServiceProvider as ServiceProviderContract;
use WpRollback\SharedCore\Core\Hooks;
use WpRollback\SharedCore\Core\SharedCore;
use WpRollback\SharedCore\Rollbacks\Traits\PluginHelpers;

/**
 * Tells people when WP Rollback backed up a premium plugin or theme before an
 * update, next to its version on the Plugins and Themes screens. Shared-core
 * records the backups (SavedBackupRecords) and builds the labels (SavedBackupLabels);
 * this shows them in Free. Pro shows them through its own provider.
 *
 * Boot only adds hooks. Nothing is built until the Plugins or Themes screen
 * loads. Sites can hide the labels with the `wp_rollback_show_backup_labels`
 * filter (SavedBackupLabels). They're also hidden whenever WP Rollback Pro is
 * active: Pro restores backups itself, so there's nothing to point to.
 *
 * @unreleased
 */
class ServiceProvider implements ServiceProviderContract
{
    use PluginHelpers;

    /**
     * @inheritdoc
     *
     * @unreleased
     */
    public function register(): void
    {
        SharedCore::container()->singleton(SavedBackupLabels::class);
        SharedCore::container()->singleton(PluginBackupLabel::class);
        SharedCore::container()->singleton(ThemeBackupLabels::class);
        SharedCore::container()->singleton(SavedBackupNoticeData::class);
    }

    /**
     * @inheritdoc
     *
     * @unreleased
     */
    public function boot(): void
    {
        // While WP Rollback Pro is active too (until it deactivates Free), Pro restores
        // backups itself, so there's nothing to point to.
        if (!is_admin() || $this->isProPluginActive()) {
            return;
        }

        // `load-{$pagenow}` fires on the network admin's Plugins and Themes screens too.
        Hooks::addAction('load-plugins.php', self::class, 'onPluginsScreen', 10, 0);
        Hooks::addAction('load-themes.php', self::class, 'onThemesScreen', 10, 0);
        // Network Admin > Sites > Edit > Themes uses the same themes table and `theme_row_meta`.
        Hooks::addAction('load-site-themes.php', self::class, 'onThemesScreen', 10, 0);

        // Searching the Plugins screen redraws its rows over admin-ajax. Core's
        // handler runs at priority 1, so get the row meta filter in first.
        Hooks::addAction('wp_ajax_search-plugins', self::class, 'onPluginsSearch', 0, 0);
    }

    /**
     * `load-plugins.php` and `wp_ajax_search-plugins`: add the labels to the Plugins screen.
     *
     * PluginBackupLabel checks it's on a screen with Rollback links (not a subsite
     * on multisite).
     *
     * @unreleased
     */
    public static function onPluginsScreen(): void
    {
        add_filter('plugin_row_meta', SharedCore::container()->make(PluginBackupLabel::class), 10, 4);
    }

    /**
     * `wp_ajax_search-plugins`: keep the labels in the Plugins screen's search results.
     *
     * @unreleased
     */
    public static function onPluginsSearch(): void
    {
        self::onPluginsScreen();
    }

    /**
     * `load-themes.php` and `load-site-themes.php`: add the labels to the Themes screen.
     *
     * @unreleased
     */
    public static function onThemesScreen(): void
    {
        $themes = SharedCore::container()->make(ThemeBackupLabels::class);

        if (is_network_admin()) {
            // The network admin Themes table, after each theme's version.
            add_filter('theme_row_meta', [$themes, 'rowMeta'], 10, 4);
            return;
        }

        // The theme details. After ThemeRollbackButton enqueues the themesAdmin script at priority 10.
        add_action('admin_enqueue_scripts', [$themes, 'addThemeDetailsLabels'], 20, 1);
    }
}
