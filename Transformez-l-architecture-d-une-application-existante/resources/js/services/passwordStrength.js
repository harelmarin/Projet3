import { useEffect, useState } from 'react';

let checker;

const loadChecker = async () => {
    const [{ ZxcvbnFactory }, common, english] = await Promise.all([
        import('@zxcvbn-ts/core'),
        import('@zxcvbn-ts/language-common'),
        import('@zxcvbn-ts/language-en'),
    ]);

    return new ZxcvbnFactory({
        translations: english.translations,
        graphs: common.adjacencyGraphs,
        dictionary: { ...common.dictionary, ...english.dictionary },
    });
};

export function usePasswordStrength(password) {
    const [strength, setStrength] = useState(null);

    useEffect(() => {
        if (!password) {
            return undefined;
        }

        let isCurrent = true;
        checker ??= loadChecker();
        checker.then((zxcvbn) => {
            if (isCurrent) {
                const { score, feedback } = zxcvbn.check(password);
                setStrength({ score, warning: feedback.warning });
            }
        });

        return () => {
            isCurrent = false;
        };
    }, [password]);

    return password ? strength : null;
}
