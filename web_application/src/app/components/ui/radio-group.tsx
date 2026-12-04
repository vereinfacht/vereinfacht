'use client';

import { cn } from '@/utils/shadcn';
import { Radio as RadioPrimitive } from '@base-ui/react/radio';
import { RadioGroup as RadioGroupPrimitive } from '@base-ui/react/radio-group';

function RadioGroup({ className, ...props }: RadioGroupPrimitive.Props) {
    return (
        <RadioGroupPrimitive
            data-slot="radio-group"
            className={cn('grid w-full gap-2', className)}
            {...props}
        />
    );
}

function RadioGroupItem({ className, ...props }: RadioPrimitive.Root.Props) {
    return (
        <RadioPrimitive.Root
            data-slot="radio-group-item"
            className={cn(
                'group/radio-group-item peer border-borderDefault xoutline-none data-checked:border-bgPrimary not-data-disabled:hover:border-borderHover relative flex aspect-square size-5 shrink-0 items-center justify-center rounded-full border-[1.5px] bg-transparent',
                'data-checked:not-data-disabled:hover:border-bgHover focus-visible:ring-borderFocus data-disabled:border-borderDisabled data-disabled:cursor-not-allowedafter:absolute after:-inset-x-3 after:-inset-y-2 focus-visible:ring-2 focus-visible:ring-offset-2',

                className,
            )}
            {...props}
        >
            <RadioPrimitive.Indicator
                data-slot="radio-group-indicator"
                className={cn(
                    'bg-bgPrimary group-not-data-disabled/radio-group-item:group-hover/radio-group-item:bg-bgHover data-disabled:bg-textDisabled size-3 rounded-full',
                )}
            />
        </RadioPrimitive.Root>
    );
}

export { RadioGroup, RadioGroupItem };
