window.DPL_fullCalendarCustomLocale = {
  code: 'en',
  week: {
    dow: 1,
    doy: 4,
  },
  buttonText: {
    prev: 'Previous',
    next: 'Next',
    today: 'Today',
    month: 'Month',
    week: 'Week',
    day: 'Day',
    list: 'List',
  },
  weekText: 'W',
  allDayText: 'All day',
  moreLinkText: 'more',
  noEventsText: 'No events to display',
  buttonHints: {
    prev: 'Previous $0',
    next: 'Next $0',
    today: 'Current $0',
  },
  viewHint: '$0 view',
  navLinkHint: 'Go to $0',
  moreLinkHint(eventCnt) {
    return 'Show ' + eventCnt + ' more event' + (eventCnt === 1 ? '' : 's');
  },
  dayHeaderContent: function (args) {
    const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    const date = args.date;
    return dayNames[date.getDay()] + ' ' + date.getDate() + '/' + (date.getMonth() + 1);
  },
  titleFormat: function (date) {
    const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const start = date.start.marker;
    const end = date.end ? date.end.marker : null;
    if (!end) {
      return monthNames[start.getMonth()] + ' ' + start.getFullYear();
    }
    // FullCalendar range ends are exclusive.
    const last = new Date(end.getTime() - 86400000);
    if (start.getMonth() === last.getMonth()) {
      return start.getDate() + ' – ' + last.getDate() + ' ' + monthNames[start.getMonth()] + ' ' + start.getFullYear();
    }
    if (start.getFullYear() === last.getFullYear()) {
      return start.getDate() + ' ' + monthNames[start.getMonth()] + ' – ' + last.getDate() + ' ' + monthNames[last.getMonth()] + ' ' + start.getFullYear();
    }
    return start.getDate() + ' ' + monthNames[start.getMonth()] + ' ' + start.getFullYear() + ' – ' + last.getDate() + ' ' + monthNames[last.getMonth()] + ' ' + last.getFullYear();
  },
};
window.DPL_dayjsCustomLocale = {
  name: 'en',
  weekdays: 'Sunday_Monday_Tuesday_Wednesday_Thursday_Friday_Saturday'.split('_'),
  weekdaysShort: 'Sun_Mon_Tue_Wed_Thu_Fri_Sat'.split('_'),
  weekdaysMin: 'Su_Mo_Tu_We_Th_Fr_Sa'.split('_'),
  weekStart: 1,
  yearStart: 4,
  months: 'January_February_March_April_May_June_July_August_September_October_November_December'.split('_'),
  monthsShort: 'Jan_Feb_Mar_Apr_May_Jun_Jul_Aug_Sep_Oct_Nov_Dec'.split('_'),
  ordinal: function (n) {
    const s = ['th', 'st', 'nd', 'rd'];
    const v = n % 100;
    return n + (s[(v - 20) % 10] || s[v] || s[0]);
  },
  formats: {
    LTS: 'HH:mm:ss',
    LT: 'HH:mm',
    L: 'DD/MM/YYYY',
    LL: 'D MMMM YYYY',
    LLL: 'D MMMM YYYY HH:mm',
    LLLL: 'dddd, D MMMM YYYY HH:mm',
  },
  relativeTime: {
    future: 'in %s',
    past: '%s ago',
    s: 'a few seconds',
    m: 'a minute',
    mm: '%d minutes',
    h: 'an hour',
    hh: '%d hours',
    d: 'a day',
    dd: '%d days',
    M: 'a month',
    MM: '%d months',
    y: 'a year',
    yy: '%d years',
  },
};
