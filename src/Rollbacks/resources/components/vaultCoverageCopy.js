/**
 * External dependencies.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

// "Covered" means Plugin Vault holds a version older than the installed one, or
// holds versions and the site couldn't tell which (installed version unknown, or
// a Vault deploy that doesn't compare versions). In that second case they may be
// the version this site already runs or newer ones, and Pro hides versions the
// site already has, so covered copy says "versions", never "earlier versions".
// "Covered, no earlier" (only this version or newer) gets the not-covered
// treatment: Pro has nothing from the Vault to roll back to.

/**
 * The paragraph in the "What is Plugin Vault?" box.
 *
 * @param {Object} vault     From getVaultCoverage().
 * @param {string} assetName Plugin or theme name.
 * @return {string} The paragraph: definite when covered, hedged otherwise.
 */
export const getVaultBoxCopy = ( vault, assetName ) => {
    if ( vault.isCovered ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __(
                "A shared library of earlier versions of premium plugins and themes, contributed by Pro sites and verified before they're stored and again before they're installed. It has versions of %s. Pro shows you the ones you don't have and restores them in one click. You need your own valid license for anything you roll back.",
                'wp-rollback'
            ),
            assetName
        );
    }

    return sprintf(
        // translators: %s: plugin or theme name.
        __(
            "A shared library of earlier versions of premium plugins and themes, contributed by Pro sites and verified before they're stored and again before they're installed. Pro checks it for %s. You need your own valid license for anything you roll back.",
            'wp-rollback'
        ),
        assetName
    );
};

/**
 * The subtitle under the page heading.
 *
 * @param {Object} vault     From getVaultCoverage().
 * @param {string} assetName Plugin or theme name.
 * @return {string} The subtitle. Without an earlier Vault version, earlier versions can only be backups.
 */
export const getPageSubtitle = ( vault, assetName ) => {
    if ( vault.isCoveredNoEarlier ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __(
                "%s isn't on WordPress.org, and Plugin Vault doesn't have a version older than the one this site runs yet, so earlier versions can only come from backups on this site. Rolling back to them needs WP Rollback Pro.",
                'wp-rollback'
            ),
            assetName
        );
    }

    if ( vault.isNotCovered ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __(
                "%s isn't on WordPress.org, and Plugin Vault doesn't have it yet, so earlier versions can only come from backups on this site. Rolling back to them needs WP Rollback Pro.",
                'wp-rollback'
            ),
            assetName
        );
    }

    return sprintf(
        // translators: %s: plugin or theme name.
        __(
            "%s isn't on WordPress.org, so earlier versions come from Plugin Vault and your local backups. Rolling back to them needs WP Rollback Pro.",
            'wp-rollback'
        ),
        assetName
    );
};

/**
 * The Pro card's heading.
 *
 * @param {Object} vault     From getVaultCoverage().
 * @param {string} assetName Plugin or theme name.
 * @return {string} The heading. Covered doesn't promise an earlier version: the Vault may only hold this one.
 */
export const getProCardHeading = ( vault, assetName ) => {
    if ( vault.isCovered ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __( 'Get %s from Plugin Vault with Pro', 'wp-rollback' ),
            assetName
        );
    }

    if ( vault.hasNothingToRestore ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __( 'Roll back %s after its next update', 'wp-rollback' ),
            assetName
        );
    }

    // Unknown, or not covered with backups on this site (those are earlier versions).
    return sprintf(
        // translators: %s: plugin or theme name.
        __( 'Roll back %s to an earlier version', 'wp-rollback' ),
        assetName
    );
};

/**
 * The Pro card's pitch for what Pro would restore, once Plugin Vault coverage is known.
 *
 * @param {Object} vault     From getVaultCoverage().
 * @param {string} assetName Plugin or theme name.
 * @return {string} The pitch, or '' when coverage is unknown and the card keeps its general wording.
 */
export const getProCardPitch = ( vault, assetName ) => {
    if ( vault.isCovered ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __(
                "Plugin Vault has versions of %s. Pro shows you the ones you don't have, restores them in one click, and saves a fresh backup before every update.",
                'wp-rollback'
            ),
            assetName
        );
    }

    if ( vault.hasNothingToRestore ) {
        return sprintf(
            // translators: %s: plugin or theme name.
            __(
                "There's nothing to restore yet. WP Rollback backs up %s before each update, and Pro rolls back to that backup in one click.",
                'wp-rollback'
            ),
            assetName
        );
    }

    // Reads right for one backup or many, so it needs no plural form.
    if ( vault.hasNoEarlierVaultVersion ) {
        return __(
            'Pro restores a saved backup in one click, and saves a fresh backup before every update.',
            'wp-rollback'
        );
    }

    return '';
};

/**
 * The notice shown in place of "What is Plugin Vault?" when the Vault has no
 * version of this plugin or theme older than the installed one (none at all,
 * or only this version or newer). With local backups it says Pro can restore
 * them and leaves the Vault out. Without, it says Pro has nothing to restore yet.
 *
 * @param {Object} vault        From getVaultCoverage().
 * @param {string} assetName    Plugin or theme name.
 * @param {number} localBackups How many local backups this site has.
 * @return {{heading: string, message: string}} The notice's heading and message.
 */
export const getNotCoveredNoticeCopy = ( vault, assetName, localBackups ) => {
    if ( localBackups > 0 ) {
        return {
            heading: sprintf(
                // translators: %d: number of backups.
                _n(
                    'Pro can restore %d saved backup',
                    'Pro can restore %d saved backups',
                    localBackups,
                    'wp-rollback'
                ),
                localBackups
            ),
            message: sprintf(
                // translators: 1: plugin or theme name, 2: number of backups.
                _n(
                    'WP Rollback saved %2$d backup of %1$s on this site before an update. Pro restores it in one click.',
                    'WP Rollback saved %2$d backups of %1$s on this site before updates. Pro restores any of them in one click.',
                    localBackups,
                    'wp-rollback'
                ),
                assetName,
                localBackups
            ),
        };
    }

    return {
        heading: sprintf(
            // translators: %s: plugin or theme name.
            __( 'Pro has nothing to restore for %s yet', 'wp-rollback' ),
            assetName
        ),
        message: vault.isCoveredNoEarlier
            ? __(
                  "Plugin Vault doesn't have a version of it older than the one this site runs yet, and this site has no backup of it. WP Rollback backs it up before each update from now on, so there will be one to restore next time.",
                  'wp-rollback'
              )
            : __(
                  "Plugin Vault doesn't have earlier versions of it, and this site has no backup of it. WP Rollback backs it up before each update from now on, so there will be one to restore next time.",
                  'wp-rollback'
              ),
    };
};
