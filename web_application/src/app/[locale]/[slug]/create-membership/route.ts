import { FormMember } from '@/hooks/application/ApplicationProvider';
import { clubApi, MembershipApplicationError } from '@/services/club-api';
import { Membership } from '@/types/models';
import { NextRequest, NextResponse } from 'next/server';

export async function POST(
    request: NextRequest,
    { params }: { params: Promise<{ locale: string; slug: string }> },
) {
    const { locale, slug } = await params;
    const data = await request.json();
    const members: FormMember[] = data.application.members;
    const membership: Membership = data.application.membership;
    const honeypot: string = data.honeypot ?? '';

    try {
        // The honeypot is forwarded, so the API silently drops spam applications.
        await clubApi.applyForMembership(slug, locale, {
            membership,
            members,
            honeypot,
        });

        return NextResponse.json('');
    } catch (error) {
        if (
            error instanceof MembershipApplicationError &&
            error.status === 422
        ) {
            return new Response(JSON.stringify(error.errors), {
                status: 422,
                statusText: error.message,
            });
        }
        return NextResponse.error();
    }
}
