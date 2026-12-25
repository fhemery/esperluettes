import type { Locator, Page } from '@playwright/test';

/**
 * A member's « Statistiques » profile tab: six figures and two Chart.js line
 * charts (comments written, comments received).
 *
 * Chart.js draws on a canvas and is not exposed, so `recordCharts()` installs
 * a recorder on the 2D context before any page script runs. It keeps, per
 * canvas, the stroke and fill colours of the last frame and whether anything
 * was drawn.
 */

export type ChartDrawing = { drawn: boolean; strokes: string[]; fills: string[]; texts: string[] };

function installCanvasRecorder(): void {
  const logs = new WeakMap<HTMLCanvasElement, { drawn: boolean; strokes: string[]; fills: string[]; texts: string[] }>();
  const logOf = (ctx: CanvasRenderingContext2D) => {
    let log = logs.get(ctx.canvas);
    if (!log) {
      log = { drawn: false, strokes: [], fills: [], texts: [] };
      logs.set(ctx.canvas, log);
    }
    return log;
  };
  const proto = CanvasRenderingContext2D.prototype;
  const wrap = (name: 'clearRect' | 'stroke' | 'fill' | 'fillText', before: (log: ReturnType<typeof logOf>, args: any[], ctx: CanvasRenderingContext2D) => void) => {
    const original = proto[name] as unknown as (...args: any[]) => any;
    (proto as any)[name] = function (this: CanvasRenderingContext2D, ...args: any[]) {
      before(logOf(this), args, this);
      return original.apply(this, args);
    };
  };
  wrap('clearRect', (log, [x, y, w, h], ctx) => {
    if (x === 0 && y === 0 && w >= ctx.canvas.width && h >= ctx.canvas.height) {
      log.drawn = false;
      log.strokes = [];
      log.fills = [];
      log.texts = [];
    }
  });
  wrap('stroke', (log, _a, ctx) => {
    log.drawn = true;
    log.strokes.push(String(ctx.strokeStyle));
  });
  wrap('fill', (log, _a, ctx) => {
    log.drawn = true;
    log.fills.push(String(ctx.fillStyle));
  });
  wrap('fillText', (log, [text]) => {
    log.texts.push(String(text));
  });
  (window as any).__e2eProfileCanvas = (canvas: HTMLCanvasElement) => {
    const log = logs.get(canvas);
    return log ? { drawn: log.drawn, strokes: [...log.strokes], fills: [...log.fills], texts: [...log.texts] } : null;
  };
}

export class ProfileStatisticsPage {
  constructor(private readonly page: Page) {}

  /** Call before `goto()`. */
  async recordCharts(): Promise<void> {
    await this.page.addInitScript(installCanvasRecorder);
  }

  /**
   * Call before `goto()`: serves the page with another season and appearance,
   * as the theme is rendered server-side on `<html>`.
   */
  async forceTheme(season: string, appearance: 'light' | 'dark'): Promise<void> {
    await this.page.route('**/profile/**', async (route) => {
      if (route.request().resourceType() !== 'document') return route.continue();
      const response = await route.fetch();
      const body = (await response.text())
        .replace(/data-season="[^"]*"/, `data-season="${season}"`)
        .replace(/data-appearance="[^"]*"/, `data-appearance="${appearance}"`);
      await route.fulfill({ response, body });
    });
  }

  async goto(profileSlug: string): Promise<void> {
    await this.page.goto(`/profile/${profileSlug}/statistics`);
  }

  get root(): Locator {
    return this.page.locator('[data-statistics-profile-tab]');
  }

  figure(id: 'stories' | 'chapters' | 'words' | 'comments-written' | 'comments-total' | 'comments-received'): Locator {
    return this.page.locator(`[data-test-id="stat-${id}"]`);
  }

  get figures(): Locator {
    return this.page.locator('[data-statistics-profile-tab] [data-test-id^="stat-"]');
  }

  /** Drawn charts, in page order (written, received). */
  get charts(): Locator {
    return this.page.locator('[data-statistics-profile-tab] [data-statistics-line-chart]');
  }

  get emptyStates(): Locator {
    return this.page.locator('[data-statistics-profile-tab] .stat-line-chart-empty');
  }

  /** Every chart/empty-state block in page order, drawn or not. */
  get chartBlocks(): Locator {
    return this.page.locator('[data-statistics-profile-tab] section');
  }

  async drawing(chart: Locator): Promise<ChartDrawing | null> {
    return chart.locator('canvas').evaluate((c) => (window as any).__e2eProfileCanvas(c));
  }

  /** The tab strip entries, in order. */
  get tabs(): Locator {
    return this.page.getByRole('tab');
  }

  async accent(): Promise<[number, number, number]> {
    const raw = await this.page.evaluate(() =>
      getComputedStyle(document.documentElement).getPropertyValue('--color-accent').trim(),
    );
    return raw.split(/\s+/).map(Number) as [number, number, number];
  }

  async horizontalOverflow(): Promise<number> {
    return this.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  }
}
