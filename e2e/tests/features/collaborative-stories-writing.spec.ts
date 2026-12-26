import path from 'node:path';
import { AdminActivityFormPage } from '../../pages/AdminActivityFormPage';
import { CollaborativeStoryPage, PlanningFormComponent } from '../../pages/CollaborativeStoryPage';
import { COLLAB, storageStatePath } from '../../support/fixtures';
import { ROOT } from '../../support/sail';
import { expect, test } from '../../support/test';

/**
 * Feature spec for collaborative-stories-writing (temporary, deleted at WRAP).
 * Client-side only: the planning form's Alpine (prepare / add / remove), the
 * Quill fields of the writing form, the conflict flow with two sessions.
 * Everything else is covered by PHP feature tests.
 */

test.describe.configure({ mode: 'serial' });

function dayOffset(days: number): string {
  const d = new Date(Date.now() + days * 86_400_000);
  return d.toISOString().slice(0, 10);
}

test.describe('tabs of the edit page', () => {
  test('opens on the sign-ups while registration runs, and the tabs switch by click and keyboard', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(COLLAB.joined.name);

    await expect(form.tab('participants')).toHaveAttribute('aria-selected', 'true');
    await expect(form.tabPanel('participants')).toBeVisible();
    await expect(form.tabPanel('planning')).toBeHidden();
    await expect(form.tabPanel('parameters')).toBeHidden();

    await form.tab('parameters').click();
    await expect(form.nameInput).toBeVisible();
    await expect(form.tabPanel('participants')).toBeHidden();

    await form.tab('parameters').press('ArrowLeft');
    await expect(form.tab('participants')).toBeFocused();
    await expect(form.tabPanel('participants')).toBeVisible();
  });

  test('opens on the planning once a chapter is planned', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(COLLAB.published.name);

    await expect(form.tab('planning')).toHaveAttribute('aria-selected', 'true');
    await expect(new PlanningFormComponent(admin).form).toBeVisible();
  });
});

test.describe('planning form (edit page)', () => {
  test('prepare adds N rows, hides the box, add and removal work, save keeps the dates', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(COLLAB.joined.name);
    await form.tab('planning').click();

    const planning = new PlanningFormComponent(admin);
    await expect(planning.form).toBeVisible();
    await expect(planning.rows).toHaveCount(0);

    await planning.prepareCount.fill('3');
    await planning.prepareButton.click();
    await expect(planning.rows).toHaveCount(3);
    await expect(planning.prepareBox).toBeHidden();

    await planning.addButton.click();
    await expect(planning.rows).toHaveCount(4);

    // a new row is removed at once, without confirmation
    await planning.row(3).getByRole('button').filter({ hasText: /retirer/i }).click();
    await expect(planning.rows).toHaveCount(3);
    await expect(planning.prepareBox).toBeHidden();

    // dates in the activity's active period (+10 .. +30 days)
    for (let i = 0; i < 3; i++) {
      const ends = planning.dates(i, 'ends');
      const pubs = planning.dates(i, 'publishes');
      await ends.date.fill(dayOffset(12 + i * 4));
      await ends.time.fill('10:00');
      await pubs.date.fill(dayOffset(14 + i * 4));
      await pubs.time.fill('18:30');
    }
    await planning.plumes(0).first().check();
    await planning.saveButton.click();

    // the story is shared with two other seeded activities: refused, nothing lost
    await expect(planning.errors).toContainText('aussi utilisée');
    await expect(planning.rows).toHaveCount(3);
    await expect(planning.plumes(0).first()).toBeChecked();
    await expect(planning.dates(0, 'publishes').time).toHaveValue('18:30');
  });

  test('a wrong date is shown on its chapter, then the fix is saved in local time', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(COLLAB.turn.name);
    const planning = new PlanningFormComponent(admin);
    await expect(planning.rows).toHaveCount(2);

    await planning.addButton.click();
    const last = 2;
    // publication before the deadline: refused
    await planning.dates(last, 'ends').date.fill(dayOffset(25));
    await planning.dates(last, 'ends').time.fill('10:00');
    await planning.dates(last, 'publishes').date.fill(dayOffset(24));
    await planning.dates(last, 'publishes').time.fill('10:00');
    await planning.plumes(last).first().check();
    await planning.saveButton.click();

    await expect(planning.row(last).locator('ul.text-red-600').first()).toBeVisible();
    await expect(planning.rows).toHaveCount(3);
    await expect(planning.plumes(last).first()).toBeChecked();

    // fix the publication date and save again
    await planning.dates(last, 'publishes').date.fill(dayOffset(27));
    await planning.dates(last, 'publishes').time.fill('18:30');
    await planning.saveButton.click();
    await expect(planning.row(last).locator('ul.text-red-600')).toHaveCount(0);
    await expect(planning.errors).toHaveCount(0);
    await admin.reload();
    await expect(planning.rows).toHaveCount(3);
    await expect(planning.dates(last, 'publishes').time).toHaveValue('18:30');
    await expect(planning.dates(last, 'ends').time).toHaveValue('10:00');
    await expect(planning.plumes(last).first()).toBeChecked();
  });

  test('removal of a written chapter asks in place, by keyboard too, with its own sentence', async ({ admin }) => {
    const form = new AdminActivityFormPage(admin);
    await form.gotoEditByName(COLLAB.published.name);
    const planning = new PlanningFormComponent(admin);
    // chapter 2 is written, in the story as a draft
    const written = planning.rows.filter({ has: admin.getByTestId('cs-planning-remove-text') });
    await expect(written).toHaveCount(1);
    const remove = written.getByTestId('cs-planning-remove');

    await expect(written.getByTestId('cs-planning-remove-text')).toBeHidden();
    await remove.getByRole('button').first().focus();
    await admin.keyboard.press('Enter');
    await expect(written.getByTestId('cs-planning-remove-text')).toBeVisible();
    await remove.getByRole('button', { name: 'Retirer le chapitre' }).focus();
    await admin.keyboard.press('Enter');
    await expect(written.locator('input[name="removed[]"]')).toBeEnabled();
  });
});

