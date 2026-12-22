import * as React from 'react';

import { cn } from '@/utils/shadcn';

const Input = React.forwardRef<HTMLInputElement, React.ComponentProps<'input'>>(
    ({ className, type, ...props }, ref) => {
        return (
            <input
                type={type}
                className={cn(
                    'border-borderDefault text-textPrimary bg-white-solid w-full min-w-0 rounded-xl border p-3 text-base transition-colors outline-none',
                    'placeholder:text-textSecondary',
                    'enabled:hover:border-borderHover',
                    'focus-visible:border-borderFocus focus-visible:ring-borderFocus focus-visible:ring-1',
                    'disabled:border-BorderDisable disabled:text-textDisabled disabled:placeholder:text-textDisabled disabled:cursor-not-allowed',
                    'aria-invalid:border-textError aria-invalid:focus-visible:ring-textError',
                    'file:inline-flex file:border-0 file:bg-transparent file:text-sm file:font-medium',
                    className,
                )}
                ref={ref}
                {...props}
            />
        );
    },
);
Input.displayName = 'Input';

export { Input };
