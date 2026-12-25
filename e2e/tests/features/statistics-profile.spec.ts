import { ProfileStatisticsPage } from '../../pages/ProfileStatisticsPage';
import { ACCOUNTS } from '../../support/fixtures';
import { expect, test } from '../../support/test';

/**
 * statistics-profile — what only a browser can show on the « Statistiques »
 * profile tab: the charts really drawn on a canvas, in the theme's accent
 * colour, and the mobile layout. Who sees the tab, the figures and the
 * preference are PHP tests (StatisticsProfileTabTest, MemberStatisticsServiceTest).
 *
 * `confirmed` wrote the seeded root comment on `author`'s published chapter:
 * their written chart has a point, `author`'s received chart has one.
 */

const hex = (c: number[]) => `#${c.map((n) => n.toString(16).padStart(2, "0")).join("")}`;
const rgba = ([r, g, b]: number[], a: number) => `rgba(${r}, ${g}, ${b}, ${a})`;

test('both charts of a member with activity are drawn in the accent colour', async ({ author }) => {
  const stats = new ProfileStatisticsPage(author);
  await stats.recordCharts();
  await stats.goto(ACCOUNTS.confirmed.profileSlug);

  await expect(stats.root).toBeVisible();
  await expect(stats.figures).toHaveCount(6);
  // `confirmed` wrote a comment and received one (co-author of story 2).
  await expect(stats.charts).toHaveCount(2);
  await expect(stats.emptyStates).toHaveCount(0);

  const chart = stats.charts.first();
  await expect.poll(async () => (await stats.drawing(chart))?.drawn).toBe(true);
  const accent = await stats.accent();
  const drawing = (await stats.drawing(chart))!;
  expect(drawing.strokes).toContain(hex(accent));
  expect(drawing.fills).toContain(rgba(accent, 0.1));

  const box = await chart.boundingBox();
  expect(box!.width).toBeGreaterThan(100);
  expect(box!.height).toBeGreaterThan(80);
});

test('the received chart of the author is drawn, the written one is empty', async ({ confirmed }) => {
  const stats = new ProfileStatisticsPage(confirmed);
  await stats.recordCharts();
  await stats.goto(ACCOUNTS.author.profileSlug);

  await expect(stats.charts).toHaveCount(1);
  await expect(stats.emptyStates).toHaveCount(1);
  await expect.poll(async () => (await stats.drawing(stats.charts.first()))?.drawn).toBe(true);

  // Written (left/first) is the empty one, received (second) is drawn.
  await expect(stats.chartBlocks.nth(0).locator('.stat-line-chart-empty')).toBeVisible();
  await expect(stats.chartBlocks.nth(1).locator('[data-statistics-line-chart]')).toBeVisible();
});

for (const [season, appearance] of [
  ['winter', 'light'],
  ['summer', 'dark'],
] as const) {
  test(`the chart follows the ${season} ${appearance} accent colour`, async ({ author }) => {
    const stats = new ProfileStatisticsPage(author);
    await stats.recordCharts();
    await stats.forceTheme(season, appearance);
    await stats.goto(ACCOUNTS.confirmed.profileSlug);

    const chart = stats.charts.first();
    await expect.poll(async () => (await stats.drawing(chart))?.drawn).toBe(true);
    const accent = await stats.accent();
    const drawing = (await stats.drawing(chart))!;
    expect(drawing.strokes).toContain(hex(accent));
    expect(drawing.fills).toContain(rgba(accent, 0.1));
    // Not Chart.js' default indigo.
    expect(drawing.strokes.join()).not.toMatch(/99, 102, 241/);
  });
}

test('desktop: figures in two rows of three, charts side by side', async ({ author }) => {
  const stats = new ProfileStatisticsPage(author);
  await author.setViewportSize({ width: 1280, height: 900 });
  await stats.goto(ACCOUNTS.confirmed.profileSlug);

  const tops = await stats.figures.evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().top)));
  expect(new Set(tops.slice(0, 3)).size).toBe(1);
  expect(new Set(tops.slice(3)).size).toBe(1);
  expect(tops[3]!).toBeGreaterThan(tops[0]!);

  const a = (await stats.chartBlocks.nth(0).boundingBox())!;
  const b = (await stats.chartBlocks.nth(1).boundingBox())!;
  expect(Math.abs(a.y - b.y)).toBeLessThan(2);
  expect(b.x).toBeGreaterThan(a.x + a.width - 1);
});

test('mobile: no horizontal overflow, charts stacked, tab reachable', async ({ author }) => {
  const stats = new ProfileStatisticsPage(author);
  await author.setViewportSize({ width: 390, height: 844 });
  await stats.goto(ACCOUNTS.confirmed.profileSlug);

  await expect(stats.root).toBeVisible();
  expect(await stats.horizontalOverflow()).toBeLessThanOrEqual(0);

  const a = (await stats.chartBlocks.nth(0).boundingBox())!;
  const b = (await stats.chartBlocks.nth(1).boundingBox())!;
  expect(b.y).toBeGreaterThan(a.y + a.height - 1);
  expect(a.x + a.width).toBeLessThanOrEqual(390);
  expect(b.x + b.width).toBeLessThanOrEqual(390);

  // The strip scrolls sideways: the tab can be brought into view.
  const selected = author.getByRole('tab', { selected: true });
  await selected.scrollIntoViewIfNeeded();
  await expect(selected).toBeInViewport();
});
