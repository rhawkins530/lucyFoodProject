const { test, expect } = require('@playwright/test');

const username = process.env.PLAYWRIGHT_USERNAME;
const password = process.env.PLAYWRIGHT_PASSWORD;
const hasCredentials = Boolean(username && password);

test('redirects unauthenticated visitors to the login page', async ({ page }) => {
  await page.goto('inventory.php');

  await expect(page).toHaveURL(/\/login\.php(?:[?#]|$)/);
  await expect(page).toHaveTitle('CCDA | Log In');
  await expect(page.getByRole('heading', { name: /Welcome to the St\. Lucy Food Project/ })).toBeVisible();
  await expect(page.getByPlaceholder('Enter your username')).toBeVisible();
  await expect(page.getByPlaceholder('Enter your password')).toBeVisible();
});

test.describe('Inventory Log for authenticated users', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!hasCredentials, 'Set PLAYWRIGHT_USERNAME and PLAYWRIGHT_PASSWORD to run authenticated inventory tests.');

    await page.goto('login.php');
    await page.getByPlaceholder('Enter your username').fill(username);
    await page.getByPlaceholder('Enter your password').fill(password);
    await page.getByRole('button', { name: 'Login' }).click();
    await expect(page).toHaveURL(/\/index\.php(?:[?#]|$)/);

    const inventoryCard = page.locator('.content-box-test').filter({ hasText: 'Track inventory changes.' });
    await expect(inventoryCard).toContainText('View Inventory');
    await inventoryCard.click();
    await expect(page).toHaveURL(/\/inventory\.php(?:[?#]|$)/);
  });

  test('shows the sorted inventory table by default', async ({ page }) => {
    await expect(page).toHaveTitle('Inventory Log | CCDA');
    await expect(page.getByRole('heading', { name: 'Inventory Log' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Food Items' })).toBeVisible();
    await expect(page.locator('#food-status')).toHaveValue('Sorted');
    await expect(page.locator('#sortedInventoryTable')).toBeVisible();
    await expect(page.locator('#unsortedInventoryTable')).toBeHidden();
  });

  test('switches between sorted and unsorted inventory', async ({ page }) => {
    const status = page.locator('#food-status');
    const sortedTable = page.locator('#sortedInventoryTable');
    const unsortedTable = page.locator('#unsortedInventoryTable');

    await status.selectOption('Unsorted');
    await expect(unsortedTable).toBeVisible();
    await expect(sortedTable).toBeHidden();

    await status.selectOption('Sorted');
    await expect(sortedTable).toBeVisible();
    await expect(unsortedTable).toBeHidden();
  });

  test('sorts item names in both directions and restores their original order', async ({ page }) => {
    const table = page.locator('#sortedInventoryTable');
    const header = table.locator('thead th').first();
    const itemNames = table.locator('tbody tr:not(:has(.empty-state)) td:first-child');
    const originalOrder = (await itemNames.allTextContents()).map(name => name.trim());

    expect(originalOrder.length).toBeGreaterThan(1);

    const compareNames = (left, right) =>
      left.localeCompare(right, undefined, { numeric: true, sensitivity: 'base' });
    const ascendingOrder = [...originalOrder].sort(compareNames);
    const descendingOrder = [...originalOrder].sort((left, right) => compareNames(right, left));
    const sortButton = header.getByRole('button', { name: 'Item Name' });

    await sortButton.click();
    await expect(header).toHaveAttribute('aria-sort', 'ascending');
    await expect(itemNames).toHaveText(ascendingOrder);

    await sortButton.click();
    await expect(header).toHaveAttribute('aria-sort', 'descending');
    await expect(itemNames).toHaveText(descendingOrder);

    await sortButton.click();
    await expect(header).toHaveAttribute('aria-sort', 'none');
    await expect(itemNames).toHaveText(originalOrder);
  });
});
