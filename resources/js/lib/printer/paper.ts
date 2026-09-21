export const PAPER_WIDTHS = {
    58: { mm: 58, chars: 32, label: "58 mm" },
    60: { mm: 60, chars: 36, label: "60 mm" },
    80: { mm: 80, chars: 48, label: "80 mm" },
} as const;

export type PaperWidth = keyof typeof PAPER_WIDTHS;

export const DEFAULT_PAPER_WIDTH: PaperWidth = 58;

export const PAPER_WIDTH_OPTIONS = (
    Object.values(PAPER_WIDTHS) as Array<(typeof PAPER_WIDTHS)[PaperWidth]>
).map((width) => ({
    value: String(width.mm),
    label: width.label,
}));

export function isPaperWidth(value: unknown): value is PaperWidth {
    return typeof value === "number" && value in PAPER_WIDTHS;
}

export function parsePaperWidth(value: string): PaperWidth | null {
    const mm = Number(value);
    return isPaperWidth(mm) ? mm : null;
}

export function printerChars(paperWidth: PaperWidth): number {
    return PAPER_WIDTHS[paperWidth].chars;
}

export function paperWidthLabel(paperWidth: PaperWidth): string {
    return PAPER_WIDTHS[paperWidth].label;
}
