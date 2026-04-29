import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright-core';

const root = process.cwd();
const artifactDir = path.join(root, 'artifacts', 'smoke');
const screenshotDir = path.join(artifactDir, 'screenshots');
const reportPath = path.join(artifactDir, 'v2-live-smoke-report.json');

const browserPaths = [
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
];

const users = {
  premium: { email: 'premium@vertexexam.ai', password: 'password' },
  trial: { email: 'trial.demo.20260424@vertexexam.ai', password: 'password' },
  free: { email: 'free.qa.20260424@vertexexam.ai', password: 'password' },
  admin: { email: 'admin@vertexexam.ai', password: 'password' },
};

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
      if (response.ok) return;
    } catch {
      // ignore until ready
    }

    await new Promise((resolve) => setTimeout(resolve, 800));
  }

  throw new Error(`Server did not become ready at ${url}`);
}

async function ensureDirs() {
  await fs.mkdir(screenshotDir, { recursive: true });
}

async function launchBrowser() {
  const executablePath = (await Promise.all(browserPaths.map(async (candidate) => (await exists(candidate) ? candidate : null)))).find(Boolean);
  if (!executablePath) {
    throw new Error('No Chrome or Edge executable found.');
  }

  return chromium.launch({
    executablePath,
    headless: true,
  });
}

async function login(context, role) {
  const creds = users[role];
  const page = await context.newPage();
  page.on('pageerror', (error) => console.log(`[${role}] pageerror: ${error.message}`));
  page.on('console', (message) => {
    if (['error', 'warning'].includes(message.type())) {
      console.log(`[${role}] console ${message.type()}: ${message.text()}`);
    }
  });

  await page.goto('http://127.0.0.1:8000/login');
  await page.fill('#email', creds.email);
  await page.fill('#password', creds.password);
  await page.click('text=Log In');
  await page.waitForTimeout(2000);
  await page.waitForFunction(() => window.location.pathname.startsWith('/app') || window.location.pathname.startsWith('/admin'), {}, { timeout: 30000 });

  return page;
}

async function api(page, url, method = 'GET', body = null) {
  return page.evaluate(async ({ url, method, body }) => {
    const headers = {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    };

    if (body) {
      headers['Content-Type'] = 'application/json';
    }

    const xsrf = document.cookie
      .split('; ')
      .find((row) => row.startsWith('XSRF-TOKEN='));

    if (xsrf) {
      headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrf.split('=').slice(1).join('='));
    }

    const response = await fetch(url, {
      method,
      credentials: 'include',
      headers,
      body: body ? JSON.stringify(body) : undefined,
    });

    const text = await response.text();
    let json = null;
    try {
      json = JSON.parse(text);
    } catch {
      json = null;
    }

    return {
      ok: response.ok,
      status: response.status,
      text,
      json,
    };
  }, { url, method, body });
}

function answerPayload(answer, index) {
  const options = Array.isArray(answer?.question?.options) ? answer.question.options : [];
  const selected = options[index % Math.max(options.length, 1)]?.id ?? null;

  return {
    answer_id: answer.id,
    selected_option_id: selected,
    mark_for_review: index === 1,
    bookmark: index === 2,
    time_spent_seconds: 18 + (index * 7),
    option_switch_count: index % 2,
    final_answer_changed: index % 2 === 1,
    was_revisited: index > 2,
  };
}

async function openResultScreen(page, mockTitle, screenshotName) {
  await page.goto('http://127.0.0.1:8000/app/mock');
  await page.waitForFunction(() => document.body.innerText.includes('Previous Attempts'), {}, { timeout: 20000 });
  await page.waitForTimeout(1500);

  const previousAttemptCard = page.locator(`button:has-text("${mockTitle}")`).first();
  if (await previousAttemptCard.count()) {
    await previousAttemptCard.click();
    await page.waitForTimeout(2500);
    await page.screenshot({ path: path.join(screenshotDir, screenshotName), fullPage: true });
    return true;
  }

  const attemptButtons = page.locator('button').filter({ has: page.locator('span:text("Needs Work"), span:text("Stable"), span:text("Improving")') });
  if (await attemptButtons.count()) {
    await attemptButtons.first().click();
    await page.waitForTimeout(2500);
    await page.screenshot({ path: path.join(screenshotDir, screenshotName), fullPage: true });
    return true;
  }

  const fallback = page.locator('button').filter({ hasText: 'Analyse Result' }).first();
  if (await fallback.count()) {
    await fallback.click();
    await page.waitForTimeout(2500);
    await page.screenshot({ path: path.join(screenshotDir, screenshotName), fullPage: true });
    return true;
  }

  await page.screenshot({ path: path.join(screenshotDir, `fallback-${screenshotName}`), fullPage: true });
  return false;
}

