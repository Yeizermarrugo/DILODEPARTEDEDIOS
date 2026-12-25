/** Temporada navideña: del 1 de diciembre al 6 de enero (Reyes), según la fecha del visitante. */
export function isChristmasSeason(date: Date = new Date()): boolean {
    const month = date.getMonth();
    return month === 11 || (month === 0 && date.getDate() <= 6);
}
