export type CrossOriginVisitAction =
    | { type: 'allow' }
    | { type: 'cancel' }
    | { type: 'navigate'; url: string };

/**
 * Preserves the local dev port on `*.localhost` Wayfinder URLs and decides
 * whether an Inertia visit should proceed, cancel (cross-origin GET prefetch),
 * or fall back to full-page navigation (cross-origin GET visit).
 *
 * Non-GET visits are never silently canceled so form submissions do not drop
 * without a visible response or error.
 */
export function resolveInertiaBeforeVisit(
    visit: { url: URL; method: string; prefetch: boolean },
    currentLocation: { origin: string; port: string },
): CrossOriginVisitAction {
    const { url } = visit;

    if (
        currentLocation.port !== '' &&
        url.port === '' &&
        (url.hostname === 'localhost' || url.hostname.endsWith('.localhost'))
    ) {
        url.port = currentLocation.port;
    }

    if (
        url.origin !== currentLocation.origin &&
        visit.method.toLowerCase() === 'get'
    ) {
        return visit.prefetch
            ? { type: 'cancel' }
            : { type: 'navigate', url: url.toString() };
    }

    return { type: 'allow' };
}