async function premiumFlow(browser, report) {
  const context = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
  });

  const page = await login(context, 'premium');

  const bootstrapBefore = await api(page, '/api/student/bootstrap');
  if (!bootstrapBefore.ok) {
    throw new Error(`Premium bootstrap failed: ${bootstrapBefore.status}`);
  }

  const library = bootstrapBefore.json?.mock_library || [];
  const mock = [...library]
    .sort((a, b) => Number(a.question_count || 999) - Number(b.question_count || 999))
    .find((item) => ['topic', 'subject', 'full'].includes(item.generated_type));

  if (!mock) {
    throw new Error('No V2 mock found for premium user.');
  }

  const started = await api(page, `/api/mock-tests/${mock.id}/start`, 'POST', {});
  if (!started.ok) {
    throw new Error(`Premium mock start failed: ${started.status} ${started.text}`);
  }

  const attempt = started.json;
  const answers = Array.isArray(attempt?.answers) ? attempt.answers : [];
  const answerRuns = Math.min(6, answers.length);

  for (let i = 0; i < answerRuns; i++) {
    const response = await api(page, `/api/mock-attempts/${attempt.id}/answer`, 'POST', answerPayload(answers[i], i));
    if (!response.ok) {
      throw new Error(`Premium answer ${i + 1} failed: ${response.status} ${response.text}`);
    }
  }

  const submitted = await api(page, `/api/mock-attempts/${attempt.id}/submit`, 'POST', {});
  if (!submitted.ok) {
    throw new Error(`Premium submit failed: ${submitted.status} ${submitted.text}`);
  }

  const after = submitted.json;
  const resultOpened = await openResultScreen(page, mock.title, 'premium-result.png');

  await page.goto('http://127.0.0.1:8000/app/practice');
  await page.waitForTimeout(2500);
  await page.screenshot({ path: path.join(screenshotDir, 'premium-mentor.png'), fullPage: true });

  const bootstrapAfter = await api(page, '/api/student/bootstrap');
  const mentorUi = bootstrapAfter.json?.ui?.mentor || {};
  const coachHero = mentorUi.hero || {};

  report.premium = {
    mock_used: {
      id: mock.id,
      title: mock.title,
      type: mock.generated_type,
      question_count: mock.question_count,
    },
    submit: {
      status: after?.status,
      score: after?.score,
      accuracy: after?.accuracy,
      correct: after?.correct_count,
      wrong: after?.wrong_count,
      skipped: after?.skipped_count,
      categories_count: after?.analysis?.categories?.length || 0,
      masters_count: after?.analysis?.masters?.length || 0,
      ui_weak_topics_count: after?.analysis?.ui?.weak_topics?.length || 0,
      ui_headline: after?.analysis?.ui?.headline || null,
    },
    mentor: {
      hero_subject: coachHero.subject || null,
      hero_topic: coachHero.topic || null,
      hero_payload_mode: coachHero.payload?.mode || null,
      mini_cards: (mentorUi.mini_cards || []).map((card) => ({
        title: card.title,
        description: card.description,
        meta: card.meta,
        has_payload: Boolean(card.payload),
      })),
    },
    result_screen_opened: resultOpened,
    new_coverage_present: Boolean((mentorUi.mini_cards || []).find((card) => String(card.title).toLowerCase().includes('new coverage'))),
    coverage_gap_present: Boolean((mentorUi.mini_cards || []).find((card) => String(card.title).toLowerCase().includes('coverage gap'))),
  };

  await context.close();
}

