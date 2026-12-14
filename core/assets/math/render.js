(() => {
    'use strict';
    if (!window.katex) return;

    // EN: Only explicit formula blocks are parsed. Render native MathML without a CDN,
    // external fonts or trusted TeX commands; a broken formula leaves its source visible.
    // PT: Só blocos marcados como fórmula são interpretados. Renderiza MathML nativo sem CDN,
    // fontes externas ou comandos TeX confiáveis; uma fórmula inválida mantém seu fonte visível.
    for (const source of document.querySelectorAll('article pre[data-math-source]')) {
        const target = source.previousElementSibling;
        const tex = source.querySelector('code')?.textContent.trim();
        if (!tex || tex.length > 12000 || !target?.classList.contains('math-display')) continue;

        try {
            window.katex.render(tex, target, {
                displayMode: true,
                output: 'mathml',
                throwOnError: true,
                trust: false,
                maxExpand: 250,
                maxSize: 20,
            });
            target.hidden = false;
            source.hidden = true;
        } catch {
            target.replaceChildren();
        }
    }
})();
