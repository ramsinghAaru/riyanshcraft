import React from 'react';

export default function PngIcon({ name, alt = '', size = 16, className = '' }) {
    return (
        <img
            src={`/images/icons/${name}.png`}
            alt={alt}
            width={size}
            height={size}
            loading="lazy"
            className={`inline-block shrink-0 object-contain rounded-[4px] ${className}`}
            style={{ width: size, height: size }}
        />
    );
}
