const levels = [
    { label: 'Very weak', color: 'bg-red-600' },
    { label: 'Weak', color: 'bg-orange-500' },
    { label: 'Fair', color: 'bg-yellow-500' },
    { label: 'Strong', color: 'bg-green-500' },
    { label: 'Very strong', color: 'bg-green-700' },
];

export default function PasswordStrength({ strength }) {
    if (!strength) {
        return null;
    }

    const level = levels[strength.score];

    return (
        <div className="space-y-1" aria-live="polite">
            <div className="flex gap-1">
                {levels.slice(1).map((_level, index) => (
                    <span key={index} className={`h-1 flex-1 rounded ${index < strength.score ? level.color : 'bg-muted'}`} />
                ))}
            </div>
            <p className="text-xs text-muted-foreground">
                Strength: {level.label}{strength.warning && ` · ${strength.warning}`}
            </p>
        </div>
    );
}
