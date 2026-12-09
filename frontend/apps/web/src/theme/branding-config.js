export const branding = {
    companyName: 'Athiera Polymesh LLP',
    productName: 'Athiera ERP',
    logo: '/assets/branding/logo.svg',
    logoLight: '/assets/branding/logo-light.svg',
    logoCompact: '/assets/branding/logo-compact.svg',
    logoIcon: '/assets/branding/logo-icon.svg',
    favicon: '/assets/branding/favicon.svg',
};

export function normalizeBranding(value = {}) {
    const safeImage = (candidate) => typeof candidate === 'string'
        && /^data:image\/(?:png|webp|jpeg);base64,[a-z\d+/]+=*$/i.test(candidate)
        && candidate.length <= 48000
        ? candidate
        : null;

    return {
        logo: safeImage(value.logo),
        favicon: safeImage(value.favicon),
    };
}
