import { useEffect, useState } from 'react';

export interface BrandingConfig {
    app_name: string;
    short_name: string;
    title: string;
    tagline: string;
    favicon_url: string;
    logo_url: string;
    apple_touch_icon_url: string;
    accent_color: string;
}

export const DEFAULT_BRANDING: BrandingConfig = {
    app_name: 'Middleware Payment',
    short_name: 'MP',
    title: 'Backoffice - Middleware Payment',
    tagline: 'Payment Gateway Middleware',
    favicon_url: '',
    logo_url: '',
    apple_touch_icon_url: '',
    accent_color: '#0284c7',
};

declare global {
    interface Window {
        __APP_BRANDING__?: Partial<BrandingConfig>;
    }
}

export function normalizeBranding(input?: Partial<BrandingConfig> | null): BrandingConfig {
    const appName = String(input?.app_name ?? '').trim() || DEFAULT_BRANDING.app_name;
    const shortName = String(input?.short_name ?? '').trim().slice(0, 4) || DEFAULT_BRANDING.short_name;
    const title = String(input?.title ?? '').trim() || `Backoffice - ${appName}`;
    const tagline = input?.tagline !== undefined && input?.tagline !== null
        ? String(input.tagline).trim()
        : DEFAULT_BRANDING.tagline;
    const accentRaw = String(input?.accent_color ?? '').trim();
    const accentColor = /^#[0-9a-fA-F]{6}$/.test(accentRaw)
        ? accentRaw.toLowerCase()
        : DEFAULT_BRANDING.accent_color;

    return {
        app_name: appName,
        short_name: shortName,
        title,
        tagline,
        favicon_url: String(input?.favicon_url ?? '').trim(),
        logo_url: String(input?.logo_url ?? '').trim(),
        apple_touch_icon_url: String(input?.apple_touch_icon_url ?? '').trim(),
        accent_color: accentColor,
    };
}

export function getInitialBranding(): BrandingConfig {
    if (typeof window === 'undefined') {
        return { ...DEFAULT_BRANDING };
    }
    return normalizeBranding(window.__APP_BRANDING__);
}

let currentBranding: BrandingConfig = getInitialBranding();
const listeners = new Set<(branding: BrandingConfig) => void>();

export function getBranding(): BrandingConfig {
    return currentBranding;
}

export function applyBrandingToDocument(branding: BrandingConfig): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.title = branding.title || DEFAULT_BRANDING.title;
    document.documentElement.style.setProperty('--brand-accent', branding.accent_color || DEFAULT_BRANDING.accent_color);

    const faviconHref = branding.favicon_url || '/favicon.ico';
    for (const rel of ['icon', 'shortcut icon']) {
        let link = document.querySelector<HTMLLinkElement>(`link[rel="${rel}"]`);
        if (!link) {
            link = document.createElement('link');
            link.rel = rel;
            document.head.appendChild(link);
        }
        if (link.getAttribute('href') !== faviconHref) {
            link.setAttribute('href', faviconHref);
        }
    }

    const touchHref = branding.apple_touch_icon_url;
    let touchLink = document.querySelector<HTMLLinkElement>('link[rel="apple-touch-icon"]');
    if (touchHref) {
        if (!touchLink) {
            touchLink = document.createElement('link');
            touchLink.rel = 'apple-touch-icon';
            document.head.appendChild(touchLink);
        }
        if (touchLink.getAttribute('href') !== touchHref) {
            touchLink.setAttribute('href', touchHref);
        }
    } else if (touchLink) {
        touchLink.remove();
    }
}

export function setBranding(next: Partial<BrandingConfig>): BrandingConfig {
    currentBranding = normalizeBranding(next);
    if (typeof window !== 'undefined') {
        window.__APP_BRANDING__ = currentBranding;
    }
    applyBrandingToDocument(currentBranding);
    for (const listener of listeners) {
        listener(currentBranding);
    }
    return currentBranding;
}

export function subscribeBranding(listener: (branding: BrandingConfig) => void): () => void {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
}

export function useBranding(): BrandingConfig {
    const [branding, setState] = useState<BrandingConfig>(() => getBranding());

    useEffect(() => {
        setState(getBranding());
        return subscribeBranding(setState);
    }, []);

    return branding;
}
