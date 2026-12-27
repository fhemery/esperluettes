import { type Locator, type Page } from '@playwright/test';
import { NotificationsPage } from './NotificationsPage';

/** The notifications list, seen through the collaborative-writing notifications. */
export class CollaborativeNotificationsPage extends NotificationsPage {
  constructor(private readonly p: Page) {
    super(p);
  }

  /** The activity link inside the item whose text contains the fragment. */
  activityLink(fragment: string): Locator {
    return this.item(fragment).locator('a').first();
  }

  /** Right edge of the item, in CSS px. */
  async itemRightEdge(fragment: string): Promise<number> {
    const box = await this.item(fragment).boundingBox();
    return box!.x + box!.width;
  }

  /** True when an item's content is wider than the item. */
  itemOverflows(fragment: string): Promise<boolean> {
    return this.item(fragment).evaluate((el: HTMLElement) => el.scrollWidth > el.clientWidth + 1);
  }
}
