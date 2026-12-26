import { devices } from '@playwright/test';
import { AdminActivityFormPage } from '../../pages/AdminActivityFormPage';
import { CollaborativeStoryActivityPage } from '../../pages/CollaborativeStoryActivityPage';
import { COLLABORATIVE_STORIES as CS, storageStatePath } from '../../support/fixtures';
import { expect, test } from '../../support/test';

/**
 * FEATURE — collaborative-stories-activities (temporary: deleted at WRAP).
 *
 * Browser-only behaviour: the create form's Alpine panel switch, the story
 * source radio, the leave confirm-modal and the mobile layout. Roles, validation,
 * stored state and story states are feature tests in
 * app/Domains/Calendar/Tests/Feature/CollaborativeStory.
 */

test.describe('admin form', () => {
  test('the panel shows only for « Écriture collaborative »', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoCreate();
    const panel = admin.getByTestId('cs-config-panel');

    await expect(panel).toBeHidden();
    await form.typeSelect.selectOption('collaborative-story');
    await expect(panel).toBeVisible();
    await expect(form.giftConfigPanel).toBeHidden();

    await form.typeSelect.selectOption('secret-gift');
    await expect(panel).toBeHidden();
    await expect(form.giftConfigPanel).toBeVisible();
  });

  test('another type still submits with our hidden panel in the form', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoCreate();
    await form.typeSelect.selectOption('secret-gift');
    await form.nameInput.fill('Cadeau surprise — vérification collab');
    await form.fillDateTime(form.previewStartsAt, '2031-01-01', '10:00');
    await form.fillDateTime(form.activeStartsAt, '2031-01-10', '10:00');
    await form.fillDateTime(form.activeEndsAt, '2031-01-20', '10:00');
    await form.fillDateTime(form.registrationEndsAt, '2031-01-08', '10:00');
    await form.submitButton.click();
    // Not blocked by a native `required` of another type's panel: we left the create page.
    await expect(admin).not.toHaveURL(/\/activities\/create$/);
  });

  test('the source radio switches between « Le Jardin » and own stories', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(CS.open.name);
    const field = admin.getByTestId('cs-story-field');
    const garden = field.getByRole('radio', { name: /Le Jardin/ });
    const own = field.getByRole('radio', { name: 'Une de mes histoires' });
    const gardenSelect = field.locator('#cs_base_story_garden');
    const ownSelect = field.locator('#cs_base_story_own');

    await expect(garden).toBeChecked();
    await expect(field).toContainText('E2E Author');
    await expect(gardenSelect).toBeVisible();
    await expect(gardenSelect).toHaveValue(/\d+/);
    await expect(ownSelect).toBeHidden();
    await expect(ownSelect).toBeDisabled();

    await own.check();
    await expect(ownSelect).toBeVisible();
    await expect(ownSelect).toBeEnabled();
    await expect(gardenSelect).toBeHidden();
    await expect(gardenSelect).toBeDisabled();
  });

  test('the edit page lists participants with their availability', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(CS.joined.name);
    const list = admin.getByTestId('cs-participants');
    await expect(list).toContainText(CS.confirmedAvailability);
    await expect(list).toContainText(CS.authorAvailability);
  });
});

test.describe('activity page', () => {
  test('join, edit, then withdraw through the confirmation', async ({ confirmed }) => {
    const page = new CollaborativeStoryActivityPage(confirmed, CS.open.slug);
    await page.goto();
    await expect(page.storyLink).toHaveText(CS.baseStoryTitle);
    await expect(page.joinPanel).toBeVisible();

    await page.availability.fill('Le mardi soir');
    await page.submitButton.click();
    await expect(page.editPanel).toBeVisible();
    await expect(page.availability).toHaveValue('Le mardi soir');

    await page.availability.fill('Le jeudi soir');
    await page.submitButton.click();
    await expect(page.availability).toHaveValue('Le jeudi soir');

    await page.leaveButton.click();
    await expect(page.modal.root).toBeVisible();
    await page.modal.cancel();
    await expect(page.modal.root).toBeHidden();
    await expect(page.editPanel).toBeVisible();

    await page.leaveButton.click();
    await page.modal.confirm();
    await expect(page.joinPanel).toBeVisible();
  });

  test('after the deadline the participant sees a read-only availability', async ({ confirmed }) => {
    const page = new CollaborativeStoryActivityPage(confirmed, CS.closed.slug);
    await page.goto();
    await expect(page.readOnlyPanel).toContainText(CS.confirmedAvailability);
    await expect(page.availability).toHaveCount(0);
  });

  test('no story attached: « to be announced »', async ({ confirmed }) => {
    const page = new CollaborativeStoryActivityPage(confirmed, CS.noStory.slug);
    await page.goto();
    await expect(page.storyToBeAnnounced).toBeVisible();
    await expect(page.storyLink).toHaveCount(0);
  });
});

test.describe('mobile (375px)', () => {
  test('sign-up form and confirmation fit without horizontal scroll', async ({ browser }) => {
    const ctx = await browser.newContext({
      ...devices['Pixel 7'],
      viewport: { width: 375, height: 800 },
      storageState: storageStatePath('confirmed'),
    });
    const tab = await ctx.newPage();
    const page = new CollaborativeStoryActivityPage(tab, CS.joined.slug);
    await page.goto();
    await expect(page.editPanel).toBeVisible();
    expect(await page.clippedElements()).toEqual([]);
    await page.evidence('shot-activity-mobile-edit');

    await page.leaveButton.click();
    await expect(page.modal.panel).toBeVisible();
    // Wait for the enter transition to settle before measuring the card.
    await expect(page.modal.panel).toHaveCSS('opacity', '1');
    // The fixed overlay spans the layout viewport, which any overflowing element
    // on the page (the state badge once did) widens past the screen.
    const overflow = await tab.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(1);
    const box = (await page.modal.panel.boundingBox())!;
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(375);
    expect(await page.clippedElements()).toEqual([]);
    await page.evidence('shot-activity-mobile-modal');
    await ctx.close();
  });

  test('admin edit page does not scroll sideways', async ({ browser }) => {
    const ctx = await browser.newContext({
      ...devices['Pixel 7'],
      viewport: { width: 375, height: 800 },
      storageState: storageStatePath('admin'),
    });
    const p = await ctx.newPage();
    const form = new AdminActivityFormPage(p);
    await form.gotoEditByName(CS.joined.name);
    await expect(p.getByTestId('cs-participants')).toBeVisible();
    const overflow = await p.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(1);
    await ctx.close();
  });
});
