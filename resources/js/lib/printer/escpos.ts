const ESC = 0x1b;
const GS = 0x1d;
const LF = 0x0a;

export class EscPosEncoder {
    private readonly chunks: number[] = [];

    initialize(): this {
        this.chunks.push(ESC, 0x40);
        this.chunks.push(ESC, 0x74, 0x00);

        return this;
    }

    align(mode: "left" | "center" | "right"): this {
        const value = mode === "center" ? 1 : mode === "right" ? 2 : 0;
        this.chunks.push(ESC, 0x61, value);

        return this;
    }

    bold(enabled: boolean): this {
        this.chunks.push(ESC, 0x45, enabled ? 1 : 0);

        return this;
    }

    doubleSize(enabled: boolean): this {
        this.chunks.push(GS, 0x21, enabled ? 0x11 : 0x00);

        return this;
    }

    text(value: string): this {
        this.chunks.push(...Array.from(toPrinterBytes(value)));

        return this;
    }

    line(value = ""): this {
        if (value) this.text(value);
        this.chunks.push(LF);

        return this;
    }

    separator(width: number, character = "-"): this {
        return this.line(character.repeat(width));
    }

    columns(left: string, right: string, width: number): this {
        return this.line(padColumns(left, right, width));
    }

    feed(lines = 1): this {
        for (let index = 0; index < lines; index += 1) {
            this.chunks.push(LF);
        }

        return this;
    }

    cut(): this {
        this.chunks.push(GS, 0x56, 0x42, 0x03);

        return this;
    }

    encode(): Uint8Array {
        return Uint8Array.from(this.chunks);
    }
}

export function padColumns(left: string, right: string, width: number): string {
    const safeRight = toPrinterText(right);
    const safeLeft = toPrinterText(left);
    if (safeRight.length >= width) return safeRight.slice(0, width);
    const available = width - safeRight.length;
    const leftPart =
        safeLeft.length > available - 1 ? safeLeft.slice(0, Math.max(0, available - 1)) : safeLeft;

    return leftPart + " ".repeat(width - leftPart.length - safeRight.length) + safeRight;
}

export function wrapPrinterText(value: string, width: number): string[] {
    const text = toPrinterText(value).trim();
    if (!text) return [];
    if (text.length <= width) return [text];

    const lines: string[] = [];
    let remaining = text;
    while (remaining.length > width) {
        const slice = remaining.slice(0, width);
        const breakAt = slice.lastIndexOf(" ");
        const take = breakAt > 8 ? breakAt : width;
        lines.push(remaining.slice(0, take).trim());
        remaining = remaining.slice(take).trim();
    }
    if (remaining) lines.push(remaining);

    return lines;
}

export function toPrinterText(value: string): string {
    return value
        .replace(/\u00a0/g, " ")
        .normalize("NFKD")
        .replace(/\p{M}/gu, "")
        .replace(/[^\x20-\x7E]/g, "?");
}

function toPrinterBytes(value: string): Uint8Array {
    const text = toPrinterText(value);
    const bytes = new Uint8Array(text.length);
    for (let index = 0; index < text.length; index += 1) {
        bytes[index] = text.charCodeAt(index);
    }

    return bytes;
}
