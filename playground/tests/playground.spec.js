import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

const solution = (lesson) => readFileSync(new URL(`../../workshop/${lesson}/solution.php`, import.meta.url), 'utf8');
const inside = (page) => page.frameLocator('#result');

/** Replaces the whole document in an editor. */
async function write(page, editor, text) {
  await page.locator(`${editor} .cm-content`).click();
  await page.keyboard.press('ControlOrMeta+a');
  await page.locator(`${editor} .cm-content`).fill(text);
}

test.beforeEach(({ page }) => {
  page.on('pageerror', (error) => { throw error; });
});

test('shows the inside of a request and keeps the database', async ({ page }) => {
  await page.goto('./');
  await expect(page.locator('#answer')).toHaveText('HTTP 200');
  await expect(inside(page).getByText('SampleViewController::index()')).toBeVisible();
  await expect(inside(page).getByText('3 × A changed template is translated to PHP'), 'Each template is compiled once').toBeVisible();

  await page.getByRole('button', { name: /POST \/foobar/ }).click();
  await expect(page.locator('#answer')).toHaveText('HTTP 201');
  await expect(inside(page).getByText('INSERT INTO foo (message) VALUES (:p1)')).toBeVisible();

  await page.getByRole('button', { name: 'GET /foobar/1' }).click();
  await page.getByRole('tab', { name: 'Response' }).click();
  await expect(inside(page).getByText('"comment": "world"')).toBeVisible();
});

test('links and forms in a response send requests', async ({ page }) => {
  await page.goto('./');
  await page.getByRole('tab', { name: 'Response' }).click();
  await inside(page).getByLabel('foo message').fill('from the form');
  await inside(page).getByRole('button', { name: 'POST /foobar' }).click();
  await expect(page.locator('#answer')).toHaveText('HTTP 201');
  await page.getByRole('button', { name: 'GET /foo', exact: true }).click();
  await expect(inside(page).getByText('from the form')).toBeVisible();
});

test('runs changed code and explains mistakes in it', async ({ page }) => {
  await page.goto('./');
  await expect(page.locator('#answer')).toHaveText('HTTP 200');
  await page.getByLabel('File').selectOption('views/sample/index.tpl');
  await write(page, '#app-editor', '<h1>{{ strtoupper(\'changed\') }}</h1>');
  await page.getByRole('tab', { name: 'Response' }).click();
  await page.getByRole('button', { name: 'Send' }).click();
  await expect(inside(page).getByRole('heading', { name: 'CHANGED' })).toBeVisible();

  await write(page, '#app-editor', 'one\n{{ $unknown }}');
  await page.keyboard.press('ControlOrMeta+Enter');
  await expect(page.locator('#answer')).toHaveText('HTTP 500');
  await expect(inside(page).getByText('views/sample/index.tpl:2').first()).toBeVisible();

  await page.getByLabel('File').selectOption('src/routes.php');
  await write(page, '#app-editor', '<?php\nreturn (;');
  await page.getByRole('button', { name: 'Send' }).click();
  await expect(inside(page).getByText('src/routes.php:2')).toBeVisible();

  await page.getByRole('button', { name: 'Reset all' }).click();
  await expect(page.locator('#answer')).toHaveText('HTTP 200');
});

test('every lesson starts at step one and accepts its solution', async ({ page }) => {
  await page.goto('./#workshop');
  for (const lesson of ['1-container', '2-pipeline', '3-router', '4-templates', '5-queries']) {
    await page.getByLabel('Lesson').selectOption(lesson);
    await expect(page.getByRole('heading', { name: /^Step 1 of/ })).toBeVisible();
    await write(page, '#lesson-editor', solution(lesson));
    await page.getByRole('button', { name: 'Check' }).click();
    await expect(page.getByRole('heading', { name: /^All \d steps pass$/ })).toBeVisible();
  }
  await page.reload();
  await expect(page.getByRole('heading', { name: 'All 6 steps pass' }), 'The code is still there').toBeVisible();
});

test('an endless loop is stopped and the next check works', async ({ page }) => {
  await page.goto('./#workshop/2-pipeline');
  await expect(page.getByRole('heading', { name: /^Step 1 of/ })).toBeVisible();
  await write(page, '#lesson-editor', solution('2-pipeline').replace('$next = $handler;', 'while (true) {}'));
  await page.getByRole('button', { name: 'Check' }).click();
  await expect(page.locator('#feedback')).toContainText(/endless loop|Maximum execution time/);
  await page.getByRole('button', { name: 'Start over' }).click();
  await expect(page.getByRole('heading', { name: /^Step 1 of/ })).toBeVisible();
});
