import {expect, Page} from '@playwright/test';
import {execFileSync} from 'node:child_process';

export const adminPath = process.env.MAGENTO_BACKEND_FRONTNAME || process.env.ADMIN_PATH || 'admin';
export const adminUsername = process.env.MAGENTO_ADMIN_USER || process.env.ADMIN_USER || 'admin@loki-checkout.com';

export function requireIsolatedHarness(): void {
    const isolated = process.env.LOKI_URL_REWRITE_ISOLATED === '1' || process.env.GITHUB_ACTIONS === 'true';
    if (!isolated || !process.env.MAGENTO_ROOT) {
        throw new Error('URL rewrite tests require an isolated disposable installation: set LOKI_URL_REWRITE_ISOLATED=1 and MAGENTO_ROOT explicitly.');
    }
}

export async function adminLogin(page: Page, username: string = adminUsername): Promise<void> {
    requireIsolatedHarness();
    const password = process.env.MAGENTO_ADMIN_PASSWORD || process.env.ADMIN_PASSWORD || 'P@ssw0rd1234';
    await page.goto(`/${adminPath}/`);
    await page.locator('input[name="login[username]"]').fill(username);
    await page.locator('input[name="login[password]"]').fill(password);
    await page.getByRole('button', {name: /sign in/i}).click();
    await expect(page.getByRole('heading', {name: 'Dashboard', exact: true})).toBeVisible();
}

export function magento(...args: string[]): string {
    return execMagento([], args);
}

function execMagento(dockerOptions: string[], args: string[]): string {
    requireIsolatedHarness();
    const root = process.env.MAGENTO_ROOT!;
    const phpContainer = process.env.PHP_CONTAINER;
    return (phpContainer
        ? execFileSync('docker', ['exec', ...dockerOptions, '-w', root, phpContainer, ...args], {encoding: 'utf8'})
        : execFileSync(args[0], args.slice(1), {cwd: root, encoding: 'utf8'})
    ).trimEnd();
}

export function sql(query: string): string {
    return magento('magerun2', '--skip-root-check', '--no-interaction', 'db:query', query);
}

function bootstrapPhp(statement: string, dockerOptions: string[] = []): string {
    return execMagento(dockerOptions, ['php', '-r', `require 'app/bootstrap.php';
        $objectManager = \\Magento\\Framework\\App\\Bootstrap::create(BP, $_SERVER)->getObjectManager();
        ${statement}`]);
}

export function cleanApplicationCache(): void {
    bootstrapPhp('$objectManager->get(\\Magento\\Framework\\App\\CacheInterface::class)->clean();', ['-u', 'root']);
}

export function secretKey(route: string, controller: string, action: string, formKey: string): string {
    const argument = Buffer.from(route + controller + action + formKey, 'utf8').toString('base64');
    return bootstrapPhp(`echo $objectManager->get(\\Magento\\Framework\\Encryption\\EncryptorInterface::class)->getHash(base64_decode('${argument}'));`);
}

export async function gotoMenuLink(page: Page, routePart: string): Promise<void> {
    const href = await page.locator(`a[href*="/${routePart}"]`).first().getAttribute('href');
    expect(href).toBeTruthy();
    await page.goto(href!);
}
