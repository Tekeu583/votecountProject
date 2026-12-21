import React, { useState } from 'react';
import PropTypes from 'prop-types';

/**
 * Affiche une image provenant du backend Laravel.
 * Convertit les chemins relatifs en URL absolues et gère les erreurs de chargement.
 */
const BackendImage = ({
    src,
    alt = '',
    fallback = null,
    className = '',
    ...imageProps
}) => {
    const backendUrl = import.meta.env.VITE_BACKEND_URL;

    const imageUrl = src
        ? /^https?:\/\//i.test(src)
            ? src
            : backendUrl
                ? new URL(src, backendUrl).href
                : src
        : null;

    const [failed, setFailed] = useState(false);

    const handleError = (event) => {
        setFailed(true);
        imageProps.onError?.(event);
    };

    if (!imageUrl || failed) {
        return fallback;
    }

    return (
        <img
            {...imageProps}
            src={imageUrl}
            alt={alt}
            className={className}
            onError={handleError}
        />
    );
};

BackendImage.propTypes = {
    src: PropTypes.string,
    alt: PropTypes.string,
    fallback: PropTypes.node,
    className: PropTypes.string,
};

export default BackendImage;