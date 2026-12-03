'use client';
import { useTranslations } from 'next-intl';

import Link from 'next/link';
import Text from '@/app/components/Text/Text';
import { TextLink } from './TextLink';

export default function SidebarFooter() {
    const t = useTranslations();

    return (
        <footer className="border-borderSubtle text-textSecondary flex flex-col justify-start gap-4 border-t p-5 text-sm md:px-4">
            <div className="flex flex-row items-center gap-3 self-stretch md:flex-col md:items-start md:gap-1">
                <Text className="text-sm">{t('general.made_with')}</Text>

                <Link href="/" target="_blank" className="flex items-center">
                    <img
                        src="/svg/vereinfacht_logo.svg"
                        alt="vereinfacht logo"
                        className="h-5 pt-1"
                    />
                </Link>
            </div>

            <div className="flex flex-row items-center">
                <TextLink
                    className="text-textSecondary hover:text-slate-600"
                    href="https://vereinfacht.digital/impressum"
                    target="_blank"
                    size="sm"
                >
                    {t('general.imprint')}
                </TextLink>

                <span className="px-2">&bull;</span>

                <TextLink
                    className="text-textSecondary hover:text-slate-600"
                    href="https://vereinfacht.digital/datenschutz"
                    target="_blank"
                    size="sm"
                >
                    {t('general.privacy')}
                </TextLink>
            </div>
        </footer>
    );
}
