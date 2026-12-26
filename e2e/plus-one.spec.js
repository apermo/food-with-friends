const { test, expect } = require('@playwright/test');
const { expectNoA11yViolations } = require('./helpers/a11y');
const { createEvent, loginAsNewGuest } = require('./helpers/site');

// The tests follow one guest from adding a plus one to removing them and build on each other.
test.describe.configure({ mode: 'serial' });

test.describe('Coming with a plus one', () => {
    let organizer;
    let anna;
    let ben;
    let url;

    const item = (page, name) => page.locator('.food-friends-items > li').filter({ has: page.getByText(name, { exact: true }) });
    const summary = (page) => page.locator('#food-friends-plus-one-summary');
    const wantedBy = (page, name) => item(page, name).locator('.food-friends-people > span').filter({ hasText: 'Wanted by' });
    const addItem = async (page, name, { me = false, plusOne = false } = {}) => {
        await page.getByLabel('What?').last().fill(name);
        await page.getByRole('checkbox', { name: 'I want this' }).setChecked(me);
        if (plusOne) {
            await page.locator('#food-friends-add-want-plus-one').check();
        }
        await page.getByRole('button', { name: 'Add to the list' }).click();
        await expect(item(page, name)).toBeVisible();
    };

    test.beforeAll(async ({ browser }) => {
        const context = await browser.newContext({ storageState: '.auth/admin.json' });
        organizer = await context.newPage();
        anna = await loginAsNewGuest(browser, organizer, 'Anna');
        ben = await loginAsNewGuest(browser, organizer, 'Ben');
        ({ url } = await createEvent(organizer, { title: 'Raclette for couples' }));
        await anna.goto(url);
        await addItem(anna, 'Cheese');
        await addItem(anna, 'Tofu');
    });

    test('guests without a plus one only decide for themselves', async () => {
        await expect(item(anna, 'Cheese').getByRole('button', { name: 'I want this' })).toBeVisible();
        await expect(anna.getByRole('button', { name: 'wants this' })).toHaveCount(0);
        await expect(anna.getByRole('checkbox')).toHaveCount(2);
    });

    test('a guest adds a plus one without a name', async () => {
        await summary(anna).click();
        await anna.getByRole('button', { name: 'Add plus one' }).click();
        await expect(anna.getByRole('status')).toHaveText('Your plus one is saved.');
        await expect(summary(anna)).toContainText('You are coming with a plus one');
        await expect(summary(anna)).toBeFocused();

        const cheese = item(anna, 'Cheese');
        const plusOneWants = cheese.getByRole('button', { name: 'My plus one wants this' });
        await plusOneWants.click();
        await expect(wantedBy(anna, 'Cheese')).toHaveText('Wanted by: plus one of Anna');
        await expect(plusOneWants).toHaveAttribute('aria-pressed', 'true');
        await expect(plusOneWants).toBeFocused();
        await expect(cheese.getByRole('button', { name: 'I want this' })).toHaveAttribute('aria-pressed', 'false');

        await cheese.getByRole('button', { name: 'I want this' }).click();
        await expect(wantedBy(anna, 'Cheese')).toHaveText('Wanted by: Anna +1');
    });

    test('the name appears everywhere once it is known', async () => {
        await summary(anna).click();
        await anna.getByLabel('Name (optional)').fill('Clara');
        await anna.getByRole('button', { name: 'Save name' }).click();
        await expect(summary(anna).getByText('You are coming with Clara')).toBeVisible();
        await expect(wantedBy(anna, 'Cheese')).toHaveText('Wanted by: Anna, Clara (with Anna)');
        await expect(item(anna, 'Cheese').getByRole('button', { name: 'Clara wants this' })).toHaveAttribute('aria-pressed', 'true');

        // Reloading shows that the server knows it as well.
        await anna.reload();
        await expect(wantedBy(anna, 'Cheese')).toHaveText('Wanted by: Anna, Clara (with Anna)');
    });

    test('both decide independently', async () => {
        const tofu = item(anna, 'Tofu');
        await tofu.getByRole('button', { name: 'Clara wants this' }).click();
        await expect(wantedBy(anna, 'Tofu')).toHaveText('Wanted by: Clara (with Anna)');

        await item(anna, 'Cheese').getByRole('button', { name: 'Clara wants this' }).click();
        await expect(wantedBy(anna, 'Cheese')).toHaveText('Wanted by: Anna');
        await expect(anna.getByRole('status')).toHaveText('Request removed.');
    });

    test('a new item can be for the plus one only', async () => {
        await addItem(anna, 'Pears', { plusOne: true });
        await expect(wantedBy(anna, 'Pears')).toHaveText('Wanted by: Clara (with Anna)');
        await expect(anna.locator('#food-friends-add-want-plus-one')).not.toBeChecked();

        await addItem(anna, 'Grapes', { me: true, plusOne: true });
        await expect(wantedBy(anna, 'Grapes')).toHaveText('Wanted by: Anna, Clara (with Anna)');
    });

    test('other guests and the organizer see the plus one', async () => {
        await ben.goto(url);
        await expect(wantedBy(ben, 'Tofu')).toHaveText('Wanted by: Clara (with Anna)');
        await expect(ben.getByRole('button', { name: 'Clara wants this' })).toHaveCount(0);
        await item(ben, 'Tofu').getByRole('button', { name: 'I want this' }).click();
        await expect(wantedBy(ben, 'Tofu')).toHaveText('Wanted by: Ben, Clara (with Anna)');

        await organizer.goto(url);
        await expect(wantedBy(organizer, 'Pears')).toHaveText('Wanted by: Clara (with Anna)');
    });

    test('couples bring things together', async () => {
        await item(anna, 'Pears').getByRole('button', { name: 'I bring it' }).click();
        await expect(item(anna, 'Pears')).toContainText('Brought by: Anna (all)');
        await expect(anna.getByRole('region', { name: 'Your shopping list' }).getByRole('listitem')).toHaveText(['Pears']);
    });

    test('unusable names are explained and stay in the field', async () => {
        await summary(anna).click();
        const name = anna.getByLabel('Name (optional)');
        await name.evaluate((input) => input.removeAttribute('maxlength'));
        await name.fill('a'.repeat(101));
        await anna.getByRole('button', { name: 'Save name' }).click();
        await expect(anna.getByRole('alert')).toContainText('must not be longer than 100 characters');
        await expect(name).toHaveValue('a'.repeat(101));
        await anna.reload();
        await expect(summary(anna).getByText('You are coming with Clara')).toBeVisible();
    });

    test('markup in the name is shown as text', async () => {
        const markup = '<img src=x onerror="window.hacked = true">';
        await ben.route('**/want*', async (route) => {
            const response = await route.fetch();
            const state = await response.json();
            state.event.plus_one = { name: markup };
            state.items.forEach((entry) => entry.plus_one_wants.forEach((user) => Object.assign(user, { plus_one: markup })));
            await route.fulfill({ response, json: state });
        });
        await item(ben, 'Pears').getByRole('button', { name: 'I want this' }).click();
        await expect(wantedBy(ben, 'Tofu')).toContainText(markup);
        await expect(ben.locator('#food-friends img')).toHaveCount(0);
        expect(await ben.evaluate(() => window.hacked)).toBeUndefined();
        await ben.unroute('**/want*');
        await ben.reload();
    });

    test('planner is accessible and fits a phone', async () => {
        await summary(anna).click();
        await expect(anna.getByLabel('Name (optional)')).toBeVisible();
        await expectNoA11yViolations(anna, { include: '#food-friends' });

        await anna.getByLabel('Name (optional)').fill('Maximiliane-Charlotte'.repeat(4));
        await anna.getByRole('button', { name: 'Save name' }).click();
        await expect(anna.getByRole('status')).toHaveText('Your plus one is saved.');
        const overflow = await anna.evaluate(() => {
            const app = document.getElementById('food-friends').getBoundingClientRect();
            // Closed forms have a size as well, but nobody sees them.
            const visible = [...document.querySelectorAll('#food-friends *:not(.food-friends-hidden)')].filter((element) => element.checkVisibility());
            return Math.max(...visible.map((element) => element.getBoundingClientRect().right - app.right));
        });
        expect(overflow).toBeLessThanOrEqual(1);
    });

    test('the section stays readable with large text on a phone', async () => {
        await ben.goto(url);
        await expect(ben.getByRole('group').filter({ has: summary(ben) })).toBeVisible();
        const style = await ben.addStyleTag({ content: 'html { font-size: 200% !important; }' });
        const title = await summary(ben).getByText('I am coming with a plus one').boundingBox();
        expect(title.width).toBeGreaterThan(200);
        await expectNoA11yViolations(ben, { include: '#food-friends-plus-one' });
        await style.evaluate((element) => element.remove());

        // The visible action is part of the name, so voice control finds it.
        await expect(summary(ben)).toHaveAccessibleName('I am coming with a plus one Add');
    });

    test('an outdated page updates itself when the plus one is gone', async () => {
        await ben.goto(url);
        await summary(ben).click();
        await ben.getByLabel('Name (optional)').fill('Dora');
        await ben.getByRole('button', { name: 'Add plus one' }).click();
        await expect(summary(ben)).toContainText('You are coming with Dora');

        const secondTab = await ben.context().newPage();
        await secondTab.goto(url);
        secondTab.once('dialog', (dialog) => dialog.accept());
        await summary(secondTab).click();
        await secondTab.getByRole('button', { name: 'Remove plus one' }).click();
        await expect(summary(secondTab)).toContainText('I am coming with a plus one');
        await secondTab.close();

        await ben.getByLabel('What?').last().fill('Half a thought');
        await item(ben, 'Cheese').getByRole('button', { name: 'Dora wants this' }).click();
        await expect(ben.getByRole('alert')).toHaveText('Please add your plus one first.');
        await expect(summary(ben)).toContainText('I am coming with a plus one');
        await expect(ben.getByRole('button', { name: 'Dora wants this' })).toHaveCount(0);
        await expect(ben.getByLabel('What?').last()).toHaveValue('Half a thought');
    });

    test('a closed event only shows the plus one', async () => {
        await organizer.goto(url);
        await organizer.getByRole('button', { name: 'Close now' }).click();
        await expect(organizer.getByRole('status')).toHaveText('Requests and pledges are closed.');

        // Anna still has the open form on the screen, the server has to refuse it.
        await item(anna, 'Grapes').getByRole('button', { name: 'Maximiliane' }).click();
        await expect(anna.getByRole('alert')).toHaveText('Requests and pledges are closed.');
        await expect(anna.locator('#food-friends-plus-one')).toHaveCount(0);
        await expect(anna.getByRole('button', { name: 'wants this' })).toHaveCount(0);
        await expect(wantedBy(anna, 'Grapes')).toContainText('(with Anna)');

        await organizer.getByRole('button', { name: 'Reopen' }).click();
        await expect(organizer.getByRole('status')).toHaveText('Requests and pledges are open again.');
        await anna.reload();
    });

    test('removing the plus one removes only their requests', async () => {
        await summary(anna).click();
        anna.once('dialog', (dialog) => dialog.dismiss());
        await anna.getByRole('button', { name: 'Remove plus one' }).click();
        await expect(summary(anna).getByText('You are coming with')).toBeVisible();

        anna.once('dialog', (dialog) => dialog.accept());
        await anna.getByRole('button', { name: 'Remove plus one' }).click();
        await expect(anna.getByRole('status')).toHaveText('Your plus one and their requests are removed.');
        await expect(summary(anna)).toContainText('I am coming with a plus one');
        await expect(summary(anna)).toBeFocused();
        await expect(wantedBy(anna, 'Grapes')).toHaveText('Wanted by: Anna');
        await expect(wantedBy(anna, 'Pears')).toHaveText('Wanted by: Ben');
        await expect(wantedBy(anna, 'Tofu')).toHaveText('Wanted by: Ben');
        await expect(anna.getByRole('button', { name: 'wants this' })).toHaveCount(0);
    });
});
