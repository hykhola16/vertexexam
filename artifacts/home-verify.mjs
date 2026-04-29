import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright-core';

const root = process.cwd();
const outputPath = path.join(root, 'artifacts', 'screenshots', 'student-home-verify.png');

const browserPaths = [
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
];

async function exists(filePath) {
  try {
    await fs.access(filePath);
    return true;
  } catch {
    return false;
  }
}

async function waitForServer(url, timeoutMs = 30000) {
  const started = Date.now();

  while (Date.now() - started < timeoutMs) {
    try {
      const response = await fetch(url);
      if (response.ok) {
        return;
      }
    } catch {
      // ignore
    }

    await new Promise((resolve) => setTimeout(resolve, 800));
  }

  throw new Error(`Server did not become ready at ${url}`);
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function main() {
  const executablePath = (await Promise.all(browserPaths.map(async (candidate) => (await exists(candidate) ? candidate : null)))).find(Boolean);

  if (!executablePath) {
    throw new Error('No Chrome or Edge executable found.');
  }

  const server = spawn('C:\\xampp\\php\\php.exe', ['-S', '127.0.0.1:8000', '-t', 'public', 'server.php'], {
    cwd: root,
    stdio: 'ignore',
  });

  try {
    await waitForServer('http://127.0.0.1:8000/login');

    const browser = await chromium.launch({
      executablePath,
      headless: true,
    });

    try {
      const context = await browser.newContext({
        viewport: { width: 390, height: 844 },
        deviceScaleFactor: 2,
        isMobile: true,
        hasTouch: true,
      });

      const page = await context.newPage();
      page.on('console', (message) => {
        if (['error', 'warning'].includes(message.type())) {
          console.log(`console ${message.type()}:`, message.text());
        }
      });

      await page.goto('http://127.0.0.1:8000/login');
      await page.fill('#email', 'premium@vertexexam.ai');
      await page.fill('#password', 'password');
      await page.click('text=Log In');
      await page.waitForURL('**/app');
      await page.waitForSelector('.home-stats-strip', { timeout: 20000 });
      await page.waitForSelector('.home-banner-card', { timeout: 20000 });
      await sleep(2500);
      await page.screenshot({ path: outputPath, fullPage: true });
      console.log(`Saved ${outputPath}`);
    } finally {
      await browser.close();
    }
  } finally {
    server.kill('SIGTERM');
  }
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
