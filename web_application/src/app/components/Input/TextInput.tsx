'use client';

import * as React from 'react';

import { cn } from '@/utils/shadcn';
import HelpText from '../HelpText';
import { Field, FieldLabel } from '../ui/field';
import { Input } from '../ui/input';
import {
    InputGroup,
    InputGroupInput,
    InputGroupAddon,
} from '../ui/input-group';

export type TextInputProps = React.ComponentPropsWithoutRef<typeof Input> & {
    id: string;
    label?: string;
    help?: string;
    icon?: React.ReactNode;
    error?: string[];
    'data-cy'?: string;
};

const TextInput = React.forwardRef<HTMLInputElement, TextInputProps>(
    function TextInput(
        {
            id,
            label,
            help,
            icon,
            disabled,
            required,
            error,
            'data-cy': dataCy,
            ...props
        },
        ref,
    ) {
        const invalid = Boolean(error?.length);

        const helperId = `${id}-helper`;

        const inputProps = {
            ...props,
            id,
            disabled,
            required,
            ref,
            'data-cy': dataCy ?? id,
        };

        return (
            <Field
                data-invalid={invalid || undefined}
                data-disabled={disabled || undefined}
                className="gap-2"
            >
                {label && (
                    <FieldLabel
                        htmlFor={id}
                        className={cn(
                            'text-textPrimary text-sm font-medium',
                            'group-data-invalid/form-field:text-textError',
                            invalid && 'text-textError',
                            disabled && 'text-textDisabled',
                        )}
                    >
                        {label}
                    </FieldLabel>
                )}

                {icon ? (
                    <InputGroup className="group-data-invalid/form-field:border-textError">
                        <InputGroupInput {...inputProps} />

                        <InputGroupAddon
                            align="inline-end"
                            className="text-iconSecondary"
                        >
                            {icon}
                        </InputGroupAddon>
                    </InputGroup>
                ) : (
                    <Input
                        {...inputProps}
                        className={cn(
                            'group-data-invalid/form-field:border-textError',
                            inputProps.className,
                        )}
                    />
                )}

                {help != null && (
                    <div id={helperId}>
                        <HelpText text={help} className="text-textSecondary" />
                    </div>
                )}
            </Field>
        );
    },
);

export { TextInput };
export default TextInput;
