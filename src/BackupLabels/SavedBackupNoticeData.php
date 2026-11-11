<?php

/**
 * Which backup the rollback screen's saved backup notice mentions.
 *
 * @package WpRollback\Free\BackupLabels
 */

declare(strict_types=1);

namespace WpRollback\Free\BackupLabels;

use WpRollback\SharedCore\BackupLabels\SavedBackupLabels;
use WpRollback\SharedCore\Rollbacks\Services\BackupService;
use WpRollback\SharedCore\Rollbacks\Services\SavedBackupRecords;
use WpRollback\SharedCore\Rollbacks\Traits\PluginHelpers;

/**
 * Data for WP Rollback's admin screen, whose rollback screen for a premium
 * item leads with a backup that's on this site and points to Pro to restore it.
 *
 * @unreleased
 */
class SavedBackupNoticeData
{
    use PluginHelpers;

    private SavedBackupLabels $_labels;

    private SavedBackupRecords $_records;

    private BackupService $_backups;

    /**
     * @param SavedBackupLabels  $labels  Saved backups worth mentioning.
     * @param SavedBackupRecords $records Recorded pre-update backups.
     * @param BackupService      $backups The backup folder.
     */
    public function __construct(SavedBackupLabels $labels, SavedBackupRecords $records, BackupService $backups)
    {
        $this->_labels  = $labels;
        $this->_records = $records;
        $this->_backups = $backups;
    }

    /**
     * The page data.
     *
     * `backups` holds one backup per installed premium plugin or theme that has
     * one, keyed by SavedBackupRecords::key(): the one recorded before its last
     * update (`beforeUpdate` true), or else its newest archive, dated by the
     * file. Never the installed version. WordPress.org items aren't listed, so
     * the screen can't pitch Pro for them even when WordPress.org can't be
     * reached. `showHero` is false when WP Rollback Pro is active: there's no
     * Pro to pitch.
     *
     * @unreleased
     *
     * @return array{showHero: bool, backups: array<string, array{version: string, savedAt: int, date: string, beforeUpdate: bool}>}
     */
    public function getScriptData(): array
    {
        if ($this->isProPluginActive()) {
            return ['showHero' => false, 'backups' => []];
        }

        $backups = [];

        foreach (array_keys($this->_backups->getArchivesBySlug()) as $slug) {
            $slug = (string) $slug;

            foreach ($this->installedVersions($slug) as $type => $installedVersion) {
                $backup = $this->_labels->find($type, $slug, $installedVersion);
                $beforeUpdate = null !== $backup;

                if (null === $backup) {
                    $backup = $this->newestArchive($type, $slug, $installedVersion);
                }

                if (null === $backup) {
                    continue;
                }

                $backups[SavedBackupRecords::key($type, $slug)] = [
                    'version'      => $backup['version'],
                    'savedAt'      => $backup['savedAt'],
                    'date'         => SavedBackupLabels::fullDate($backup['savedAt']),
                    'beforeUpdate' => $beforeUpdate,
                ];
            }
        }

        return ['showHero' => true, 'backups' => $backups];
    }

    /**
     * Installed versions of the plugin in a folder and the theme in a stylesheet of this name.
     *
     * @return array<string, string> 'plugin' and/or 'theme' => installed version.
     */
    private function installedVersions(string $slug): array
    {
        $installed = [];

        $pluginFile = $this->getPluginFileBySlug($slug);
        if ('' !== $pluginFile) {
            $installed['plugin'] = (string) (get_plugins()[$pluginFile]['Version'] ?? '');
        }

        $theme = wp_get_theme($slug);
        if ($theme->exists()) {
            $installed['theme'] = (string) $theme->get('Version');
        }

        return $installed;
    }

    /**
     * A premium item's newest archive other than the installed version, dated by the file.
     *
     * @return array{version: string, savedAt: int}|null
     */
    private function newestArchive(string $type, string $slug, string $installedVersion): ?array
    {
        $archives = array_filter(
            $this->_labels->archivedVersions($slug),
            static function (string $version) use ($installedVersion): bool {
                return $version !== $installedVersion;
            }
        );

        if (empty($archives) || !$this->_records->isPremium($type, $slug)) {
            return null;
        }

        uasort($archives, static function (string $a, string $b): int {
            return version_compare($b, $a);
        });

        $file    = (string) array_key_first($archives);
        $savedAt = @filemtime($file);

        return false === $savedAt ? null : ['version' => $archives[$file], 'savedAt' => $savedAt];
    }
}
