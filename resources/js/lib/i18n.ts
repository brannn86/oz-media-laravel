import id from '../../../lang/id.json';

type Locale = 'id' | 'en';

/**
 * The page's language. In the browser it comes from <html lang> (the server
 * picks it; the ID/EN switch reloads the page). Server-side rendering serves
 * many visitors from one process, so app.tsx sets it from the page props
 * before every render. English is the source text and the fallback.
 */
let current: Locale =
    typeof document !== 'undefined' && document.documentElement.lang === 'en'
        ? 'en'
        : 'id';

export function setLocale(locale: unknown): void {
    current = locale === 'en' ? 'en' : 'id';
}

export function getLocale(): Locale {
    return current;
}

/**
 * Translate English source text, the same keys Laravel's __() reads from
 * lang/id.json. `:name` placeholders are filled from `replace`. Call it while
 * rendering, not at module level, so it follows the current language.
 */
export function t(
    text: string,
    replace: Record<string, string | number> = {},
): string {
    let result =
        current === 'id'
            ? ((id as Record<string, string>)[text] ?? text)
            : text;

    for (const [key, value] of Object.entries(replace)) {
        result = result.replaceAll(`:${key}`, String(value));
    }

    return result;
}

/** A date formatter in the current language, built once per language. */
export function dateFormatter(
    options: Intl.DateTimeFormatOptions,
): () => Intl.DateTimeFormat {
    const cache = new Map<Locale, Intl.DateTimeFormat>();

    return () => {
        let format = cache.get(current);

        if (!format) {
            format = new Intl.DateTimeFormat(
                current === 'id' ? 'id-ID' : 'en-GB',
                options,
            );
            cache.set(current, format);
        }

        return format;
    };
}
