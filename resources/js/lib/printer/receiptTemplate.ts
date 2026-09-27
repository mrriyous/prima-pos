import type { ReceiptLayout, ReceiptLine } from '@/lib/printer/types';

export type ReceiptVariable = {
    key: string;
    token: string;
    label: string;
    value: string;
};

const TOKEN_PATTERN = /\{([a-z_]+)\}/g;

/**
 * Mirrors ReceiptTemplateService::resolve so the settings preview shows unsaved edits.
 * Printed receipts always use the layout resolved by the server.
 */
export function resolveReceiptLayout(
    template: ReceiptLayout,
    variables: ReceiptVariable[],
): ReceiptLayout {
    const values = Object.fromEntries(
        variables.map((variable) => [variable.key, variable.value.trim()]),
    );

    return {
        header: resolveLines(template.header, values),
        footer: resolveLines(template.footer, values),
    };
}

function resolveLines(
    lines: ReceiptLine[],
    values: Record<string, string>,
): ReceiptLine[] {
    return lines.flatMap((line) => {
        let missing = false;
        const text = line.text.replace(TOKEN_PATTERN, (_, key: string) => {
            const value = values[key] ?? '';
            if (!value) missing = true;
            return value;
        });

        return missing ? [] : [{ text: text.trim(), center: line.center }];
    });
}
