/**
 * Plugin Vault coverage for the premium upsell screen.
 *
 * The free plugin's fetch-info response carries `vaultCoverage` for premium
 * plugins and themes: 'covered', 'not_covered' or 'unknown' (any error, or an
 * older server that doesn't send it). Unknown keeps the screen's general,
 * hedged wording but shows no locked Vault rows: rows only appear when the
 * Vault is known to have versions (#238).
 */

export const VAULT_COVERED = 'covered';
export const VAULT_NOT_COVERED = 'not_covered';
export const VAULT_UNKNOWN = 'unknown';

/**
 * What the upsell should show about Plugin Vault for one asset.
 *
 * @param {*}      vaultCoverage The `vaultCoverage` field from fetch-info.
 * @param {number} localBackups  How many local backups the screen lists.
 * @return {{isCovered: boolean, isNotCovered: boolean, hasNothingToRestore: boolean}} Coverage state.
 */
export const getVaultCoverage = ( vaultCoverage, localBackups ) => {
    const isNotCovered = vaultCoverage === VAULT_NOT_COVERED;

    return {
        isCovered: vaultCoverage === VAULT_COVERED,
        isNotCovered,
        // No Vault versions and no backup on this site: Pro can't restore anything yet.
        hasNothingToRestore: isNotCovered && ! ( localBackups > 0 ),
    };
};
