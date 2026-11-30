const variants = {
    primary: 'bg-zinc-800 text-white dark:bg-white dark:text-zinc-900',
    danger: 'bg-red-600 text-white',
};

export default function SubmitButton({ children, disabled, variant = 'primary' }) {
    return (
        <button type="submit" disabled={disabled} className={`rounded px-4 py-2 disabled:opacity-50 ${variants[variant]}`}>
            {children}
        </button>
    );
}
