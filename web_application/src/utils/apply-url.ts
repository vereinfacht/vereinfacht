import 'server-only';

import { headers } from 'next/headers';

function isLocalHost(host: string): boolean {
    return /^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/.test(host);
}

/**
 * The origin the web application is currently served from, e.g.
 * http://localhost:3000 in development or https://app.vereinfacht.digital
 * in production (behind the reverse proxy, which sets X-Forwarded-*).
 * Falls back to WEB_APPLICATION_URL outside of a request.
 */
export async function getWebApplicationOrigin(): Promise<string> {
    const requestHeaders = await headers();
    const host = (
        requestHeaders.get('x-forwarded-host') ?? requestHeaders.get('host')
    )
        ?.split(',')[0]
        .trim();

    if (host) {
        const protocol =
            requestHeaders.get('x-forwarded-proto')?.split(',')[0].trim() ??
            (isLocalHost(host) ? 'http' : 'https');

        return `${protocol}://${host}`;
    }

    return (
        process.env.WEB_APPLICATION_URL ?? 'https://app.vereinfacht.digital'
    ).replace(/\/$/, '');
}

/**
 * URL of the public membership application form of the given club.
 */
export async function getApplyUrl(
    slug: string,
    locale: string,
): Promise<string> {
    const origin = await getWebApplicationOrigin();

    return `${origin}/${locale}/${encodeURIComponent(slug)}/apply`;
}
