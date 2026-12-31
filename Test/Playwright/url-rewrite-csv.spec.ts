import {expect, Page, test} from '@playwright/test';
import {readFile} from 'node:fs/promises';
import {adminLogin, adminPath, gotoMenuLink, requireIsolatedHarness, secretKey, sql} from './helpers/admin';
import {
    createMarker, fixtureStoreId, lokiGrid, lokiRowIds, lokiUpdate,
    resetBookmarks, sqlRows, waitForLokiGrid,
} from './helpers/grid';
import {
    backupRewrites, createRestrictedAdmin, csvFields, deleteCsvRows, deleteRestrictedAdmin, encodeCsv,
    insertCsvRows, nativeCsvRows, parseCsv, restoreRewrites, rewriteSnapshot,
} from './helpers/csv';

const listingRoute = 'loki_url_rewrite/index/index/';
const previewTable = '[data-role="rewrite-preview"]';

async function openImport(page: Page): Promise<void> {
    await gotoMenuLink(page, listingRoute);
    await page.getByRole('link', {name: 'Import URL rewrites', exact: true}).click();
    await expect(page.getByLabel('CSV file', {exact: true})).toBeVisible({timeout: 30000});
}

async function upload(page: Page, buffer: Buffer): Promise<void> {
    await page.getByLabel('CSV file', {exact: true}).setInputFiles({
        name: 'url-rewrites.csv', mimeType: 'text/csv', buffer,
    });
    await page.getByRole('button', {name: 'Preview import', exact: true}).click();
    await expect(page.locator(previewTable)).toBeVisible();
}

async function commit(page: Page): Promise<void> {
    await page.getByRole('button', {name: 'Import rewrites', exact: true}).click();
    await expect(page.getByText(/\d+ rewrites imported\./)).toBeVisible();
}

async function filterFixture(page: Page, marker: string): Promise<void> {
    await gotoMenuLink(page, listingRoute);
    await waitForLokiGrid(page);
    await lokiGrid(page).getByRole('button', {name: 'Filters'}).click();
    const filter = lokiGrid(page).locator('input[data-name="request_path"]');
    await filter.fill(marker);
    await filter.dispatchEvent('change');
    await lokiUpdate(page, () => lokiGrid(page).locator('[data-action="grid-filter-apply"]').click());
}

async function downloadCsv(page: Page): Promise<Buffer> {
    await lokiGrid(page).getByRole('button', {name: 'Export'}).click();
    const pending = page.waitForEvent('download');
    const csv = {name: 'CSV (native fields)', exact: true};
    await page.getByRole('link', csv).or(page.getByRole('button', csv)).click();
    const download = await pending;
    expect(await download.failure()).toBeNull();
    expect(download.suggestedFilename()).toMatch(/\.csv$/);
    const path = await download.path();
    expect(path).not.toBeNull();
    return readFile(path!);
}

