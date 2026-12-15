export const THEMES = [{ value: 'light', label: 'Terang' }, { value: 'dark', label: 'Gelap' }];
export const ACCENTS = [{ value: 'indigo', label: 'Indigo' }, { value: 'emerald', label: 'Hijau' }, { value: 'rose', label: 'Merah' }, { value: 'amber', label: 'Oranye' }, { value: 'slate', label: 'Abu-abu' }];

export function applyTheme() {
    const el = document.documentElement;
    el.dataset.theme = localStorage.getItem('ui.theme') ?? 'light';
    el.dataset.accent = localStorage.getItem('ui.accent') ?? 'indigo';
}

export function setTheme(theme: string, accent: string) {
    localStorage.setItem('ui.theme', theme);
    localStorage.setItem('ui.accent', accent);
    applyTheme();
}
