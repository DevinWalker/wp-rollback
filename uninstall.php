<?php

/**
 * WP Rollback Free Uninstall
 *
 * Fired when the free plugin is deleted via WP Admin.
 *
 * @package WpRollback\Free
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Free and Pro share the backup directory hash and the migrations log.
// Upgrading deactivates Free and people then delete it, so only remove shared
// data when the other plugin isn't installed; otherwise its archives
// (uploads/wp-rollback-{hash}) would be lost.
//
// The rollback_activity_log, rollback_activity_meta and rollback_report_log
// tables are Pro's: Pro creates them and only Pro's uninstall drops them. Free
// leaves them alone even when Pro isn't installed, so history isn't lost when
// Pro was deleted first and is installed again later.
if (!function_exists('get_plugins')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$wprKeepSharedData = false;
foreach (get_plugins() as $wprPluginData) {
    if (($wprPluginData['TextDomain'] ?? '') === 'wp-rollback-pro') { // WP Rollback Pro
        $wprKeepSharedData = true;
        break;
    }
}

if (!$wprKeepSharedData) {
    // Clean up lingering maintenance mode transients and lock file
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wpr_maintenance_mode%' OR option_name LIKE '_transient_timeout_wpr_maintenance_mode%'");

    // State a rollback hands from one step to the next (package path, source, checksum)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'wpr\\_rollback\\_state\\_%'");

    $wprMaintenanceFile = ABSPATH . '.wpr-maintenance';
    if (file_exists($wprMaintenanceFile)) {
        @unlink($wprMaintenanceFile);
    }
}

// Clean up stored options
$options = [
    'wp-rollback_previous_version',
    'wp-rollback_current_version',
    'wp-rollback_onboarding',
    // Written by 3.1.x and older on activation and deactivation
    'wp-rollback_just_activated',
    'wp-rollback_plugin_permalinks_flushed',
];

if (!$wprKeepSharedData) {
    $options[] = 'wp_rollback_dir_hash';
    $options[] = 'wp_rollback_migrations_log';

    // Newsletter sign-up choice (subscribed or dismissed), shared by Free and Pro.
    delete_metadata('user', 0, 'wpr_newsletter', '', true);

    // Onboarding chooser answers, shared by Free and Pro.
    delete_metadata('user', 0, 'wpr_onboarding', '', true);
}

foreach ($options as $option) {
    delete_option($option);
}

// Premium plugins and themes backed up before an update (SavedBackupRecords), shared
// with Pro: saved once for the whole network on multisite, as a plain option on a single site.
if (!$wprKeepSharedData) {
    delete_site_option('wpr_saved_backups');
    delete_option('wpr_saved_backups');
}

// Plugin Vault coverage answers cached for the premium upsell screen. Free
// only, so they go even when Pro is installed. Keys end in an md5 of the slug,
// so match the prefix. Site transients live in sitemeta on multisite.
$wprCoverageLike = [
    $wpdb->esc_like('_site_transient_wpr_vault_coverage_') . '%',
    $wpdb->esc_like('_site_transient_timeout_wpr_vault_coverage_') . '%',
];
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wprCoverageLike[0], $wprCoverageLike[1]));
if (is_multisite()) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wprCoverageLike[0], $wprCoverageLike[1]));
}

wp_cache_flush(); // Clear object cache to ensure transients are removed from cache as well.