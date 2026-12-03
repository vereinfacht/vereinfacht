import * as React from 'react';
import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from '@/utils/shadcn';
import IconLinkExternalSmall from '/public/svg/link_external_small.svg';
import IconLinkExternal from '/public/svg/link_external.svg';

const textLinkVariants = cva(
    'text-textLink inline-flex items-center gap-1 rounded-sm underline hover:text-textHover text-focus-visible:ring-2 focus-visible:ring-borderFocus focus-visible:outline-none',
    {
        variants: {
            size: {
                normal: 'text-base',
                sm: 'text-sm',
            },
            variant: {
                default: 'font-normal',
                bold: 'font-bold',
            },
        },
        defaultVariants: {
            size: 'normal',
            variant: 'default',
        },
    },
);

type TextLinkProps = React.ComponentProps<'a'> &
    VariantProps<typeof textLinkVariants> & {
        external?: boolean;
    };

function TextLink({
    className,
    children,
    size = 'normal',
    variant = 'default',
    external = false,
    ...props
}: TextLinkProps) {
    const Icon = size === 'sm' ? IconLinkExternalSmall : IconLinkExternal;

    return (
        <a
            data-slot="text-link"
            className={cn(textLinkVariants({ size, variant }), className)}
            {...props}
        >
            {children}
            {external && <Icon className="shrink-0" aria-hidden="true" />}
        </a>
    );
}

export { TextLink, textLinkVariants };
