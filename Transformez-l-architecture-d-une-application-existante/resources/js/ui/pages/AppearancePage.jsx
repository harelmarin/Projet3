import { useState } from 'react';
import { getTheme, saveTheme, themes } from '../../services/theme';
import PageHeader from '../components/PageHeader';

export default function AppearancePage() {
    const [theme, setTheme] = useState(getTheme);

    const choose = (value) => {
        saveTheme(value);
        setTheme(value);
    };

    return (
        <section className="space-y-6">
            <PageHeader title="Appearance" description="Update the appearance settings for your account" />
            <div className="flex gap-2">
                {themes.map((value) => (
                    <button
                        key={value}
                        type="button"
                        aria-pressed={theme === value}
                        onClick={() => choose(value)}
                        className="rounded border border-zinc-300 px-4 py-2 capitalize aria-pressed:bg-zinc-800 aria-pressed:text-white"
                    >
                        {value}
                    </button>
                ))}
            </div>
        </section>
    );
}
