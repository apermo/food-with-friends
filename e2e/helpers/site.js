/**
 * Creates a user through the REST API of WordPress and returns a logged-in browser context.
 */
async function loginAsNewGuest(browser, admin, name) {
    const username = `${name.toLowerCase()}${Date.now()}`;
    const password = `pw-${username}`;

    await admin.goto('/wp-admin/post-new.php');
    await admin.evaluate(
        async (user) => window.wp.apiFetch({ path: '/wp/v2/users', method: 'POST', data: user }),
        { username, password, name, email: `${username}@example.tld`, roles: ['subscriber'] },
    );

    const context = await browser.newContext({
        storageState: { cookies: [], origins: [] },
        viewport: { width: 390, height: 844 },
    });
    const page = await context.newPage();
    await page.goto('/wp-login.php');
    await page.locator('#user_login').fill(username);
    await page.locator('#user_pass').fill(password);
    await page.locator('#wp-submit').click();
    await page.waitForURL(/wp-admin/);
    return page;
}

/**
 * Creates an event in wp-admin and returns the URLs of its page and its edit screen.
 */
async function createEvent(admin, { title, people = '4', password = '' }) {
    await admin.goto('/wp-admin/post-new.php?post_type=food_friends_event');
    await admin.getByLabel('Add title').fill(title);
    await admin.getByLabel('Date and time').fill('2030-12-31T19:00');
    await admin.getByLabel('Number of people').fill(people);
    await admin.getByLabel('Requests and pledges close at').fill('2030-12-30T12:00');
    if (password) {
        await admin.locator('.edit-visibility').click();
        await admin.getByLabel('Password protected').check();
        await admin.locator('#post_password').fill(password);
        await admin.locator('.save-post-visibility').click();
    }
    await admin.locator('#publish').click();
    await admin.locator('#message').waitFor();

    return { url: await admin.locator('#sample-permalink a, #message a').first().getAttribute('href'), editUrl: admin.url() };
}

module.exports = { createEvent, loginAsNewGuest };
