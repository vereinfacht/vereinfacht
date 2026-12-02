'use client';
import { useTranslations } from 'next-intl';

import * as React from 'react';
import { Combobox as ComboboxPrimitive } from '@base-ui/react';
import IconChecvronDown from '/public/svg/chevron_down.svg';
import IconPlus from '/public/svg/plus_new.svg';
import IconCheck from '/public/svg/checkmark.svg';
import IconClose from '/public/svg/close_small.svg';
import IconSearch from '/public/svg/search.svg';
import { Button } from '@/app/components/ui/button';
import { Checkbox } from '@/app/components/ui/checkbox';
import { cn } from '@/utils/shadcn';

import {
    Combobox,
    ComboboxInput,
    ComboboxContent,
    ComboboxList,
    ComboboxValue,
    ComboboxEmpty,
} from '@/app/components/ui/combobox';

import {
    InputGroupAddon,
    InputGroupButton,
} from '@/app/components/ui/input-group';

interface DropdownOption {
    value: string;
    label: string;
    disabled?: boolean;
    badge?: React.ReactNode;
}

interface DropdownAction {
    label: string;
    onClick: () => void;
}

interface DropdownHint {
    title: string;
    description?: string;
    link?: {
        label: string;
        href: string;
    };
}

type DropdownProps<Multiple extends boolean = false> = Pick<
    ComboboxPrimitive.Root.Props<DropdownOption, Multiple>,
    | 'multiple'
    | 'value'
    | 'defaultValue'
    | 'onValueChange'
    | 'disabled'
    | 'name'
    | 'required'
> & {
    items: DropdownOption[];
    placeholder?: string;
    className?: string;
    action?: DropdownAction;
    hint?: DropdownHint;
    noResultsHint?: DropdownHint;
};

