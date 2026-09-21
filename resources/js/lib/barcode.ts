const GTIN_LENGTHS = new Set([8, 12, 13, 14]);

export function normalizeBarcode(
    value: string | number | null | undefined,
): string {
    let normalized = String(value ?? '')
        .trim()
        .replace(/\s+/g, '')
        .toLowerCase();
    if (/^\][a-z][0-9]/.test(normalized)) {
        normalized = normalized.slice(3);
    }

    return normalized;
}

function stripLeadingZeros(value: string): string {
    return value.replace(/^0+/, '');
}

function candidates(digits: string): string[] {
    const values = new Set<string>([digits]);
    const core = stripLeadingZeros(digits);
    if (core) values.add(core);
    if (GTIN_LENGTHS.has(digits.length) && digits.length > 1) {
        const withoutCheck = digits.slice(0, -1);
        values.add(withoutCheck);
        const stripped = stripLeadingZeros(withoutCheck);
        if (stripped) values.add(stripped);
    }
    for (const length of [12, 13, 14]) {
        if (digits.length < length) values.add(digits.padStart(length, '0'));
        if (core && core.length < length)
            values.add(core.padStart(length, '0'));
    }

    return [...values];
}

export function barcodesMatch(
    stored: string | number | null | undefined,
    scanned: string | number | null | undefined,
): boolean {
    const left = normalizeBarcode(stored);
    const right = normalizeBarcode(scanned);
    if (!left || !right) return false;
    if (left === right) return true;
    if (!/^\d+$/.test(left) || !/^\d+$/.test(right)) return false;

    const storedCandidates = new Set(candidates(left));
    if (
        candidates(right).some((candidate) => storedCandidates.has(candidate))
    ) {
        return true;
    }

    if (left.length >= 8 && right.length >= 8) {
        const difference = Math.abs(left.length - right.length);
        if (difference <= 4 && (right.includes(left) || left.includes(right))) {
            return true;
        }
    }

    return false;
}

export function looksLikeBarcode(value: string): boolean {
    const normalized = normalizeBarcode(value);

    return normalized.length >= 4 && /^[0-9a-z-]+$/i.test(normalized);
}