test.describe('writing form (activity page)', () => {
  test('the plume sees the Quill fields, saves, and finds the text again', async ({ confirmed }) => {
    const page = new CollaborativeStoryPage(confirmed, COLLAB.turn.slug);
    expect(await page.goto()).toBe(200);
    await expect(page.writingForm).toBeVisible();
    await page.content.waitUntilReady();
    await page.note.waitUntilReady();
    await expect(page.content.toolbar).toBeVisible();

    await page.titleInput.fill('Le premier pas');
    await page.content.fill('Il était une fois, à plusieurs mains.');
    await page.note.fill('Une note.');
    await page.saveButton.click();

    await confirmed.waitForURL(new RegExp(`/activities/${COLLAB.turn.slug}`));
    await page.content.waitUntilReady();
    await expect(page.titleInput).toHaveValue('Le premier pas');
    expect(await page.content.text()).toContain('Il était une fois');
  });

  test('two sessions: the second save is refused, both versions are visible, the next is accepted', async ({
    confirmed,
    browser,
  }) => {
    const first = new CollaborativeStoryPage(confirmed, COLLAB.turn.slug);
    await first.goto();
    await first.content.waitUntilReady();

    const ctx = await browser.newContext({ storageState: path.join(ROOT, storageStatePath('confirmed')) });
    const other = new CollaborativeStoryPage(await ctx.newPage(), COLLAB.turn.slug);
    await other.goto();
    await other.content.waitUntilReady();

    // session 1 saves
    await first.content.fill('Version de la première session.');
    await first.saveButton.click();
    await confirmed.waitForURL(new RegExp(`/activities/${COLLAB.turn.slug}`));

    // session 2 saves on the old fingerprint
    await other.content.fill('Version de la seconde session.');
    await other.saveButton.click();
    await other.conflict.waitFor();
    await other.content.waitUntilReady();
    await expect(other.conflictCurrent).toContainText('Version de la première session.');
    expect(await other.content.text()).toContain('Version de la seconde session.');

    // the next save, on the fresh fingerprint, is accepted
    await other.saveButton.click();
    await expect(other.conflict).toHaveCount(0);
    await other.content.waitUntilReady();
    expect(await other.content.text()).toContain('Version de la seconde session.');
    await ctx.close();
  });

  test('375 px: no horizontal scroll on the writing form', async ({ browser }) => {
    const ctx = await browser.newContext({
      storageState: path.join(ROOT, storageStatePath('confirmed')),
      viewport: { width: 375, height: 800 },
    });
    const p = await ctx.newPage();
    const page = new CollaborativeStoryPage(p, COLLAB.turn.slug);
    await page.goto();
    await page.content.waitUntilReady();
    expect(await page.clippedElements()).toBeLessThanOrEqual(0);
    await ctx.close();
  });

  test('a member not signed up sees no planning', async ({ confirmed }) => {
    const page = new CollaborativeStoryPage(confirmed, COLLAB.open.slug);
    expect(await page.goto()).toBe(200);
    await expect(page.planning).toHaveCount(0);
    await expect(page.writing).toHaveCount(0);
  });
});
