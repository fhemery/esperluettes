import { type Locator, type Page } from '@playwright/test';
import { ConfirmModal } from './ConfirmModal';

/**
 * The reader-facing calendar activity page for an *Écriture collaborative*.
 * One sign-up panel shows at a time: join, edit, read-only or confirmed-only.
 */
export class CollaborativeStoryActivityPage {
  readonly modal: ConfirmModal;

  constructor(private readonly page: Page, private readonly slug: string) {
    this.modal = new ConfirmModal(page);
  }

  async goto(): Promise<number> {
    const response = await this.page.goto(`/activities/${this.slug}`);
    return response?.status() ?? 0;
  }

  get storyLink(): Locator {
    return this.page.getByTestId('cs-story-link');
  }

  get storyToBeAnnounced(): Locator {
    return this.page.getByTestId('cs-story-tba');
  }

  get joinPanel(): Locator {
    return this.page.getByTestId('cs-join-panel');
  }

  get editPanel(): Locator {
    return this.page.getByTestId('cs-edit-panel');
  }

  get readOnlyPanel(): Locator {
    return this.page.getByTestId('cs-read-only');
  }

  get availability(): Locator {
    return this.page.locator('textarea#cs_availability');
  }

  /** Submit of the join or edit form — direct child only: the modal has its own submit. */
  get submitButton(): Locator {
    return this.page.locator(
      '[data-testid="cs-join-panel"] > form button[type="submit"], [data-testid="cs-edit-panel"] > form button[type="submit"]',
    );
  }

  get leaveButton(): Locator {
    return this.page.getByTestId('cs-leave-button');
  }

  /** Rendered twice on some layouts — always `.first()`. */
  flash(text: string | RegExp): Locator {
    return this.page.getByText(text).first();
  }

  async evidence(name: string, target?: Locator): Promise<void> {
    const dir = process.env.E2E_SHOTS_DIR;
    if (!dir) return;
    if (target) {
      await target.scrollIntoViewIfNeeded();
      await target.screenshot({ path: `${dir}/${name}.png` });
      return;
    }
    await this.page.screenshot({ path: `${dir}/${name}.png` });
  }

  /** Elements of the activity block that stick out of the viewport. */
  async clippedElements(): Promise<string[]> {
    return this.page.evaluate(() => {
      const width = document.documentElement.clientWidth;
      const root = document.querySelector('.collaborative-story-activity');
      if (!root) return ['no collaborative-story block on the page'];
      return Array.from(root.querySelectorAll('*'))
        .filter((el) => {
          const box = el.getBoundingClientRect();
          if (box.width === 0 && box.height === 0) return false;
          return box.right > width + 0.5 || box.left < -0.5;
        })
        .map((el) => `${el.tagName}.${String(el.className).slice(0, 60)}`);
    });
  }
}
