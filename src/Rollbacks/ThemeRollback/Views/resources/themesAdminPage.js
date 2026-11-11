import { BaseThemeRollbackHandler } from '@wp-rollback/shared-core/handlers/BaseThemeRollbackHandler';
import { initThemeBackupLabels } from '@wp-rollback/shared-core/handlers/themeBackupLabels';

/**
 * Theme Specific WP Rollback
 *
 * Adds a rollback option to themes using the base handler
 */
new BaseThemeRollbackHandler().initialize();

// Backup labels for premium themes WP Rollback backed up before their last update.
initThemeBackupLabels();
