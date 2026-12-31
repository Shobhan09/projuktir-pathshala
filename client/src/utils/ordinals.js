const BANGLA = { 1: 'ম', 2: 'য়', 3: 'য়', 4: 'র্থ', 5: 'ম', 6: 'ষ্ঠ', 7: 'ম', 8: 'ম', 9: 'ম', 10: 'ম' };
const ENGLISH = { one: 'st', two: 'nd', few: 'rd', other: 'th' };
const rules = new Intl.PluralRules('en', { type: 'ordinal' });

/* 21 becomes "21st" or "21তম". The digits stay as they are */
export function getOrdinal(number) {
    return { bn: `${number}${BANGLA[number] ?? 'তম'}`, en: `${number}${ENGLISH[rules.select(number)]}` };
}
