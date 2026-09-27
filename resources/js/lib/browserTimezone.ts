const storeTimezoneByOffset: Record<number, string> = {
    420: 'Asia/Jakarta',
    480: 'Asia/Makassar',
    540: 'Asia/Jayapura',
};

/** WIB, WITA, or WIT from the browser clock. Empty when the device is outside those offsets. */
export function browserStoreTimezone(): string {
    try {
        const reported = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (
            reported === 'Asia/Jakarta' ||
            reported === 'Asia/Makassar' ||
            reported === 'Asia/Jayapura'
        ) {
            return reported;
        }
    } catch {
        // Fall through to the offset below.
    }

    const offsetMinutes = -new Date().getTimezoneOffset();

    return storeTimezoneByOffset[offsetMinutes] ?? '';
}
