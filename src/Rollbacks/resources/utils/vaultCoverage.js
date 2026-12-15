/**
 * Plugin Vault coverage for the premium upsell screen.
 *
 * The free plugin's fetch-info response carries `vaultCoverage` for premium
 * plugins and themes:
 *
 * - 'covered': the Vault has a version older than the installed one, or has
 *   versions and the site couldn't tell which (installed version unknown, or
 *   a Vault deploy that doesn't compare versions yet).
 * - 'covered_no_earlier': the Vault has versions, but none older than the
 *   installed one: only the version this site runs, or newer ones.
 * - 'not_covered': the Vault has no versions.
 * - 'unknown': any error, or an older server that doesn't send it.
 *
 * Unknown keeps the screen's general, hedged wording but shows no locked Vault
 * rows: rows only appear when the Vault is known to have versions (#238).
 */

export const VAULT_COVERED = 'covered';
export const VAULT_COVERED_NO_EARLIER = 'covered_no_earlier';
export const VAULT_NOT_COVERED = 'not_covered';
export const VAULT_UNKNOWN = 'unknown';

/**
 * What the upsell should show about Plugin Vault for one asset.
 *
 * @param {*}      vaultCoverage The `vaultCoverage` field from fetch-info.
 * @param {number} localBackups  How many local backups the screen lists.
 * @return {{isCovered: boolean, isCoveredNoEarlier: boolean, isNotCovered: boolean, hasNoEarlierVaultVersion: boolean, hasNothingToRestore: boolean}} Coverage state.
 */
export const getVaultCoverage = ( vaultCoverage, localBackups ) => {
    const isCoveredNoEarlier = vaultCoverage === VAULT_COVERED_NO_EARLIER;
    const isNotCovered = vaultCoverage === VAULT_NOT_COVERED;
    // Pro couldn't roll back to anything from the Vault: it has nothing, or nothing older.
    const hasNoEarlierVaultVersion = isCoveredNoEarlier || isNotCovered;

    return {
        isCovered: vaultCoverage === VAULT_COVERED,
        isCoveredNoEarlier,
        isNotCovered,
        hasNoEarlierVaultVersion,
        // No earlier Vault version and no backup on this site: Pro can't restore anything yet.
        hasNothingToRestore: hasNoEarlierVaultVersion && ! ( localBackups > 0 ),
    };
};
