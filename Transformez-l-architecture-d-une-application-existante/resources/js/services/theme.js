const storageKey = 'appearance';

export const themes = ['light', 'dark', 'system'];

export const getTheme = () => localStorage.getItem(storageKey) ?? 'system';

export const applyTheme = (theme) => {
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    document.documentElement.classList.toggle('dark', theme === 'dark' || (theme === 'system' && prefersDark));
};

export const saveTheme = (theme) => {
    localStorage.setItem(storageKey, theme);
    applyTheme(theme);
};
