import React, { useEffect, useState } from 'react';
import { BrandingConfig } from '@/shared/utils/branding_utils';

export interface BrandMarkProps {
    branding: Pick<BrandingConfig, 'app_name' | 'short_name' | 'logo_url' | 'accent_color'>;
    size?: number;
    className?: string;
}

export function BrandMark({ branding, size = 34, className = '' }: BrandMarkProps): React.JSX.Element {
    const [imgFailed, setImgFailed] = useState(false);

    useEffect(() => {
        setImgFailed(false);
    }, [branding.logo_url]);

    const showImage = Boolean(branding.logo_url) && !imgFailed;
    const radius = Math.max(8, Math.round(size * 0.27));
    const fontSize = Math.max(11, Math.round(size * 0.37));
    const accent = /^#[0-9a-fA-F]{6}$/.test(branding.accent_color || '')
        ? branding.accent_color
        : '#0284c7';

    return (
        <span
            className={`brand-logo-mark ${showImage ? 'has-image' : ''} ${className}`.trim()}
            style={{
                width: `${size}px`,
                height: `${size}px`,
                borderRadius: `${radius}px`,
                fontSize: `${fontSize}px`,
                background: showImage ? 'transparent' : `linear-gradient(135deg, ${accent} 0%, #6366f1 100%)`,
            }}
        >
            {showImage ? (
                <img
                    src={branding.logo_url}
                    alt={branding.app_name || 'Brand Logo'}
                    onError={() => setImgFailed(true)}
                />
            ) : (
                (branding.short_name || 'MP').slice(0, 4).toUpperCase()
            )}
        </span>
    );
}
