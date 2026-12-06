const { test, expect } = require('@playwright/test');

const username = process.env.PLAYWRIGHT_USERNAME;
const password = process.env.PLAYWRIGHT_PASSWORD;
const hasCredentials = Boolean(username && password);

test.describe('Edit Inventory', () => {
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

    await page.getByRole('button', { name: 'Modify' }).click();
    await expect(page).toHaveURL(/\/editInventory\.php(?:[?#]|$)/);
  });

  test('shows an editable quantity field for every inventory item', async ({ page }) => {
    await expect(page).toHaveTitle('Edit Inventory | CCDA');
    await expect(page.getByRole('heading', { name: 'Edit Inventory' })).toBeVisible();
    await expect(page.getByRole('link', { name: /Back/ })).toHaveAttribute('href', 'inventory.php');
    await expect(page.getByRole('columnheader', { name: 'Item Name' })).toBeVisible();
    await expect(page.getByRole('columnheader', { name: 'Total Boxes' })).toBeVisible();

    const form = page.locator('form');
    const rows = page.locator('.modify-table tbody tr');
    const quantityInputs = page.locator('.modify-table input.updateInv-qty');
    const rowCount = await rows.count();
    expect(rowCount).toBeGreaterThan(0);
    await expect(quantityInputs).toHaveCount(rowCount);
    await expect(form).toHaveCount(1);
    await expect(form.getByRole('button', { name: 'Save Changes' })).toBeVisible();
    await expect(form.getByRole('button', { name: 'Cancel' })).toBeVisible();

    for (let index = 0; index < rowCount; index += 1) {
      const row = rows.nth(index);
      const input = quantityInputs.nth(index);
      const itemName = (await row.locator('td').first().innerText()).trim();

      expect(itemName).not.toBe('');
      await expect(input).toHaveAttribute('type', 'number');
      await expect(input).toHaveAttribute('min', '0');
      expect(await input.getAttribute('name')).toMatch(/^total_boxes_\d+$/);

      const quantity = Number(await input.inputValue());
      expect(Number.isInteger(quantity)).toBe(true);
    }
  });

  test('accepts zero and whole numbers, but blocks negative and fractional quantities', async ({ page }) => {
    const input = page.locator('.modify-table input.updateInv-qty').first();
    const originalValue = await input.inputValue();
    let saveRequests = 0;

    page.on('request', request => {
      if (request.method() === 'POST' && new URL(request.url()).pathname.endsWith('/editInventory.php')) {
        saveRequests += 1;
      }
    });

    await input.fill('0');
    expect(await input.evaluate(element => element.validity.valid)).toBe(true);

    await input.fill('-1');
    expect(await input.evaluate(element => ({
      valid: element.validity.valid,
      rangeUnderflow: element.validity.rangeUnderflow,
    }))).toEqual({ valid: false, rangeUnderflow: true });
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(page).toHaveURL(/\/editInventory\.php(?:[?#]|$)/);

    await input.fill('0.5');
    expect(await input.evaluate(element => ({
      valid: element.validity.valid,
      stepMismatch: element.validity.stepMismatch,
    }))).toEqual({ valid: false, stepMismatch: true });
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(page).toHaveURL(/\/editInventory\.php(?:[?#]|$)/);

    await input.fill('1');
    expect(await input.evaluate(element => element.validity.valid)).toBe(true);
    expect(saveRequests).toBe(0);

    await input.fill(originalValue);
  });

  test('Cancel discards an unsaved quantity change', async ({ page }) => {
    const firstRow = page.locator('.modify-table tbody tr').first();
    const itemName = (await firstRow.locator('td').first().innerText()).trim();
    const quantityInput = firstRow.locator('input.updateInv-qty');
    const originalQuantity = await quantityInput.inputValue();
    const changedQuantity = originalQuantity === '0' ? '1' : '0';

    await quantityInput.fill(changedQuantity);
    await page.getByRole('button', { name: 'Cancel' }).click();

    await expect(page).toHaveURL(/\/inventory\.php(?:[?#]|$)/);
    await expect(page).toHaveTitle('Inventory Log | CCDA');

    const inventoryRow = page.locator('#sortedInventoryTable tbody tr').filter({ hasText: itemName }).first();
    await expect(inventoryRow.locator('td').nth(1)).toHaveText(originalQuantity);
  });

  test('Back returns to the inventory page', async ({ page }) => {
    await page.getByRole('link', { name: /Back/ }).click();

    await expect(page).toHaveURL(/\/inventory\.php(?:[?#]|$)/);
    await expect(page).toHaveTitle('Inventory Log | CCDA');
  });
});
