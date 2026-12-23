const { test, expect } = require('@playwright/test');
const { expectNoA11yViolations } = require('./helpers/a11y');
const { createEvent, loginAsNewGuest } = require('./helpers/site');

const AI_ANSWER = `Here is your list:

\`\`\`json
{ "items": [
    { "name": "Raclette cheese", "category": "Cheese", "amount": 800, "unit": "g" },
    { "name": "Potatoes", "category": "Sides", "amount": 1.5, "unit": "kg" },
    { "name": "Pineapple", "category": "Sides" }
] }
\`\`\``;

// The tests follow one event from planning to shopping and build on each other.
test.describe.configure({ mode: 'serial' });

test.describe('Planning a raclette', () => {
    let organizer;
    let anna;
    let ben;
    let url;

    const item = (page, name) => page.locator('.food-friends-items > li').filter({ has: page.getByText(name, { exact: true }) });
    const shoppingList = (page) => page.getByRole('region', { name: 'Shopping list' });

    test.beforeAll(async ({ browser }) => {
        const context = await browser.newContext({ storageState: '.auth/admin.json' });
        organizer = await context.newPage();
        anna = await loginAsNewGuest(browser, organizer, 'Anna');
        ben = await loginAsNewGuest(browser, organizer, 'Ben');
    });

    test('organizer creates an event and imports a list', async () => {
        ({ url } = await createEvent(organizer, { title: 'Raclette' }));
        await organizer.goto(url);
        await expect(organizer.locator('.food-friends-facts')).toContainText('4 people');
        await expect(organizer.getByText('Nothing planned yet.')).toBeVisible();
        await expect(shoppingList(organizer)).toHaveCount(0);

        await organizer.getByText('Import a list from an AI').click();
        await expect(organizer.getByLabel('1. Give this prompt')).toHaveValue(/"Raclette" for 4 people/);

        await organizer.getByLabel('2. Paste the answer').fill('Sorry, I cannot do that.');
        await organizer.getByRole('button', { name: 'Check list' }).click();
        await expect(organizer.getByRole('alert')).toContainText('No valid JSON found');
        await expect(organizer.getByLabel('2. Paste the answer')).toHaveValue('Sorry, I cannot do that.');

        await organizer.getByLabel('2. Paste the answer').fill(AI_ANSWER);
        await organizer.getByRole('button', { name: 'Check list' }).click();
        await expect(organizer.getByRole('heading', { name: '3. Import 3 new items' })).toBeFocused();

        // A failed check removes the earlier preview, otherwise its button would import the old list.
        await organizer.getByLabel('2. Paste the answer').fill('{"items":[]}');
        await organizer.getByRole('button', { name: 'Check list' }).click();
        await expect(organizer.getByRole('alert')).toContainText('no items');
        await expect(organizer.getByRole('button', { name: 'Import', exact: true })).toHaveCount(0);
        await expect(organizer.getByRole('button', { name: 'Check list' })).toBeFocused();

        await organizer.getByLabel('2. Paste the answer').fill(AI_ANSWER);
        await organizer.getByRole('button', { name: 'Check list' }).click();
        await organizer.getByRole('button', { name: 'Import', exact: true }).click();
        await expect(item(organizer, 'Raclette cheese')).toContainText('800 g of 800 g missing');
        await expect(shoppingList(organizer)).toContainText('1.5 kg Potatoes');
    });

    test('repeated import flags existing items', async () => {
        await organizer.getByText('Import a list from an AI').click();
        await organizer.getByLabel('2. Paste the answer').fill(AI_ANSWER);
        await organizer.getByRole('button', { name: 'Check list' }).click();
        await expect(organizer.getByText('already on the list', { exact: false }).first()).toBeVisible();
        await organizer.getByRole('button', { name: 'Import', exact: true }).click();
        await expect(organizer.getByRole('status')).toHaveText('The items are on the list.');
        await expect(item(organizer, 'Raclette cheese')).toHaveCount(1);
    });

    test('guest requests an item and brings another', async () => {
        await anna.goto(url);
        await anna.getByLabel('What?').last().fill('Shrimps');
        await expect(anna.getByRole('checkbox', { name: 'I want this' })).toBeChecked();
        await anna.getByRole('checkbox', { name: 'I bring this' }).check();
        await anna.getByRole('button', { name: 'Add to the list' }).click();

        await expect(item(anna, 'Shrimps')).toContainText('Wanted by: Anna');
        await expect(item(anna, 'Shrimps')).toContainText('Brought by: Anna');
        await expect(item(anna, 'Shrimps')).toContainText('Covered');

        await item(anna, 'Raclette cheese').getByLabel('Amount in g').fill('200');
        await item(anna, 'Raclette cheese').getByRole('button', { name: 'I bring it' }).click();
        await expect(item(anna, 'Raclette cheese')).toContainText('600 g of 800 g missing');
        await expect(item(anna, 'Raclette cheese')).toContainText('Brought by: Anna (200 g)');

        const list = anna.getByRole('region', { name: 'Your shopping list' });
        await expect(list.getByRole('listitem')).toHaveText(['200 g Raclette cheese', 'Shrimps']);
    });

    test('a pledge without an amount stands for everything that is missing', async () => {
        await ben.goto(url);
        const list = ben.getByRole('region', { name: 'Your shopping list' });
        await expect(list).toHaveCount(0);

        const potatoes = item(ben, 'Potatoes');
        await potatoes.getByRole('button', { name: 'I bring it' }).click();
        await expect(potatoes).toContainText('1.5 kg, covered');
        await expect(potatoes).toContainText('Brought by: Ben (all, 1.5 kg)');

        const cheese = item(ben, 'Raclette cheese');
        await cheese.getByRole('button', { name: 'I bring it' }).click();
        await expect(cheese).toContainText('Anna (200 g), Ben (the rest, 600 g)');
        await expect(list.getByRole('listitem')).toHaveText(['600 g Raclette cheese', '1.5 kg Potatoes']);

        // Two pledges for everything must not read as twice the amount.
        await anna.reload();
        await item(anna, 'Potatoes').getByRole('button', { name: 'I bring it' }).click();
        await expect(item(anna, 'Potatoes')).toContainText(/Brought by: .*Ben \(all, shared\)/);
        await expect(item(anna, 'Potatoes')).toContainText('Anna (all, shared)');
        await expect(anna.getByRole('region', { name: 'Your shopping list' })).toContainText('1.5 kg Potatoes (together with Ben)');
        await item(anna, 'Potatoes').getByRole('button', { name: 'I do not bring it' }).click();
        await expect(item(anna, 'Potatoes')).toContainText('Brought by: Ben (all, 1.5 kg)');

        await potatoes.getByRole('button', { name: 'I do not bring it' }).click();
        await expect(potatoes).toContainText('1.5 kg of 1.5 kg missing');
        await cheese.getByRole('button', { name: 'I do not bring it' }).click();
        await expect(list).toHaveCount(0);
    });

    test('another guest joins a request and changes a pledge', async () => {
        await ben.goto(url);
        const want = item(ben, 'Shrimps').getByRole('button', { name: 'I want this' });
        await want.click();
        await expect(item(ben, 'Shrimps')).toContainText('Wanted by: Anna, Ben');
        await expect(want).toHaveAttribute('aria-pressed', 'true');
        await expect(want).toBeFocused();

        const potatoes = item(ben, 'Potatoes');
        await potatoes.getByLabel('Amount in kg').fill('0,5');
        await potatoes.getByRole('button', { name: 'I bring it' }).click();
        await expect(potatoes).toContainText('1 kg of 1.5 kg missing');
        await potatoes.getByLabel('Amount in kg').fill('-1');
        await potatoes.getByRole('button', { name: 'Update' }).click();
        await expect(ben.getByRole('alert')).toContainText('greater than zero');
        await potatoes.getByRole('button', { name: 'I do not bring it' }).click();
        await expect(potatoes).toContainText('1.5 kg of 1.5 kg missing');
        await expect(potatoes.getByLabel('Amount in kg')).toHaveValue('');
    });

    test('unsaved input survives another action', async () => {
        await ben.getByLabel('What?').last().fill('Half a thought');
        await item(ben, 'Pineapple').getByRole('button', { name: 'I want this' }).click();
        await expect(item(ben, 'Pineapple')).toContainText('Wanted by: Ben');
        await expect(ben.getByLabel('What?').last()).toHaveValue('Half a thought');
    });

    test('guests only edit their own items', async () => {
        await expect(item(ben, 'Potatoes').getByText('Edit')).toHaveCount(0);

        await ben.getByLabel('What?').last().fill('Mushrooms & <b>more</b>');
        await ben.getByRole('button', { name: 'Add to the list' }).click();
        const mushrooms = item(ben, 'Mushrooms & more');
        await mushrooms.getByText('Edit').click();
        await mushrooms.getByLabel('What?').fill('Mushrooms');
        await mushrooms.getByLabel('Needed amount').fill('1000');
        await mushrooms.getByRole('button', { name: /^Save.*Mushrooms & more/ }).click();
        await expect(item(ben, 'Mushrooms')).toContainText('1000 of 1000 missing');
        await expect(item(ben, 'Mushrooms')).toBeVisible();

        ben.once('dialog', (dialog) => dialog.accept());
        await item(ben, 'Mushrooms').getByText('Edit').click();
        await item(ben, 'Mushrooms').getByRole('button', { name: 'Delete' }).click();
        await expect(item(ben, 'Mushrooms')).toHaveCount(0);
    });

    test('focus stays where the guest continues typing', async () => {
        await ben.route('**/want*', async (route) => {
            await new Promise((resolve) => setTimeout(resolve, 500));
            await route.continue();
        });
        await item(ben, 'Raclette cheese').getByRole('button', { name: 'I want this' }).click();
        await ben.getByLabel('What?').last().fill('Pears');
        await expect(item(ben, 'Raclette cheese')).toContainText('Wanted by: Ben');
        await expect(ben.getByLabel('What?').last()).toBeFocused();
        await expect(ben.getByLabel('What?').last()).toHaveValue('Pears');
        await ben.unroute('**/want*');
    });

    test('markup in the response is shown as text', async () => {
        const markup = '<img src=x onerror="window.hacked = true">';
        await ben.route('**/want*', async (route) => {
            const response = await route.fetch();
            const state = await response.json();
            state.items.forEach((entry) => {
                Object.assign(entry, { name: markup, category: markup, unit: markup });
                entry.wants.forEach((user) => Object.assign(user, { name: markup }));
            });
            await route.fulfill({ response, json: state });
        });
        await item(ben, 'Pineapple').getByRole('button', { name: 'I want this' }).click();
        await expect(ben.locator('.food-friends-name strong').first()).toHaveText(markup);
        await expect(ben.locator('#food-friends img')).toHaveCount(0);
        expect(await ben.evaluate(() => window.hacked)).toBeUndefined();
        await ben.unroute('**/want*');
    });

    test('guests write comments', async () => {
        await anna.goto(url);
        await anna.locator('#comment').fill('I can only come at 8, please start without me.');
        await anna.locator('#submit').click();
        await expect(anna.getByText('I can only come at 8')).toBeVisible();
        await ben.reload();
        await expect(ben.getByText('I can only come at 8')).toBeVisible();
    });

    test('planner is accessible', async () => {
        await expectNoA11yViolations(anna, { include: '#food-friends' });

        await organizer.goto(url);
        await organizer.getByText('Import a list from an AI').click();
        await item(organizer, 'Potatoes').getByText('Edit').click();
        await expectNoA11yViolations(organizer, { include: '#food-friends' });
    });

    test('page fits a phone', async () => {
        const overflow = await anna.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow).toBeLessThanOrEqual(0);
    });

    test('logged-out visitors only see a login link', async ({ browser }) => {
        const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
        const visitor = await context.newPage();
        await visitor.goto(url);
        await expect(visitor.getByRole('link', { name: 'Please log in to see this event.' })).toBeVisible();
        await expect(visitor.locator('#food-friends')).toHaveCount(0);
        await expect(visitor.getByText('I can only come at 8')).toHaveCount(0);
        await context.close();
    });

    test('pledges of the organizer are on the general shopping list', async () => {
        const list = shoppingList(organizer);
        const cheese = item(organizer, 'Raclette cheese');
        await cheese.getByLabel('Amount in g').fill('100');
        await cheese.getByRole('button', { name: 'I bring it' }).click();
        await expect(cheese).toContainText('500 g of 800 g missing');
        // 500 g nobody brings and the 100 g of the organizer.
        await expect(list.getByRole('listitem').filter({ hasText: 'Raclette cheese' })).toHaveText(['600 g Raclette cheese', 'Raclette cheese: Anna (200 g)']);
        await expect(organizer.getByRole('region', { name: 'Your shopping list' })).toHaveCount(0);

        // Without an amount it is the rest, and nothing to buy once others bring everything.
        await cheese.getByLabel('Amount in g (empty for the rest)').fill('');
        await cheese.getByRole('button', { name: 'Update' }).click();
        await expect(cheese).toContainText('admin (the rest, 600 g)');
        await expect(list.getByRole('listitem').filter({ hasText: '600 g Raclette cheese' })).toBeVisible();
        await item(anna, 'Raclette cheese').getByLabel('Amount in g').fill('800');
        await item(anna, 'Raclette cheese').getByRole('button', { name: 'Update' }).click();
        await expect(item(anna, 'Raclette cheese')).toContainText('Anna (800 g)');
        await organizer.reload();
        await expect(list.getByRole('listitem').filter({ hasText: 'Raclette cheese' })).toHaveText(['Raclette cheese: Anna (800 g)']);
        await item(anna, 'Raclette cheese').getByLabel('Amount in g').fill('200');
        await item(anna, 'Raclette cheese').getByRole('button', { name: 'Update' }).click();
        await expect(item(anna, 'Raclette cheese')).toContainText('Anna (200 g)');
        await organizer.reload();

        const pineapple = item(organizer, 'Pineapple');
        await pineapple.getByRole('button', { name: 'I bring it' }).click();
        await expect(pineapple).toContainText('Covered');
        await expect(list.getByRole('listitem').filter({ hasText: 'Pineapple' })).toHaveText(['Pineapple']);
    });

    test('organizer closes the event and gets the shopping list', async () => {
        await expect(shoppingList(organizer)).toContainText('Not final yet');
        await organizer.getByRole('button', { name: 'Close now' }).click();
        await expect(organizer.getByRole('status')).toHaveText('Requests and pledges are closed.');

        const list = shoppingList(organizer);
        await expect(list).not.toContainText('Not final yet');
        await expect(list.getByRole('listitem').filter({ hasText: '600 g Raclette cheese' })).toBeVisible();
        await expect(list.getByRole('listitem').filter({ hasText: '1.5 kg Potatoes' })).toBeVisible();
        await expect(list.getByRole('listitem').filter({ hasText: 'Pineapple' })).toBeVisible();
        await expect(list.getByRole('listitem').filter({ hasText: 'Shrimps' })).toHaveText('Shrimps: Anna (all)');

        // Anna still has the open form on the screen, the server has to refuse it.
        await item(anna, 'Pineapple').getByRole('button', { name: 'I want this' }).click();
        await expect(anna.getByRole('alert')).toHaveText('Requests and pledges are closed.');
        await expect(anna.getByRole('button', { name: 'I want this' })).toHaveCount(0);
        await expect(anna.getByRole('button', { name: 'Add to the list' })).toHaveCount(0);
        await expect(anna.getByRole('region', { name: 'Your shopping list' })).toContainText('200 g Raclette cheese');

        await organizer.getByRole('button', { name: 'Reopen' }).click();
        await expect(organizer.getByRole('status')).toHaveText('Requests and pledges are open again.');
        await anna.reload();
        await expect(anna.getByRole('button', { name: 'Add to the list' })).toBeVisible();
    });

    test('password protects an event', async () => {
        const event = await createEvent(organizer, { title: 'Secret raclette', password: 'cheese' });
        await anna.goto(event.url);
        await expect(anna.locator('#food-friends')).toHaveCount(0);
        await anna.locator('input[name="post_password"]').fill('cheese');
        await anna.locator('.post-password-form [type="submit"]').click();
        await expect(anna.getByRole('heading', { name: 'What we eat' })).toBeVisible();

        await organizer.goto(event.url);
        await expect(organizer.getByRole('heading', { name: 'What we eat' })).toBeVisible();
    });
});
