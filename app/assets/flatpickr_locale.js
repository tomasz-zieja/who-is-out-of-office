// Keep the date range separator compatible with DateRangeToStartEndTransformer.
export function getFlatpickrLocale(language = document.documentElement.lang) {
  const base = { firstDayOfWeek: 1, rangeSeparator: ' to ' };

  if (!/^pl(?:[-_]|$)/i.test(language)) {
    return base;
  }

  return {
    ...base,
    weekdays: {
      shorthand: ['Nd', 'Pon', 'Wt', 'Śr', 'Czw', 'Pt', 'Sob'],
      longhand: ['Niedziela', 'Poniedziałek', 'Wtorek', 'Środa', 'Czwartek', 'Piątek', 'Sobota'],
    },
    months: {
      shorthand: ['Sty', 'Lut', 'Mar', 'Kwi', 'Maj', 'Cze', 'Lip', 'Sie', 'Wrz', 'Paź', 'Lis', 'Gru'],
      longhand: [
        'Styczeń', 'Luty', 'Marzec', 'Kwiecień', 'Maj', 'Czerwiec',
        'Lipiec', 'Sierpień', 'Wrzesień', 'Październik', 'Listopad', 'Grudzień',
      ],
    },
    ordinal: () => '.',
    weekAbbreviation: 'Tydz.',
    scrollTitle: 'Przewiń, aby zmienić',
    toggleTitle: 'Kliknij, aby przełączyć',
    yearAriaLabel: 'Rok',
    monthAriaLabel: 'Miesiąc',
    hourAriaLabel: 'Godzina',
    minuteAriaLabel: 'Minuta',
    time_24hr: true,
  };
}
