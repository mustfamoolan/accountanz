import * as React from 'react';
import { Input } from '@/components/ui/input';

interface MoneyInputProps
    extends Omit<React.ComponentProps<typeof Input>, 'type' | 'value' | 'onChange'> {
    value: string | number | null | undefined;
    onValueChange: (rawValue: string) => void;
    allowNegative?: boolean;
    max?: number;
}

const ARABIC_DIGITS: Record<string, string> = {
    '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4',
    '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9',
    '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4',
    '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9',
    '٫': '.',
};

function normalizeDigits(input: string): string {
    return input.replace(/[٠-٩۰-۹٫]/g, (ch) => ARABIC_DIGITS[ch] ?? ch);
}

/**
 * Strip commas and invalid chars, returning a clean numeric string for state & backend submission.
 */
function sanitizeNumericString(input: string, allowNegative: boolean): string {
    const normalized = normalizeDigits(input);
    let result = '';
    let hasDot = false;

    for (let i = 0; i < normalized.length; i++) {
        const ch = normalized[i];
        if (ch >= '0' && ch <= '9') {
            result += ch;
        } else if (ch === '.' && !hasDot) {
            hasDot = true;
            result += result === '' || result === '-' ? '0.' : '.';
        } else if (ch === '-' && allowNegative && i === 0 && result === '') {
            result += '-';
        }
    }

    return result;
}

/**
 * Format a clean numeric string with thousand-separator commas while preserving decimals and trailing dot.
 */
function formatWithCommas(raw: string): string {
    if (!raw) return '';
    const isNeg = raw.startsWith('-');
    const unsigned = isNeg ? raw.slice(1) : raw;
    const dotIndex = unsigned.indexOf('.');
    const intPart = dotIndex === -1 ? unsigned : unsigned.slice(0, dotIndex);
    const decPart = dotIndex === -1 ? null : unsigned.slice(dotIndex + 1);

    const formattedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const prefix = isNeg ? '-' : '';

    if (decPart !== null) {
        return `${prefix}${formattedInt}.${decPart}`;
    }
    return `${prefix}${formattedInt}`;
}

export const MoneyInput = React.forwardRef<HTMLInputElement, MoneyInputProps>(
    ({ value, onValueChange, allowNegative = false, max, dir = 'ltr', ...props }, ref) => {
        const innerRef = React.useRef<HTMLInputElement | null>(null);
        const setRefs = React.useCallback(
            (node: HTMLInputElement | null) => {
                innerRef.current = node;
                if (typeof ref === 'function') {
                    ref(node);
                } else if (ref) {
                    (ref as React.MutableRefObject<HTMLInputElement | null>).current = node;
                }
            },
            [ref]
        );

        const rawString = value === null || value === undefined ? '' : String(value);
        const displayValue = formatWithCommas(
            sanitizeNumericString(rawString, allowNegative)
        );

        const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
            const inputEl = e.target;
            const inputVal = inputEl.value;
            const caretPos = inputEl.selectionStart ?? inputVal.length;

            // Count non-comma meaningful characters before the caret
            const nonCommaBeforeCaret = normalizeDigits(inputVal.slice(0, caretPos))
                .replace(/,/g, '')
                .replace(allowNegative ? /[^0-9.-]/g : /[^0-9.]/g, '').length;

            const cleanRaw = sanitizeNumericString(inputVal, allowNegative);
            onValueChange(cleanRaw);

            const nextFormatted = formatWithCommas(cleanRaw);
            requestAnimationFrame(() => {
                const el = innerRef.current;
                if (!el || document.activeElement !== el) return;
                let seen = 0;
                let nextCaret = nextFormatted.length;
                for (let i = 0; i < nextFormatted.length; i++) {
                    if (seen >= nonCommaBeforeCaret) {
                        nextCaret = i;
                        break;
                    }
                    if (nextFormatted[i] !== ',') {
                        seen++;
                    }
                }
                el.setSelectionRange(nextCaret, nextCaret);
            });
        };

        return (
            <Input
                {...props}
                ref={setRefs}
                type="text"
                inputMode={allowNegative ? 'text' : 'decimal'}
                dir={dir}
                value={displayValue}
                onChange={handleChange}
            />
        );
    }
);

MoneyInput.displayName = 'MoneyInput';
