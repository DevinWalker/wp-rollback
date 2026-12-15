/**
 * Free Rollback Complete Modal.
 * Uses RollbackContext for state management.
 *
 * @param {Object} props         Component properties
 * @param {Object} props.buttons Button configuration for the template
 * @return {JSX.Element} Complete template content
 */

import { ExternalLink, Icon, Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import { useRollbackContext } from '@wp-rollback/shared-core/context/RollbackContext';
import { starFilled, backup, list, plugins } from '@wordpress/icons';
import RollbackButtons from '@wp-rollback/shared-core/components/modals/RollbackButtons';
import NewsletterSignup, { getNewsletterData } from '@wp-rollback/shared-core/components/NewsletterSignup';
import Lottie from 'lottie-react';
import rollbackCompleteAnimation from '@wp-rollback/shared-core/animations/rollback-complete.json';

const proFeatureChips = [
    { icon: plugins, label: __( 'Premium plugins', 'wp-rollback' ) },
    { icon: backup, label: __( 'Auto-archives', 'wp-rollback' ) },
    { icon: list, label: __( 'Activity logs', 'wp-rollback' ) },
];

const UPGRADE_URL =
    'https://wprollback.com/pricing/?utm_source=free-plugin&utm_medium=rollback-complete&utm_campaign=upgrade';
const FEATURES_URL =
    'https://wprollback.com/features/?utm_source=free-plugin&utm_medium=rollback-complete&utm_campaign=upgrade';

const FreeCompleteTemplate = ( { buttons } ) => {
    const { rollbackInfo, rollbackVersion } = useRollbackContext();

    // Until the user subscribes or says no thanks, the sign-up takes the upsell card's place.
    // Decided once so the modal doesn't swap cards after they answer.
    const [ showSignup ] = useState( () => getNewsletterData().show );

    if ( ! rollbackInfo || ! rollbackVersion ) {
        return null;
    }

    const successMessage = sprintf(
        /* translators: 1: Asset name 2: Asset version */
        __( '%1$s has been successfully rolled back to version %2$s.', 'wp-rollback' ),
        `<strong>${ decodeEntities( rollbackInfo.name ) }</strong>`,
        `<strong>${ rollbackVersion }</strong>`
    );

    return (
        <>
            { /* Hero — same as Pro: Lottie beside the success message */ }
            <div className="wpr-complete-hero">
                <div className="wpr-complete-hero__animation">
                    <Lottie
                        animationData={ rollbackCompleteAnimation }
                        loop={ false }
                        autoplay={ true }
                        style={ { width: 40, height: 40 } }
                    />
                </div>
                <p className="wpr-complete-hero__message" dangerouslySetInnerHTML={ { __html: successMessage } } />
            </div>

            <div className="wpr-modal-content">
                { showSignup && <NewsletterSignup placement="rollback-complete" variant="compact" /> }

                { /* Pro upsell card */ }
                { ! showSignup && (
                    <div className="wpr-pro-upgrade-card">
                        <div className="wpr-pro-upgrade-card__eyebrow">
                            <Icon icon={ starFilled } size={ 13 } style={ { fill: '#fbbf24' } } />
                            { __( 'WP Rollback Pro', 'wp-rollback' ) }
                        </div>

                        <h3 className="wpr-pro-upgrade-card__headline">
                            { __( 'Roll back any plugin — not just WordPress.org.', 'wp-rollback' ) }
                        </h3>

                        <p className="wpr-pro-upgrade-card__description">
                            { __(
                                "Pro archives your version before every update and supports premium plugins like Elementor, Gravity Forms, and WooCommerce. Next time something breaks, you're one click from safety.",
                                'wp-rollback'
                            ) }
                        </p>

                        <div className="wpr-pro-upgrade-card__chips">
                            { proFeatureChips.map( ( chip, index ) => (
                                <span key={ index } className="wpr-pro-upgrade-chip">
                                    <Icon
                                        icon={ chip.icon }
                                        size={ 14 }
                                        style={ { fill: 'rgba(255, 255, 255, 0.85)' } }
                                    />
                                    { chip.label }
                                </span>
                            ) ) }
                        </div>

                        <div className="wpr-pro-upgrade-card__actions">
                            <Button
                                variant="primary"
                                className="wpr-pro-upgrade-card__cta"
                                onClick={ () => window.open( UPGRADE_URL, '_blank' ) }
                            >
                                { __( 'Upgrade Now', 'wp-rollback' ) }
                            </Button>
                            <ExternalLink href={ FEATURES_URL }>
                                { __( 'See all Pro features', 'wp-rollback' ) }
                            </ExternalLink>
                        </div>
                    </div>
                ) }

                <RollbackButtons buttons={ buttons } />
            </div>
        </>
    );
};

export default FreeCompleteTemplate;