async function trialFlow(browser, report) {
  const context = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
  });

  const page = await login(context, 'trial');

  const before = await api(page, '/api/student/bootstrap');
  if (!before.ok) {
    throw new Error(`Trial bootstrap failed: ${before.status}`);
  }

  await page.goto('http://127.0.0.1:8000/app/practice');
  await page.waitForTimeout(2500);
  await page.screenshot({ path: path.join(screenshotDir, 'trial-mentor-locked.png'), fullPage: true });

  const trialUiBefore = before.json?.ui?.trial_experience || {};
  const diagnostic = trialUiBefore.diagnostic_card || before.json?.mock_library?.find((item) => item.generated_type === 'full') || null;
  if (!diagnostic) {
    throw new Error('No diagnostic/full mock available for trial user.');
  }

  const started = await api(page, `/api/mock-tests/${diagnostic.id}/start`, 'POST', {});
  if (!started.ok) {
    const afterBlocked = await api(page, '/api/student/bootstrap');
    report.trial = {
      before: {
        mentor_locked: Boolean(trialUiBefore.mentor_locked),
        diagnostic_title: diagnostic.title || null,
      },
      blocked: {
        status: started.status,
        message: started.json?.message || started.text,
      },
      after: {
        mentor_locked: Boolean(afterBlocked.json?.ui?.trial_experience?.mentor_locked),
        hero_topic: afterBlocked.json?.ui?.mentor?.hero?.topic || null,
        hero_payload_mode: afterBlocked.json?.ui?.mentor?.hero?.payload?.mode || null,
      },
    };

    await context.close();
    return;
  }

  const submitted = await api(page, `/api/mock-attempts/${started.json.id}/submit`, 'POST', {});
  if (!submitted.ok) {
    throw new Error(`Trial diagnostic submit failed: ${submitted.status} ${submitted.text}`);
  }

  const after = await api(page, '/api/student/bootstrap');
  if (!after.ok) {
    throw new Error(`Trial bootstrap after submit failed: ${after.status}`);
  }

  await page.goto('http://127.0.0.1:8000/app/practice');
  await page.waitForTimeout(2500);
  await page.screenshot({ path: path.join(screenshotDir, 'trial-mentor-unlocked.png'), fullPage: true });

  report.trial = {
    before: {
      mentor_locked: Boolean(trialUiBefore.mentor_locked),
      diagnostic_title: diagnostic.title || null,
    },
    submit: {
      status: submitted.json?.status,
      skipped: submitted.json?.skipped_count,
      masters_count: submitted.json?.analysis?.masters?.length || 0,
    },
    after: {
      mentor_locked: Boolean(after.json?.ui?.trial_experience?.mentor_locked),
      hero_topic: after.json?.ui?.mentor?.hero?.topic || null,
      hero_payload_mode: after.json?.ui?.mentor?.hero?.payload?.mode || null,
    },
  };

  await context.close();
}

async function freeFlow(browser, report) {
  const context = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
  });

  const page = await login(context, 'free');
  await page.goto('http://127.0.0.1:8000/app/mock');
  await page.waitForTimeout(2500);
  await page.screenshot({ path: path.join(screenshotDir, 'free-mock.png'), fullPage: true });

  const bootstrap = await api(page, '/api/student/bootstrap');
  if (!bootstrap.ok) {
    throw new Error(`Free bootstrap failed: ${bootstrap.status}`);
  }

  const topicMock = (bootstrap.json?.mock_library || []).find((item) => item.generated_type === 'topic');
  const subjectMock = (bootstrap.json?.mock_library || []).find((item) => item.generated_type === 'subject');

  const topicBlocked = topicMock ? await api(page, `/api/mock-tests/${topicMock.id}/start`, 'POST', {}) : null;
  const subjectBlocked = subjectMock ? await api(page, `/api/mock-tests/${subjectMock.id}/start`, 'POST', {}) : null;

  report.free = {
    mock_library_count: bootstrap.json?.mock_library?.length || 0,
    free_mode_banner: bootstrap.json?.ui?.free_mode_experience || null,
    topic_mock_blocked: topicBlocked ? { status: topicBlocked.status, ok: topicBlocked.ok, message: topicBlocked.json?.message || topicBlocked.text } : null,
    subject_mock_blocked: subjectBlocked ? { status: subjectBlocked.status, ok: subjectBlocked.ok, message: subjectBlocked.json?.message || subjectBlocked.text } : null,
  };

  await context.close();
}

async function adminFlow(browser, report) {
  const context = await browser.newContext({
    viewport: { width: 1440, height: 1000 },
  });

  const page = await login(context, 'admin');
  await page.goto('http://127.0.0.1:8000/admin/mocks');
  await page.waitForTimeout(2000);
  await page.screenshot({ path: path.join(screenshotDir, 'admin-v2-mocks.png'), fullPage: true });

  report.admin = {
    final_url: page.url(),
    redirected_to_v2: page.url().includes('/admin/taxonomy-v2/mocks'),
  };

  await context.close();
}

async function main() {
  await ensureDirs();
  const server = spawn('C:\\xampp\\php\\php.exe', ['-S', '127.0.0.1:8000', '-t', 'public', 'server.php'], {
    cwd: root,
    stdio: 'ignore',
  });

  const report = {
    ran_at: new Date().toISOString(),
    status: 'passed',
    premium: null,
    trial: null,
    free: null,
    admin: null,
    errors: [],
  };

  try {
    await waitForServer('http://127.0.0.1:8000/login');
    const browser = await launchBrowser();

    try {
      await premiumFlow(browser, report);
      await trialFlow(browser, report);
      await freeFlow(browser, report);
      await adminFlow(browser, report);
    } finally {
      await browser.close();
    }
  } catch (error) {
    report.status = 'failed';
    report.errors.push(error instanceof Error ? error.message : String(error));
    console.error(error);
    process.exitCode = 1;
  } finally {
    server.kill('SIGTERM');
    await fs.writeFile(reportPath, JSON.stringify(report, null, 2));
    console.log(`Smoke report saved to ${reportPath}`);
  }
}

main();
