'use client';

import { PropsWithChildren, useId } from 'react';
import { cn } from '@/utils/shadcn';
import Error from '../Fields/Error';

interface Props extends PropsWithChildren {
    errors?: string[];
}

export default function FormField({ errors, children }: Props) {
    const uniqueAriaId = useId();
    const invalid = Boolean(errors?.length);

    return (
        <div
            className={cn(
                'flex w-full flex-col gap-1',
                invalid && [
                    '[&_label]:text-textError!',
                    '[&_input]:border-textError!',
                    '**:data-[slot=input-group]:border-textError!',
                ],
            )}
        >
            {children}

            {errors &&
                errors.length > 0 &&
                errors.map((error, index) => (
                    <Error
                        key={index}
                        error={error}
                        aria-labelledby={uniqueAriaId}
                    />
                ))}
        </div>
    );
}
