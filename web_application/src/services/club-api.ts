import 'server-only';

import { FormMember } from '@/hooks/application/ApplicationProvider';
import { Membership } from '@/types/models';

export interface MembershipApplication {
    membership: Membership;
    members: FormMember[];
    honeypot?: string;
}

export class MembershipApplicationError extends Error {
    constructor(
        public status: number,
        public errors: Record<string, string[]> = {},
    ) {
        super(`Membership application failed with status ${status}`);
        this.name = 'MembershipApplicationError';
    }
}

/**
 * Client for the public club endpoints used by the membership application form.
 * No user token is needed. If the API restricts these endpoints (PUBLIC_API_KEY),
 * the shared key is sent along; it must never reach the browser.
 */
class ClubApi {
    private baseUrl = `${process.env.API_DOMAIN}${process.env.API_PATH}/public`;

    private headers(locale: string, accept: string): HeadersInit {
        return {
            Accept: accept,
            'Accept-Language': locale,
            ...(process.env.PUBLIC_API_KEY
                ? { 'X-Public-Api-Key': process.env.PUBLIC_API_KEY }
                : {}),
        };
    }

    /**
     * Returns null if the club does not exist (or cannot be accessed).
     */
    async findClubBySlug<T>(slug: string, locale: string): Promise<T | null> {
        const response = await fetch(
            `${this.baseUrl}/clubs/${encodeURIComponent(slug)}`,
            {
                headers: this.headers(locale, 'application/vnd.api+json'),
                next: { revalidate: 60 * 5, tags: ['clubs'] },
            },
        );

        if (response.status === 403) {
            // The club page then renders as 404, so make the cause visible in the server log.
            console.error(
                `Public club API returned 403 for "${slug}". Does PUBLIC_API_KEY of the web application match the one of the API?`,
            );
            return null;
        }

        if (response.status === 404) {
            return null;
        }

        if (!response.ok) {
            throw new Error(response.statusText);
        }

        return await response.json();
    }

    async applyForMembership(
        slug: string,
        locale: string,
        application: MembershipApplication,
    ): Promise<void> {
        const response = await fetch(
            `${this.baseUrl}/clubs/${encodeURIComponent(slug)}/membership-applications`,
            {
                method: 'POST',
                headers: {
                    ...this.headers(locale, 'application/json'),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(application),
                cache: 'no-store',
            },
        );

        if (!response.ok) {
            const body =
                response.status === 422
                    ? await response.json().catch(() => ({}))
                    : {};

            throw new MembershipApplicationError(
                response.status,
                body.errors ?? {},
            );
        }
    }
}

export const clubApi = new ClubApi();
