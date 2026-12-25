import app from 'flarum/admin/app';

const tx = (k: string, p: any = {}): string => app.translator.trans('ernestdefoe-calendar.admin.' + k, p, true);

export const PRESETS = ['#3b5bdb', '#e8590c', '#2f9e44', '#9c36b5', '#e03131', '#1098ad', '#f08c00', '#495057'];

/** Picks the color of `c`: a swatch that opens the browser's own picker, and a few to choose from. */
export default function swatch(c: { color: string }) {
  return m('.CalendarAdmin-swatchWrap', [
    m('span.CalendarAdmin-swatch', { style: { background: c.color } }),
    m('input.CalendarAdmin-color', {
      type: 'color',
      value: c.color,
      'aria-label': tx('category_color'),
      oninput: (e: any) => (c.color = e.target.value),
    }),
    m(
      '.CalendarAdmin-presets',
      PRESETS.map((p) =>
        m('button.CalendarAdmin-preset', {
          type: 'button',
          style: { background: p },
          'aria-label': tx('category_preset', { color: p }),
          title: p,
          onclick: () => (c.color = p),
        })
      )
    ),
  ]);
}
