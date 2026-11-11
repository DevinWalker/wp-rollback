/**
 * The local backup the premium rollback screen leads with (#385).
 *
 * Kept free of `@wordpress/*` imports so it can be unit tested on its own.
 */

/**
 * The backup to lead with, from the `savedBackups` page data: the one saved
 * before the last update, or else the newest one on this site. PHP only lists
 * premium items. It only counts while the rollback API still lists that
 * version as a local backup, and never for the installed version.
 *
 * The rollback API tags local backups with `source: 'local'`, the same tag
 * getVersionSource() in shared-core reads.
 *
 * @param {Object}                 args                Arguments.
 * @param {string}                 args.type           'plugin' or 'theme'.
 * @param {string}                 args.slug           Plugin folder or theme stylesheet.
 * @param {Object<string, Object>} args.versions       Versions from the rollback API, keyed by version.
 * @param {string}                 args.currentVersion The installed version.
 * @param {Object}                 args.pageData       The `savedBackups` page data from PHP.
 * @return {{version: string, date: string|null, beforeUpdate: boolean}|null} The backup, or null.
 */
export const findSavedBackup = ( { type, slug, versions, currentVersion, pageData } ) => {
    if ( ! pageData?.showHero ) {
        return null;
    }

    const saved = pageData.backups?.[ `${ type }:${ slug }` ];
    const versionData = saved && versions?.[ saved.version ];

    if ( ! versionData || saved.version === currentVersion || versionData.source !== 'local' ) {
        return null;
    }

    return { version: saved.version, date: saved.date || null, beforeUpdate: Boolean( saved.beforeUpdate ) };
};
