import { devices } from '@playwright/test';
import path from 'node:path';
import { CollaborativeNotificationsPage } from '../../pages/CollaborativeNotificationsPage';
import { COLLAB_NOTIFICATIONS, storageStatePath } from '../../support/fixtures';
import { ROOT } from '../../support/sail';
import { expect, test } from '../../support/test';

/**
 * FEATURE — collaborative writing notifications (temporary: deleted at WRAP).
 *
 * Browser-only: the links of the list open the right page, and long notifications
 * wrap on a phone. Who gets what, when, and the texts are feature tests in
 * app/Domains/Calendar/Tests.
 */

test('plume: N1 lists one line per chapter and its link opens the activity page', async ({ confirmed }) => {
  const list = new CollaborativeNotificationsPage(confirmed);
  await list.goto();

  const n1 = list.item('a changé pour vous');
  await expect(n1).toHaveCount(1);
  for (const line of ['Chapitre 1 : vous en êtes plume', 'Chapitre 2 : les dates ont changé',
    "Chapitre 3 : vous n'en êtes plus plume", 'Ancien chapitre 4 : retiré du planning']) {
    await expect(n1).toContainText(line);
  }

  await list.activityLink('a changé pour vous').click();
  await expect(confirmed).toHaveURL(new RegExp(`/${COLLAB_NOTIFICATIONS.turnSlug}$`));
  await expect(confirmed.getByText(COLLAB_NOTIFICATIONS.turnName).first()).toBeVisible();
});

test('creator: N5 (each reason) and N6 open the admin edit page; others get none', async ({ admin, moderator }) => {
  const list = new CollaborativeNotificationsPage(admin);
  await list.goto();

  await expect(list.item("n'a pas été publié")).toHaveCount(3);
  await expect(list.item("n'a ni texte ni plume")).toHaveCount(1);
  await expect(list.item("n'a pas de texte")).toHaveCount(1);
  await expect(list.item("n'a pas de plume")).toHaveCount(1);
  await expect(list.item('Les chapitres 2, 3 et 4')).toHaveCount(1);

  await list.activityLink('Les chapitres 2, 3 et 4').click();
  await expect(admin).toHaveURL(/\/admin\/.*activities\/\d+\/edit/);
  await expect(admin.getByRole('heading').first()).toBeVisible();

  const other = new CollaborativeNotificationsPage(moderator);
  await other.goto();
  await expect(other.item("n'a pas été publié")).toHaveCount(0);
  await expect(other.item('plume.')).toHaveCount(0);
});

test('mobile 375 px: N1 and N5 wrap without overflow', async ({ browser }) => {
  for (const [role, fragment] of [['confirmed', 'a changé pour vous'], ['admin', "n'a ni texte ni plume"]] as const) {
    const context = await browser.newContext({
      ...devices['Pixel 7'],
      viewport: { width: 375, height: 800 },
      storageState: path.join(ROOT, storageStatePath(role)),
    });
    const page = await context.newPage();
    const list = new CollaborativeNotificationsPage(page);
    await list.goto();
    await expect(list.item(fragment)).toBeVisible();
    expect(await list.itemRightEdge(fragment)).toBeLessThanOrEqual(375);
    expect(await list.itemOverflows(fragment)).toBe(false);
    await list.shot(`mobile-${role}`);
    await context.close();
  }
});
