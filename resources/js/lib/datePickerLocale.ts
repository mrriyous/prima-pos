import type { Locale } from 'date-fns';
import { id } from 'date-fns/locale/id';

export function resolveDatePickerLocale(): Locale {
    return id;
}