test.describe('Native URL rewrite CSV transfer', () => {
    test.describe.configure({timeout: 300000});

    let marker = '';
    let storeId = '';

    function row(suffix: string, description = ''): string[] {
        return ['custom', '0', `${marker}-${suffix}.html`, `target-${suffix}.html`, '301', storeId, description, '0', ''];
    }

    test.beforeEach(async ({page}) => {
        requireIsolatedHarness();
        marker = `${createMarker()}csv`;
        storeId = fixtureStoreId();
        resetBookmarks('url_rewrite_listing');
        await adminLogin(page);
        await openImport(page);
    });

    test.afterEach(() => {
        if (marker) {
            restoreRewrites(marker);
            deleteRestrictedAdmin(marker);
            deleteCsvRows(marker);
            resetBookmarks('url_rewrite_listing');
            marker = '';
        }
    });

    test('when-previewing-valid-native-rows when-committing-a-valid-preview when-preview-data-is-altered-or-reused: preview writes nothing; explicit commit creates exact native values and consumes its token', async ({page}) => {
        const rows = [row('a', 'Unicode café, "quoted"\nsecond line'), row('b', "'literal")];
        await upload(page, encodeCsv(rows));
        await expect(page.locator(`${previewTable} tbody tr`)).toHaveCount(2);
        await expect(page.locator(`${previewTable} tbody tr`).first()).toContainText(rows[0][2]);
        expect(nativeCsvRows(marker)).toEqual([]);
        const form = page.locator('form[action*="/transfer/commit/"]');
        const action = await form.getAttribute('action');
        const token = await form.locator('[name="token"]').inputValue();
        const formKey = await form.locator('[name="form_key"]').inputValue();
        await commit(page);
        expect(nativeCsvRows(marker)).toEqual(rows);
        const replay = await page.request.post(action!, {form: {token, form_key: formKey}});
        expect(await replay.text()).toMatch(/expired|invalid|already|preview/i);
        expect(nativeCsvRows(marker)).toEqual(rows);
    });

    test('when-cancelling-a-preview: leaving a valid preview does not create rewrites', async ({page}) => {
        await upload(page, encodeCsv([row('cancel')]));
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toBeVisible();
        await page.getByRole('link', {name: 'Back to URL rewrites', exact: true}).click();
        await waitForLokiGrid(page);
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-uploading-invalid-field-values: invalid record numbering ignores quoted newlines and suppresses the complete commit', async ({page}) => {
        const invalid = row('invalid');
        invalid[4] = '307';
        await upload(page, encodeCsv([row('valid', 'first\nsecond'), invalid]));
        await expect(page.getByRole('alert')).toContainText('Import rejected');
        const record = page.locator(`${previewTable} tbody tr`).filter({
            has: page.getByRole('rowheader', {name: '3', exact: true}),
        });
        await expect(record).toContainText(/redirect/i);
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toHaveCount(0);
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-uploading-malformed-csv: malformed CSV produces readable feedback without a commit action', async ({page}) => {
        await upload(page, Buffer.from(`${csvFields.join(',')}\r\n"unterminated`, 'utf8'));
        await expect(page.getByRole('alert')).toContainText('Import rejected');
        await expect(page.locator(previewTable)).toContainText(/CSV|quot|record/i);
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toHaveCount(0);
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-an-existing-rewrite-conflicts: existing path conflicts reject every row and preserve the original', async ({page}) => {
        const existing = row('conflict', 'original');
        insertCsvRows(marker, [existing]);
        await upload(page, encodeCsv([row('available'), [...existing]]));
        await expect(page.getByRole('alert')).toContainText('Import rejected');
        await expect(page.locator(previewTable)).toContainText(/exist|conflict|duplicate/i);
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toHaveCount(0);
        expect(nativeCsvRows(marker)).toEqual([existing]);
    });

    test('when-data-changes-after-preview: commit revalidates a conflict introduced after preview without partial inserts', async ({page}) => {
        const rows = [row('a'), row('b')];
        await upload(page, encodeCsv(rows));
        insertCsvRows(marker, [rows[1]]);
        await page.getByRole('button', {name: 'Import rewrites', exact: true}).click();
        await expect(page.locator('.message-error')).toContainText(/Import rejected.*Preview the CSV again/i);
        expect(nativeCsvRows(marker)).toEqual([rows[1]]);
    });

    test('when-values-contain-markup: preview renders request-path markup as text, not executable DOM', async ({page}) => {
        const payload = row('xss');
        payload[2] = `${marker}-<img src=x onerror=alert(1)>.html`;
        let dialogSeen = false;
        page.on('dialog', async dialog => {
            dialogSeen = true;
            await dialog.dismiss();
        });
        await upload(page, encodeCsv([payload]));
        await expect(page.locator(previewTable)).toContainText(payload[2]);
        await expect(page.locator(`${previewTable} img, ${previewTable} script, ${previewTable} [onerror]`)).toHaveCount(0);
        expect(dialogSeen).toBe(false);
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-the-form-key-is-invalid: preview, commit and export reject missing or invalid form keys and GET writes', async ({page}) => {
        const previewAction = await page.locator('form[action*="/transfer/preview/"]').getAttribute('action');
        await upload(page, encodeCsv([row('csrf')]));
        const commitForm = page.locator('form[action*="/transfer/commit/"]');
        const commitAction = await commitForm.getAttribute('action');
        const token = await commitForm.locator('[name="token"]').inputValue();
        await gotoMenuLink(page, listingRoute);
        const exportAction = await page.locator('a[data-export="csv"]').getAttribute('data-url');
        for (const key of [undefined, 'invalid-csv-form-key']) {
            const formKey: Record<string, string> = key === undefined ? {} : {form_key: key};
            const preview = await page.request.post(previewAction!, {
                multipart: {...formKey, csv_file: {name: 'rewrites.csv', mimeType: 'text/csv', buffer: encodeCsv([row('csrf')])}},
            });
            expect(await preview.text()).not.toContain('data-role="rewrite-preview"');
            const result = await page.request.post(commitAction!, {form: {...formKey, token}});
            expect(await result.text()).not.toContain('1 rewrites imported.');
            const exported = await page.request.post(exportAction!, {
                form: {...formKey, namespace: 'url_rewrite_listing', excluded: 'false'},
            });
            expect(exported.headers()['content-disposition'] || '').not.toMatch(/attachment/i);
            expect(exported.headers()['content-type'] || '').not.toMatch(/text\/csv/i);
        }
        for (const action of [previewAction, commitAction, exportAction]) {
            const result = await page.request.get(action!, {maxRedirects: 0});
            expect([302, 303, 400, 403, 404, 405]).toContain(result.status());
        }
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-permissions-are-missing: unauthenticated requests cannot preview, commit or download CSV', async ({page, browser}) => {
        const previewAction = await page.locator('form[action*="/transfer/preview/"]').getAttribute('action');
        await upload(page, encodeCsv([row('anonymous')]));
        const form = page.locator('form[action*="/transfer/commit/"]');
        const commitAction = await form.getAttribute('action');
        const token = await form.locator('[name="token"]').inputValue();
        const formKey = await form.locator('[name="form_key"]').inputValue();
        await gotoMenuLink(page, listingRoute);
        const exportAction = await page.locator('a[data-export="csv"]').getAttribute('data-url');
        const anonymous = await browser.newContext({ignoreHTTPSErrors: true});
        try {
            for (const action of [previewAction, commitAction, exportAction]) {
                const result = await anonymous.request.post(action!, {
                    form: {token, form_key: formKey, namespace: 'url_rewrite_listing', excluded: 'false'},
                });
                expect(result.headers()['content-disposition'] || '').not.toMatch(/attachment/i);
                expect(await result.text()).toContain('login[username]');
            }
        } finally {
            await anonymous.close();
        }
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-exporting-formula-like-values when-exporting-filtered-results when-round-tripping-exported-data: filtered download escapes formula cells and round-trips exact native values', async ({page}) => {
        const descriptions = ['=1+1', '+1', '-1', '@SUM(1)', "'literal", "'=1+1", ' leading', '\tleading', 'café, "quote"\nnext'];
        const rows = descriptions.map((description, index) => row(`a${index}`, description));
        const outside = row('outside', 'not in export');
        insertCsvRows(marker, [...rows, outside]);
        await filterFixture(page, `${marker}-a`);
        await expect.poll(async () => (await lokiRowIds(page)).length).toBe(rows.length);
        const downloaded = await downloadCsv(page);
        const parsed = parseCsv(downloaded.toString('utf8'));
        expect(parsed.shift()).toEqual(csvFields);
        const expected = rows.map(native => native.map(value => /^[='+\-@\x00-\x20]/.test(value) ? `'${value}` : value));
        expect(parsed.sort((a, b) => a[2].localeCompare(b[2]))).toEqual(expected);
        deleteCsvRows(marker);
        await openImport(page);
        await upload(page, downloaded);
        expect(nativeCsvRows(marker)).toEqual([]);
        await commit(page);
        expect(nativeCsvRows(marker)).toEqual(rows);
    });

    test('when-exporting-selected-results: selected download contains only checked native rows', async ({page}) => {
        const rows = [row('a'), row('b'), row('c')];
        insertCsvRows(marker, rows);
        await filterFixture(page, marker);
        await expect.poll(async () => (await lokiRowIds(page)).length).toBe(3);
        const selected = lokiGrid(page).locator('tbody tr.data-row').filter({hasText: rows[1][2]});
        await selected.locator('input[data-row-id]').check();
        const downloaded = parseCsv((await downloadCsv(page)).toString('utf8'));
        expect(downloaded).toEqual([csvFields, rows[1]]);
    });

    test('when-a-preview-is-rejected: rejected preview has its own title and a focused error summary naming columns', async ({page}) => {
        const redirect = row('redirect');
        redirect[4] = '307';
        const multiple = row('path');
        multiple[2] = `${marker}-with space.html`;
        multiple[5] = '0';
        await upload(page, encodeCsv([row('ok'), redirect, multiple]));

        await expect(page).toHaveTitle(/Import Rejected: URL Rewrite Preview/);
        await expect(page.getByRole('heading', {level: 1, name: 'Import Rejected: URL Rewrite Preview'})).toBeVisible();
        const summary = page.locator('#rewrite-import-errors');
        await expect(summary).toContainText('Import rejected: 2 records have errors');
        await expect(summary).toContainText('Nothing was imported.');
        await expect(summary).toBeFocused();
        const errors = page.locator(`${previewTable} tbody tr`);
        await expect(errors).toHaveCount(2);
        await expect(errors.nth(0)).toContainText('redirect_type must be 0, 301 or 302.');
        await expect(errors.nth(1)).toContainText('request_path must be a nonempty relative path');
        await expect(errors.nth(1)).toContainText('store_id must be a storefront store ID');
        expect(await page.evaluate(() => {
            const form = document.querySelector('form[action*="/transfer/preview/"]')!;
            return ['#rewrite-import-errors', '[data-role="rewrite-preview"]'].map(selector => Boolean(
                document.querySelector(selector)!.compareDocumentPosition(form) & Node.DOCUMENT_POSITION_FOLLOWING
            ));
        })).toEqual([true, true]);
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toHaveCount(0);
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-a-preview-is-large when-committing-a-valid-preview: only 100 of 120 rows are shown, all are imported, expiry reads 20 hours', async ({page}) => {
        const rows = Array.from({length: 120}, (_, index) => row(`n${String(index).padStart(3, '0')}`));
        await upload(page, encodeCsv(rows));

        await expect(page).toHaveTitle(/Preview URL Rewrite Import/);
        await expect(page.getByText('All 120 rows are valid. Preview expires in 20 hours; commit validates again.')).toBeVisible();
        await expect(page.getByText('Showing the first 100 rows; all 120 rows will be imported.')).toBeVisible();
        await expect(page.locator(`${previewTable} tbody tr`)).toHaveCount(100);
        expect(nativeCsvRows(marker)).toEqual([]);
        await page.getByRole('button', {name: 'Import rewrites', exact: true}).click();
        await expect(page.getByText('120 rewrites imported.')).toBeVisible();
        expect(nativeCsvRows(marker)).toEqual(rows);
    });

    test('when-the-file-contains-duplicate-paths: a repeated path in one store rejects the file, another store is separate', async ({page}) => {
        const stores = sqlRows('SELECT store_id FROM store WHERE store_id > 0 AND is_active = 1 ORDER BY store_id LIMIT 2').map(store => store[0]);
        expect(stores.length).toBe(2);
        const first = row('dup');
        await upload(page, encodeCsv([first, [...first]]));
        await expect(page.getByRole('alert')).toContainText('Import rejected: 2 records have errors');
        await expect(page.locator(`${previewTable} tbody tr`).first()).toContainText('it duplicates record 3');
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toHaveCount(0);
        expect(nativeCsvRows(marker)).toEqual([]);

        const other = [...first];
        other[5] = stores[1];
        await openImport(page);
        await upload(page, encodeCsv([first, other]));
        await commit(page);
        expect(nativeCsvRows(marker).map(native => native[5]).sort()).toEqual([stores[0], stores[1]].sort());
    });

    test('when-native-references-do-not-exist: missing entities and stores reject the import', async ({page}) => {
        const reference = (type: string, id: string, suffix: string) => {
            const values = row(suffix);
            values[0] = type;
            values[1] = id;
            return values;
        };
        const store = row('store');
        store[5] = '65000';
        await upload(page, encodeCsv([
            reference('product', '99999999', 'product'),
            reference('category', '99999999', 'category'),
            reference('cms-page', '32000', 'page'),
            store,
        ]));
        const errors = page.locator(`${previewTable} tbody tr`);
        await expect(errors).toHaveCount(4);
        await expect(errors.nth(0)).toContainText('entity_id must be an existing product');
        await expect(errors.nth(1)).toContainText('entity_id must be an existing category');
        await expect(errors.nth(2)).toContainText('entity_id must be an existing CMS page');
        await expect(errors.nth(3)).toContainText('store_id must be the ID of an existing store');
        await expect(page.getByRole('button', {name: 'Import rewrites', exact: true})).toHaveCount(0);
        expect(nativeCsvRows(marker)).toEqual([]);
    });

    test('when-round-tripping-exported-data when-exporting-all-results when-importing-generated-rewrite-data: an unfiltered export with CMS page rewrites imports as a whole', async ({page}) => {
        const pages = sqlRows("SELECT page_id FROM cms_page WHERE identifier = 'home' AND is_active = 1");
        test.skip(pages.length === 0, 'No CMS page "home" available for a CMS page rewrite fixture');
        const cms = row('cms');
        cms[0] = 'cms-page';
        cms[1] = pages[0][0];
        cms[3] = `cms/page/view/page_id/${pages[0][0]}`;
        cms[4] = '0';
        insertCsvRows(marker, [cms, row('custom', 'Unicode café')]);
        await gotoMenuLink(page, listingRoute);
        await waitForLokiGrid(page);
        const downloaded = await downloadCsv(page);
        const before = rewriteSnapshot();
        const parsed = parseCsv(downloaded.toString('utf8'));
        expect(parsed.length - 1).toBe(before.length);
        expect(parsed.filter(record => record[0] === 'cms-page').length).toBeGreaterThan(1);

        backupRewrites(marker);
        try {
            sql('DELETE FROM url_rewrite');
            await openImport(page);
            await upload(page, downloaded);
            await expect(page.getByRole('alert')).toHaveCount(0);
            await commit(page);
            expect(rewriteSnapshot()).toEqual(before.map(native => native.map(value => value === '' ? null : value)));
        } finally {
            restoreRewrites(marker);
        }
    });

    test('when-permissions-are-missing: an administrator without import and export ACL cannot reach the transfer', async ({page, browser}) => {
        const transferUrl = (action: string, formKey: string) =>
            `/${adminPath}/loki_url_rewrite/transfer/${action}/key/${secretKey('loki_url_rewrite', 'transfer', action, formKey)}/`;
        const adminFormKey = await page.evaluate(() => (window as unknown as {FORM_KEY: string}).FORM_KEY);
        const control = await page.request.get(transferUrl('index', adminFormKey));
        expect(await control.text()).toContain('name="csv_file"');

        createRestrictedAdmin(marker);
        const context = await browser.newContext({ignoreHTTPSErrors: true});
        try {
            const restricted = await context.newPage();
            await adminLogin(restricted, marker);
            await gotoMenuLink(restricted, listingRoute);
            await waitForLokiGrid(restricted);
            await expect(restricted.getByRole('link', {name: 'Import URL rewrites', exact: true})).toHaveCount(0);
            await expect(lokiGrid(restricted).locator('[data-export="csv"]')).toHaveCount(0);

            const formKey = await restricted.evaluate(() => (window as unknown as {FORM_KEY: string}).FORM_KEY);
            const index = await restricted.request.get(transferUrl('index', formKey));
            expect(index.status()).toBe(403);
            expect(await index.text()).not.toContain('name="csv_file"');
            for (const action of ['preview', 'commit', 'export']) {
                const result = await restricted.request.post(transferUrl(action, formKey), {
                    form: {form_key: formKey, namespace: 'url_rewrite_listing', excluded: 'false', token: 'a'.repeat(64)},
                });
                expect(result.status(), action).toBe(403);
                expect(result.headers()['content-disposition'] || '').not.toMatch(/attachment/i);
            }
        } finally {
            await context.close();
        }
        expect(nativeCsvRows(marker)).toEqual([]);
    });
});
