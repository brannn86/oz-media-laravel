import { useLayoutEffect } from 'react';
import type { RefObject } from 'react';

/**
 * Narrows a wrapping text block to its longest line. A wrapped heading's box
 * otherwise keeps the full width it was allowed, so the space beside it looks
 * bigger than the space measured in the layout. Re-fits on resize and once
 * the web fonts have loaded.
 */
export function useHugText(ref: RefObject<HTMLElement | null>): void {
    useLayoutEffect(() => {
        const element = ref.current;

        if (!element) {
            return;
        }

        const fit = () => {
            element.style.width = '';
            const range = document.createRange();
            range.selectNodeContents(element);
            const widest = Math.max(
                0,
                ...Array.from(range.getClientRects(), (rect) => rect.width),
            );

            if (widest > 0) {
                element.style.width = `${Math.ceil(widest)}px`;
            }
        };

        fit();
        void document.fonts?.ready.then(fit);
        window.addEventListener('resize', fit);

        return () => window.removeEventListener('resize', fit);
    }, [ref]);
}
