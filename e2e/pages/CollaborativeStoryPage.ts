import { type Locator, type Page } from '@playwright/test';
import { RichTextEditor } from './RichTextEditor';

/** The reader-facing *Écriture collaborative* page: planning and writing form. */
export class CollaborativeStoryPage {
  constructor(private readonly page: Page, private readonly slug: string) {}

  async goto(): Promise<number> {
    const response = await this.page.goto(`/activities/${this.slug}`);
    return response?.status() ?? 0;
  }

  get planning(): Locator {
    return this.page.getByTestId('cs-planning');
  }

  get planRows(): Locator {
    return this.page.getByTestId('cs-plan-row');
  }

  get writing(): Locator {
    return this.page.getByTestId('cs-writing');
  }

  get writingForm(): Locator {
    return this.page.getByTestId('cs-writing-form');
  }

  get titleInput(): Locator {
    return this.page.locator('input#cs_writing_title');
  }

  get content(): RichTextEditor {
    return new RichTextEditor(this.page, 'cs-writing-content');
  }

  get note(): RichTextEditor {
    return new RichTextEditor(this.page, 'cs-writing-note');
  }

  get saveButton(): Locator {
    return this.writingForm.locator('button[type="submit"]');
  }

  get conflict(): Locator {
    return this.page.getByTestId('cs-writing-conflict');
  }

  get conflictCurrent(): Locator {
    return this.page.getByTestId('cs-writing-current');
  }

  async clippedElements(): Promise<number> {
    return this.page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  }
}

/** The planning form of the admin edit page. */
export class PlanningFormComponent {
  constructor(private readonly page: Page) {}

  get form(): Locator {
    return this.page.locator('form[data-testid="cs-planning"]');
  }

  get rows(): Locator {
    return this.form.getByTestId('cs-planning-row');
  }

  get prepareCount(): Locator {
    return this.form.locator('#cs_planning_count');
  }

  get prepareBox(): Locator {
    return this.form.locator('[x-ref="prepareBox"]');
  }

  get prepareButton(): Locator {
    return this.prepareBox.locator('button[type="button"]');
  }

  get addButton(): Locator {
    return this.form.getByTestId('cs-planning-add');
  }

  get saveButton(): Locator {
    return this.form.getByTestId('cs-planning-save');
  }

  get errors(): Locator {
    return this.form.getByTestId('cs-planning-errors');
  }

  row(index: number): Locator {
    return this.rows.nth(index);
  }

  /** Date input + time input of one row's field (`ends` | `publishes`). */
  dates(index: number, which: 'ends' | 'publishes'): { date: Locator; time: Locator } {
    const date = this.row(index).locator(`input[id$="_${which}"]`);
    return { date, time: date.locator('xpath=..').locator('input[type="time"]') };
  }

  plumes(index: number): Locator {
    return this.row(index).locator('input[type="checkbox"]');
  }
}