function Dropdown<Multiple extends boolean = false>({
    items,
    multiple,
    value,
    defaultValue,
    onValueChange,
    disabled = false,
    required,
    name,
    placeholder,
    className,
    action,
    hint,
    noResultsHint,
}: DropdownProps<Multiple>) {
    const t = useTranslations();
    const resolvedPlaceholder = placeholder ?? t('general.select');
    const searchPlaceholder = t('general.search');
    const resolvedHint = hint ?? {
        title: t('general.no_entries'),
    };

    const resolvedNoResultsHint = noResultsHint ?? {
        title: t('general.no_results'),
        description: t('general.try_another_search_term'),
    };

    const emptyHint = items.length === 0 ? resolvedHint : resolvedNoResultsHint;
    const [query, setQuery] = React.useState('');
    const searchRef = React.useRef<HTMLInputElement>(null);

    return (
        <Combobox<DropdownOption, Multiple>
            items={items}
            multiple={multiple}
            value={value}
            defaultValue={defaultValue}
            onValueChange={onValueChange}
            inputValue={query}
            onInputValueChange={setQuery}
            disabled={disabled}
            required={required}
            name={name}
            itemToStringLabel={(item) => item.label}
            itemToStringValue={(item) => item.value}
            isItemEqualToValue={(item, selected) =>
                item.value === selected.value
            }
        >
            <ComboboxPrimitive.Trigger
                type="button"
                data-slot="dropdown-trigger"
                className={cn(
                    'bg-white-solid border-borderDefault text-textPrimary flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-base transition-colors outline-none',
                    'ring-borderFocus focus-visible:border-transparent focus-visible:ring-2',
                    'data-placeholder:text-textSecondary',
                    'data-disabled:text-textDisabled data-disabled:cursor-not-allowed',
                    className,
                )}
            >
                <span className="min-w-0 flex-1 truncate text-left">
                    {multiple ? (
                        <ComboboxValue>
                            {(selectedItems: DropdownOption[]) =>
                                selectedItems.length > 0
                                    ? t('general.selected_count', {
                                          count: selectedItems.length,
                                      })
                                    : resolvedPlaceholder
                            }
                        </ComboboxValue>
                    ) : (
                        <ComboboxValue placeholder={resolvedPlaceholder} />
                    )}
                </span>

                <IconChecvronDown
                    aria-hidden="true"
                    className="text-iconSecondary shrink-0"
                />
            </ComboboxPrimitive.Trigger>

            <ComboboxContent
                sideOffset={4}
                className="group/combobox-content bg-white-solid shadow-dropdown flex max-h-(--available-height) flex-col overflow-hidden rounded-2xl border-none p-0"
            >
                <div
                    className={cn(
                        'border-borderSubtle shrink-0 border-b p-2 pb-1',
                    )}
                >
                    <ComboboxInput
                        ref={searchRef}
                        placeholder={searchPlaceholder}
                        aria-label={searchPlaceholder}
                        showTrigger={false}
                        showClear={false}
                        disabled={disabled}
                        className={cn(
                            'rounded-xl border-none bg-transparent px-3 py-2 shadow-none [&_input]:p-0 [&_input]:text-base',
                        )}
                    >
                        <InputGroupAddon className="p-0" align="inline-start">
                            <IconSearch
                                aria-hidden="true"
                                className="text-iconSecondary"
                            />
                        </InputGroupAddon>

                        {query && (
                            <InputGroupAddon align="inline-end">
                                <InputGroupButton
                                    className="text-textPrimary"
                                    type="button"
                                    size="icon-xs"
                                    variant="tertiaryGray"
                                    aria-label="remove search"
                                    onClick={() => {
                                        setQuery('');
                                        searchRef.current?.focus();
                                    }}
                                >
                                    <IconClose />
                                </InputGroupButton>
                            </InputGroupAddon>
                        )}
                    </ComboboxInput>
                </div>

                <ComboboxEmpty className="min-h-0 overflow-y-auto p-4 text-left">
                    <div className="flex w-full flex-col gap-2">
                        <span className="text-textPrimary text-sm font-medium">
                            {emptyHint.title}
                        </span>

                        {emptyHint.description && (
                            <span className="text-textSecondary text-sm">
                                {emptyHint.description}
                            </span>
                        )}
                    </div>
                </ComboboxEmpty>

                <ComboboxList className="max-h-60 min-h-0 overflow-y-auto p-2 group-data-empty/combobox-content:p-0">
                    {(item: DropdownOption) => (
                        <ComboboxPrimitive.Item
                            key={item.value}
                            value={item}
                            disabled={item.disabled}
                            data-slot="dropdown-item"
                            className={cn(
                                'text-textPrimary data-highlighted:bg-btnTertiaryHover relative flex w-full cursor-pointer items-center gap-2 rounded-lg p-3 text-base outline-none select-none data-disabled:pointer-events-none data-disabled:opacity-50',
                            )}
                            render={(itemProps, state) => (
                                <div {...itemProps}>
                                    {multiple && (
                                        <span
                                            inert
                                            className="pointer-events-none shrink-0"
                                        >
                                            <Checkbox
                                                checked={state.selected}
                                                disabled={state.disabled}
                                                tabIndex={-1}
                                            />
                                        </span>
                                    )}

                                    <span className="min-w-0 flex-1">
                                        {item.label}
                                    </span>

                                    {item.badge != null && (
                                        <span className="shrink-0">
                                            {item.badge}
                                        </span>
                                    )}

                                    {!multiple && (
                                        <span
                                            aria-hidden="true"
                                            className="flex shrink-0 items-center justify-center"
                                        >
                                            <IconCheck
                                                className={cn(
                                                    !state.selected &&
                                                        'invisible',
                                                )}
                                            />
                                        </span>
                                    )}
                                </div>
                            )}
                        />
                    )}
                </ComboboxList>

                {action && (
                    <div className="border-borderSubtle shrink-0 border-t p-2">
                        <Button
                            type="button"
                            variant="tertiary"
                            leftIcon={<IconPlus />}
                            onClick={action.onClick}
                            className="w-full justify-start text-sm font-medium"
                        >
                            {action.label}
                        </Button>
                    </div>
                )}
            </ComboboxContent>
        </Combobox>
    );
}

export { Dropdown };

export type { DropdownProps, DropdownOption, DropdownAction, DropdownHint };
